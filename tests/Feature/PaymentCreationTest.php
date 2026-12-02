<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_payment_prefills_the_requested_active_account()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('process-payments');
        $account = Account::factory()->create();

        $this->actingAs($user)
            ->get(route('payments.create', ['account_id' => $account->id]))
            ->assertInertia(fn ($page) => $page
                ->component('payments/create')
                ->where('selectedAccountId', $account->id)
            );
    }

    public function test_create_payment_does_not_prefill_an_inactive_account()
    {
        $user = User::factory()->create();
        $user->givePermissionTo('process-payments');
        $account = Account::factory()->create(['status' => 'inactive']);

        $this->actingAs($user)
            ->get(route('payments.create', ['account_id' => $account->id]))
            ->assertInertia(fn ($page) => $page
                ->component('payments/create')
                ->where('selectedAccountId', null)
            );
    }
}
