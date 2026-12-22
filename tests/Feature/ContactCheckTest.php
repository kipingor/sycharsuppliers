<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\EmailLog;
use App\Models\Meter;
use App\Models\Resident;
use App\Models\User;
use App\Services\ContactChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactCheckTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role = 'admin'): User
    {
        return User::factory()->create(['email_verified_at' => now()])->assignRole($role);
    }

    private function account(array $attributes = []): Account
    {
        return Account::factory()->create($attributes + ['phone' => '0722 418 305', 'email' => 'wanjiru@gmail.com']);
    }

    private function linkedResident(Account $account, array $attributes): Resident
    {
        $resident = Resident::factory()->create($attributes);
        // Not the meter factory: it always creates an extra account and resident of its own.
        Meter::create([
            'account_id' => $account->id, 'resident_id' => $resident->id, 'meter_number' => "MTR-{$resident->id}",
            'meter_name' => 'House', 'location' => 'Estate', 'type' => 'water', 'meter_type' => 'individual', 'status' => 'active',
        ]);

        return $resident;
    }

    public function test_it_grades_phone_numbers(): void
    {
        $level = fn (?string $phone) => app(ContactChecker::class)->checkPhone($phone)['level'] ?? null;

        foreach (['0722418305', '+254 722 418 305', '0110 418 305', '722418305'] as $phone) {
            $this->assertNull($level($phone), $phone);
        }
        foreach (['254312345098', '254912345098', '12345', '0700000000', '0712345678'] as $phone) {
            $this->assertSame('fake', $level($phone), $phone);
        }
        $this->assertSame('check', $level('254722418305'));
        $this->assertSame('missing', $level(''));
        $this->assertSame('missing', $level(null));
    }

    public function test_it_grades_emails(): void
    {
        $level = fn (?string $email) => app(ContactChecker::class)->checkEmail($email)['level'] ?? null;

        foreach (['wanjiru@gmail.com', 'a@ymail.com', 'accounts@acme.co.ke', 'test.driver@acme.co.ke'] as $email) {
            $this->assertNull($level($email), $email);
        }
        foreach (['not-an-email', 'john@example.com', 'noemail@gmail.com', 'test1@yahoo.com', 'a@b.test'] as $email) {
            $this->assertSame('fake', $level($email), $email);
        }
        foreach (['wanjiru@gmial.com', 'wanjiru@yahoo.co', 'info@sycharsuppliers.com'] as $email) {
            $this->assertSame('check', $level($email), $email);
        }
        $this->assertSame('missing', $level(null));
    }

    public function test_the_page_lists_only_problem_contacts_and_not_the_same_one_twice(): void
    {
        $this->account();
        $fake = $this->account(['phone' => '254312345098', 'email' => 'otieno@gmail.com']);
        $this->linkedResident($fake, ['phone' => '254312345098', 'email' => 'otieno@gmail.com']);
        $other = $this->linkedResident($fake, ['phone' => '254512345098', 'email' => 'achieng@gmail.com']);

        $rows = app(ContactChecker::class)->rows();

        $this->assertSame(
            [['account', $fake->id], ['resident', $other->id]],
            $rows->map(fn ($row) => [$row['type'], $row['id']])->all()
        );
    }

    public function test_a_bounced_email_is_listed_until_a_later_one_is_delivered(): void
    {
        $this->account(['email' => 'Kamau@gmail.com']);
        $log = fn (string $status) => EmailLog::create([
            'direction' => 'outbound', 'from_email' => 'a@b.co', 'recipient_email' => 'kamau@gmail.com',
            'subject' => 'Bill', 'body' => 'x', 'status' => $status,
        ]);

        $log(EmailLog::STATUS_BOUNCED);
        $this->assertSame('fake', app(ContactChecker::class)->rows()[0]['issues'][0]['level']);

        $log(EmailLog::STATUS_DELIVERED);
        $this->assertCount(0, app(ContactChecker::class)->rows());
    }

    public function test_fixing_an_account_also_fixes_its_resident_and_clears_the_list(): void
    {
        $account = $this->account(['phone' => '254312345098']);
        $resident = $this->linkedResident($account, ['phone' => '254312345098', 'email' => 'wanjiru@gmail.com']);

        $this->actingAs($this->staff())
            ->put(route('contact-check.account', $account), ['phone' => '254733418305', 'email' => 'wanjiru@gmail.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('254733418305', $account->fresh()->phone);
        $this->assertSame('254733418305', $resident->fresh()->phone);
        // Typed in by staff, so the import's number format is not questioned again.
        $this->assertCount(0, app(ContactChecker::class)->rows());
    }

    public function test_a_resident_keeps_its_contact_when_another_resident_has_the_new_one(): void
    {
        $account = $this->account(['phone' => '254312345098']);
        $resident = $this->linkedResident($account, ['phone' => '254312345098']);
        Resident::factory()->create(['phone' => '0733418305']);

        $this->actingAs($this->staff())
            ->put(route('contact-check.account', $account), ['phone' => '0733418305', 'email' => 'wanjiru@gmail.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('0733418305', $account->fresh()->phone);
        $this->assertSame('254312345098', $resident->fresh()->phone);
    }

    public function test_a_fake_contact_can_be_cleared(): void
    {
        $account = $this->account(['phone' => '254312345098']);
        $resident = $this->linkedResident($account, ['phone' => '254312345098', 'email' => 'otieno@gmail.com']);

        $this->actingAs($this->staff())
            ->put(route('contact-check.account', $account), ['phone' => '', 'email' => 'wanjiru@gmail.com'])
            ->assertSessionHasNoErrors();

        $this->assertNull($account->fresh()->phone);
        $this->assertNull($resident->fresh()->phone);
    }

    public function test_a_new_fake_is_refused_but_an_untouched_one_does_not_block_the_other_field(): void
    {
        $account = $this->account(['phone' => '254312345098', 'email' => 'noemail@gmail.com']);
        $this->actingAs($this->staff());

        $this->put(route('contact-check.account', $account), ['phone' => '254412345098', 'email' => 'noemail@gmail.com'])
            ->assertSessionHasErrors('phone');
        $this->put(route('contact-check.account', $account), ['phone' => '0733418305', 'email' => 'noemail@gmail.com'])
            ->assertSessionHasNoErrors();

        $this->assertSame('0733418305', $account->fresh()->phone);
    }

    public function test_a_resident_cannot_take_another_residents_phone(): void
    {
        Resident::factory()->create(['phone' => '0733418305']);
        $resident = Resident::factory()->create(['phone' => '254312345098', 'email' => 'otieno@gmail.com']);

        $this->actingAs($this->staff())
            ->put(route('contact-check.resident', $resident), ['phone' => '0733418305', 'email' => 'otieno@gmail.com'])
            ->assertSessionHasErrors('phone');
    }

    public function test_a_number_marked_right_is_not_listed_again(): void
    {
        $this->account(['phone' => '254722418305']);
        $this->assertCount(1, app(ContactChecker::class)->rows());

        $this->actingAs($this->staff('accountant'))
            ->post(route('contact-check.confirm'), ['value' => '254722418305'])
            ->assertSessionHasNoErrors();

        $this->assertCount(0, app(ContactChecker::class)->rows());
    }

    public function test_only_staff_who_can_edit_accounts_get_in(): void
    {
        $account = $this->account();

        $this->actingAs($this->staff('accountant'))->get(route('contact-check.index'))->assertOk();

        $this->actingAs($this->staff('field_officer'));
        $this->get(route('contact-check.index'))->assertForbidden();
        $this->post(route('contact-check.confirm'), ['value' => 'x'])->assertForbidden();
        $this->put(route('contact-check.account', $account), [])->assertForbidden();
    }
}
