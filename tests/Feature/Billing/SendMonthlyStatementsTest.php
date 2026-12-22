<?php

namespace Tests\Feature\Billing;

use App\Jobs\SendMonthlyStatements;
use App\Mail\AccountStatement;
use App\Models\Account;
use App\Services\Billing\AccountStatementGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendMonthlyStatementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_accounts_with_email_get_last_months_statement_once(): void
    {
        Mail::fake();
        $this->travelTo('2027-01-05 06:00:00');

        $withEmail = Account::factory()->create(['email' => 'resident@example.com', 'status' => 'active']);
        Account::factory()->create(['email' => null, 'status' => 'active']);
        Account::factory()->create(['email' => 'gone@example.com', 'status' => 'inactive']);

        app()->call([new SendMonthlyStatements(), 'handle']);
        app()->call([new SendMonthlyStatements(), 'handle']);

        Mail::assertSent(AccountStatement::class, 1);
        Mail::assertSent(AccountStatement::class, fn (AccountStatement $mail) => $mail->hasTo('resident@example.com')
            && $mail->account->is($withEmail)
            && $mail->data['period']['start'] === '01 Dec 2026'
            && $mail->data['period']['end'] === '31 Dec 2026');
    }

    public function test_statement_email_renders(): void
    {
        $account = Account::factory()->create(['email' => 'resident@example.com']);
        $data = app(AccountStatementGenerator::class)->buildData($account, '2026-12-01', '2026-12-31');

        $html = (new AccountStatement('%PDF-fake', $account, $data))->render();

        $this->assertStringContainsString('Account Statement', $html);
    }

    public function test_suspended_accounts_get_statements_only_for_two_months(): void
    {
        Mail::fake();
        $this->travelTo('2027-01-05 06:00:00');

        Account::factory()->create(['email' => 'recent@example.com', 'status' => 'suspended', 'suspended_at' => '2026-12-01']);
        Account::factory()->create(['email' => 'long@example.com', 'status' => 'suspended', 'suspended_at' => '2026-10-01']);

        app()->call([new SendMonthlyStatements(), 'handle']);

        Mail::assertSent(AccountStatement::class, 1);
        Mail::assertSent(AccountStatement::class, fn (AccountStatement $mail) => $mail->hasTo('recent@example.com'));
    }

    public function test_extra_recipients_get_the_statement_once_too(): void
    {
        Mail::fake();
        $this->travelTo('2027-01-05 06:00:00');

        Account::factory()->create(['email' => 'accounts@company.com', 'extra_emails' => ['resident@example.com']]);
        Account::factory()->create(['email' => null, 'extra_emails' => ['only@example.com']]);

        app()->call([new SendMonthlyStatements(), 'handle']);
        app()->call([new SendMonthlyStatements(), 'handle']);

        Mail::assertSent(AccountStatement::class, 3);
        foreach (['accounts@company.com', 'resident@example.com', 'only@example.com'] as $email) {
            Mail::assertSent(AccountStatement::class, fn (AccountStatement $mail) => $mail->hasTo($email));
        }
    }
}
