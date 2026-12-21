<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Resident;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class StaffAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function userWithRole(?string $role = null): User
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    public function test_staff_without_a_role_cannot_reach_money_screens(): void
    {
        $user = $this->userWithRole();
        $account = Account::factory()->create();

        $this->actingAs($user)->get(route('credit-notes.index'))->assertForbidden();
        $this->actingAs($user)->post(route('credit-notes.apply-bulk'), [])->assertForbidden();
        $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($user)->get(route('reports.tax'))->assertForbidden();
        $this->actingAs($user)->get(route('accounts.index'))->assertForbidden();
        $this->actingAs($user)->get(route('accounts.statement', $account))->assertForbidden();
        $this->actingAs($user)->delete(route('accounts.destroy', $account))->assertForbidden();
        $this->assertNotSoftDeleted($account);
    }

    public function test_field_officer_cannot_write_off_bills_or_view_reports(): void
    {
        $user = $this->userWithRole('field_officer');

        $this->actingAs($user)->get(route('credit-notes.index'))->assertForbidden();
        $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
        $this->actingAs($user)->get(route('accounts.index'))->assertOk();
        $this->actingAs($user)->delete(route('accounts.destroy', Account::factory()->create()))->assertForbidden();
    }

    public function test_admin_keeps_access(): void
    {
        $user = $this->userWithRole('admin');

        $this->actingAs($user)->get(route('credit-notes.index'))->assertOk();
        $this->actingAs($user)->get(route('reports.index'))->assertOk();
        $this->actingAs($user)->get(route('accounts.index'))->assertOk();
    }

    public function test_accountant_can_view_reports_and_accounts_but_not_delete_accounts(): void
    {
        $user = $this->userWithRole('accountant');
        $account = Account::factory()->create();

        $this->actingAs($user)->get(route('reports.index'))->assertOk();
        $this->actingAs($user)->get(route('accounts.index'))->assertOk();
        $this->actingAs($user)->delete(route('accounts.destroy', $account))->assertForbidden();
    }

    public function test_resident_page_renders(): void
    {
        $user = $this->userWithRole('admin');
        $resident = Resident::factory()->create();

        $this->actingAs($user)->get(route('residents.show', $resident))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('residents/show'));
    }
}
