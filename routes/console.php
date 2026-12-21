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

// Email last month's statements on the 5th. Run in-process ('sync') so it does not
// depend on a queue worker being up.
Schedule::job(new \App\Jobs\SendMonthlyStatements(), null, 'sync')
    ->monthlyOn(5, '06:00')
    ->name('send:monthly-statements')
    ->withoutOverlapping();
