<?php

namespace Tests\Feature\Billing;

use App\Models\Account;
use App\Models\Billing;
use App\Models\CreditNote;
use App\Models\Meter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BillingIndexMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_rollback_refuses_to_change_writeoff_values(): void
    {
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();
        $billing = Billing::factory()->create([
            'account_id' => $account->id,
            'meter_id' => $meter->id,
            'billing_period' => '2024-06',
            'status' => 'written_off',
            'total_amount' => 100,
            'amount_due' => 0,
        ]);
        $creditNote = CreditNote::create([
            'billing_id' => $billing->id,
            'reference' => 'CN-ROLLBACK-001',
            'type' => 'bad_debt_writeoff',
            'amount' => 100,
            'reason' => 'Migration rollback preservation test',
            'status' => 'applied',
        ]);

        $migration = require database_path(
            'migrations/2026_12_02_121100_support_writeoff_values_on_sqlite.php'
        );

        try {
            $migration->down();
            $this->fail('Rollback must refuse to erase write-off semantics.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(
                'Cannot remove write-off values',
                $exception->getMessage()
            );
        }

        $this->assertSame('written_off', $billing->fresh()->status);
        $this->assertSame('bad_debt_writeoff', $creditNote->fresh()->type);
    }

    public function test_rollback_refuses_to_restore_unique_index_when_rebilling_replacements_exist(): void
    {
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();
        $original = Billing::factory()->create([
            'account_id' => $account->id,
            'meter_id' => $meter->id,
            'billing_period' => '2025-01',
            'status' => 'voided',
        ]);
        Billing::factory()->create([
            'account_id' => $account->id,
            'meter_id' => $meter->id,
            'billing_period' => '2025-01',
            'replaced_billing_id' => $original->id,
        ]);

        $migration = require database_path(
            'migrations/2026_12_02_121101_replace_account_period_unique_billing_index.php'
        );

        try {
            $migration->down();
            $this->fail('Rollback must refuse to restore the unique index while replacements exist.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString(
                'Cannot restore billings_account_period_unique',
                $exception->getMessage()
            );
        }

        $this->assertSame(2, Billing::where('account_id', $account->id)->count());
        $this->assertFalse(Schema::hasIndex('billings', 'billings_account_period_unique'));
    }
}
