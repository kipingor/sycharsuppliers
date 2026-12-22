<?php

namespace App\Http\Controllers;

use App\Events\Billing\BillGenerated;
use App\Http\Requests\HandOverMeterRequest;
use App\Models\Account;
use App\Models\Meter;
use App\Models\MeterHandover;
use App\Services\Handover\MeterHandoverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class MeterHandoverController extends Controller
{
    public function __construct(private MeterHandoverService $handoverService)
    {
    }

    public function create(Meter $meter): Response
    {
        $this->authorize('update', $meter);
        $this->authorize('create', Account::class);

        return $this->form($meter);
    }

    public function store(HandOverMeterRequest $request, Meter $meter): Response|RedirectResponse
    {
        $data = $request->validated();

        if (!$request->boolean('confirm')) {
            return $this->form($meter, $this->preview($meter, $data));
        }

        $handover = $this->handoverService->handOver($meter, $data);

        // Sent only now that everything is saved.
        if ($handover->finalBilling) {
            event(new BillGenerated($handover->finalBilling));
        }

        return redirect()->route('meters.show', $meter)
            ->with('success', "Meter handed over to {$handover->toAccount->name}.");
    }

    /** Run the real handover and undo it, so the preview always matches the result. */
    private function preview(Meter $meter, array $data): array
    {
        DB::beginTransaction();
        try {
            $handover = $this->handoverService->handOver($meter, $data);
            $from = $handover->fromAccount;

            return [
                'old_holder' => $from->only(['name', 'account_number', 'status', 'email']),
                'new_holder' => $handover->toAccount->only(['name', 'account_number']),
                'final_units' => (float) ($handover->finalBilling?->details()->where('units_used', '>', 0)->sum('units_used') ?? 0),
                'final_bill' => $handover->finalBilling ? (float) $handover->finalBilling->total_amount : null,
                'billed_later' => $handover->final_billing_period !== null && $handover->final_billing_id === null,
                'old_balance' => $from->ledgerBalance(),
                'transferred' => (float) $handover->transferred_amount,
                'over_billed_units' => $this->handoverService->overBilledUnits($handover),
                'reading' => (float) $handover->reading->reading_value,
            ];
        } finally {
            DB::rollBack();
        }
    }

    private function form(Meter $meter, ?array $preview = null): Response
    {
        $meter->load('account');
        $latest = $meter->getLatestReading();

        return Inertia::render('meters/handover', [
            'meter' => [
                ...$meter->only(['id', 'meter_number', 'meter_name', 'status', 'meter_type']),
                'account' => $meter->account?->only(['id', 'name', 'account_number']),
                'balance' => $meter->account?->ledgerBalance(),
                'latest_reading' => $latest ? [
                    'value' => (float) $latest->reading_value,
                    'date' => $latest->reading_date->toDateString(),
                    'estimated' => $latest->isEstimated(),
                ] : null,
            ],
            'accounts' => Account::whereIn('status', ['active', 'inactive'])
                ->whereKeyNot($meter->account_id)
                ->orderBy('name')
                ->get(['id', 'name', 'account_number', 'status']),
            'preview' => $preview,
        ]);
    }

    /** Holders of a meter, newest first, for the meter page. */
    public static function history(Meter $meter): array
    {
        $handovers = $meter->handovers()->with(['fromAccount', 'toAccount', 'reading'])->get();
        $rows = $handovers->map(fn (MeterHandover $handover, int $i) => [
            'account' => $handover->toAccount->only(['id', 'name', 'account_number']),
            'from' => $handover->handover_date->toDateString(),
            'to' => $i > 0 ? $handovers[$i - 1]->handover_date->toDateString() : null,
            'start_reading' => $handover->reading?->reading_value,
        ]);

        if ($first = $handovers->last()) {
            $rows->push([
                'account' => $first->fromAccount->only(['id', 'name', 'account_number']),
                'from' => null,
                'to' => $first->handover_date->toDateString(),
                'start_reading' => null,
            ]);
        }

        return $rows->all();
    }
}
