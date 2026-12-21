<?php

namespace Tests\Feature\Billing;

use App\Models\Meter;
use App\Models\MeterReading;
use App\Services\Billing\BillingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstimatedReadingRulesTest extends TestCase
{
    use RefreshDatabase;

    private function invokeService(string $method, Meter $meter, string $period)
    {
        $service = app(BillingService::class);
        $fn = new \ReflectionMethod($service, $method);

        return $fn->invoke($service, $meter, Carbon::createFromFormat('Y-m-d', $period.'-01'));
    }

    private function reading(Meter $meter, string $date, float $value, string $type): void
    {
        MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_date' => $date,
            'reading_value' => $value,
            'reading_type' => $type,
        ]);
    }

    public function test_meter_is_not_estimated_a_third_month_in_a_row(): void
    {
        $meter = Meter::factory()->create();
        $this->reading($meter, '2026-09-27', 100, 'actual');
        $this->reading($meter, '2026-10-31', 120, 'estimated');

        $this->assertFalse($this->invokeService('hasTooManyEstimates', $meter, '2026-11'));

        $this->reading($meter, '2026-11-30', 140, 'estimated');

        $this->assertTrue($this->invokeService('hasTooManyEstimates', $meter, '2026-12'));
    }

    public function test_a_real_reading_resets_the_estimate_count(): void
    {
        $meter = Meter::factory()->create();
        $this->reading($meter, '2026-10-31', 120, 'estimated');
        $this->reading($meter, '2026-11-27', 125, 'actual');

        $this->assertFalse($this->invokeService('hasTooManyEstimates', $meter, '2026-12'));
    }

    public function test_over_estimate_stays_the_baseline_until_readings_pass_it(): void
    {
        $meter = Meter::factory()->create();
        $this->reading($meter, '2026-09-27', 100, 'actual');
        $this->reading($meter, '2026-10-31', 150, 'estimated'); // billed 50 units, really used 10
        $this->reading($meter, '2026-11-27', 110, 'actual');

        // December is billed from 150, not 110, so the 40 over-billed units are not charged twice.
        $this->assertSame(150.0, $this->invokeService('highestEstimateBefore', $meter, '2026-12'));
    }

    public function test_estimated_reading_is_saved_with_its_value(): void
    {
        $meter = Meter::factory()->create();
        $this->reading($meter, '2026-11-27', 100, 'actual');
        $previous = MeterReading::where('meter_id', $meter->id)->first();

        config(['billing.estimation.method' => 'last_reading']);
        $service = app(BillingService::class);
        $estimate = (new \ReflectionMethod($service, 'estimateReading'))
            ->invoke($service, $meter, $previous, Carbon::create(2026, 12, 1));

        $this->assertEquals(100, (float) $estimate->fresh()->reading_value);
        $this->assertTrue($estimate->fresh()->isEstimated());
    }
}
