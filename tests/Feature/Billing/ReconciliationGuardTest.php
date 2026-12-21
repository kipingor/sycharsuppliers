<?php

namespace Tests\Feature\Billing;

use App\Models\Account;
use App\Models\Billing;
use App\Models\Meter;
use App\Models\Payment;
use App\Services\Billing\PaymentReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReconciliationGuardTest extends TestCase
{
    use RefreshDatabase;

    private function billAndPayment(string $status): array
    {
        $account = Account::factory()->create();
        $meter = Meter::factory()->for($account)->create();
        $bill = Billing::factory()->create([
            'account_id' => $account->id,
            'meter_id' => $meter->id,
            'billing_period' => '2024-06',
            'issued_at' => '2024-06-01',
            'due_date' => '2024-06-15',
            'status' => 'pending',
            'total_amount' => 1000,
            'amount_due' => 1000,
        ]);
        $payment = Payment::create([
            'account_id' => $account->id,
            'meter_id' => $meter->id,
            'amount' => 400,
            'payment_date' => '2024-06-10',
            'method' => 'M-Pesa',
            'status' => $status,
            'reconciliation_status' => 'pending',
            'transaction_id' => uniqid('guard-', true),
        ]);

        return [$bill, $payment];
    }

    public function test_pending_payment_is_not_allocated_to_bills(): void
    {
        [$bill, $payment] = $this->billAndPayment('pending');

        try {
            app(PaymentReconciliationService::class)->reconcilePayment($payment);
            $this->fail('A pending payment was reconciled.');
        } catch (\InvalidArgumentException) {
        }

        $this->assertEquals(1000, $bill->fresh()->amount_due);
        $this->assertSame(0, $payment->allocations()->count());
    }

    public function test_stale_copy_of_a_reconciled_payment_cannot_allocate_again(): void
    {
        [$bill, $payment] = $this->billAndPayment('completed');
        $staleCopy = Payment::find($payment->id);

        app(PaymentReconciliationService::class)->reconcilePayment($payment);
        $this->assertEquals(600, $bill->fresh()->amount_due);

        // A second caller still holding the old 'pending' model (retry, queued job, double click).
        try {
            app(PaymentReconciliationService::class)->reconcilePayment($staleCopy);
            $this->fail('The same payment was reconciled twice.');
        } catch (\InvalidArgumentException) {
        }

        $this->assertEquals(600, $bill->fresh()->amount_due);
    }

    public function test_the_same_mpesa_code_cannot_be_recorded_twice(): void
    {
        [, $payment] = $this->billAndPayment('completed');
        $payment->update(['transaction_id' => 'QAB123XYZ']);
        $user = \App\Models\User::factory()->create(['email_verified_at' => now()]);
        $user->givePermissionTo('process-payments');

        $this->actingAs($user)->post(route('payments.store'), [
            'account_id' => $payment->account_id,
            'amount' => 400,
            'payment_date' => '2024-06-10',
            'method' => 'M-Pesa',
            'transaction_id' => 'QAB123XYZ',
            'status' => 'completed',
        ])->assertSessionHasErrors('transaction_id');

        $this->assertSame(1, Payment::where('transaction_id', 'QAB123XYZ')->count());
    }
}
