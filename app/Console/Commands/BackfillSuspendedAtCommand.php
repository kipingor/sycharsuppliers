<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Models\Audit;
use Illuminate\Console\Command;

/**
 * One-time fix: suspended accounts with no suspended_at are treated as recently
 * suspended by the statement run, so they keep getting statements. This sets the
 * date from the audit log, or from updated_at when the log has no record.
 */
class BackfillSuspendedAtCommand extends Command
{
    protected $signature = 'accounts:backfill-suspended-at';

    protected $description = 'Preview, then set suspended_at on suspended accounts that have none';

    public function handle(): int
    {
        $accounts = Account::where('status', 'suspended')->whereNull('suspended_at')->get();

        if ($accounts->isEmpty()) {
            $this->info('Every suspended account already has a suspension date.');
            return self::SUCCESS;
        }

        $rows = $accounts->map(function (Account $account) {
            $fromAudit = Audit::where('auditable_type', Account::class)
                ->where('auditable_id', $account->id)
                ->where('new_values', 'like', '%"status":"suspended"%')
                ->max('created_at');

            return [
                'account' => $account,
                'date' => $fromAudit ?? $account->updated_at,
                'source' => $fromAudit ? 'audit log' : 'last update (check this)',
            ];
        });

        $this->table(
            ['ID', 'Account', 'Name', 'Suspended at', 'Source'],
            $rows->map(fn ($r) => [
                $r['account']->id,
                $r['account']->account_number,
                $r['account']->name,
                (string) $r['date'],
                $r['source'],
            ])
        );

        if (! $this->confirm("Set these {$rows->count()} suspension dates?")) {
            $this->info('Nothing changed.');
            return self::SUCCESS;
        }

        foreach ($rows as $r) {
            // toBase() keeps updated_at as it is, so later runs still see the same fallback date.
            Account::whereKey($r['account']->id)->toBase()->update(['suspended_at' => $r['date']]);
        }

        $this->info("Updated {$rows->count()} accounts.");
        return self::SUCCESS;
    }
}
