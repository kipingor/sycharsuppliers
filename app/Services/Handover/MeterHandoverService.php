<?php

namespace App\Services\Handover;

use App\Models\Account;
use App\Models\Billing;
use App\Models\CreditNote;
use App\Models\Meter;
use App\Models\MeterHandover;
use App\Models\MeterReading;
use App\Models\Resident;
use App\Services\Billing\BalanceResolver;
use App\Services\Billing\BillingService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Passes a meter to a new account holder when a house is sold or changes tenant.
 *
 * The old account keeps its name, bills and arrears; the new one pays from the handover reading.
 */
class MeterHandoverService
{
    public function __construct(
        private BillingService $billingService,
        private BalanceResolver $balanceResolver
    ) {
    }

    /**
     * @param array $data handover_date, reading_value, to_account_id or name/email/phone/address, transfer_debt, notes
     */
    public function handOver(Meter $meter, array $data): MeterHandover
    {
        return DB::transaction(function () use ($meter, $data) {
            $meter = Meter::query()->lockForUpdate()->findOrFail($meter->id);
            $from = Account::query()->lockForUpdate()->find($meter->account_id);
            $date = Carbon::parse($data['handover_date'])->startOfDay();

            if (!$from || $meter->status !== 'active' || $meter->isBulkMeter()) {
                $this->fail('meter', 'Only an active, individual meter with an account can be handed over.');
            }

            $to = $this->resolveNewHolder($from, $data);
            $reading = $this->recordReading($meter, $from, $date, (float) $data['reading_value'], $data['notes'] ?? null);

            $handover = MeterHandover::create([
                'meter_id' => $meter->id,
                'from_account_id' => $from->id,
                'to_account_id' => $to->id,
                'handover_date' => $date,
                'meter_reading_id' => $reading->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $this->moveMeter($meter, $to);
            $this->billLastUsage($handover, $from);
            $this->closeIfEmpty($from);

            if ($data['transfer_debt'] ?? false) {
                $this->transferDebt($handover, $from->refresh(), $to);
            }

            $this->balanceResolver->clearCache($from);
            $this->balanceResolver->clearCache($to);

            return $handover->refresh();
        });
    }

    public function moveMeter(Meter $meter, Account $to): void
    {
        $meter->update([
            'account_id' => $to->id,
            'resident_id' => Resident::forAccount($to)?->id,
        ]);
    }

    /** Close an account that has no meter left, so it is not billed again. Its debt stays on it. */
    public function closeIfEmpty(Account $account): void
    {
        if ($account->meters()->where('status', '!=', 'replaced')->doesntExist()) {
            $account->update(['status' => 'inactive']);
        }
    }

    /** What the last bill charged beyond the handover reading, when that bill was estimated too high. */
    public function overBilledUnits(MeterHandover $handover): float
    {
        // Once the final bill exists it is the last bill, so this only finds something when there was nothing left to bill.
        return $handover->final_billing_period
            ? 0
            : max(0, round(($this->billingService->closingStartValue($handover) ?? 0) - (float) $handover->reading->reading_value, 2));
    }

    private function resolveNewHolder(Account $from, array $data): Account
    {
        if (empty($data['to_account_id'])) {
            return Account::create([
                'account_number' => Account::nextAccountNumber(),
                'name' => $data['name'],
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? $from->address,
                'status' => 'active',
                'activated_at' => now(),
            ]);
        }

        $to = Account::query()->lockForUpdate()->findOrFail($data['to_account_id']);
        if ($to->is($from) || $to->isSuspended()) {
            $this->fail('to_account_id', 'Choose a different account that is not suspended.');
        }
        if (!$to->isActive()) {
            $to->activate();
        }

        return $to;
    }

    public function recordReading(Meter $meter, Account $from, Carbon $date, float $value, ?string $notes): MeterReading
    {
        $lastHandover = $meter->handovers()->first();
        if ($lastHandover?->handover_date->gte($date)) {
            $this->fail('handover_date', "This meter was already handed over on {$lastHandover->handover_date->format('d M Y')}. Choose a later date.");
        }

        $laterBill = Billing::where('account_id', $from->id)
            ->whereNotIn('status', ['voided'])
            ->whereDate('issued_at', '>', $date)
            ->whereHas('details', fn ($q) => $q->where('meter_id', $meter->id)->where('current_reading_value', '>', $value))
            ->latest('issued_at')
            ->first();
        if ($laterBill) {
            $this->fail('later_bill', "Bill #{$laterBill->id} ({$laterBill->getFormattedPeriod()}) already charges {$from->name} for water used after this date.");
        }

        $sameDay = $meter->readings()->whereDate('reading_date', $date)->first();
        if ($sameDay && $sameDay->isActual() && abs((float) $sameDay->reading_value - $value) > 0.005) {
            $this->fail('reading_value', "A reading of {$sameDay->reading_value} is already recorded for that day.");
        }

        // Estimates are guesses, so only real readings limit the value.
        $before = $meter->readings()->actual()->whereDate('reading_date', '<', $date)->latest('reading_date')->first();
        $after = $meter->readings()->actual()->whereDate('reading_date', '>', $date)->oldest('reading_date')->first();
        if ($before && $value < (float) $before->reading_value) {
            $this->fail('reading_value', "The reading cannot be below {$before->reading_value}, read on {$before->reading_date->format('d M Y')}.");
        }
        if ($after && $value > (float) $after->reading_value) {
            $this->fail('reading_value', "The reading cannot be above {$after->reading_value}, read on {$after->reading_date->format('d M Y')}.");
        }

        $previous = $meter->readings()->whereDate('reading_date', '<', $date)->latest('reading_date')->first();
        $reading = $sameDay ?? new MeterReading(['meter_id' => $meter->id, 'reading_date' => $date->toDateString()]);
        $reading->fill([
            'reading_value' => $value,
            'reading_type' => 'actual',
            'consumption' => $previous ? max(0, $value - (float) $previous->reading_value) : 0,
            'notes' => $reading->notes ?? trim('Handover reading. ' . $notes),
        ])->save();
        $after?->update(['consumption' => max(0, (float) $after->reading_value - $value)]);

        return $reading;
    }

    public function billLastUsage(MeterHandover $handover, Account $from): void
    {
        $startValue = $this->billingService->closingStartValue($handover);
        if ($startValue === null || (float) $handover->reading->reading_value <= $startValue) {
            return;
        }

        // One bill per account per month: when that month is taken, the last usage goes on the next one.
        $period = $handover->handover_date->copy()->startOfMonth();
        while (Billing::where('account_id', $from->id)->where('billing_period', $period->format('Y-m'))->exists()) {
            $period->addMonth();
        }
        $handover->update(['final_billing_period' => $period->format('Y-m')]);

        // With other meters still running, the last usage goes on the account's normal monthly bill.
        if (!$from->isActive() || $from->meters()->active()->doesntExist()) {
            $this->billingService->generateForAccount($from, $period->format('Y-m'), notify: false);
        }
    }

    private function transferDebt(MeterHandover $handover, Account $from, Account $to): void
    {
        if ($from->status !== 'inactive') {
            $this->fail('transfer_debt', "{$from->name} still has other meters, so their debt cannot move with this one.");
        }

        $openBills = $from->billings()->whereIn('status', ['pending', 'partially_paid', 'overdue'])->get()
            ->filter(fn (Billing $bill) => $bill->balance > 0);
        $debt = round($openBills->sum(fn (Billing $bill) => $bill->balance), 2);

        if (abs($debt - max(0, $from->ledgerBalance())) > 0.01) {
            $this->fail('transfer_debt', "{$from->name}'s payments are not all matched to bills yet. Reconcile them first, then move the debt.");
        }

        foreach ($openBills as $bill) {
            CreditNote::create([
                'billing_id' => $bill->id,
                'reference' => CreditNote::generateReference(),
                'type' => 'other',
                'amount' => $bill->balance,
                'reason' => "Balance taken over by {$to->name} ({$to->account_number}) with meter {$handover->meter->meter_number}",
                'status' => 'applied',
                'created_by' => Auth::id(),
            ]);
            $bill->syncSettlement();
        }

        $handover->update(['transferred_amount' => $debt]);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
