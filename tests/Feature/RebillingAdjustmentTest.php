<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Billing;
use App\Models\BillingDetail;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Tariff;
use App\Models\TariffRate;
use App\Services\Billing\BillingOrchestrator;
use App\Services\Billing\BillingService;
use App\Services\Billing\RebillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RebillingAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_rebilling_with_adjustments_voids_the_original_bill_and_creates_a_replacement(): void
    {
        [$account, $meter, $original, $detail] = $this->billWithDetail();

        $replacement = app(RebillingService::class)->rebillWithAdjustments(
            $original,
            ['details' => [$detail->id => ['current_reading_value' => 85]]],
            'Corrected meter reading'
        );

        $replacementDetail = $replacement->details()->firstOrFail();
        $this->assertSame('voided', $original->fresh()->status);
        $this->assertSame('pending', $replacement->status);
        $this->assertSame($original->id, $replacement->replaced_billing_id);
        $this->assertSame($account->id, $replacement->account_id);
        $this->assertSame($meter->id, $replacementDetail->meter_id);
        $this->assertEqualsWithDelta(75, $replacementDetail->units, 0.001);
        $this->assertEqualsWithDelta(150, $replacementDetail->amount, 0.001);
        $this->assertEqualsWithDelta(150, $replacement->total_amount, 0.001);
    }

    public function test_another_active_bill_is_rejected_after_rebilling(): void
    {
        [$account, , $original, $detail] = $this->billWithDetail();

        app(RebillingService::class)->rebillWithAdjustments(
            $original,
            ['details' => [$detail->id => ['current_reading_value' => 85]]],
            'Corrected meter reading'
        );

        try {
            app(BillingService::class)->generateForAccount($account, '2025-01');
            $this->fail('A second active bill for this account-period should be rejected.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('Bill already exists', $exception->getMessage());
        }

        $this->assertSame(1, Billing::where('account_id', $account->id)
            ->where('billing_period', '2025-01')
            ->whereNotIn('status', ['voided'])
            ->count());
    }

    public function test_orchestrator_creates_a_linked_replacement_after_voiding(): void
    {
        [$account, $meter, $original] = $this->billWithDetail();
        $this->createTariff();
        config(['billing.cache.enabled' => false]);
        MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_value' => 10,
            'reading_date' => '2024-12-31',
        ]);
        MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_value' => 110,
            'reading_date' => '2025-01-31',
        ]);

        $replacement = app(BillingOrchestrator::class)
            ->voidAndRegenerate($original, 'Corrected bill', true);

        $this->assertSame('voided', $original->fresh()->status);
        $this->assertSame($account->id, $replacement->account_id);
        $this->assertSame($original->id, $replacement->replaced_billing_id);
        $this->assertSame('pending', $replacement->status);
    }

    private function billWithDetail(): array
    {
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();
        $original = Billing::factory()->create([
            'account_id' => $account->id,
            'meter_id' => $meter->id,
            'billing_period' => '2025-01',
            'status' => 'pending',
            'total_amount' => 200,
            'amount_due' => 200,
        ]);
        $detail = BillingDetail::factory()->create([
            'billing_id' => $original->id,
            'meter_id' => $meter->id,
            'previous_reading_value' => 10,
            'current_reading_value' => 110,
            'units_used' => 100,
            'rate' => 2,
            'amount' => 200,
        ]);

        return [$account, $meter, $original, $detail];
    }

    private function createTariff(): Tariff
    {
        $tariff = Tariff::create([
            'name' => 'Rebilling test tariff',
            'code' => 'REBILLING-TEST',
            'type' => 'tiered',
            'meter_type' => 'individual',
            'status' => 'active',
            'is_default' => true,
            'effective_from' => '2024-01-01',
            'fixed_charge' => 0,
            'tax_rate' => 0,
        ]);
        TariffRate::create([
            'tariff_id' => $tariff->id,
            'tier_number' => 1,
            'min_units' => 0,
            'max_units' => null,
            'rate_per_unit' => 2,
        ]);

        return $tariff;
    }
}
