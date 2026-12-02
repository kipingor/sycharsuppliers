<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Billing;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Tariff;
use App\Models\TariffRate;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Meter\MeterReadingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MeterReadingWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user->givePermissionTo(['record-meter-readings', 'manage-bills']);
        $this->actingAs($this->user);
    }

    public function test_storing_a_reading_returns_to_create_with_follow_up_prompt(): void
    {
        $meter = Meter::factory()->create();

        $this->post(route('meter-readings.store'), [
            'meter_id' => $meter->id,
            'reading_value' => 125.5,
            'reading_date' => now()->toDateString(),
            'reading_type' => 'actual',
        ])
            ->assertRedirect(route('meter-readings.create'))
            ->assertSessionHas('success')
            ->assertSessionHas('after_reading.meter_id', $meter->id)
            ->assertSessionHas('after_reading.can_generate_bill', true);

        $this->assertDatabaseHas('meter_readings', [
            'meter_id' => $meter->id,
            'reading_value' => 125.5,
        ]);
    }

    public function test_store_rejects_an_unreasonably_high_reading_value(): void
    {
        $meter = Meter::factory()->create();

        $this->post(route('meter-readings.store'), [
            'meter_id' => $meter->id,
            'reading_value' => 1_000_000,
            'reading_date' => now()->toDateString(),
            'reading_type' => 'actual',
        ])->assertSessionHasErrors('reading_value');
    }

    public function test_store_rejects_consumption_above_five_times_the_average(): void
    {
        $meter = Meter::factory()->create();
        MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_value' => 100,
            'reading_date' => now()->subMonths(2)->toDateString(),
        ]);
        MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_value' => 110,
            'reading_date' => now()->subMonth()->toDateString(),
        ]);

        $this->post(route('meter-readings.store'), [
            'meter_id' => $meter->id,
            'reading_value' => 161,
            'reading_date' => now()->toDateString(),
            'reading_type' => 'actual',
        ])->assertSessionHasErrors('reading_value');
    }

    public function test_bulk_create_page_is_available(): void
    {
        Meter::factory()->create();

        $this->get(route('meter-readings.bulk.create'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('meter-readings/bulk-create')
                ->has('meters')
            );
    }

    public function test_bulk_store_creates_filled_readings_and_skips_empty_rows(): void
    {
        $meterA = Meter::factory()->create();
        $meterB = Meter::factory()->create();

        $this->post(route('meter-readings.bulk.store'), [
            'reading_date' => now()->toDateString(),
            'readings' => [
                ['meter_id' => $meterA->id, 'reading_value' => 200],
                ['meter_id' => $meterB->id, 'reading_value' => ''],
            ],
        ])
            ->assertRedirect(route('meter-readings.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('meter_readings', [
            'meter_id' => $meterA->id,
            'reading_value' => 200,
        ]);
        $this->assertDatabaseMissing('meter_readings', [
            'meter_id' => $meterB->id,
        ]);
    }

    public function test_bulk_store_generates_one_bill_for_each_account(): void
    {
        $account = Account::factory()->create();
        $meterA = Meter::factory()->for($account)->create();
        $meterB = Meter::factory()->for($account)->create();
        $readingDate = now()->toDateString();
        $meterReadingService = \Mockery::mock(MeterReadingService::class);
        $meterReadingService->shouldReceive('createBulkReadings')
            ->once()
            ->andReturn([
                'created' => collect([
                    new MeterReading(['meter_id' => $meterA->id]),
                    new MeterReading(['meter_id' => $meterB->id]),
                ]),
                'failed' => [],
            ]);
        $this->app->instance(MeterReadingService::class, $meterReadingService);

        $billingService = \Mockery::mock(BillingService::class);
        $billingService->shouldReceive('generateForAccount')
            ->once()
            ->withArgs(fn (Account $generatedAccount, string $period) =>
                $generatedAccount->is($account) && $period === now()->format('Y-m')
            )
            ->andReturn(new Billing());
        $this->app->instance(BillingService::class, $billingService);

        $this->post(route('meter-readings.bulk.store'), [
            'reading_date' => $readingDate,
            'generate_bills' => true,
            'readings' => [
                ['meter_id' => $meterA->id, 'reading_value' => 200],
                ['meter_id' => $meterB->id, 'reading_value' => 300],
            ],
        ])
            ->assertRedirect(route('meter-readings.index'))
            ->assertSessionHas('success', fn (string $message) =>
                str_contains($message, 'Generated 1 bill(s)')
            );
    }

    public function test_generate_bill_from_reading_creates_an_account_bill(): void
    {
        config(['billing.cache.enabled' => false]);
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();
        $tariff = Tariff::create([
            'name' => 'Meter reading workflow tariff',
            'code' => 'READING-WORKFLOW',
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

        MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_value' => 1000,
            'reading_date' => now()->subMonth()->endOfMonth()->toDateString(),
            'reading_type' => 'actual',
        ]);

        $reading = MeterReading::factory()->create([
            'meter_id' => $meter->id,
            'reading_value' => 1100,
            'reading_date' => now()->endOfMonth()->toDateString(),
            'reading_type' => 'actual',
        ]);

        $response = $this->from(route('meter-readings.create'))
            ->post(route('meter-readings.generate-bill', $reading));

        $response->assertRedirect(route('meter-readings.create'));
        $this->assertDatabaseHas('billings', [
            'account_id' => $account->id,
            'billing_period' => $reading->reading_date->format('Y-m'),
        ]);
        $billing = Billing::query()->where('account_id', $account->id)->firstOrFail();
        $this->assertSame(200.0, (float) $billing->total_amount);
    }
}
