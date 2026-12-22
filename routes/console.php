<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Console\Commands\GenerateMonthlyBills;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Meter readings are taken on the 27th (sometimes early on the 28th), so bill that month
// at 6 PM Nairobi time on the 28th. Billing before the readings would estimate every meter.
Schedule::command(GenerateMonthlyBills::class, ['--period' => now()->format('Y-m')])
    ->monthlyOn(28, '18:00')
    ->name('generate:monthly-bills')
    ->withoutOverlapping();

// Same slot as billing: due commands run one after another in this order, so the new bills exist by now.
Schedule::command('billing:text bills')
    ->monthlyOn(28, '18:00')
    ->withoutOverlapping();

// Email last month's statements on the 5th. Run in-process ('sync') so it does not
// depend on a queue worker being up.
Schedule::job(new \App\Jobs\SendMonthlyStatements(), null, 'sync')
    ->monthlyOn(5, '06:00')
    ->name('send:monthly-statements')
    ->withoutOverlapping();

Schedule::command('billing:text statements')
    ->monthlyOn(5, '08:00')
    ->withoutOverlapping();
