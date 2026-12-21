<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Console\Commands\GenerateMonthlyBills;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Meter readings are taken on the 27th, so bill that month early on the 28th,
// once the day's readings are in. Billing before the readings would estimate every meter.
Schedule::command(GenerateMonthlyBills::class, ['--period' => now()->format('Y-m')])
    ->monthlyOn(28, '02:00')
    ->name('generate:monthly-bills')
    ->withoutOverlapping();

// Statements already go out per bill when billing.statements.auto_send is on,
// so the monthly batch only runs when that is off, after billing has finished.
Schedule::job(new \App\Jobs\SendMonthlyStatements())
    ->monthlyOn(28, '06:00')
    ->name('send:monthly-statements')
    ->when(fn () => ! config('billing.statements.auto_send', true))
    ->withoutOverlapping();
