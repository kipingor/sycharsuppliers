<?php

namespace Tests\Feature\Billing;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class MonthlyScheduleTest extends TestCase
{
    public function test_monthly_billing_runs_for_the_month_that_just_ended(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $events = collect(app(Schedule::class)->events());
        $billing = $events->first(fn ($e) => str_contains($e->command ?? '', 'billing:generate'));
        $statements = $events->first(fn ($e) => $e->description === 'send:monthly-statements');

        $this->assertNotNull($billing);
        $this->assertStringContainsString(now()->subMonthNoOverflow()->format('Y-m'), $billing->command);
        $this->assertSame('0 2 5 * *', $billing->expression);

        // Statements must run after billing, never in the same slot.
        $this->assertNotNull($statements);
        $this->assertSame('0 6 5 * *', $statements->expression);
    }

    public function test_monthly_statement_batch_is_skipped_while_bills_send_their_own_statements(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();
        $statements = collect(app(Schedule::class)->events())
            ->first(fn ($e) => $e->description === 'send:monthly-statements');

        config(['billing.statements.auto_send' => true]);
        $this->assertFalse($statements->filtersPass($this->app));

        config(['billing.statements.auto_send' => false]);
        $this->assertTrue($statements->filtersPass($this->app));
    }
}
