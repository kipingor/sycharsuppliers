<?php

namespace Tests\Feature;

use App\Models\Billing;
use App\Models\BillingDetail;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\User;
use App\Services\Meter\MeterReadingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MeterReadingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected MeterReadingService $service;
    protected User $user;
    protected Meter $meter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(MeterReadingService::class);
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
        $this->meter = Meter::factory()->create();
    }

    public function test_first_reading_has_zero_consumption(): void
    {
        $reading = $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 100,
            'reading_date' => now()->toDateString(),
            'reading_type' => 'actual',
        ]);

        $this->assertEqualsWithDelta(0, $reading->consumption, 0.001);
        $this->assertDatabaseHas('meter_readings', [
            'id' => $reading->id,
            'meter_id' => $this->meter->id,
            'reading_value' => 100,
        ]);
    }

    public function test_reading_cannot_fall_below_previous_reading(): void
    {
        $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 1000,
            'reading_date' => now()->subMonth()->toDateString(),
        ]);

        $this->expectException(ValidationException::class);

        $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 900,
            'reading_date' => now()->toDateString(),
        ]);
    }

    public function test_reading_cannot_exceed_a_future_reading(): void
    {
        $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 2000,
            'reading_date' => now()->toDateString(),
        ]);

        $this->expectException(ValidationException::class);

        $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 2500,
            'reading_date' => now()->subMonth()->toDateString(),
        ]);
    }

    public function test_duplicate_reading_in_the_same_month_is_rejected(): void
    {
        $firstDate = now()->subMonth()->startOfMonth()->addDays(4);
        $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 1000,
            'reading_date' => $firstDate->toDateString(),
        ]);

        $this->expectException(ValidationException::class);

        $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 1100,
            'reading_date' => $firstDate->copy()->addDays(10)->toDateString(),
        ]);
    }

    public function test_consecutive_readings_calculate_consumption(): void
    {
        $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 1000,
            'reading_date' => now()->subMonth()->startOfMonth()->addDays(4)->toDateString(),
        ]);

        $reading = $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 1150,
            'reading_date' => now()->startOfMonth()->toDateString(),
        ]);

        $this->assertEqualsWithDelta(150, $reading->consumption, 0.001);
    }

    public function test_bulk_readings_return_created_collection_and_failed_entries(): void
    {
        $secondMeter = Meter::factory()->create();
        $duplicateDate = now()->startOfMonth()->toDateString();
        $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 100,
            'reading_date' => $duplicateDate,
        ]);

        $result = $this->service->createBulkReadings([
            [
                'meter_id' => $this->meter->id,
                'reading_value' => 110,
                'reading_date' => now()->startOfMonth()->addDays(1)->toDateString(),
            ],
            [
                'meter_id' => $secondMeter->id,
                'reading_value' => 200,
                'reading_date' => $duplicateDate,
            ],
        ], ['source' => 'test']);

        $this->assertInstanceOf(Collection::class, $result['created']);
        $this->assertCount(1, $result['created']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame(0, $result['failed'][0]['index']);
    }

    public function test_billed_reading_cannot_be_updated_or_deleted(): void
    {
        $reading = $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 100,
            'reading_date' => now()->subMonth()->toDateString(),
        ]);

        $billing = Billing::factory()->create([
            'meter_id' => $this->meter->id,
            'account_id' => $this->meter->account_id,
            'billing_period' => $reading->reading_date->format('Y-m'),
            'status' => 'pending',
        ]);

        BillingDetail::factory()->create([
            'billing_id' => $billing->id,
            'meter_id' => $this->meter->id,
            'previous_reading_value' => 0,
            'current_reading_value' => $reading->reading,
            'units_used' => 100,
            'rate' => 1,
            'amount' => 100,
        ]);

        try {
            $this->service->updateReading($reading, ['reading_value' => 110]);
            $this->fail('Updating a billed reading should fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('reading_value', $exception->errors());
        }

        $this->expectException(ValidationException::class);
        $this->service->deleteReading($reading);
    }

    public function test_unused_reading_can_be_deleted(): void
    {
        $reading = $this->service->createReading([
            'meter_id' => $this->meter->id,
            'reading_value' => 100,
            'reading_date' => now()->toDateString(),
        ]);

        $this->assertTrue($this->service->deleteReading($reading));
        $this->assertDatabaseMissing('meter_readings', ['id' => $reading->id]);
    }

    public function test_invalid_meter_does_not_create_a_reading(): void
    {
        $initialCount = MeterReading::count();

        try {
            $this->service->createReading([
                'meter_id' => 999999,
                'reading_value' => 100,
                'reading_date' => now()->toDateString(),
            ]);
            $this->fail('Creating a reading for an unknown meter should fail.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('meter_id', $exception->errors());
        }

        $this->assertSame($initialCount, MeterReading::count());
    }
}
