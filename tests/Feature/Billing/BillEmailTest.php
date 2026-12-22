<?php

namespace Tests\Feature\Billing;

use App\Mail\BillingStatement;
use App\Models\Account;
use App\Models\EmailLog;
use App\Models\Meter;
use App\Models\MeterReading;
use App\Models\Tariff;
use App\Models\TariffRate;
use App\Services\Billing\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BillEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $tariff = Tariff::create([
            'name' => 'Standard water',
            'code' => 'STANDARD-WATER',
            'type' => 'flat',
            'meter_type' => 'individual',
            'status' => 'active',
            'is_default' => true,
            'effective_from' => '2020-01-01',
        ]);
        TariffRate::create([
            'tariff_id' => $tariff->id,
            'tier_number' => 1,
            'min_units' => 0,
            'max_units' => null,
            'rate_per_unit' => 300,
            'fixed_charge' => 0,
        ]);
    }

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

    public function test_extra_recipients_each_get_their_own_copy_of_the_bill(): void
    {
        Mail::fake();

        $account = Account::factory()->create([
            'email' => 'accounts@company.com',
            'extra_emails' => ['resident@example.com', 'accounts@company.com'],
        ]);
        $meter = Meter::factory()->for($account)->create();
        MeterReading::factory()->create(['meter_id' => $meter->id, 'consumption' => 10]);

        $billing = app(BillingService::class)->generateForAccount($account, '2025-01');

        Mail::assertSent(BillingStatement::class, 2);
        foreach (['accounts@company.com', 'resident@example.com'] as $email) {
            Mail::assertSent(BillingStatement::class, fn (BillingStatement $mail) => $mail->hasTo($email) && count($mail->to) === 1);
            $this->assertDatabaseHas('email_logs', ['billing_id' => $billing->id, 'recipient_email' => $email]);
        }
    }
}
