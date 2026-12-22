<?php

namespace Tests\Feature\Billing;

use App\Models\Account;
use App\Models\Billing;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\User;
use App\Services\Billing\StatementGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingWorkflowPagesTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->user->givePermissionTo('manage-bills');
        $this->actingAs($this->user);
    }

    public function test_create_only_lists_accounts_with_active_meter_readings_for_selected_period(): void
    {
        $eligibleAccount = Account::factory()->create();
        $eligibleMeter = Meter::factory()->for($eligibleAccount)->create();
        MeterReading::factory()->create([
            'meter_id' => $eligibleMeter->id,
            'reading_date' => '2025-01-15',
        ]);

        $noReadingAccount = Account::factory()->create();
        Meter::factory()->for($noReadingAccount)->create();

        $otherMonthAccount = Account::factory()->create();
        $otherMonthMeter = Meter::factory()->for($otherMonthAccount)->create();
        MeterReading::factory()->create([
            'meter_id' => $otherMonthMeter->id,
            'reading_date' => '2024-12-15',
        ]);

        $inactiveMeterAccount = Account::factory()->create();
        $inactiveMeter = Meter::factory()->for($inactiveMeterAccount)->create(['status' => 'inactive']);
        MeterReading::factory()->create([
            'meter_id' => $inactiveMeter->id,
            'reading_date' => '2025-01-15',
        ]);

        Account::factory()->create();

        $inactiveAccount = Account::factory()->create(['status' => 'inactive']);
        $inactiveAccountMeter = Meter::factory()->for($inactiveAccount)->create();
        MeterReading::factory()->create([
            'meter_id' => $inactiveAccountMeter->id,
            'reading_date' => '2025-01-15',
        ]);

        $this->get(route('billings.create', ['billing_period' => '2025-01']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('billing/create')
                ->where('current_month', '2025-01')
                ->where('unbilled_accounts', 1)
                ->has('accounts', 1)
                ->where('accounts.0.id', $eligibleAccount->id)
            );
    }

    public function test_create_excludes_billed_accounts_but_allows_voided_bills(): void
    {
        $billedAccount = Account::factory()->create();
        $billedMeter = Meter::factory()->for($billedAccount)->create();
        MeterReading::factory()->create([
            'meter_id' => $billedMeter->id,
            'reading_date' => '2025-01-15',
        ]);
        Billing::factory()->create([
            'account_id' => $billedAccount->id,
            'meter_id' => $billedMeter->id,
            'billing_period' => '2025-01',
            'status' => 'pending',
        ]);

        $voidedAccount = Account::factory()->create();
        $voidedMeter = Meter::factory()->for($voidedAccount)->create();
        MeterReading::factory()->create([
            'meter_id' => $voidedMeter->id,
            'reading_date' => '2025-01-15',
        ]);
        Billing::factory()->create([
            'account_id' => $voidedAccount->id,
            'meter_id' => $voidedMeter->id,
            'billing_period' => '2025-01',
            'status' => 'voided',
        ]);

        $this->get(route('billings.create', ['billing_period' => '2025-01']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('accounts', 1)
                ->where('accounts.0.id', $voidedAccount->id)
            );
    }

    public function test_create_rejects_malformed_billing_period(): void
    {
        $this->from(route('billings.create'))
            ->get(route('billings.create', ['billing_period' => '2025-13']))
            ->assertSessionHasErrors('billing_period');
    }

    public function test_bill_show_includes_previous_and_next_navigation(): void
    {
        $account = Account::factory()->create();
        $period = '2026-10';

        $first = Billing::factory()->create([
            'account_id' => $account->id,
            'billing_period' => $period,
            'status' => 'pending',
        ]);
        $second = Billing::factory()->create([
            'account_id' => Account::factory()->create()->id,
            'billing_period' => $period,
            'status' => 'pending',
        ]);
        $third = Billing::factory()->create([
            'account_id' => Account::factory()->create()->id,
            'billing_period' => $period,
            'status' => 'pending',
        ]);

        $this->get(route('billings.show', $second))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('billing/show')
                ->where('navigation.previous_id', $first->id)
                ->where('navigation.next_id', $third->id)
                ->where('navigation.position', 2)
                ->where('navigation.total', 3)
            );
    }

    public function test_period_bills_can_be_downloaded_as_zip(): void
    {
        $period = '2026-10';
        $zipPath = storage_path('app/temp/test_bills.zip');

        if (! is_dir(dirname($zipPath))) {
            mkdir(dirname($zipPath), 0755, true);
        }

        file_put_contents($zipPath, 'zip');

        $this->mock(StatementGenerator::class, function ($mock) use ($period, $zipPath) {
            $mock->shouldReceive('generatePeriodBillsZip')
                ->once()
                ->with($period)
                ->andReturn($zipPath);
        });

        $this->get(route('billings.period.download', ['period' => $period]))
            ->assertOk()
            ->assertDownload("bills_{$period}.zip");
    }

    public function test_period_download_requires_a_period(): void
    {
        $this->get(route('billings.period.download'))
            ->assertSessionHasErrors('period');
    }
}
