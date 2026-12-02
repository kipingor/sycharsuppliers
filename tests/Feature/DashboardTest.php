<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Account;
use App\Models\Billing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $this->actingAs($user = User::factory()->create());

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('overdueAccounts', 0));
    }

    public function test_dashboard_prioritizes_accounts_with_the_largest_overdue_balances()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo('manage-bills');

        $largestDebt = Account::factory()->create(['name' => 'Largest debt']);
        Billing::factory()->create([
            'account_id' => $largestDebt->id,
            'status' => 'pending',
            'amount_due' => 850,
            'due_date' => now()->subDays(12),
        ]);

        $smallerDebt = Account::factory()->create(['name' => 'Smaller debt']);
        Billing::factory()->create([
            'account_id' => $smallerDebt->id,
            'status' => 'partially_paid',
            'amount_due' => 120,
            'due_date' => now()->subDays(4),
        ]);

        $notOverdue = Account::factory()->create(['name' => 'Not overdue']);
        Billing::factory()->create([
            'account_id' => $notOverdue->id,
            'status' => 'pending',
            'amount_due' => 500,
            'due_date' => now()->addDays(2),
        ]);

        $settled = Account::factory()->create(['name' => 'Settled']);
        Billing::factory()->create([
            'account_id' => $settled->id,
            'status' => 'overdue',
            'amount_due' => 0,
            'due_date' => now()->subDays(20),
        ]);

        foreach ([10, 20, 30, 40] as $amount) {
            $account = Account::factory()->create();
            Billing::factory()->create([
                'account_id' => $account->id,
                'status' => 'pending',
                'amount_due' => $amount,
                'due_date' => now()->subDays(3),
            ]);
        }

        $this->actingAs($admin)->get('/dashboard')
            ->assertInertia(fn ($page) => $page
                ->component('dashboard')
                ->where('overdueAccounts.0.name', 'Largest debt')
                ->where('overdueAccounts.0.overdueAmount', 850)
                ->where('overdueAccounts.1.name', 'Smaller debt')
                ->where('metrics.overdueAmount', 1070)
                ->where('metrics.overdueCount', 6)
                ->has('overdueAccounts', 5)
            );
    }
}
