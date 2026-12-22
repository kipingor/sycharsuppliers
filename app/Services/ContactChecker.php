<?php

namespace App\Services;

use App\Models\Account;
use App\Models\EmailLog;
use App\Models\Resident;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds customer phone numbers and emails that are fake, wrong or missing.
 *
 * The old data import (MigrateOldData) replaced missing, short and duplicate phone
 * numbers with "254" plus nine random digits. Most of those are not possible mobile
 * numbers; the rest look real, so staff have to check them. It never made up emails.
 */
class ContactChecker
{
    private const PLACEHOLDER_NAMES = '/^(test(ing)?|no[._-]?(e?mail|reply)|none|null|na|n\.a|nil|dummy|fake|sample|example|unknown|customer|client|resident|tenant|user|abc|xyz|asdf|x+)[._-]?\d*$/';

    private const PLACEHOLDER_DOMAINS = '/^(example\.\w+|test\.com|domain\.com|localhost|.+\.(test|example|invalid|local|localhost))$/';

    private const MAIL_PROVIDERS = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'icloud.com'];

    // Real providers that are only a letter or two away from the ones above.
    private const LOOKALIKE_PROVIDERS = ['ymail.com', 'mail.com', 'email.com', 'gmx.com'];

    /**
     * Accounts and residents with a contact to look at. A resident is left out when the
     * same value is already listed on their account, because fixing the account fixes both.
     */
    public function rows(): Collection
    {
        $accounts = Account::orderBy('name')->get(['id', 'account_number', 'name', 'status', 'email', 'phone']);
        $residents = Resident::with('meters.account')->orderBy('name')->get();

        $confirmed = DB::table('confirmed_contacts')->pluck('value')->flip();
        $bounced = $this->bouncedEmails();
        $uses = collect(['email', 'phone'])->mapWithKeys(fn ($field) => [
            $field => $accounts->pluck($field)->filter()->map(fn ($value) => $this->key($value))->countBy(),
        ]);

        $issuesFor = function (string $field, ?string $value) use ($confirmed, $bounced, $uses) {
            $key = $this->key($value);

            if ($field === 'email' && $bounced->has($key)) {
                return ['confirmable' => false] + $this->issue($field, 'fake', 'The last email sent here bounced');
            }
            if ($key !== '' && $confirmed->has($key)) {
                return null;
            }

            $issue = $field === 'email' ? $this->checkEmail($value) : $this->checkPhone($value);
            $count = $uses[$field][$key] ?? 0;

            return $issue ?? ($count >= 3 ? $this->issue($field, 'check', "Used on {$count} accounts") : null);
        };

        $accountRows = $accounts->map(fn (Account $account) => [
            'type' => 'account',
            'id' => $account->id,
            'name' => $account->name,
            'reference' => $account->account_number,
            'status' => $account->status,
            'email' => $account->email,
            'phone' => $account->phone,
            'issues' => array_values(array_filter([
                $issuesFor('phone', $account->phone),
                $issuesFor('email', $account->email),
            ])),
        ]);

        $residentRows = $residents->map(function (Resident $resident) use ($issuesFor) {
            $linked = $resident->meters->pluck('account')->filter();
            $issues = array_filter(['phone', 'email'], fn ($field) => ! $linked->contains(
                fn (Account $account) => $this->key($account->$field) === $this->key($resident->$field)
            ));

            return [
                'type' => 'resident',
                'id' => $resident->id,
                'name' => $resident->name,
                'reference' => $linked->pluck('account_number')->unique()->join(', ') ?: null,
                'status' => $resident->status ? 'active' : 'inactive',
                'email' => $resident->email,
                'phone' => $resident->phone,
                'issues' => array_values(array_filter(
                    array_map(fn ($field) => $issuesFor($field, $resident->$field), $issues)
                )),
            ];
        });

        return $accountRows->concat($residentRows)->filter(fn ($row) => $row['issues'] !== [])->values();
    }

    /** @return array{field: string, level: string, reason: string, confirmable: bool}|null */
    public function checkPhone(?string $phone): ?array
    {
        if (blank($phone)) {
            return $this->issue('phone', 'missing', 'No phone number');
        }

        // Same rule as TextMessenger::normalizePhone, which decides who can be texted.
        $digits = preg_replace('/\D+/', '', $phone);
        $mobile = preg_replace('/^(?:254)?0?(?=[17]\d{8}$)/', '254', $digits);

        if (! preg_match('/^254[17]\d{8}$/', $mobile)) {
            return $this->issue('phone', 'fake', preg_match('/^254[1-9]\d{8}$/', $phone)
                ? 'Not a mobile number, probably made up by the old import'
                : 'Not a Kenyan mobile number');
        }
        if (preg_match('/(\d)\1{6}|12345678/', $mobile)) {
            return $this->issue('phone', 'fake', 'Looks like a placeholder number');
        }

        return preg_match('/^254\d{9}$/', $phone)
            ? $this->issue('phone', 'check', 'Could be made up: the old import saved its random numbers in this format')
            : null;
    }

    /** @return array{field: string, level: string, reason: string, confirmable: bool}|null */
    public function checkEmail(?string $email): ?array
    {
        if (blank($email)) {
            return $this->issue('email', 'missing', 'No email address');
        }

        $email = $this->key($email);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->issue('email', 'fake', 'Not a valid email address');
        }

        [$name, $domain] = explode('@', $email);
        if (preg_match(self::PLACEHOLDER_NAMES, $name) || preg_match(self::PLACEHOLDER_DOMAINS, $domain)) {
            return $this->issue('email', 'fake', 'Looks like a placeholder address');
        }
        if ($domain === config('mail.company_domain')) {
            return $this->issue('email', 'check', 'This is a company address, not the customer\'s');
        }
        if (! in_array($domain, [...self::MAIL_PROVIDERS, ...self::LOOKALIKE_PROVIDERS], true)) {
            foreach (self::MAIL_PROVIDERS as $provider) {
                if (levenshtein($domain, $provider) <= 2) {
                    return $this->issue('email', 'check', "Possible typing mistake for {$provider}");
                }
            }
        }

        return null;
    }

    /** Remember that staff checked this value, so it is not flagged again. */
    public function confirm(string $value, ?int $userId): void
    {
        DB::table('confirmed_contacts')->insertOrIgnore([
            'value' => $this->key($value),
            'confirmed_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Addresses whose latest known delivery result is a bounce. */
    private function bouncedEmails(): Collection
    {
        $latest = EmailLog::outbound()
            ->whereIn('status', [
                EmailLog::STATUS_BOUNCED,
                EmailLog::STATUS_DELIVERED,
                EmailLog::STATUS_OPENED,
                EmailLog::STATUS_CLICKED,
            ])
            ->groupBy('recipient_email')
            ->selectRaw('MAX(id)');

        return EmailLog::whereIn('id', $latest)
            ->where('status', EmailLog::STATUS_BOUNCED)
            ->pluck('recipient_email')
            ->mapWithKeys(fn ($email) => [$this->key($email) => true]);
    }

    private function key(?string $value): string
    {
        return strtolower(trim((string) $value));
    }

    private function issue(string $field, string $level, string $reason): array
    {
        return compact('field', 'level', 'reason') + ['confirmable' => $level !== 'missing'];
    }
}
