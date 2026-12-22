<?php

namespace Tests\Feature\Billing;

use App\Events\Billing\BillGenerated;
use App\Mail\BillingStatement;
use App\Models\Account;
use App\Models\Billing;
use App\Models\BillingDetail;
use App\Models\Meter;
use App\Models\MeterHandover;
use App\Models\MeterReading;
use App\Models\Payment;
use App\Models\Resident;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\PaymentReconciliationService;
use App\Services\Handover\AccountSplitService;
use App\Services\Meter\MeterReadingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MeterHandoverTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Account $old;
    private Meter $meter;

    protected function setUp(): void
    {
        parent::setUp();
        config(['audit.console' => true]); // tests run in the console, where auditing is off

        $this->travelTo('2026-12-12 10:00');
        Event::fake([BillGenerated::class]);
        $this->artisan('tariff:create-default', ['--rate' => 300]);

        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');
        $this->admin->givePermissionTo(['manage-bills', 'process-payments']);

        $this->old = Account::factory()->create(['name' => 'Mary', 'email' => 'mary@example.com', 'phone' => '0711000001']);
        $resident = Resident::factory()->create(['account_number' => $this->old->account_number]);
        $this->meter = Meter::factory()->create(['account_id' => $this->old->id, 'resident_id' => $resident->id]);
        $this->reading('2026-10-27', 1185);
        $this->reading('2026-11-27', 1200);
        $this->bill('2026-11', '2026-11-28', 1185, 1200); // 4,500
    }

    private function reading(string $date, float $value, string $type = 'actual'): MeterReading
    {
        return MeterReading::create([
            'meter_id' => $this->meter->id, 'reading_date' => $date, 'reading_value' => $value,
            'reading_type' => $type, 'consumption' => 0,
        ]);
    }

    private function bill(string $period, string $issued, float $from, float $to): Billing
    {
        $amount = ($to - $from) * 300;
        $bill = Billing::create([
            'account_id' => $this->old->id, 'billing_period' => $period, 'total_amount' => $amount,
            'amount_due' => $amount, 'status' => 'pending', 'issued_at' => $issued,
            'due_date' => Carbon::parse($issued)->addDays(14),
        ]);
        BillingDetail::create([
            'billing_id' => $bill->id, 'meter_id' => $this->meter->id, 'previous_reading_value' => $from,
            'current_reading_value' => $to, 'units_used' => $to - $from, 'rate' => 300, 'amount' => $amount,
        ]);

        return $bill;
    }

    private function pay(string $date, float $amount): Payment
    {
        $payment = Payment::create([
            'account_id' => $this->old->id, 'meter_id' => $this->meter->id, 'amount' => $amount, 'payment_date' => $date, 'method' => 'M-Pesa', 'transaction_id' => fake()->unique()->uuid(),
            'reference' => fake()->unique()->bothify('REF####'), 'status' => 'completed', 'reconciliation_status' => 'pending',
        ]);
        app(PaymentReconciliationService::class)->reconcilePayment($payment);

        return $payment;
    }

    private function handOver(array $data = [])
    {
        return $this->actingAs($this->admin)->post(route('meters.handover', $this->meter), [
            'handover_date' => '2026-12-12', 'reading_value' => 1206, 'name' => 'John',
            'email' => 'john@example.com', 'phone' => '0711000002', 'confirm' => true, ...$data,
        ]);
    }

    public function test_handover_leaves_debt_with_the_old_holder_and_starts_the_new_one_at_the_reading(): void
    {
        $this->handOver()->assertSessionHasNoErrors()->assertRedirect(route('meters.show', $this->meter));

        $new = $this->meter->refresh()->account;
        $this->assertSame('John', $new->name);
        $this->assertSame(0.0, $new->ledgerBalance());
        $this->assertSame('Mary', $this->old->refresh()->name);
        $this->assertSame('inactive', $this->old->status);
        $this->assertSame(6300.0, $this->old->ledgerBalance()); // 4,500 + 6 units
        $this->assertSame($new->account_number, $this->meter->resident->account_number);
        Event::assertDispatchedTimes(BillGenerated::class, 1);

        // The normal reading on the 27th is still accepted, and bills only the 9 units after the handover.
        app(MeterReadingService::class)->createReading([
            'meter_id' => $this->meter->id, 'reading_value' => 1215, 'reading_date' => '2026-12-27',
        ]);
        $bill = app(BillingService::class)->generateForAccount($new, '2026-12');
        $this->assertEquals(2700, $bill->total_amount);

        // January continues from the 27th as usual.
        $this->reading('2027-01-27', 1220);
        $this->assertEquals(1500, app(BillingService::class)->generateForAccount($new, '2027-01')->total_amount);
    }

    public function test_preview_saves_and_sends_nothing(): void
    {
        $accounts = Account::count();
        $this->handOver(['confirm' => false])
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('meters/handover')
                ->where('preview.old_balance', 6300)
                ->where('preview.final_bill', 1800));

        $this->assertSame($accounts, Account::count());
        $this->assertSame(0, MeterHandover::count());
        $this->assertSame($this->old->id, $this->meter->refresh()->account_id);
        Event::assertNotDispatched(BillGenerated::class);
    }

    public function test_handover_after_the_monthly_bill_puts_the_last_usage_on_the_next_month(): void
    {
        $this->travelTo('2026-12-30');
        $this->reading('2026-12-27', 1210);
        $this->bill('2026-12', '2026-12-28', 1200, 1210);

        $this->handOver(['handover_date' => '2026-12-30', 'reading_value' => 1212])->assertSessionHasNoErrors();

        $final = MeterHandover::sole()->finalBilling;
        $this->assertSame('2027-01', $final->billing_period);
        $this->assertEquals(600, $final->total_amount);
    }

    public function test_other_meters_keep_the_account_open_and_the_last_usage_goes_on_its_normal_bill(): void
    {
        $other = Meter::factory()->create(['account_id' => $this->old->id, 'resident_id' => $this->meter->resident_id]);
        foreach (['2026-11-27' => 10, '2026-12-27' => 11] as $date => $value) {
            MeterReading::create(['meter_id' => $other->id, 'reading_date' => $date, 'reading_value' => $value, 'reading_type' => 'actual', 'consumption' => 0]);
        }

        $this->handOver()->assertSessionHasNoErrors();

        $this->assertSame('active', $this->old->refresh()->status);
        $this->assertNull(MeterHandover::sole()->final_billing_id);
        $bill = app(BillingService::class)->generateForAccount($this->old, '2026-12');
        $this->assertEquals(7 * 300, $bill->total_amount);
        $this->assertSame($bill->id, MeterHandover::sole()->final_billing_id);
    }

    public function test_agreed_debt_moves_to_the_new_holders_first_bill(): void
    {
        $this->handOver(['transfer_debt' => true])->assertSessionHasErrors('notes');
        $this->handOver(['transfer_debt' => true, 'notes' => 'John agreed by phone'])->assertSessionHasNoErrors();

        $new = $this->meter->refresh()->account;
        $this->assertTrue($this->old->refresh()->isCleared());
        $this->reading('2026-12-27', 1215);
        $bill = app(BillingService::class)->generateForAccount($new, '2026-12');
        $this->assertEquals(6300 + 2700, $bill->total_amount);

        $this->reading('2027-01-27', 1215);
        $this->assertEquals(0, app(BillingService::class)->generateForAccount($new, '2027-01')->total_amount);
    }

    public function test_over_estimate_is_reported_and_does_not_become_the_new_holders_credit(): void
    {
        $this->travelTo('2027-01-10');
        $this->reading('2026-12-31', 1220, 'estimated');
        $this->bill('2026-12', '2026-12-28', 1200, 1220);

        $data = ['handover_date' => '2027-01-10', 'reading_value' => 1210];
        $this->handOver([...$data, 'confirm' => false])
            ->assertInertia(fn ($page) => $page->where('preview.over_billed_units', 10)->where('preview.final_bill', null));
        $this->handOver($data)->assertSessionHasNoErrors();

        $this->reading('2027-01-27', 1215);
        $bill = app(BillingService::class)->generateForAccount($this->meter->refresh()->account, '2027-01');
        $this->assertEquals(1500, $bill->total_amount);
    }

    public function test_wrong_readings_and_already_billed_dates_are_refused(): void
    {
        $this->handOver(['reading_value' => 1199])->assertSessionHasErrors('reading_value');

        $this->travelTo('2026-12-30');
        $this->reading('2026-12-27', 1215);
        $this->bill('2026-12', '2026-12-28', 1200, 1215);
        $this->handOver()->assertSessionHasErrors('later_bill');
        $this->assertSame(0, MeterHandover::count());
    }

    public function test_the_meter_goes_back_to_the_owner_when_the_tenant_leaves(): void
    {
        $this->handOver()->assertSessionHasNoErrors();
        $tenant = $this->meter->refresh()->account;

        $this->travelTo('2026-12-20');
        $this->handOver(['handover_date' => '2026-12-20', 'reading_value' => 1210, 'to_account_id' => $this->old->id, 'name' => null])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->old->id, $this->meter->refresh()->account_id);
        $this->assertSame('active', $this->old->refresh()->status);
        $this->assertSame(1200.0, $tenant->ledgerBalance());

        $this->actingAs($this->admin)->get(route('meters.show', $this->meter))
            ->assertInertia(fn ($page) => $page->has('holders', 3)->where('holders.1.account.name', 'John'));
    }

    public function test_the_old_holder_can_still_pay_and_then_gets_a_clearance_letter(): void
    {
        $this->handOver();
        $this->actingAs($this->admin)->get(route('accounts.clearance', $this->old))->assertSessionHas('error');

        $this->get(route('payments.create'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('accounts', fn ($accounts) => collect($accounts)->contains('id', $this->old->id)));
        $this->post(route('payments.store'), ['account_id' => $this->old->id])->assertSessionDoesntHaveErrors('account_id');
        $this->pay('2026-12-12', 6300);

        $this->get(route('accounts.clearance', $this->old))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_final_bill_goes_to_the_old_holders_extra_recipients_and_not_the_new_holders(): void
    {
        Event::swap(Event::getFacadeRoot()->dispatcher); // use the real listener here
        Mail::fake();
        $this->old->update(['extra_emails' => ['company@example.com']]);

        $this->handOver()->assertSessionHasNoErrors();
        Mail::assertSentCount(2);
        Mail::assertSent(BillingStatement::class, fn ($mail) => $mail->hasTo('mary@example.com'));
        Mail::assertSent(BillingStatement::class, fn ($mail) => $mail->hasTo('company@example.com'));

        $this->reading('2026-12-27', 1215);
        $bill = app(BillingService::class)->generateForAccount($this->meter->refresh()->account, '2026-12');
        $this->assertEquals(2700, $bill->total_amount);
        Mail::assertSentCount(3);
        Mail::assertSent(BillingStatement::class, fn ($mail) => $mail->hasTo('john@example.com'));
    }

    public function test_app_users_only_see_their_own_side_of_a_handover(): void
    {
        $mary = $this->meter->resident;
        $this->handOver();
        $john = $this->meter->refresh()->resident;

        $this->assertSame([$this->old->id], $mary->accountIds());
        $this->assertSame([$this->meter->account_id], $john->accountIds());
    }

    /** Mary owed November (4,500). The account was renamed to John on 5 December; John paid 3,000 on 2 January. */
    private function renamedAccount(): Payment
    {
        $this->travelTo('2026-12-05 09:00');
        $this->old->update(['name' => 'John', 'email' => 'john@example.com']);
        $this->reading('2026-12-27', 1210);
        $this->travelTo('2026-12-28 18:00');
        $this->bill('2026-12', '2026-12-28 18:00', 1200, 1210); // 3,000
        $this->travelTo('2027-01-02 09:00');

        return $this->pay('2027-01-02', 3000);
    }

    private function repair(array $data = [])
    {
        $change = app(AccountSplitService::class)->pendingNameChanges($this->old->id)->first();

        return $this->actingAs($this->admin)->post(route('accounts.repair', $this->old), [
            'change_date' => '2026-12-05', 'across' => 'new', 'audit_id' => $change?->id, 'confirm' => true,
            'old' => ['name' => 'Mary', 'email' => 'mary@example.com'],
            'new' => ['name' => 'John', 'email' => 'john@example.com'], ...$data,
        ]);
    }

    public function test_repair_gives_each_person_their_own_bills_and_payments(): void
    {
        $payment = $this->renamedAccount();
        $this->actingAs($this->admin)->get(route('accounts.repairs'))
            ->assertInertia(fn ($page) => $page->has('changes', 1)->where('changes.0.old_name', 'Mary'));
        $this->get(route('accounts.repair.create', $this->old))
            ->assertInertia(fn ($page) => $page->where('oldHolder.email', 'mary@example.com')
                ->where('newHolder.name', 'John')->where('changeDate', '2026-12-05')->where('acrossBill.period', 'December 2026'));

        $this->repair(['payment_ids' => [$payment->id], 'confirm' => false])
            ->assertInertia(fn ($page) => $page->where('preview.before', 4500)
                ->where('preview.old.balance', 4500)->where('preview.new.balance', 0));
        $this->assertSame('John', $this->old->refresh()->name);

        $this->repair(['payment_ids' => [$payment->id]])->assertSessionHasNoErrors();

        $new = $this->meter->refresh()->account;
        $this->assertSame('Mary', $this->old->refresh()->name);
        $this->assertSame(4500.0, $this->old->ledgerBalance());
        $this->assertSame(0.0, $new->ledgerBalance());
        // John's 3,000 had cleared part of Mary's November bill; now it pays John's December bill.
        $this->assertEquals(4500, $this->old->billings()->sole()->amount_due);
        $this->assertSame('paid', $new->billings()->sole()->status);
        $this->assertCount(0, app(AccountSplitService::class)->pendingNameChanges());
    }

    public function test_repair_can_split_the_month_of_the_change(): void
    {
        $this->renamedAccount();

        // By reading: 4 of the 10 units were Mary's. Nobody marked the payment as John's, so it stays with Mary.
        $this->repair(['across' => 'split', 'reading_value' => 1204])->assertSessionHasNoErrors();

        $new = $this->meter->refresh()->account;
        $this->assertSame(1800.0, $new->ledgerBalance());
        $this->assertSame(4500.0 + 1200 - 3000, $this->old->ledgerBalance());
        $this->assertEquals($this->old->ledgerBalance(), $this->old->billings()->sum('amount_due'));
    }

    public function test_repair_can_split_by_days(): void
    {
        $this->renamedAccount();
        $this->repair(['across' => 'split', 'change_date' => '2026-12-13'])->assertSessionHasNoErrors();

        $this->assertSame(1500.0, $this->meter->refresh()->account->ledgerBalance()); // 15 of 30 days
    }

    public function test_repair_before_the_month_is_billed_uses_the_reading_for_both_people(): void
    {
        $this->travelTo('2026-12-05 09:00');
        $this->old->update(['name' => 'John', 'email' => 'john@example.com']);
        $this->travelTo('2026-12-12 09:00');

        $this->repair(['reading_value' => 1204])->assertSessionHasNoErrors();

        $this->assertSame(4500.0 + 1200, $this->old->refresh()->ledgerBalance());
        $this->reading('2026-12-27', 1210);
        $bill = app(BillingService::class)->generateForAccount($this->meter->refresh()->account, '2026-12');
        $this->assertEquals(1800, $bill->total_amount);
    }

    public function test_spelling_fixes_can_be_dismissed_and_other_staff_cannot_repair(): void
    {
        $this->old->update(['name' => 'Mary W.']);
        $change = app(AccountSplitService::class)->pendingNameChanges()->sole();

        $clerk = User::factory()->create();
        $clerk->givePermissionTo(['manage-bills', 'process-payments']);
        $this->actingAs($clerk)->get(route('accounts.repairs'))->assertForbidden();
        $this->post(route('accounts.repair', $this->old))->assertForbidden();
        $this->post(route('meters.handover', $this->meter))->assertForbidden();

        $this->actingAs($this->admin)->post(route('accounts.repairs.dismiss', $change->id));
        $this->assertCount(0, app(AccountSplitService::class)->pendingNameChanges());
    }
}
