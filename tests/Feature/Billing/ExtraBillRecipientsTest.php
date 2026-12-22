<?php

namespace Tests\Feature\Billing;

use App\Mail\AccountStatement;
use App\Mail\BillingStatement;
use App\Models\Account;
use App\Models\Billing;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ExtraBillRecipientsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $user->assignRole('admin');
        $user->givePermissionTo('manage-bills');
        $this->actingAs($user);
    }

    public function test_extra_recipients_are_saved_shown_and_cleared(): void
    {
        $account = Account::factory()->create();
        $form = ['name' => $account->name, 'email' => 'accounts@company.com', 'status' => 'active'];

        $this->put(route('accounts.update', $account), $form + ['extra_emails' => 'Resident@Example.com, second@example.com'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['resident@example.com', 'second@example.com'], $account->fresh()->extra_emails);

        $this->get(route('accounts.edit', $account))->assertInertia(fn ($page) => $page
            ->where('account.extra_emails', ['resident@example.com', 'second@example.com']));

        // A form that doesn't send the field leaves it alone; an empty field clears it.
        $this->put(route('accounts.update', $account), $form)->assertSessionHasNoErrors();
        $this->assertCount(2, $account->fresh()->extra_emails);
        $this->put(route('accounts.update', $account), $form + ['extra_emails' => ''])->assertSessionHasNoErrors();
        $this->assertSame([], $account->fresh()->extra_emails);
    }

    public function test_new_accounts_can_have_extra_recipients(): void
    {
        $this->post(route('accounts.store'), ['name' => 'Unit 1', 'status' => 'active', 'extra_emails' => 'resident@example.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['resident@example.com'], Account::firstWhere('name', 'Unit 1')->extra_emails);
    }

    public function test_an_invalid_extra_recipient_is_refused(): void
    {
        $account = Account::factory()->create();

        $this->put(route('accounts.update', $account), [
            'name' => $account->name, 'status' => 'active', 'extra_emails' => 'ok@example.com, nonsense',
        ])->assertSessionHasErrors(['extra_emails.1' => 'nonsense is not a valid email address.']);
        $this->assertNull($account->fresh()->extra_emails);
    }

    public function test_extra_recipients_stay_out_of_raw_account_json(): void
    {
        $account = Account::factory()->create(['extra_emails' => ['resident@example.com']]);

        $this->assertArrayNotHasKey('extra_emails', $account->toArray());
    }

    public function test_bill_and_statement_can_be_sent_by_hand_to_several_people(): void
    {
        Mail::fake();
        $billing = Billing::factory()->create(['account_id' => Account::factory()->create()->id]);
        $emails = ['email' => 'accounts@company.com, resident@example.com'];

        $this->post(route('billings.statement.send', $billing), $emails)->assertSessionHas('success');
        $this->post(route('accounts.statement.send', $billing->account_id), $emails)->assertSessionHas('success');
        Mail::assertSent(BillingStatement::class, 2);
        Mail::assertSent(AccountStatement::class, 2);

        $this->post(route('billings.statement.send', $billing), ['email' => 'nonsense'])->assertSessionHasErrors('email.0');
        $this->post(route('accounts.statement.send', $billing->account_id), ['email' => ''])->assertSessionHasErrors('email');
        Mail::assertSentCount(4);
    }
}
