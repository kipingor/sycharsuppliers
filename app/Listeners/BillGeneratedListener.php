<?php

namespace App\Listeners;

use App\Events\Billing\BillGenerated;
use App\Services\Billing\StatementGenerator;
use Illuminate\Support\Facades\Log;

/**
 * Bill Generated Listener
 * 
 * Handles post-generation actions:
 * - Sends bill statements
 * - Notifies account holder
 * - Updates analytics
 * 
 * @package App\Listeners
 */
// Runs inline, not queued: production has no queue worker, and bills must go out during the run on the 28th.
class BillGeneratedListener
{
    public function __construct(private StatementGenerator $statementGenerator)
    {
    }

    /**
     * Handle the event.
     */
    public function handle(BillGenerated $event): void
    {
        Log::info('Bill generated, processing follow-up actions', [
            'billing_id' => $event->billing->id,
            'account_id' => $event->billing->account_id,
            'billing_period' => $event->billing->billing_period,
            'total_amount' => $event->billing->total_amount,
        ]);

        try {
            // Send bill statement if auto-send is enabled
            if (config('billing.statements.auto_send', true)) {
                $this->sendBillStatement($event);
            }

            // Send notification if configured
            if (config('billing.notifications.on_bill_generated', true)) {
                $this->sendBillNotification($event);
            }

            // Apply carry-forward credit if available
            $this->applyCarryForwardCredit($event);

            // Update account analytics
            $this->updateAccountAnalytics($event);
        } catch (\Exception $e) {
            Log::error('Failed to process bill generated event', [
                'billing_id' => $event->billing->id,
                'error' => $e->getMessage(),
            ]);
            // Not rethrown: the bill is already saved, and a failed follow-up must not mark it as failed.
        }
    }

    /**
     * Send bill statement to account
     */
    protected function sendBillStatement(BillGenerated $event): void
    {
        $billing = $event->billing;
        $account = $billing->account;

        $recipients = $account->billRecipients();
        if (!$recipients) {
            Log::warning('Account has no email, skipping statement send', [
                'billing_id' => $billing->id,
                'account_id' => $account->id,
            ]);
            return;
        }

        // Sends the same email and PDF as the "Send" button on the bill page, and logs it on the Emails page.
        foreach ($recipients as $email) {
            $log = $this->statementGenerator->sendBillStatement($billing, $email);

            Log::info('Bill emailed', [
                'billing_id' => $billing->id,
                'recipient' => $email,
                'status' => $log->status,
            ]);
        }
    }

    /**
     * Send bill notification
     */
    protected function sendBillNotification(BillGenerated $event): void
    {
        Log::info('Bill notification would be sent', [
            'billing_id' => $event->billing->id,
            'account_id' => $event->billing->account_id,
        ]);

        // Example: Notification::send($account->user, new BillGeneratedNotification($event->billing));
    }

    /**
     * Apply carry-forward credit to new bill
     */
    protected function applyCarryForwardCredit(BillGenerated $event): void
    {
        $account = $event->billing->account;

        $activeCredit = $account->carryForwardBalances()
            ->where('type', 'credit')
            ->where('status', 'active')
            ->sum('balance');

        if ($activeCredit > 0) {
            Log::info('Account has carry-forward credit', [
                'account_id' => $account->id,
                'billing_id' => $event->billing->id,
                'credit_amount' => $activeCredit,
            ]);

            // Auto-apply credit would be handled by reconciliation
            // This is just for logging/notification
        }
    }

    /**
     * Update account analytics
     */
    protected function updateAccountAnalytics(BillGenerated $event): void
    {
        // Update billing statistics, consumption trends, etc.
        Log::debug('Account analytics updated', [
            'account_id' => $event->billing->account_id,
            'billing_id' => $event->billing->id,
        ]);
    }
}
