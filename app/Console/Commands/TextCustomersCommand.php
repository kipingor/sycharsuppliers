<?php

namespace App\Console\Commands;

use App\Models\Account;
use App\Models\Billing;
use App\Services\Billing\AccountStatementGenerator;
use App\Services\Billing\StatementGenerator;
use App\Services\Payment\PaystackService;
use App\Services\TextMessenger;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Sends the month's bills or account statements by SMS and WhatsApp.
 * Safe to run again: whoever already got the message on a channel is skipped.
 */
class TextCustomersCommand extends Command
{
    protected $signature = 'billing:text
                            {type : bills or statements}
                            {--period= : Month (YYYY-MM). Defaults to this month for bills, last month for statements}
                            {--account= : Only this account ID}
                            {--dry-run : List the numbers and messages without sending}';

    protected $description = 'Send bills or statements to customers by SMS and WhatsApp';

    public function handle(TextMessenger $messenger, StatementGenerator $bills, AccountStatementGenerator $statements): int
    {
        $type = $this->argument('type');
        $period = $this->option('period')
            ?? ($type === 'bills' ? now() : now()->subMonthNoOverflow())->format('Y-m');

        if (! in_array($type, ['bills', 'statements'], true) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            $this->error('Use: billing:text bills|statements --period=YYYY-MM');

            return self::FAILURE;
        }

        $channels = $messenger->channels();
        if (! $channels && ! $this->option('dry-run')) {
            $this->warn('SMS and WhatsApp are both off, so nothing was sent.');

            return self::SUCCESS;
        }

        $messages = $type === 'bills' ? $this->bills($period, $bills) : $this->statements($period, $statements);
        $counts = ['sent' => 0, 'failed' => 0, 'no_valid_phone' => 0];
        $preview = [];

        foreach ($messages as $message) {
            $account = $message['account'];
            $phone = $messenger->normalizePhone($account->phone);

            if ($this->option('dry-run')) {
                $preview[] = [$account->account_number, $account->name, $phone ?? "NOT VALID: {$account->phone}", $message['sms']];

                continue;
            }

            if (! $phone) {
                $counts['no_valid_phone']++;
                Log::warning('No valid phone number to text', ['account_id' => $account->id, 'type' => $type]);

                continue;
            }

            foreach ($channels as $channel) {
                // shortcut: "already sent" lives in the cache, like the statement emails; clearing it can resend a month.
                $key = "text_sent:{$channel}:{$type}:{$message['id']}:{$period}";
                if (cache()->has($key)) {
                    continue;
                }

                // One failing customer or channel must not stop the rest of the run.
                try {
                    $channel === 'sms'
                        ? $messenger->sendSms($phone, $message['sms'])
                        : $messenger->sendWhatsApp(
                            $phone,
                            config("services.whatsapp.templates.{$type}"),
                            $message['params'],
                            ($message['pdf'])(),
                            $message['filename']
                        );

                    cache()->put($key, true, now()->addMonths(3));
                    $counts['sent']++;
                } catch (\Throwable $e) {
                    $counts['failed']++;
                    Log::error('Customer text failed', [
                        'account_id' => $account->id,
                        'channel' => $channel,
                        'type' => $type,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        if ($this->option('dry-run')) {
            $this->table(['Account', 'Name', 'Phone', 'Message'], $preview);
            $this->info('Dry run: nothing was sent.');

            return self::SUCCESS;
        }

        Log::info('Customer texts run finished', ['type' => $type, 'period' => $period] + $counts);
        $this->info("Sent: {$counts['sent']}, failed: {$counts['failed']}, no valid phone: {$counts['no_valid_phone']}");

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function bills(string $period, StatementGenerator $generator): \Generator
    {
        $bills = Billing::with(['account', 'allocations.payment', 'directPayments', 'creditNotes'])
            ->whereHas('account')
            ->where('billing_period', $period)
            ->whereNotIn('status', ['paid', 'voided', 'written_off'])
            ->when($this->option('account'), fn ($q, $id) => $q->where('account_id', $id))
            ->lazyById();

        $payBill = (string) config('billing.company.paybill_number');
        $payAccount = (string) config('billing.company.bank_account_number');

        foreach ($bills as $bill) {
            // What is left after payments and credit notes; amount_due ignores credit notes.
            if ($bill->balance <= 0) {
                continue;
            }

            $month = $bill->getFormattedPeriod();
            $amount = 'KES '.number_format($bill->balance, 2);
            $due = $bill->due_date->format('d M Y');
            $payUrl = app(PaystackService::class)->payUrl($bill);

            yield [
                'id' => $bill->id,
                'account' => $bill->account,
                'sms' => "{$this->company()}: Water bill for {$bill->account->account_number}, {$month}: {$amount}, due {$due}. "
                    ."PayBill {$payBill} Account {$payAccount}.".($payUrl ? " Pay online: {$payUrl}" : ''),
                // Always seven, because the approved template has a fixed number of values.
                'params' => [$bill->account->name, $month, $amount, $due, $payBill, $payAccount, PaystackService::link($bill)],
                'pdf' => fn () => $generator->generateBillStatement($bill)->output(),
                'filename' => "bill_{$period}_{$bill->id}.pdf",
            ];
        }
    }

    private function statements(string $period, AccountStatementGenerator $generator): \Generator
    {
        $start = Carbon::createFromFormat('!Y-m', $period);
        $range = [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];

        $accounts = Account::receivesStatements()
            ->when($this->option('account'), fn ($q, $id) => $q->whereKey($id))
            ->lazyById();

        foreach ($accounts as $account) {
            $data = $generator->buildData($account, ...$range);
            $money = fn (float $value) => 'KES '.number_format(abs($value), 2);
            $balance = $money($data['closing_balance']).($data['closing_balance'] < 0 ? ' in credit' : '');

            yield [
                'id' => $account->id,
                'account' => $account,
                'sms' => "{$this->company()}: Statement for {$account->account_number}, {$start->format('F Y')}. "
                    ."Billed {$money($data['total_billed'])}, paid {$money($data['total_paid'])}. "
                    ."Balance on {$data['period']['end']}: {$balance}.",
                'params' => [$account->name, $start->format('F Y'), $data['period']['end'], $balance],
                'pdf' => fn () => $generator->generatePdf($account, ...$range)->output(),
                'filename' => "statement_{$period}_{$account->id}.pdf",
            ];
        }
    }

    private function company(): string
    {
        return config('app.company_name') ?: config('app.name');
    }
}
