<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackfillSuspendedAtCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_fills_missing_dates_from_the_audit_log_or_last_update(): void
    {
        $audited = Account::factory()->create(['status' => 'suspended', 'suspended_at' => null]);
        $unaudited = Account::factory()->create(['status' => 'suspended', 'suspended_at' => null]);
        $alreadySet = Account::factory()->create(['status' => 'suspended', 'suspended_at' => '2026-01-10 08:00:00']);
        $active = Account::factory()->create(['status' => 'active']);

        Account::whereKey($unaudited->id)->toBase()->update(['updated_at' => '2026-05-01 09:00:00']);

        $audit = Audit::create([
            'event' => 'updated',
            'auditable_type' => Account::class,
            'auditable_id' => $audited->id,
            'old_values' => ['status' => 'active'],
            'new_values' => ['status' => 'suspended'],
        ]);
        $audit->forceFill(['created_at' => '2026-03-15 10:00:00'])->save();

        $this->artisan('accounts:backfill-suspended-at')
            ->expectsConfirmation('Set these 2 suspension dates?', 'yes')
            ->assertSuccessful();

        $this->assertSame('2026-03-15 10:00:00', $audited->fresh()->suspended_at->toDateTimeString());
        $this->assertSame('2026-05-01 09:00:00', $unaudited->fresh()->suspended_at->toDateTimeString());
        $this->assertSame('2026-01-10 08:00:00', $alreadySet->fresh()->suspended_at->toDateTimeString());
        $this->assertNull($active->fresh()->suspended_at);
    }

    public function test_it_changes_nothing_when_not_confirmed(): void
    {
        $account = Account::factory()->create(['status' => 'suspended', 'suspended_at' => null]);

        $this->artisan('accounts:backfill-suspended-at')
            ->expectsConfirmation('Set these 1 suspension dates?', 'no')
            ->assertSuccessful();

        $this->assertNull($account->fresh()->suspended_at);
    }
}
