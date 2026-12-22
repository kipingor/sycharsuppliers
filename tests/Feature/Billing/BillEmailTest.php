<?php

namespace Tests\Feature\Billing;

use App\Mail\BillingStatement;
use App\Models\Account;
use App\Models\EmailLog;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Services\Billing\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BillEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_bill_is_emailed_once_to_the_account(): void
    {
        Mail::fake();

        $account = Account::factory()->create(['email' => 'resident@example.com']);
        $meter = Meter::factory()->for($account)->create();
        MeterReading::factory()->create(['meter_id' => $meter->id, 'consumption' => 10]);

        $billing = app(BillingService::class)->generateForAccount($account, '2025-01');

        Mail::assertSent(BillingStatement::class, 1);
        Mail::assertSent(BillingStatement::class, fn (BillingStatement $mail) => $mail->hasTo('resident@example.com')
            && $mail->billing->is($billing));
        $this->assertDatabaseHas('email_logs', ['billing_id' => $billing->id, 'status' => EmailLog::STATUS_SENT]);
    }

    public function test_an_account_without_email_is_still_billed(): void
    {
        Mail::fake();

        $account = Account::factory()->create(['email' => null]);
        $meter = Meter::factory()->for($account)->create();
        MeterReading::factory()->create(['meter_id' => $meter->id, 'consumption' => 10]);

        $billing = app(BillingService::class)->generateForAccount($account, '2025-01');

        $this->assertNotNull($billing->id);
        Mail::assertNothingSent();
    }
}
