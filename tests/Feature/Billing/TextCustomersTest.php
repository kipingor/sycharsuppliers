<?php

namespace Tests\Feature\Billing;

use App\Models\Account;
use App\Models\Billing;
use App\Models\CreditNote;
use App\Models\User;
use App\Services\TextMessenger;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TextCustomersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->travelTo('2026-12-28 18:00:00');
        config([
            'app.company_name' => 'Sychar Suppliers',
            'app.notifications.sms' => true,
            'services.africastalking' => ['username' => 'sychar', 'api_key' => 'key', 'sender_id' => 'SYCHAR'],
        ]);
    }

    private function bill(array $account = [], array $bill = []): Billing
    {
        $account = Account::factory()->create($account + ['phone' => '0712 345 678']);

        return Billing::factory()->create($bill + [
            'account_id' => $account->id,
            'billing_period' => '2026-12',
            'total_amount' => 1250,
            'status' => 'pending',
            'due_date' => '2027-01-11',
        ]);
    }

    private function fakeSms(int $status = 101): void
    {
        Http::fake(['api.africastalking.com/*' => Http::response([
            'SMSMessageData' => ['Message' => 'x', 'Recipients' => [['statusCode' => $status, 'status' => 'x']]],
        ], 201)]);
    }

    public function test_unpaid_bills_are_texted_once(): void
    {
        $this->fakeSms();
        $this->bill();
        $this->bill([], ['status' => 'voided']);
        $this->bill([], ['status' => 'paid']);
        $this->bill([], ['status' => 'written_off']);
        $this->bill([], ['billing_period' => '2026-11']);
        $this->bill(['phone' => '254312345678']);

        $this->artisan('billing:text bills')->assertSuccessful();
        $this->artisan('billing:text bills')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('apiKey', 'key')
            && $request['to'] === '+254712345678'
            && $request['from'] === 'SYCHAR'
            && str_contains($request['message'], 'KES 1,250.00, due 11 Jan 2027')
            && strlen($request['message']) <= 160);
    }

    public function test_the_text_asks_only_for_what_is_left_after_credit_notes(): void
    {
        $this->fakeSms();
        $partlyCredited = $this->bill();
        $fullyCredited = $this->bill(['phone' => '0722000000']);
        foreach ([[$partlyCredited, 250], [$fullyCredited, 1250]] as $i => [$bill, $amount]) {
            CreditNote::create([
                'billing_id' => $bill->id,
                'reference' => "CN-{$i}",
                'type' => 'goodwill',
                'amount' => $amount,
                'reason' => 'Test',
                'status' => 'applied',
                'created_by' => User::factory()->create()->id,
            ]);
        }

        $this->artisan('billing:text bills')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['to'] === '+254712345678'
            && str_contains($request['message'], 'KES 1,000.00'));
    }

    public function test_a_late_retry_still_names_the_billed_month(): void
    {
        $this->fakeSms();
        $this->bill([], ['billing_period' => '2026-11']);
        $this->travelTo('2026-12-31 09:00:00');

        $this->artisan('billing:text bills --period=2026-11')->assertSuccessful();

        Http::assertSent(fn ($request) => str_contains($request['message'], 'November 2026'));
    }

    public function test_a_refused_sms_is_reported_and_tried_again_next_run(): void
    {
        $this->fakeSms(402);
        $this->bill();

        $this->artisan('billing:text bills')->assertFailed();
        $this->artisan('billing:text bills')->assertFailed();

        Http::assertSentCount(2);
    }

    public function test_nothing_is_sent_while_sms_is_off_or_on_a_dry_run(): void
    {
        Http::fake();
        $this->bill();

        $this->artisan('billing:text bills --dry-run')->expectsOutputToContain('254712345678')->assertSuccessful();
        config(['app.notifications.sms' => false]);
        $this->artisan('billing:text bills')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_statements_go_to_accounts_without_email_too(): void
    {
        $this->fakeSms();
        $bill = $this->bill(['email' => null], ['issued_at' => '2026-12-28 18:00:00']);
        $this->travelTo('2027-01-05 08:00:00');

        $this->artisan('billing:text statements --account='.$bill->account_id)->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => str_contains($request['message'], 'Balance on 31 Dec 2026: KES 1,250.00.')
            && strlen($request['message']) <= 160);
    }

    public function test_whatsapp_sends_the_bill_pdf_with_the_template(): void
    {
        config([
            'app.notifications.sms' => false,
            'services.whatsapp.token' => 'token',
            'services.whatsapp.phone_number_id' => '555',
        ]);
        Http::fake([
            'graph.facebook.com/*/555/media' => Http::response(['id' => 'media-1']),
            'graph.facebook.com/*/555/messages' => Http::response(['messages' => [['id' => 'wamid.1']]]),
        ]);
        $this->bill();

        $this->artisan('billing:text bills')->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/media')
            && $request->isMultipart() && str_contains($request->body(), '%PDF'));
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/messages')
            && $request['to'] === '254712345678'
            && $request['template']['name'] === 'water_bill'
            && $request['template']['components'][0]['parameters'][0]['document']['id'] === 'media-1'
            && $request['template']['components'][1]['parameters'][2]['text'] === 'KES 1,250.00');
    }

    public function test_phone_numbers_are_normalised(): void
    {
        $messenger = app(TextMessenger::class);

        foreach (['0712345678', '712345678', '+254 712 345 678', '2540712345678'] as $phone) {
            $this->assertSame('254712345678', $messenger->normalizePhone($phone));
        }
        foreach ([null, '', '12345', '254312345678', '0712345678/0722000000'] as $phone) {
            $this->assertNull($messenger->normalizePhone($phone));
        }
    }

    public function test_bills_are_texted_right_after_the_billing_run(): void
    {
        $this->artisan('schedule:list')->assertSuccessful();
        $commands = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command ?? '')->values();
        $generate = $commands->search(fn ($c) => str_contains($c, 'billing:generate'));
        $text = $commands->search(fn ($c) => str_contains($c, 'billing:text bills'));

        $this->assertNotFalse($text);
        $this->assertGreaterThan($generate, $text);
        $this->assertSame(app(Schedule::class)->events()[$generate]->expression, app(Schedule::class)->events()[$text]->expression);
    }
}
