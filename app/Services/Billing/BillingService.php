<?php

namespace App\Services\Billing;

use App\Events\Billing\BillGenerated;
use App\Models\Account;
use App\Models\Billing;
use App\Models\BillingDetail;
use App\Models\Meter;
use App\Models\MeterHandover;
use App\Models\MeterReading;
use App\Services\Audit\AuditService;
use App\Services\Billing\ChargeCalculator;
use App\Services\Tariff\TariffResolver;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Billing Service
 *
 * Core service for bill generation.
 * Handles single account bill generation with full business logic.
 *
 * @package App\Services\Billing
 */
class BillingService
{
    public function __construct(
        protected AuditService $auditService,
        protected ChargeCalculator $chargeCalculator,
        protected TariffResolver $tariffResolver
    ) {
    }

    /**
     * Generate bill for an account for a specific period
     *
     * @param Account $account
     * @param string $billingPeriod Format: Y-m
     * @param bool $notify False when the caller sends the bill itself, e.g. after its own transaction commits
     * @return Billing
     * @throws \Exception
     */
    public function generateForAccount(Account $account, string $billingPeriod, bool $notify = true): Billing
    {
        Log::info('Generating bill for account', [
            'account_id' => $account->id,
            'billing_period' => $billingPeriod,
        ]);

        // Meters this account passed on, whose last usage it still has to pay for
        $closings = MeterHandover::with(['meter', 'reading'])
            ->awaitingFinalBill($account->id, $billingPeriod)
            ->get();

        // Validate account
        if (!$account->isActive() && $closings->isEmpty()) {
            throw new \InvalidArgumentException('Account is not active');
        }

        // Get active meters
        $meters = $account->isActive() ? $account->meters()->active()->get() : collect();

        if ($meters->isEmpty() && $closings->isEmpty()) {
            throw new \InvalidArgumentException('Account has no active meters');
        }

        DB::beginTransaction();
        try {
            Account::query()
                ->whereKey($account->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (config('billing.generation.prevent_duplicates', true)) {
                $existing = Billing::where('account_id', $account->id)
                    ->where('billing_period', $billingPeriod)
                    ->whereNotIn('status', ['voided'])
                    ->first();

                if ($existing) {
                    throw new \InvalidArgumentException("Bill already exists for this period (Bill #{$existing->id})");
                }
            }

            // Create billing record
            $periodDate = Carbon::createFromFormat('Y-m', $billingPeriod);
            $dueDate = now()->addDays((int) config('billing.generation.due_days', 14));

            $billing = Billing::create([
                'account_id' => $account->id,
                'billing_period' => $billingPeriod,
                'total_amount' => 0, // Will be calculated
                'amount_due' => 0, // Will be calculated
                'status' => 'pending',
                'issued_at' => now(),
                'due_date' => $dueDate,
            ]);

            // Generate billing details for each meter
            $totalAmount = 0;

            foreach ($meters as $meter) {
                $failed = [];
                try {
                    $detail = $this->generateMeterBillingDetail($meter, $billing, $periodDate);
                    if ($detail) {
                        $totalAmount += $detail->amount;
                    }
                } catch (\Exception $e) {
                    $failed[] = "{$meter->meter_number}: {$e->getMessage()}";

                    Log::error('Failed to generate billing detail for meter', [
                        'meter_id' => $meter->id,
                        'billing_id' => $billing->id,
                        'error' => $e->getMessage(),
                    ]);
                    // Continue with other meters
                }

                if ($failed) {
                    throw new \RuntimeException('Could not bill meter(s): ' . implode('; ', $failed));
                }
            }

            foreach ($closings as $closing) {
                $totalAmount += $this->generateMeterBillingDetail($closing->meter, $billing, $periodDate, $closing)?->amount ?? 0;
                $closing->update(['final_billing_id' => $billing->id]);
            }

            $totalAmount += $this->addTransferredDebt($account, $billing);

            // Update total amount
            $billing->update(['total_amount' => $totalAmount, 'amount_due' => $totalAmount]);

            // Log audit
            $this->auditService->logBillingAction(
                'generated',
                $billing,
                [
                    'billing_period' => $billingPeriod,
                    'meter_count' => $meters->count() + $closings->count(),
                    'total_amount' => $totalAmount,
                    'amount_due' => $totalAmount,
                ]
            );

            DB::commit();

            // Dispatch event
            if ($notify) {
                event(new BillGenerated($billing));
            }

            Log::info('Bill generated successfully', [
                'billing_id' => $billing->id,
                'account_id' => $account->id,
                'total_amount' => $totalAmount,
                'amount_due' => $totalAmount,
            ]);

            return $billing;
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            Log::error('Failed to generate bill', [
                'account_id' => $account->id,
                'billing_period' => $billingPeriod,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Generate billing detail for a specific meter
     *
     * @param Meter $meter
     * @param Billing $billing
     * @param Carbon $periodDate
     * @param MeterHandover|null $closing Set when the account passed this meter on: bill up to the handover reading
     * @return BillingDetail|null
     */
    protected function generateMeterBillingDetail(Meter $meter, Billing $billing, Carbon $periodDate, ?MeterHandover $closing = null): ?BillingDetail
    {
        // Get meter readings for the period
        $currentReading = $closing?->reading ?? $this->getCurrentReading($meter, $periodDate);
        $previousReading = $this->getPreviousReading($meter, $periodDate);

        if (!$currentReading) {
            Log::warning('No current reading found for meter', [
                'meter_id' => $meter->id,
                'period' => $periodDate->format('Y-m'),
            ]);

            // Use estimation if enabled
            if (config('billing.estimation.enabled', true) && !$this->hasTooManyEstimates($meter, $periodDate)) {
                $currentReading = $this->estimateReading($meter, $previousReading, $periodDate);
            } else {
                return null;
            }
        }

        // First bill for this meter - use current reading as starting point
        $previousReadingValue = ($closing
            ? $this->closingStartValue($closing)
            : $this->startValue($meter, $billing->account_id, $periodDate)) ?? $currentReading->reading_value;
        $consumption = max(0, $currentReading->reading_value - $previousReadingValue);

        // Skip if consumption is below minimum and zero bills not allowed
        if ($consumption < config('billing.generation.minimum_consumption', 0)
            && !config('billing.generation.include_zero_bills', false)) {
            Log::info('Skipping meter with zero/minimal consumption', [
                'meter_id' => $meter->id,
                'consumption' => $consumption,
            ]);
            return null;
        }

        // Get applicable tariff
        $tariff = $this->tariffResolver->getTariffForMeter($meter, $periodDate);

        if (!$tariff) {
            throw new \Exception("No tariff found for meter #{$meter->meter_number}");
        }

        // Calculate charges
        $charges = $this->chargeCalculator->calculateCharges(
            $consumption,
            $tariff,
            $meter
        );

        // Create billing detail
        $description = match (true) {
            $closing !== null => "Final usage for {$meter->meter_name}, up to {$closing->handover_date->format('d M Y')}",
            $currentReading->isEstimated() => "Estimated consumption for {$meter->meter_name}",
            default => "Consumption for {$meter->meter_name}",
        };

        $detail = BillingDetail::create([
            'billing_id' => $billing->id,
            'meter_id' => $meter->id,
            'previous_reading_value' => $previousReadingValue,
            'current_reading_value' => $currentReading->reading,
            'units_used' => $consumption,
            'rate' => $charges['average_rate'],
            'amount' => $charges['total'],
            'description' => $description,
        ]);

        Log::info('Billing detail created', [
            'billing_detail_id' => $detail->id,
            'meter_id' => $meter->id,
            'consumption' => $consumption,
            'amount' => $charges['total'],
        ]);

        return $detail;
    }

    /**
     * Reading value an account's bill for the period starts from. Null when the meter has no earlier reading.
     */
    protected function startValue(Meter $meter, int $accountId, Carbon $periodDate): ?float
    {
        // A holder who took the meter over pays only from the handover reading.
        $opening = MeterHandover::with('reading')
            ->where('meter_id', $meter->id)
            ->where('to_account_id', $accountId)
            ->whereNotNull('meter_reading_id')
            ->whereDate('handover_date', '<=', $periodDate->copy()->endOfMonth())
            ->latest('handover_date')
            ->latest('id')
            ->first();

        if ($opening?->handover_date->gte($periodDate->copy()->startOfMonth())) {
            return (float) $opening->reading->reading_value;
        }

        $previousReading = $this->getPreviousReading($meter, $periodDate);
        if (!$previousReading) {
            return null;
        }

        // Bill from the highest estimate charged so far until real readings pass it, so an
        // over-estimate comes back to the customer as usage instead of being lost.
        return (float) max(
            $previousReading->reading_value,
            $this->highestEstimateBefore($meter, $periodDate, $opening?->handover_date)
        );
    }

    /**
     * Where the previous holder's final bill starts: their last bill, or as usual if that month has no bill yet.
     */
    public function closingStartValue(MeterHandover $closing): ?float
    {
        $lastBill = Billing::where('account_id', $closing->from_account_id)
            ->where('billing_period', '>=', $closing->handover_date->format('Y-m'))
            ->whereNotIn('status', ['voided'])
            ->whereHas('details', fn ($q) => $q->where('meter_id', $closing->meter_id))
            ->latest('billing_period')
            ->first();

        return $lastBill
            ? (float) $lastBill->details()->where('meter_id', $closing->meter_id)->max('current_reading_value')
            : $this->startValue($closing->meter, $closing->from_account_id, $closing->handover_date->copy());
    }

    /**
     * Add debt the account agreed to take over from a previous holder, as its own line.
     */
    protected function addTransferredDebt(Account $account, Billing $billing): float
    {
        $total = 0;

        foreach (MeterHandover::with(['reading', 'fromAccount'])->awaitingTransferredDebt($account->id)->get() as $handover) {
            BillingDetail::create([
                'billing_id' => $billing->id,
                'meter_id' => $handover->meter_id,
                'previous_reading_value' => $handover->reading?->reading_value ?? 0,
                'current_reading_value' => $handover->reading?->reading_value ?? 0,
                'units_used' => 0,
                'rate' => 0,
                'amount' => $handover->transferred_amount,
                'description' => "Balance taken over from {$handover->fromAccount->name} on {$handover->handover_date->format('d M Y')}",
            ]);
            $handover->update(['transferred_billing_id' => $billing->id]);
            $total += (float) $handover->transferred_amount;
        }

        return $total;
    }

    /**
     * Get current reading for meter in period
     */
    protected function getCurrentReading(Meter $meter, Carbon $periodDate): ?MeterReading
    {
        return MeterReading::where('meter_id', $meter->id)
            ->whereYear('reading_date', $periodDate->year)
            ->whereMonth('reading_date', $periodDate->month)
            ->latest('reading_date')
            ->first();
    }

    /**
     * Get previous reading (last reading before current period)
     */
    protected function getPreviousReading(Meter $meter, Carbon $periodDate): ?MeterReading
    {
        $startOfPeriod = $periodDate->copy()->startOfMonth();

        return MeterReading::where('meter_id', $meter->id)
            ->where('reading_date', '<', $startOfPeriod)
            ->latest('reading_date')
            ->first();
    }

    /**
     * Stop estimating a meter nobody has read for max_consecutive_estimates months.
     */
    protected function hasTooManyEstimates(Meter $meter, Carbon $periodDate): bool
    {
        $max = (int) config('billing.estimation.max_consecutive_estimates', 2);

        $recentTypes = MeterReading::where('meter_id', $meter->id)
            ->where('reading_date', '<', $periodDate->copy()->startOfMonth())
            ->latest('reading_date')
            ->limit($max)
            ->pluck('reading_type');

        $tooMany = $max > 0 && $recentTypes->count() >= $max
            && $recentTypes->every(fn ($type) => $type === 'estimated');

        if ($tooMany) {
            Log::warning('Meter not estimated again: needs a visit', [
                'meter_id' => $meter->id,
                'period' => $periodDate->format('Y-m'),
                'consecutive_estimates' => $max,
            ]);
        }

        return $tooMany;
    }

    // shortcut: assumes a meter's register only counts up; a rollover needs a meter replacement record.
    protected function highestEstimateBefore(Meter $meter, Carbon $periodDate, ?Carbon $since = null): float
    {
        return (float) MeterReading::where('meter_id', $meter->id)
            ->where('reading_date', '<', $periodDate->copy()->startOfMonth())
            // An over-estimate billed to a previous holder is not the new holder's credit.
            ->when($since, fn ($q) => $q->whereDate('reading_date', '>', $since))
            ->estimated() // stored as legacy 'automatic'
            ->get()
            ->max('reading_value');
    }

    /**
     * Estimate reading if actual reading not available
     */
    protected function estimateReading(Meter $meter, ?MeterReading $previousReading, Carbon $periodDate): MeterReading
    {
        $method = config('billing.estimation.method', 'average');

        $estimatedValue = match($method) {
            'average' => $this->estimateByAverage($meter, $previousReading),
            'last_reading' => $this->estimateByLastReading($meter, $previousReading),
            'seasonal' => $this->estimateBySeason($meter, $previousReading, $periodDate),
            default => $previousReading?->reading ?? 0,
        };

        $estimatedValue = round((float) $estimatedValue, 2);
        $previousValue  = round((float) ($previousReading?->reading_value ?? 0), 2);

        // Create estimated reading
        $reading = MeterReading::create([
            'meter_id' => $meter->id,
            'reading_value' => $estimatedValue, // 'reading' is not fillable and was silently dropped
            'reading_date' => $periodDate->copy()->endOfMonth()->toDateString(),
            'reading_type' => 'estimated',
            'consumption' => max(0, $estimatedValue - $previousValue),
            'notes' => "Estimated using {$method} method",
        ]);

        Log::info('Reading estimated', [
            'meter_id' => $meter->id,
            'estimated_value' => $estimatedValue,
            'method' => $method,
        ]);

        return $reading;
    }

    /**
     * Estimate by average consumption
     */
    protected function estimateByAverage(Meter $meter, ?MeterReading $previousReading): float
    {
        $months = config('billing.estimation.average_months', 3);
        $avgConsumption = $meter->getAverageMonthlyConsumption($months);

        return ($previousReading?->reading_value ?? 0) + $avgConsumption;
    }

    /**
     * Estimate by repeating last reading
     */
    protected function estimateByLastReading(Meter $meter, ?MeterReading $previousReading): float
    {
        return $previousReading?->reading_value ?? 0;
    }

    /**
     * Estimate based on seasonal patterns
     */
    protected function estimateBySeason(Meter $meter, ?MeterReading $previousReading, Carbon $periodDate): float
    {
        // Simplified seasonal estimation
        // In production, this would use historical seasonal patterns
        $avgConsumption = $meter->getAverageMonthlyConsumption(3);
        
        // Adjust by season (example: +20% in summer, -10% in winter)
        $month = $periodDate->month;
        $seasonalFactor = match(true) {
            in_array($month, [6, 7, 8]) => 1.2,  // Summer
            in_array($month, [12, 1, 2]) => 0.9,  // Winter
            default => 1.0,
        };

        $adjustedConsumption = $avgConsumption * $seasonalFactor;

        return ($previousReading?->reading_value ?? 0) + $adjustedConsumption;
    }

    /**
     * Generate bill for bulk meter and sub-meters
     */
    public function generateForBulkMeter(Meter $bulkMeter, string $billingPeriod): array
    {
        $bulkMeterService = app(BulkMeterService::class);
        return $bulkMeterService->generateBulkMeterBill($bulkMeter, $billingPeriod);
    }
}
