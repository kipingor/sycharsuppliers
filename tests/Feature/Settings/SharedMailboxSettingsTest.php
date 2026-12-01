<?php

namespace Tests\Feature\Settings;

use App\Models\SharedMailbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SharedMailboxSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_normalized_shared_mailbox_assignment(): void
    {
        $role = Role::findOrCreate('manager', 'web');
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('settings.system.mailboxes.store'), [
                'email' => ' SALES@SycharSuppliers.com ',
                'role_id' => $role->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shared_mailboxes', [
            'email' => 'sales@sycharsuppliers.com',
            'role_id' => $role->id,
        ]);
    }

    public function test_admin_can_update_and_delete_a_shared_mailbox_assignment(): void
    {
        $admin = $this->admin();
        $mailbox = SharedMailbox::create([
            'email' => 'sales@sycharsuppliers.com',
            'role_id' => Role::findOrCreate('manager', 'web')->id,
        ]);
        $accountant = Role::findOrCreate('accountant', 'web');

        $this->actingAs($admin)
            ->patch(route('settings.system.mailboxes.update', $mailbox), [
                'email' => ' billing@sycharsuppliers.com ',
                'role_id' => $accountant->id,
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shared_mailboxes', [
            'id' => $mailbox->id,
            'email' => 'billing@sycharsuppliers.com',
            'role_id' => $accountant->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('settings.system.mailboxes.destroy', $mailbox))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('shared_mailboxes', ['id' => $mailbox->id]);
    }

    public function test_mailbox_address_must_be_unique_after_normalization(): void
    {
        $admin = $this->admin();
        SharedMailbox::create([
            'email' => 'sales@sycharsuppliers.com',
            'role_id' => Role::findOrCreate('manager', 'web')->id,
        ]);

        $this->actingAs($admin)
            ->post(route('settings.system.mailboxes.store'), [
                'email' => ' SALES@sycharsuppliers.com ',
                'role_id' => Role::findByName('manager', 'web')->id,
            ])
            ->assertSessionHasErrors('email');
    }

    public function test_mailbox_assignment_requires_an_existing_role(): void
    {
        $this->actingAs($this->admin())
            ->post(route('settings.system.mailboxes.store'), [
                'email' => 'sales@sycharsuppliers.com',
                'role_id' => 999999,
            ])
            ->assertSessionHasErrors('role_id');
    }

    public function test_users_without_settings_permission_cannot_manage_mailboxes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('settings.system.mailboxes.store'), [
                'email' => 'sales@sycharsuppliers.com',
                'role_id' => Role::findOrCreate('manager', 'web')->id,
            ])
            ->assertForbidden();
    }

    public function test_settings_page_includes_configured_mailboxes_and_roles(): void
    {
        $admin = $this->admin();
        $manager = Role::findOrCreate('manager', 'web');
        SharedMailbox::create([
            'email' => 'sales@sycharsuppliers.com',
            'role_id' => $manager->id,
        ]);

        $this->actingAs($admin)
            ->get(route('settings.system.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('mailboxes.0.email', 'sales@sycharsuppliers.com')
                ->where('mailboxes.0.role_name', 'manager')
                ->where('roles.1.name', 'admin')
                ->where('roles.3.name', 'manager'));
    }

    private function admin(): User
    {
        Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }
}
