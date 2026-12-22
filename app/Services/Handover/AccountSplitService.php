<?php

namespace App\Services\Handover;

use App\Models\Account;
use App\Models\Audit;
use App\Models\Billing;
use App\Models\CarryForwardBalance;
use App\Models\Meter;
use App\Models\MeterHandover;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Resident;
use App\Services\Billing\BalanceResolver;
use App\Services\Billing\PaymentReconciliationService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Repairs an account that was renamed for a new owner or tenant.
 *
 * The original account goes back to the previous holder with the bills and payments up to the change;
 * the new holder gets their own account with everything after it.
 */
class AccountSplitService
{
    public function __construct(
        private MeterHandoverService $handoverService,
        private PaymentReconciliationService $reconciliationService,
        private BalanceResolver $balanceResolver
    ) {
    }

    /**
     * Latest name change of each account that staff have not reviewed yet.
     *
     * @return Collection<int, Audit>
     */
    public function pendingNameChanges(?int $accountId = null): Collection
    {
        return Audit::with('user')
            ->where('auditable_type', (new Account)->getMorphClass())
            ->where('event', 'updated')
            ->when($accountId, fn ($q) => $q->where('auditable_id', $accountId))
            ->where('old_values', 'like', '%"name"%')
            ->whereNotIn('id', DB::table('reviewed_name_changes')->select('audit_id'))
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Audit $audit) => isset($audit->old_values['name'], $audit->new_values['name'])
                && $audit->old_values['name'] !== $audit->new_values['name'])
            ->unique('auditable_id')
            ->values();
    }

    /** The account's details just before a name change; fields never changed since then keep today's value. */
    public function detailsBefore(Account $account, Audit $change): array
    {
        $details = $account->only(['name', 'email', 'phone', 'address']);

        Audit::where('auditable_type', $account->getMorphClass())
            ->where('auditable_id', $account->id)
            ->where('event', 'updated')
            ->where('id', '>=', $change->id)
            ->orderByDesc('id')
            ->get()
            ->each(function (Audit $audit) use (&$details) {
                $details = array_merge($details, array_intersect_key($audit->old_values, $details));
            });

        return $details;
    }

    public function markReviewed(int $auditId): void
    {
        DB::table('reviewed_name_changes')->insertOrIgnore([
            'audit_id' => $auditId,
            'reviewed_by' => Auth::id(),
            'created_at' => now(),
        ]);
    }

    /** Bill covering the change itself: the first one issued after it. */
    public function billAcrossChange(Account $account, Carbon $date): ?Billing
    {
        return $this->billsAfter($account, $date)->first();
    }

    /**
     * @param array $data change_date, old[], new[], across (old|new|split), reading_value, payment_ids[]
     * @return array{old: Account, new: Account, moved_bills: int, moved_payments: int, final_bill: ?Billing}
     */
    public function split(Account $account, array $data): array
    {
        return DB::transaction(function () use ($account, $data) {
            $old = Account::query()->lockForUpdate()->findOrFail($account->id);
            $date = Carbon::parse($data['change_date'])->startOfDay();
            $total = $old->ledgerBalance();
            $meters = $old->meters()->where('status', '!=', 'replaced')->get();

            if ($meters->isEmpty()) {
                $this->fail('change_date', 'This account has no meter to pass on.');
            }
            if (MeterHandover::whereIn('meter_id', $meters->pluck('id'))->whereDate('handover_date', '>=', $date)->exists()) {
                $this->fail('change_date', 'A handover of this meter is already recorded on or after that date.');
            }

            // Extra recipients were added for whoever holds the account now.
            $renamed = $old->name === $data['new']['name'];
            $new = Account::create([
                ...$data['new'],
                'account_number' => Account::nextAccountNumber(),
                'extra_emails' => $renamed ? $old->extra_emails : null,
                'status' => $old->isSuspended() ? 'suspended' : 'active',
                'activated_at' => $date,
                'suspended_at' => $old->isSuspended() ? $old->suspended_at : null,
            ]);

            $bills = $this->billsAfter($old, $date);
            $across = $bills->first();
            $splitBill = null;
            if ($across && $data['across'] === 'old') {
                $bills->shift();
            } elseif ($across && $data['across'] === 'split') {
                $splitBill = $bills->shift();
                $this->splitBill($splitBill, $new, $date, $data['reading_value'] ?? null);
            }
            $bills->each(fn (Billing $bill) => $bill->update(['account_id' => $new->id]));

            $payments = $old->payments()->whereIn('id', $data['payment_ids'] ?? [])->get();
            $payments->each(fn (Payment $payment) => $payment->update(['account_id' => $new->id]));
            CarryForwardBalance::whereIn('payment_id', $payments->pluck('id'))->update(['account_id' => $new->id]);

            $this->rematchPayments($old, $new, $splitBill);
            if (abs($total - $old->ledgerBalance() - $new->ledgerBalance()) > 0.01) {
                throw new \RuntimeException("Splitting account {$old->account_number} would change the total owed.");
            }

            // With no bill after the change yet, a reading lets the old holder pay for their part of the open month.
            $handover = $this->passMeters($meters, $old, $new, $date, $across ? null : $data['reading_value'] ?? null);

            $old->update([
                ...$data['old'],
                'extra_emails' => $renamed ? null : $old->extra_emails,
                'status' => 'inactive',
            ]);

            // Putting the old name back is itself a name change; don't list it for review.
            $restored = $this->pendingNameChanges($old->id)->first();
            if ($renamed && $restored && ($restored->new_values['name'] ?? null) === $data['old']['name']) {
                $this->markReviewed($restored->id);
            }

            $this->balanceResolver->clearCache($old);
            $this->balanceResolver->clearCache($new);

            return [
                'old' => $old->refresh(),
                'new' => $new->refresh(),
                'moved_bills' => $bills->count(),
                'moved_payments' => $payments->count(),
                'final_bill' => $handover?->finalBilling,
            ];
        });
    }

    /** @return Collection<int, Billing> */
    private function billsAfter(Account $account, Carbon $date): Collection
    {
        return $account->billings()
            ->whereNotIn('status', ['voided'])
            ->whereDate('issued_at', '>', $date)
            ->with('details')
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get();
    }

    /** Leave the usage up to the change on the bill and put the rest on a new bill for the new holder. */
    private function splitBill(Billing $bill, Account $new, Carbon $date, mixed $readingValue): void
    {
        if ($bill->creditNotes()->where('status', 'applied')->exists()) {
            $this->fail('across', "Bill #{$bill->id} has a credit note, so it cannot be split. Choose who carries the whole bill.");
        }

        if ($readingValue !== null) {
            $detail = $bill->details->first();
            if ($bill->details->count() !== 1 || (float) $detail->units_used <= 0) {
                $this->fail('reading_value', "Bill #{$bill->id} cannot be split by reading. Leave the reading empty to split it by days.");
            }
            if ($readingValue < (float) $detail->previous_reading_value || $readingValue > (float) $detail->current_reading_value) {
                $this->fail('reading_value', "The reading must be between {$detail->previous_reading_value} and {$detail->current_reading_value}, the readings on bill #{$bill->id}.");
            }
            $oldShare = ($readingValue - (float) $detail->previous_reading_value) / (float) $detail->units_used;
        } else {
            $start = $bill->account->billings()
                ->whereNotIn('status', ['voided'])
                ->where('issued_at', '<', $bill->issued_at)
                ->max('issued_at');
            $start = $start ? Carbon::parse($start)->startOfDay() : $bill->issued_at->copy()->subMonthNoOverflow()->startOfDay();
            $oldShare = $start->diffInDays($date) / max(1, $start->diffInDays($bill->issued_at->copy()->startOfDay()));
        }
        $oldShare = min(1, max(0, $oldShare));

        $newBill = $bill->replicate(['paid_at', 'replaced_billing_id']);
        $newBill->fill(['account_id' => $new->id, 'status' => 'pending'])->save();

        foreach ($bill->details as $detail) {
            $oldUnits = round((float) $detail->units_used * $oldShare, 2);
            $oldAmount = round((float) $detail->amount * $oldShare, 2);
            $boundary = round((float) $detail->previous_reading_value + $oldUnits, 2);

            $newDetail = $detail->replicate();
            $newDetail->fill([
                'billing_id' => $newBill->id,
                'previous_reading_value' => $boundary,
                'units_used' => (float) $detail->units_used - $oldUnits,
                'amount' => (float) $detail->amount - $oldAmount,
            ])->save();
            $detail->update([
                'current_reading_value' => $boundary,
                'units_used' => $oldUnits,
                'amount' => $oldAmount,
            ]);
        }

        // Take the old part off the bill total, so any amount not on a detail line stays with the new holder.
        $oldTotal = round((float) $bill->details()->get()->sum('amount'), 2);
        $newTotal = round((float) $bill->total_amount - $oldTotal, 2);
        $newBill->update(['total_amount' => $newTotal, 'amount_due' => $newTotal]);
        $bill->update(['total_amount' => $oldTotal]);
    }

    /** Payments cleared the oldest bills first, so undo the ones that now cross accounts and match them again. */
    private function rematchPayments(Account $old, Account $new, ?Billing $splitBill): void
    {
        $payments = Payment::with(['allocations.billing', 'bill'])
            ->whereIn('account_id', [$old->id, $new->id])
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (Payment $payment) => $payment->allocations->contains(
                fn ($allocation) => $allocation->billing?->account_id !== $payment->account_id
                    || $allocation->billing_id === $splitBill?->id
            )
                || ($payment->bill && ($payment->bill->account_id !== $payment->account_id || $payment->bill->is($splitBill)))
                // Unused credit may now have a bill to pay.
                || CarryForwardBalance::where('payment_id', $payment->id)->where('status', 'active')->exists());

        $billIds = collect();
        foreach ($payments as $payment) {
            $credits = CarryForwardBalance::where('payment_id', $payment->id)->get();
            if ($credits->contains(fn ($credit) => $credit->status !== 'active')) {
                $this->fail('payment_ids', "Credit from payment #{$payment->id} has already been used, so it cannot be matched again automatically.");
            }

            $billIds = $billIds->merge($payment->allocations->pluck('billing_id'))->push($payment->billing_id);
            $payment->allocations->each(fn (PaymentAllocation $allocation) => $allocation->delete());
            $credits->each(fn (CarryForwardBalance $credit) => $credit->delete());
            $payment->update([
                'billing_id' => null,
                'reconciliation_status' => 'pending',
                'reconciled_at' => null,
                'reconciled_by' => null,
            ]);
        }

        if ($splitBill) {
            $billIds->push($splitBill->id);
        }
        Billing::whereIn('id', $billIds->filter()->unique())
            ->whereNotIn('status', ['voided'])
            ->get()
            ->each(fn (Billing $bill) => $bill->syncSettlement());

        $payments->filter(fn (Payment $payment) => $payment->status === 'completed')
            ->each(fn (Payment $payment) => $this->reconciliationService->reconcilePayment($payment));
    }

    /** Returns the handover whose last usage was billed, if any. */
    private function passMeters(Collection $meters, Account $old, Account $new, Carbon $date, mixed $readingValue): ?MeterHandover
    {
        if ($readingValue !== null && $meters->count() > 1) {
            $this->fail('reading_value', 'This account has several meters, so leave the reading empty.');
        }

        $handover = null;
        foreach ($meters as $meter) {
            $reading = $readingValue !== null
                ? $this->handoverService->recordReading($meter, $old, $date, (float) $readingValue, null)
                : null;

            $handover = MeterHandover::create([
                'meter_id' => $meter->id,
                'from_account_id' => $old->id,
                'to_account_id' => $new->id,
                'handover_date' => $date,
                'meter_reading_id' => $reading?->id,
                'notes' => 'Recorded when the renamed account was repaired',
                'created_by' => Auth::id(),
            ]);

            // The app login may already carry the new holder's details; if so it follows the meter.
            $resident = $meter->resident;
            if ($resident && ($resident->name === $new->name || ($new->email && $resident->email === $new->email))) {
                if (Resident::where('account_number', $new->account_number)->doesntExist()) {
                    $resident->update(['account_number' => $new->account_number]);
                }
            }

            $this->handoverService->moveMeter($meter, $new);
        }

        if ($readingValue === null) {
            return null;
        }
        $this->handoverService->billLastUsage($handover, $old);

        return $handover->refresh();
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
