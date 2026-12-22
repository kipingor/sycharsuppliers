<?php

namespace Tests\Unit\Billing;

use App\Models\Tariff;
use App\Models\TariffRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChargeCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_calculates_tiered_charges_with_fixed_charge_and_tax(): void
    {
        $tariff = Tariff::create([
            'name' => 'Tiered calculator test',
            'code' => 'TIERED-CALCULATOR-TEST',
            'type' => 'tiered',
            'meter_type' => 'individual',
            'status' => 'active',
            'effective_from' => '2026-01-01',
            'fixed_charge' => 5,
            'tax_rate' => 10,
        ]);

        TariffRate::create([
            'tariff_id' => $tariff->id,
            'tier_number' => 1,
            'min_units' => 1,
            'max_units' => 10,
            'rate_per_unit' => 2,
        ]);
        TariffRate::create([
            'tariff_id' => $tariff->id,
            'tier_number' => 2,
            'min_units' => 11,
            'max_units' => null,
            'rate_per_unit' => 3,
        ]);

        $charges = app(\App\Services\Billing\ChargeCalculator::class)
            ->calculateCharges(12, $tariff);

        $this->assertEqualsWithDelta(26, $charges['consumption_charge'], 0.001);
        $this->assertEqualsWithDelta(5, $charges['fixed_charge'], 0.001);
        $this->assertEqualsWithDelta(3.1, $charges['tax'], 0.001);
        $this->assertEqualsWithDelta(34.1, $charges['total'], 0.001);
        $this->assertEquals([10, 2], array_column($charges['breakdown'], 'units'));
    }
}
