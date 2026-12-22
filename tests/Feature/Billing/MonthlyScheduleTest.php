<?php

namespace Tests\Feature\Billing;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class MonthlyScheduleTest extends TestCase
{
    public function test_monthly_billing_runs_the_day_after_readings_for_that_month(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $billing = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains($e->command ?? '', 'billing:generate'));

        $this->assertNotNull($billing);
        $this->assertStringContainsString(now()->format('Y-m'), $billing->command);
        $this->assertSame('0 18 28 * *', $billing->expression);
    }

    public function test_statements_for_last_month_are_emailed_on_the_5th(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();

        $statements = collect(app(Schedule::class)->events())
            ->first(fn ($e) => $e->description === 'send:monthly-statements');

        $this->assertNotNull($statements);
        $this->assertSame('0 6 5 * *', $statements->expression);
    }
}
