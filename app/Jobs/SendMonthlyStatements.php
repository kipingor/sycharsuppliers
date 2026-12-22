<?php

namespace App\Jobs;

use App\Mail\AccountStatement;
use App\Models\Account;
use App\Services\Billing\AccountStatementGenerator;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Emails last month's statement to everyone who gets the bills of an active account,
 * or of an account suspended within the last two months.
 * Scheduled for the 5th, so payments made after the 28th's bills are shown.
 */
class SendMonthlyStatements implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(AccountStatementGenerator $generator): void
    {
        $month = now()->subMonthNoOverflow();
        $start = $month->copy()->startOfMonth()->toDateString();
        $end   = $month->copy()->endOfMonth()->toDateString();
        $sent = 0;
        $failed = 0;

        Account::query()
            ->where(fn ($q) => $q->where('status', 'active')
                // Suspended accounts still owe money, until two months into the suspension.
                // No suspended_at (older records) means we can't tell, so they still get one.
                ->orWhere(fn ($q) => $q->where('status', 'suspended')
                    ->where(fn ($q) => $q->whereNull('suspended_at')
                        ->orWhere('suspended_at', '>=', now()->subMonthsNoOverflow(2)))))
            ->each(function (Account $account) use ($generator, $start, $end, $month, &$sent, &$failed) {
                foreach ($account->billRecipients() as $email) {
                    if ($this->alreadySent($account, $email, $month)) {
                        continue;
                    }

                    // One failing recipient must not stop the rest of the run.
                    try {
                        $pdf  = $generator->generatePdf($account, $start, $end)->output();
                        $data = $generator->buildData($account, $start, $end);

                        Mail::to($email)->send(new AccountStatement($pdf, $account, $data));

                        $this->markAsSent($account, $email, $month);
                        $sent++;
                    } catch (\Throwable $e) {
                        $failed++;
                        Log::error('Monthly statement failed', [
                            'account_id' => $account->id,
                            'recipient' => $email,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        // Re-running the job is safe: recipients already sent this month are skipped.
        Log::info('Monthly statements run finished', [
            'month' => $month->format('Y-m'),
            'sent' => $sent,
            'failed' => $failed,
        ]);
    }

    // shortcut: "already sent" lives in the cache, so clearing it can resend a month; move to a DB column if that bites.
    protected function alreadySent(Account $account, string $email, Carbon $month): bool
    {
        return cache()->has($this->cacheKey($account, $email, $month));
    }

    protected function markAsSent(Account $account, string $email, Carbon $month): void
    {
        cache()->put($this->cacheKey($account, $email, $month), true, now()->addMonths(3));
    }

    protected function cacheKey(Account $account, string $email, Carbon $month): string
    {
        return sprintf('statement_sent:%s:%s:%s', $account->id, $email, $month->format('Y-m'));
    }
}
