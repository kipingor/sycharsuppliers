<?php

namespace App\Services\Payment;

use App\Models\Billing;
use App\Models\Payment;
use App\Services\Billing\PaymentReconciliationService;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Pay links on bills, through Paystack's hosted checkout (M-Pesa, Airtel Money, cards, bank).
 * No payment is stored until Paystack confirms it, because statements count every stored payment.
 */
class PaystackService
{
    public function __construct(private PaymentReconciliationService $reconciliation) {}

    /** Has a key. A test key does not count in production: its pretend payments would settle real bills. */
    public function ready(): bool
    {
        $key = (string) config('services.paystack.secret_key');

        return $key !== '' && ! (app()->isProduction() && ! str_starts_with($key, 'sk_live_'));
    }

    /** The link to show on a bill, or null when there is nothing to pay or Paystack is off. */
    public function payUrl(Billing $bill): ?string
    {
        return $this->ready() && $this->isPayable($bill) ? self::link($bill) : null;
    }

    /** Short enough for an SMS, unlike Laravel's signed URLs. */
    public static function link(Billing $bill): string
    {
        return route('pay.bill', ['billing' => $bill->id, 'code' => self::code($bill)]);
    }

    public static function code(Billing $bill): string
    {
        return substr(hash_hmac('sha256', "pay-bill:{$bill->id}", config('app.key')), 0, 16);
    }

    public function isPayable(Billing $bill): bool
    {
        return in_array($bill->status, ['pending', 'partially_paid', 'overdue'], true) && $bill->balance > 0;
    }

    /** Start a checkout for what is left on the bill and return Paystack's payment page. */
    public function checkoutUrl(Billing $bill): string
    {
        // Paystack requires an email, and some accounts have none or an invalid one.
        $email = $bill->account?->billRecipients()[0] ?? '';

        return $this->http()->post('/transaction/initialize', [
            'email' => filter_var($email, FILTER_VALIDATE_EMAIL) ?: config('mail.from.address'),
            'amount' => (int) ceil($bill->balance) * 100, // in cents; M-Pesa takes whole shillings only
            'currency' => 'KES',
            'reference' => "bill-{$bill->id}-".Str::lower(Str::random(12)),
            'callback_url' => route('pay.return'),
            'metadata' => ['billing_id' => $bill->id, 'account_number' => $bill->account?->account_number],
        ])->throw()->json('data.authorization_url')
            ?? throw new \RuntimeException('Paystack returned no payment page.');
    }

    /**
     * Ask Paystack about a reference and, if it was paid, record the payment and settle the bill.
     * Safe to repeat: the customer's return and every webhook retry end up here.
     */
    public function settle(string $reference): ?Payment
    {
        if (! preg_match('/^bill-(\d+)-[a-z0-9]+$/', $reference, $match)) {
            return null;
        }

        $data = $this->http()->get("/transaction/verify/{$reference}")->throw()->json('data');

        if (($data['status'] ?? null) !== 'success') {
            return null;
        }

        return DB::transaction(function () use ($reference, $match, $data) {
            // The lock makes simultaneous notifications for one bill wait for each other.
            $bill = Billing::whereKey($match[1])->lockForUpdate()->first();

            if (! $bill || ($data['currency'] ?? null) !== 'KES') {
                Log::error('Paystack payment could not be matched to a bill; record it by hand.', [
                    'reference' => $reference,
                    'amount' => $data['amount'] ?? null,
                    'currency' => $data['currency'] ?? null,
                ]);

                return null;
            }

            $payment = Payment::where('reference', $reference)->first() ?? Payment::create([
                'account_id' => $bill->account_id,
                // 'amount' includes Paystack's fee when customers are set to pay it; that part is not ours.
                'amount' => min($data['amount'], $data['requested_amount'] ?? $data['amount']) / 100,
                'payment_date' => now()->parse($data['paid_at'] ?? now())->timezone(config('app.timezone'))->toDateString(),
                'method' => $this->method($data),
                'reference' => $reference,
                'transaction_id' => $data['receipt_number'] ?? $data['id'] ?? null,
                'status' => 'completed',
                'reconciliation_status' => 'pending',
            ]);

            if ($payment->needsReconciliation()) {
                try {
                    $this->reconciliation->reconcilePayment($payment, firstBillId: $bill->id);
                } catch (\Throwable $exception) {
                    // Keep the payment: staff can reconcile it from the payment page.
                    Log::error('Paystack payment recorded but automatic reconciliation failed.', [
                        'payment_id' => $payment->id,
                        'error' => $exception->getMessage(),
                    ]);
                }
            }

            return $payment;
        });
    }

    private function method(array $data): string
    {
        return match ($data['channel'] ?? null) {
            'mobile_money' => str_contains(strtolower($data['authorization']['bank'] ?? ''), 'airtel') ? 'Airtel Money' : 'M-Pesa',
            'bank', 'bank_transfer', 'pesalink' => 'Bank Transfer',
            'card', 'apple_pay', 'google_pay' => 'Card',
            default => 'Paystack',
        };
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl('https://api.paystack.co')
            ->withToken((string) config('services.paystack.secret_key'))
            ->acceptJson()
            ->timeout(20);
    }
}
