<?php

namespace Tests\Feature\Api;

use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StaffMobilePermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Same grants as DatabaseSeeder.
        Role::findByName('admin')->givePermissionTo('manage-bills', 'process-payments', 'record-meter-readings');
        Role::findByName('accountant')->givePermissionTo('view-reports', 'process-payments');
        Role::findByName('field_officer')->givePermissionTo('record-meter-readings');
    }

    private function signInAs(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        Sanctum::actingAs($user);

        return $user;
    }

    private function reading(Meter $meter, float $value, array $extra = []): array
    {
        return ['readings' => [[
            'meter_id' => $meter->id,
            'reading_value' => $value,
            'reading_date' => now()->toDateString(),
        ] + $extra]];
    }

    public function test_field_officer_reaches_meters_and_readings_but_no_money_or_residents(): void
    {
        $this->signInAs('field_officer');
        $meter = Meter::factory()->create();

        $row = $this->getJson('/api/v1/meters')->assertOk()->json('data.0');
        $this->assertEqualsCanonicalizing(['id', 'name', 'phone'], array_keys($row['resident']));
        $this->assertEqualsCanonicalizing(['id', 'name', 'account_number', 'status'], array_keys($row['account']));

        $this->getJson("/api/v1/meters/{$meter->id}")->assertOk();
        $this->getJson('/api/v1/meter-readings')->assertOk();
        $this->getJson('/api/v1/dashboard/summary')
            ->assertOk()
            ->assertJsonPath('metrics.total_meters', 1)
            ->assertJsonMissingPath('metrics.total_billed')
            ->assertJsonMissingPath('metrics.outstanding_balance');

        $this->getJson('/api/v1/residents')->assertForbidden();
        $this->getJson("/api/v1/residents/{$meter->resident_id}")->assertForbidden();
        $this->getJson('/api/v1/billings')->assertForbidden();
        $this->getJson('/api/v1/payments')->assertForbidden();
    }

    public function test_accountant_sees_money_and_residents_but_not_readings(): void
    {
        $this->signInAs('accountant');
        $meter = Meter::factory()->create();

        $this->getJson('/api/v1/dashboard/summary')->assertOk()->assertJsonPath('metrics.total_billed', 0);
        $this->getJson('/api/v1/residents')->assertOk();
        $this->getJson('/api/v1/payments')->assertOk();
        $this->getJson('/api/v1/meters')->assertForbidden();
        $this->postJson('/api/v1/meter-readings/bulk', $this->reading($meter, 10))->assertForbidden();
    }

    public function test_admin_sees_everything(): void
    {
        $this->signInAs('admin');

        foreach (['meters', 'meter-readings', 'residents', 'billings', 'payments'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertOk();
        }
    }

    public function test_user_without_a_staff_role_gets_no_token(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret-pass')]);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'secret-pass'])
            ->assertForbidden()
            ->assertJsonMissingPath('token');
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_field_officer_syncs_readings_and_resending_them_is_harmless(): void
    {
        $officer = $this->signInAs('field_officer');
        $meter = Meter::factory()->create();

        foreach ([1, 2] as $attempt) {
            $this->postJson('/api/v1/meter-readings/bulk', $this->reading($meter, 120.5))
                ->assertOk()
                ->assertJsonPath('synced_count', 1)
                ->assertJsonPath('failed_count', 0);
        }

        $this->assertSame(1, MeterReading::where('meter_id', $meter->id)->count());
        $this->assertSame($officer->id, MeterReading::first()->reader_id);

        // A different value is a real conflict and must be reported.
        $this->postJson('/api/v1/meter-readings/bulk', $this->reading($meter, 130))
            ->assertOk()
            ->assertJsonPath('failed_count', 1)
            ->assertJsonPath('failed.0.index', 0);
    }

    public function test_a_dial_photo_attaches_once_to_the_readers_own_reading(): void
    {
        Storage::fake('local');
        $officer = $this->signInAs('field_officer');
        $meter = Meter::factory()->create();
        $photo = fn () => [
            'meter_id' => $meter->id,
            'reading_date' => now()->toDateString(),
            'photo' => UploadedFile::fake()->image('dial.jpg'),
        ];

        // No reading yet, so the app must drop the photo.
        $this->postJson('/api/v1/meter-readings/photo', $photo())->assertUnprocessable();

        $this->postJson('/api/v1/meter-readings/bulk', $this->reading($meter, 120.5))->assertOk();
        $before = MeterReading::first();
        $this->postJson('/api/v1/meter-readings/photo', $photo())->assertOk();
        $this->postJson('/api/v1/meter-readings/photo', $photo())->assertOk();

        $reading = MeterReading::first();
        Storage::disk('local')->assertExists($reading->photo_path);
        $this->assertCount(1, Storage::disk('local')->allFiles('meter-photos'));
        $this->assertEquals([$before->reading, $before->consumption], [$reading->reading, $reading->consumption]);

        $this->actingAs($officer)->get(route('meter-readings.photo', $reading))->assertOk();
        $this->signInAs('field_officer');
        $this->postJson('/api/v1/meter-readings/photo', $photo())->assertUnprocessable();
        $accountant = $this->signInAs('accountant');
        $this->postJson('/api/v1/meter-readings/photo', $photo())->assertForbidden();
        $this->actingAs($accountant)->get(route('meter-readings.photo', $reading))->assertForbidden();

        app(\App\Services\Meter\MeterReadingService::class)->deleteReading($reading);
        $this->assertSame([], Storage::disk('local')->allFiles('meter-photos'));
    }

    public function test_field_officer_cannot_estimate_or_post_date_a_reading(): void
    {
        $this->signInAs('field_officer');
        $meter = Meter::factory()->create();

        $this->postJson('/api/v1/meter-readings/bulk', $this->reading($meter, 10, ['reading_type' => 'estimated']))
            ->assertForbidden();

        $future = $this->reading($meter, 10);
        $future['readings'][0]['reading_date'] = now()->addDay()->toDateString();
        $this->postJson('/api/v1/meter-readings/bulk', $future)->assertUnprocessable();

        $this->assertSame(0, MeterReading::count());
    }
}
