<?php

namespace Tests\Feature\Billing;

use App\Models\Account;
use App\Models\Billing;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Tariff;
use App\Models\TariffRate;
use App\Services\Billing\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class MeterReadingToBillingFlowTest extends TestCase
{
    use RefreshDatabase;

    protected BillingService $billingService;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'billing.cache.enabled' => false,
            'billing.generation.include_zero_bills' => true,
        ]);
        $this->billingService = app(BillingService::class);
    }

    public function test_account_bill_contains_each_meter_and_matches_detail_totals(): void
    {
        $this->createTariff();
        $account = Account::factory()->create();
        $meterA = Meter::factory()->for($account)->create();
        $meterB = Meter::factory()->for($account)->create();

        $this->createReading($meterA, 100, '2024-12-31');
        $this->createReading($meterA, 150, '2025-01-31');
        $this->createReading($meterB, 200, '2024-12-31');
        $this->createReading($meterB, 280, '2025-01-31');

        $billing = $this->billingService->generateForAccount($account, '2025-01');
        $details = $billing->details;

        $this->assertSame(1, Billing::where('account_id', $account->id)
            ->where('billing_period', '2025-01')
            ->count());
        $this->assertCount(2, $details);
        $this->assertEqualsWithDelta(50, $details->firstWhere('meter_id', $meterA->id)->units, 0.001);
        $this->assertEqualsWithDelta(80, $details->firstWhere('meter_id', $meterB->id)->units, 0.001);
        $this->assertEqualsWithDelta(297, $details->sum('amount'), 0.001);
        $this->assertEqualsWithDelta($details->sum('amount'), $billing->total_amount, 0.001);
        $this->assertEqualsWithDelta($billing->total_amount, $billing->amount_due, 0.001);
    }

    public function test_first_reading_has_zero_consumption(): void
    {
        $this->createTariff();
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();
        $this->createReading($meter, 1000, '2025-01-31');

        $billing = $this->billingService->generateForAccount($account, '2025-01');
        $detail = $billing->details()->firstOrFail();

        $this->assertEqualsWithDelta(0, $detail->units, 0.001);
        $this->assertEqualsWithDelta(1000, $detail->previous_reading_value, 0.001);
    }

    public function test_billing_uses_the_latest_reading_for_the_period(): void
    {
        $this->createTariff();
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();
        $this->createReading($meter, 50, '2024-12-31');
        $this->createReading($meter, 100, '2025-01-05');
        $this->createReading($meter, 150, '2025-01-15');
        $this->createReading($meter, 250, '2025-01-31');

        $billing = $this->billingService->generateForAccount($account, '2025-01');
        $detail = $billing->details()->firstOrFail();

        $this->assertEqualsWithDelta(250, $detail->current_reading_value, 0.001);
        $this->assertEqualsWithDelta(200, $detail->units, 0.001);
    }

    public function test_negative_reading_difference_is_billed_as_zero_consumption(): void
    {
        $this->createTariff();
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();
        $this->createReading($meter, 1000, '2024-12-31');
        $this->createReading($meter, 950, '2025-01-31');

        $billing = $this->billingService->generateForAccount($account, '2025-01');
        $detail = $billing->details()->firstOrFail();

        $this->assertEqualsWithDelta(0, $detail->units, 0.001);
    }

    public function test_second_active_bill_for_the_same_account_period_is_rejected(): void
    {
        $this->createTariff();
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();
        $this->createReading($meter, 100, '2025-01-31');

        $this->billingService->generateForAccount($account, '2025-01');

        try {
            $this->billingService->generateForAccount($account, '2025-01');
            $this->fail('A second active bill for an account-period should be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('Bill already exists', $exception->getMessage());
        }

        $this->assertSame(1, Billing::where('account_id', $account->id)
            ->where('billing_period', '2025-01')
            ->count());
    }

    private function createTariff(): Tariff
    {
        $tariff = Tariff::create([
            'name' => 'Billing flow test tariff',
            'code' => 'BILLING-FLOW-TEST',
            'type' => 'tiered',
            'meter_type' => 'individual',
            'status' => 'active',
            'is_default' => true,
            'effective_from' => '2024-01-01',
            'fixed_charge' => 5,
            'tax_rate' => 10,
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

    private function createReading(Meter $meter, float $value, string $date): MeterReading
    {
        return MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_value' => $value,
            'reading_date' => $date,
            'reading_type' => 'actual',
        ]);
    }
}
