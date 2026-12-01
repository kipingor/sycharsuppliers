<?php

namespace Tests\Feature\Email;

use App\Models\EmailLog;
use App\Models\SharedMailbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SharedInboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.shared_addresses' => ['sales@sycharsuppliers.com']]);
    }

    public function test_claimed_shared_conversation_can_be_replied_to_from_its_shared_address(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'company_email' => 'jane.doe@sycharsuppliers.com',
            'email_verified_at' => now(),
        ]);
        $this->mapSalesMailbox($user);
        config(['mail.shared_addresses' => []]);
        $inbound = $this->createSharedInbound();

        $this->actingAs($user)
            ->post(route('emails.claim', $inbound))
            ->assertSessionHas('success');

        $this->post(route('emails.send'), [
            'to' => 'customer@example.com',
            'from_email' => 'sales@sycharsuppliers.com',
            'subject' => 'Re: Sales question',
            'body' => '<p>We will help.</p>',
            'in_reply_to' => $inbound->message_id,
        ])->assertRedirect();

        $this->assertDatabaseHas('email_logs', [
            'direction' => 'outbound',
            'from_email' => 'sales@sycharsuppliers.com',
            'recipient_email' => 'customer@example.com',
            'sender_user_id' => $user->id,
            'thread_id' => $inbound->id,
            'in_reply_to' => $inbound->message_id,
        ]);
        Mail::assertSent(\App\Mail\GenericEmail::class, fn ($mail) =>
            $mail->envelope()->from?->address === 'sales@sycharsuppliers.com'
        );
    }

    public function test_another_user_cannot_reply_to_a_conversation_claimed_by_a_colleague(): void
    {
        Mail::fake();
        $claimant = User::factory()->create([
            'company_email' => 'jane.doe@sycharsuppliers.com',
            'email_verified_at' => now(),
        ]);
        $otherUser = User::factory()->create([
            'company_email' => 'john.doe@sycharsuppliers.com',
            'email_verified_at' => now(),
        ]);
        $this->mapSalesMailbox($claimant, $otherUser);
        $inbound = $this->createSharedInbound();

        $this->actingAs($claimant)
            ->post(route('emails.claim', $inbound))
            ->assertSessionHas('success');

        $this->actingAs($otherUser)
            ->post(route('emails.send'), [
                'to' => 'customer@example.com',
                'from_email' => 'sales@sycharsuppliers.com',
                'subject' => 'Re: Sales question',
                'body' => '<p>Duplicate response.</p>',
                'in_reply_to' => $inbound->message_id,
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('email_logs', [
            'direction' => 'outbound',
            'body' => '<p>Duplicate response.</p>',
        ]);
    }

    public function test_reply_to_a_shared_outbound_message_uses_the_shared_conversation_claim(): void
    {
        $user = User::factory()->create([
            'company_email' => 'jane.doe@sycharsuppliers.com',
            'email_verified_at' => now(),
        ]);
        $this->mapSalesMailbox($user);
        $outbound = EmailLog::create([
            'direction' => 'outbound',
            'from_email' => 'sales@sycharsuppliers.com',
            'recipient_email' => 'customer@example.com',
            'subject' => 'Sales introduction',
            'body' => '<p>Hello.</p>',
            'status' => EmailLog::STATUS_SENT,
            'message_id' => 'sales-introduction@example.test',
        ]);
        $outbound->update(['thread_id' => $outbound->id]);
        $inbound = EmailLog::create([
            'direction' => 'inbound',
            'from_email' => 'customer@example.com',
            'recipient_email' => 'sales@sycharsuppliers.com',
            'subject' => 'Re: Sales introduction',
            'body' => '<p>Thank you.</p>',
            'status' => EmailLog::STATUS_RECEIVED,
            'message_id' => 'customer-reply@example.test',
            'in_reply_to' => $outbound->message_id,
            'thread_id' => $outbound->id,
        ]);

        $this->actingAs($user)
            ->post(route('emails.claim', $inbound))
            ->assertSessionHas('success');

        $this->assertSame($user->id, $outbound->fresh()->claimed_by);
        $this->assertSame($outbound->id, $inbound->conversationRoot()->id);
    }

    public function test_personal_inbox_messages_are_not_visible_to_other_users(): void
    {
        $user = User::factory()->create([
            'company_email' => 'jane.doe@sycharsuppliers.com',
            'email_verified_at' => now(),
        ]);
        $privateEmail = EmailLog::create([
            'direction' => 'inbound',
            'from_email' => 'customer@example.com',
            'recipient_email' => 'john.doe@sycharsuppliers.com',
            'subject' => 'Private mailbox message',
            'body' => '<p>Private.</p>',
            'status' => EmailLog::STATUS_RECEIVED,
        ]);

        $this->actingAs($user)
            ->get(route('emails.show', $privateEmail))
            ->assertForbidden();
    }

    public function test_unmapped_shared_mail_is_admin_only_even_when_listed_in_mail_config(): void
    {
        $user = User::factory()->create();
        $email = $this->createSharedInbound();

        $this->actingAs($user)
            ->get(route('emails.show', $email))
            ->assertForbidden();
    }

    public function test_only_users_in_the_assigned_role_can_view_shared_mail(): void
    {
        $manager = User::factory()->create();
        $manager->assignRole(Role::findOrCreate('manager', 'web'));
        $mailbox = SharedMailbox::create([
            'email' => 'sales@sycharsuppliers.com',
            'role_id' => Role::findByName('manager', 'web')->id,
        ]);
        $outsider = User::factory()->create();
        $accountant = Role::findOrCreate('accountant', 'web');
        $outsider->assignRole($accountant);
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $email = $this->createSharedInbound();

        $this->actingAs($manager)
            ->get(route('emails.show', $email))
            ->assertOk();
        $this->actingAs($outsider)
            ->get(route('emails.show', $email))
            ->assertForbidden();
        $this->actingAs($admin)
            ->get(route('emails.show', $email))
            ->assertOk();

        $this->actingAs($outsider)
            ->get(route('emails.index'))
            ->assertInertia(fn ($page) => $page->has('emails.data', 0));

        $mailbox->update(['role_id' => $accountant->id]);
        $this->actingAs($manager)
            ->get(route('emails.show', $email))
            ->assertForbidden();
        $this->actingAs($outsider)
            ->get(route('emails.show', $email))
            ->assertOk();
    }

    public function test_reading_shared_mail_creates_an_independent_user_receipt(): void
    {
        $firstManager = User::factory()->create();
        $secondManager = User::factory()->create();
        $this->mapSalesMailbox($firstManager, $secondManager);
        $email = $this->createSharedInbound();

        $this->actingAs($firstManager)
            ->get(route('emails.show', $email))
            ->assertOk();

        $this->assertNull($email->fresh()->read_at);
        $this->assertDatabaseHas('email_read_receipts', [
            'email_log_id' => $email->id,
            'user_id' => $firstManager->id,
        ]);
        $this->actingAs($firstManager)
            ->get(route('emails.index'))
            ->assertInertia(fn ($page) => $page
                ->where('emails.data.0.is_read', true)
                ->where('unreadCount', 0));
        $this->actingAs($secondManager)
            ->get(route('emails.index'))
            ->assertInertia(fn ($page) => $page
                ->where('emails.data.0.is_read', false)
                ->where('unreadCount', 1));
    }

    public function test_legacy_shared_read_at_remains_read_for_every_user(): void
    {
        $manager = User::factory()->create();
        $this->mapSalesMailbox($manager);
        $email = $this->createSharedInbound();
        $email->update(['read_at' => now(), 'status' => EmailLog::STATUS_READ]);

        $this->actingAs($manager)
            ->get(route('emails.index'))
            ->assertInertia(fn ($page) => $page
                ->where('emails.data.0.is_read', true)
                ->where('unreadCount', 0));
    }

    public function test_personal_inbox_read_state_still_uses_the_email_log(): void
    {
        $user = User::factory()->create(['company_email' => 'jane@sycharsuppliers.com']);
        $email = EmailLog::create([
            'direction' => 'inbound',
            'from_email' => 'customer@example.com',
            'recipient_email' => $user->company_email,
            'subject' => 'Personal inbox message',
            'body' => 'Please help.',
            'status' => EmailLog::STATUS_RECEIVED,
        ]);

        $this->actingAs($user)->get(route('emails.show', $email))->assertOk();

        $this->assertNotNull($email->fresh()->read_at);
        $this->assertDatabaseMissing('email_read_receipts', ['email_log_id' => $email->id]);
    }

    public function test_unassigned_user_cannot_send_from_shared_address(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->post(route('emails.send'), [
                'to' => 'customer@example.com',
                'from_email' => 'sales@sycharsuppliers.com',
                'subject' => 'Unauthorized shared send',
                'body' => 'Hello',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('email_logs', ['subject' => 'Unauthorized shared send']);
    }

    public function test_inbox_filter_exposes_and_returns_only_accessible_mailboxes(): void
    {
        $manager = User::factory()->create();
        $this->mapSalesMailbox($manager);
        $accountant = Role::findOrCreate('accountant', 'web');
        SharedMailbox::create([
            'email' => 'billing@sycharsuppliers.com',
            'role_id' => $accountant->id,
        ]);
        $salesEmail = $this->createSharedInbound();
        $billingEmail = EmailLog::create([
            'direction' => 'inbound',
            'from_email' => 'customer@example.com',
            'recipient_email' => 'billing@sycharsuppliers.com',
            'subject' => 'Billing request',
            'body' => 'Please help.',
            'status' => EmailLog::STATUS_RECEIVED,
        ]);

        $this->actingAs($manager)
            ->get(route('emails.index', ['mailbox' => 'sales@sycharsuppliers.com']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('emails.data.0.id', $salesEmail->id)
                ->where('mailboxes.0.email', 'sales@sycharsuppliers.com'));

        $this->actingAs($manager)
            ->get(route('emails.index', ['mailbox' => 'billing@sycharsuppliers.com']))
            ->assertForbidden();

        $this->assertDatabaseHas('email_logs', ['id' => $billingEmail->id]);
    }

    private function createSharedInbound(): EmailLog
    {
        $email = EmailLog::create([
            'direction' => 'inbound',
            'from_email' => 'customer@example.com',
            'recipient_email' => 'sales@sycharsuppliers.com',
            'subject' => 'Sales question',
            'body' => '<p>Can you help?</p>',
            'status' => EmailLog::STATUS_RECEIVED,
            'message_id' => 'sales-question@example.test',
        ]);
        $email->update(['thread_id' => $email->id]);

        return $email->fresh();
    }

    private function mapSalesMailbox(User ...$users): void
    {
        $role = Role::findOrCreate('manager', 'web');
        foreach ($users as $user) {
            $user->assignRole($role);
        }
        SharedMailbox::updateOrCreate(
            ['email' => 'sales@sycharsuppliers.com'],
            ['role_id' => $role->id],
        );
    }
}
