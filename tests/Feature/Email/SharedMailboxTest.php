<?php

namespace Tests\Feature\Email;

use App\Models\EmailLog;
use App\Models\EmailReadReceipt;
use App\Models\SharedMailbox;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SharedMailboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_mailbox_belongs_to_a_role(): void
    {
        $role = Role::findOrCreate('manager', 'web');
        $mailbox = SharedMailbox::create([
            'email' => 'sales@sycharsuppliers.com',
            'role_id' => $role->id,
        ]);

        $this->assertSame($role->id, $mailbox->role->id);
    }

    public function test_mailbox_scope_returns_only_the_users_roles_and_all_for_admins(): void
    {
        Role::findOrCreate('manager', 'web');
        Role::findOrCreate('accountant', 'web');
        Role::findOrCreate('admin', 'web');

        $manager = User::factory()->create();
        $manager->assignRole('manager');
        $accountant = User::factory()->create();
        $accountant->assignRole('accountant');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        SharedMailbox::create([
            'email' => 'sales@sycharsuppliers.com',
            'role_id' => Role::findByName('manager', 'web')->id,
        ]);
        SharedMailbox::create([
            'email' => 'billing@sycharsuppliers.com',
            'role_id' => Role::findByName('accountant', 'web')->id,
        ]);

        $this->assertSame(
            ['sales@sycharsuppliers.com'],
            SharedMailbox::forUser($manager)->orderBy('email')->pluck('email')->all()
        );
        $this->assertSame(
            ['billing@sycharsuppliers.com'],
            SharedMailbox::forUser($accountant)->orderBy('email')->pluck('email')->all()
        );
        $this->assertSame(
            ['billing@sycharsuppliers.com', 'sales@sycharsuppliers.com'],
            SharedMailbox::forUser($admin)->orderBy('email')->pluck('email')->all()
        );
    }

    public function test_email_read_receipt_belongs_to_its_message_and_user(): void
    {
        $user = User::factory()->create();
        $email = EmailLog::create([
            'direction' => 'inbound',
            'from_email' => 'customer@example.com',
            'recipient_email' => 'sales@sycharsuppliers.com',
            'subject' => 'Sales question',
            'body' => '<p>Hello</p>',
            'status' => EmailLog::STATUS_RECEIVED,
        ]);

        $receipt = EmailReadReceipt::create([
            'email_log_id' => $email->id,
            'user_id' => $user->id,
            'read_at' => now(),
        ]);

        $this->assertSame($email->id, $receipt->emailLog->id);
        $this->assertSame($user->id, $receipt->user->id);
    }

    public function test_a_user_can_have_only_one_read_receipt_per_email(): void
    {
        $user = User::factory()->create();
        $email = EmailLog::create([
            'direction' => 'inbound',
            'from_email' => 'customer@example.com',
            'recipient_email' => 'sales@sycharsuppliers.com',
            'subject' => 'Sales question',
            'body' => '<p>Hello</p>',
            'status' => EmailLog::STATUS_RECEIVED,
        ]);
        $receipt = [
            'email_log_id' => $email->id,
            'user_id' => $user->id,
            'read_at' => now(),
        ];

        EmailReadReceipt::create($receipt);

        $this->expectException(QueryException::class);
        EmailReadReceipt::create($receipt);
    }
}
