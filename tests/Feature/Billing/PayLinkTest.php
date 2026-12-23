<?php

namespace Tests\Feature\Billing;

use App\Mail\AccountStatement;
use App\Mail\BillingStatement;
use App\Models\Account;
use App\Models\Billing;
use App\Models\CarryForwardBalance;
use App\Models\Payment;
use App\Services\Billing\AccountStatementGenerator;
use App\Services\Billing\StatementGenerator;
use App\Services\Payment\PaystackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PayLinkTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['services.paystack.secret_key' => 'sk_test_abc']);
        $this->account = Account::factory()->create(['email' => 'jane@example.com', 'status' => 'active']);
    }

    private function bill(string $period, float $amount): Billing
    {
        return Billing::factory()->create([
            'account_id' => $this->account->id,
            'billing_period' => $period,
            'total_amount' => $amount,
            'amount_due' => $amount,
            'status' => 'pending',
            'issued_at' => "{$period}-28",
            'due_date' => now()->parse("{$period}-28")->addDays(14),
        ]);
    }

    /** Paystack confirms every reference with this data. */
    private function paid(float $amount, array $data = []): void
    {
        Http::fake(['api.paystack.co/transaction/verify/*' => fn ($request) => Http::response(['status' => true, 'data' => $data + [
            'id' => crc32($request->url()), // Paystack's own number, different for each payment
            'status' => 'success',
            'amount' => $amount * 100,
            'currency' => 'KES',
            'channel' => 'mobile_money',
            'authorization' => ['bank' => 'M-PESA'],
            'paid_at' => '2026-12-30T22:30:00.000Z',
        ]])]);
    }

    private function notify(string $reference)
    {
        return $this->postJson('/api/webhooks/paystack', ['event' => 'charge.success', 'data' => ['reference' => $reference]]);
    }

    public function test_the_link_opens_a_checkout_for_what_is_left_on_the_bill(): void
    {
        Http::fake(['api.paystack.co/transaction/initialize' => Http::response([
            'status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc'],
        ])]);
        $bill = $this->bill('2026-12', 1250.40);

        $this->get(app(PaystackService::class)->payUrl($bill))->assertRedirect('https://checkout.paystack.com/abc');

        Http::assertSent(fn ($request) => $request['amount'] === 125100
            && $request['currency'] === 'KES'
            && $request['email'] === 'jane@example.com'
            && str_starts_with($request['reference'], "bill-{$bill->id}-"));
        // Statements count every stored payment, so an unfinished checkout must not leave one behind.
        $this->assertSame(0, Payment::count());
    }

    public function test_a_guessed_link_is_not_found_and_a_settled_bill_is_not_charged(): void
    {
        $bill = $this->bill('2026-12', 1000);
        $this->get("/pay/{$bill->id}/0000000000000000")->assertNotFound();

        $bill->update(['status' => 'paid', 'amount_due' => 0]);
        $this->get(PaystackService::link($bill))->assertOk()->assertSee('already settled');
    }

    public function test_the_link_falls_back_to_the_paybill_when_paystack_is_down_or_off(): void
    {
        $bill = $this->bill('2026-12', 1000);
        Http::fake(['api.paystack.co/*' => Http::response([], 500)]);
        $this->get(PaystackService::link($bill))->assertOk()->assertSee('PayBill 880100');

        config(['services.paystack.secret_key' => null]);
        $this->get(PaystackService::link($bill))->assertOk()->assertSee('PayBill 880100');
        $this->assertNull(app(PaystackService::class)->payUrl($bill));
    }

    public function test_a_test_key_does_not_switch_links_on_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->assertFalse(app(PaystackService::class)->ready());
        config(['services.paystack.secret_key' => 'sk_live_abc']);
        $this->assertTrue(app(PaystackService::class)->ready());
    }

    public function test_a_payment_settles_its_own_bill_once_and_leaves_the_older_one_open(): void
    {
        $older = $this->bill('2026-11', 800);
        $bill = $this->bill('2026-12', 1000);
        $this->paid(1000, ['receipt_number' => 'TLU123ABC']);

        $this->notify("bill-{$bill->id}-abc")->assertOk();
        $this->notify("bill-{$bill->id}-abc")->assertOk();
        $this->get("/pay/return?reference=bill-{$bill->id}-abc")->assertOk()->assertSee('Payment received');

        $payment = Payment::sole();
        $this->assertSame('paid', $bill->fresh()->status);
        $this->assertEquals(800, $older->fresh()->amount_due);
        $this->assertSame('reconciled', $payment->reconciliation_status);
        $this->assertSame(['M-Pesa', 'TLU123ABC', '2026-12-31'], [
            $payment->method, $payment->transaction_id, $payment->payment_date->toDateString(), // Nairobi date
        ]);
    }

    public function test_paying_a_bill_twice_goes_to_older_bills_and_then_to_credit(): void
    {
        $older = $this->bill('2026-11', 800);
        $bill = $this->bill('2026-12', 1000);
        $this->paid(1000);

        $this->notify("bill-{$bill->id}-first")->assertOk();
        $this->notify("bill-{$bill->id}-second")->assertOk();

        $this->assertSame('paid', $older->fresh()->status);
        $this->assertEquals(200, CarryForwardBalance::sole()->balance);
    }

    public function test_a_part_payment_leaves_the_rest_of_the_bill_open(): void
    {
        $bill = $this->bill('2026-12', 1000);
        $this->paid(400);

        $this->notify("bill-{$bill->id}-abc")->assertOk();

        $this->assertSame('partially_paid', $bill->fresh()->status);
        $this->assertEquals(600, $bill->fresh()->amount_due);
    }

    public function test_card_payments_are_saved_without_the_fee_the_customer_paid(): void
    {
        $bill = $this->bill('2026-12', 1000);
        $this->paid(1030, ['channel' => 'card', 'requested_amount' => 100000]);

        $this->notify("bill-{$bill->id}-abc")->assertOk();

        $this->assertSame('Card', Payment::sole()->method);
        $this->assertEquals(1000, Payment::sole()->amount);
    }

    public function test_nothing_is_recorded_unless_paystack_confirms_shillings(): void
    {
        $bill = $this->bill('2026-12', 1000);
        Http::fakeSequence('api.paystack.co/transaction/verify/*')
            ->push(['data' => ['status' => 'abandoned', 'amount' => 100000, 'currency' => 'KES']])
            ->push(['data' => ['status' => 'success', 'amount' => 100000, 'currency' => 'USD']])
            ->push([], 500);

        $this->notify("bill-{$bill->id}-abc")->assertOk();
        $this->notify("bill-{$bill->id}-abc")->assertOk();
        $this->notify("bill-{$bill->id}-abc")->assertServerError(); // so that Paystack tries again
        $this->notify('INV7-from-another-app')->assertOk();

        $this->assertSame(0, Payment::count());
        Http::assertSentCount(3);
    }

    public function test_bills_and_statements_carry_the_link(): void
    {
        $older = $this->bill('2026-11', 800);
        $bill = $this->bill('2026-12', 1000);
        $url = PaystackService::link($bill);

        $this->assertStringContainsString($url, (new BillingStatement('pdf', $bill))->render());
        $this->assertStringStartsWith('%PDF', app(StatementGenerator::class)->generateBillStatement($bill)->output());

        $statements = app(AccountStatementGenerator::class);
        $data = $statements->buildData($this->account, '2026-12-01', '2026-12-31');
        $this->assertSame([PaystackService::link($older), $url], array_column($data['open_bills'], 'pay_url'));
        $this->assertStringContainsString($url, view('statements.account-statement', $data)->render());
        $this->assertStringContainsString($url, (new AccountStatement('pdf', $this->account, $data))->render());
    }

    public function test_the_sms_carries_the_link(): void
    {
        $bill = $this->bill('2026-12', 1000);
        $this->account->update(['phone' => '0712345678']);
        config(['app.notifications.sms' => true, 'services.africastalking' => ['username' => 'sychar', 'api_key' => 'key', 'sender_id' => null]]);
        Http::fake(['api.africastalking.com/*' => Http::response(['SMSMessageData' => ['Recipients' => [['statusCode' => 101]]]], 201)]);

        $this->artisan('billing:text bills --period=2026-12')->assertSuccessful();

        Http::assertSent(fn ($request) => str_contains($request['message'], PaystackService::link($bill))
            && strlen($request['message']) <= 306); // two SMS parts
    }
}
