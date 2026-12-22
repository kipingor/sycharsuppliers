<?php

namespace Tests\Feature\Billing;

use App\Jobs\GenerateBillJob;
use App\Models\Account;
use App\Models\Billing;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Tariff;
use App\Models\TariffRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GenerateBillJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_generates_billing_for_account_model(): void
    {
        config(['billing.cache.enabled' => false]);
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();

        MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_value' => 100,
            'reading_date' => '2024-12-31',
        ]);
        MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_value' => 110,
            'reading_date' => '2025-01-31',
        ]);
        $tariff = Tariff::create([
            'name' => 'Job test tariff',
            'code' => 'JOB-TEST-TARIFF',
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

        GenerateBillJob::dispatchSync($account, '2025-01');

        $this->assertDatabaseCount('billings', 1);
        $this->assertDatabaseHas('billings', [
            'account_id' => $account->id,
            'billing_period' => '2025-01',
        ]);

        $billing = Billing::where('account_id', $account->id)->firstOrFail();
        $this->assertEquals(10, $billing->details()->firstOrFail()->units);
        $this->assertEquals(20, $billing->total_amount);
    }
}
