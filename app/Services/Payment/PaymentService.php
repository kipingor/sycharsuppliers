<?php

namespace App\Services\Payment;

use App\Models\Billing;
use App\Models\Payment;
use App\Models\Resident;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    /**
     * Process a new payment for a resident.
     */
    public function processPayment(Resident $resident, float $amount, string $method, ?string $transactionId = null): Payment
    {
        try {
            $payment = Payment::create([
                'resident_id' => $resident->id,
                'amount' => $amount,
                'method' => $method,
                'transaction_id' => $transactionId,
                'status' => 'pending',
            ]);

            return $payment;
        } catch (Exception $e) {
            Log::error('Payment processing failed: '.$e->getMessage());
            throw new Exception('Failed to process payment.');
        }
    }

    /**
     * Reconcile a payment with the resident's outstanding Billing.
     */
    public function reconcilePayment(Payment $payment): bool
    {
        $bill = Billing::where('resident_id', $payment->resident_id)
            ->where('status', 'pending')
            ->first();

        if (! $bill) {
            Log::info("No pending bills for resident ID: {$payment->resident_id}");

            return false;
        }

        if ($payment->amount < $bill->amount_due) {
            Log::warning('Payment amount is less than the due bill.');

            return false;
        }

        $payment->update(['status' => 'completed']);
        $bill->update(['status' => 'paid', 'paid_at' => now()]);

        return true;
    }

    /**
     * Handle M-Pesa payment confirmation (STK Push or C2B Webhook).
     */
    public function handleMpesaPayment(array $mpesaData): Payment
    {
        try {
            $payment = Payment::create([
                'resident_id' => $mpesaData['resident_id'],
                'amount' => $mpesaData['amount'],
                'method' => 'M-Pesa',
                'transaction_id' => $mpesaData['transaction_id'],
                'status' => 'completed',
            ]);

            $this->reconcilePayment($payment);

            return $payment;
        } catch (Exception $e) {
            Log::error('M-Pesa payment processing failed: '.$e->getMessage());
            throw new Exception('Failed to process M-Pesa payment.');
        }
    }

    /**
     * Handle NCBA bank payment confirmation.
     */
    public function handleBankPayment(array $bankData): Payment
    {
        try {
            $payment = Payment::create([
                'resident_id' => $bankData['resident_id'],
                'amount' => $bankData['amount'],
                'method' => 'Bank Transfer',
                'transaction_id' => $bankData['reference_number'],
                'status' => 'completed',
            ]);

            $this->reconcilePayment($payment);

            return $payment;
        } catch (Exception $e) {
            Log::error('Bank payment processing failed: '.$e->getMessage());
            throw new Exception('Failed to process bank payment.');
        }
    }

    /**
     * Send M-Pesa STK Push for a payment request.
     */
    public function sendMpesaStkPush(Resident $resident, float $amount, ?string $phoneNumber = null): array
    {
        try {
            $mpesa = config('services.mpesa', []);
            $environment = $mpesa['environment'] ?? 'sandbox';
            $host = $environment === 'production' ? 'https://api.safaricom.co.ke' : 'https://sandbox.safaricom.co.ke';
            $shortcode = $mpesa['shortcode'] ?? config('services.mpesa.shortcode');
            $passkey = $mpesa['passkey'] ?? config('services.mpesa.passkey');

            if (! $shortcode || ! $passkey) {
                throw new \RuntimeException('M-Pesa credentials are not configured.');
            }

            $callbackUrl = $mpesa['callback_url'] ?? null;
            if (! $callbackUrl || ! str_starts_with($callbackUrl, 'https://')) {
                throw new \RuntimeException('A public HTTPS M-Pesa callback URL is not configured.');
            }

            $token = $this->mpesaAccessToken($host, $mpesa);

            $phone = preg_replace('/\D+/', '', $phoneNumber ?: $resident->phone);
            if (str_starts_with($phone, '0')) {
                $phone = '254'.substr($phone, 1);
            } elseif (!str_starts_with($phone, '254')) {
                $phone = '254'.$phone;
            }

            $response = Http::withToken($token)->post("{$host}/mpesa/stkpush/v1/processrequest", [
                'BusinessShortCode' => $shortcode,
                'Password' => base64_encode($shortcode.$passkey.now()->format('YmdHis')),
                'Timestamp' => now()->format('YmdHis'),
                'TransactionType' => 'CustomerPayBillOnline',
                'Amount' => (int) ceil($amount),
                'PartyA' => $phone,
                'PartyB' => $shortcode,
                'PhoneNumber' => $phone,
                'CallBackURL' => $callbackUrl,
                'AccountReference' => 'Water Billing Payment',
                'TransactionDesc' => 'Water Bill Payment',
            ])->throw();

            $result = $response->json();
            if ((string) ($result['ResponseCode'] ?? '') !== '0' || empty($result['CheckoutRequestID'])) {
                throw new \RuntimeException($result['ResponseDescription'] ?? 'M-Pesa did not accept the STK request.');
            }

            return $result;
        } catch (Exception $e) {
            Log::error('M-Pesa STK Push failed: '.$e->getMessage());
            throw new Exception('Failed to initiate M-Pesa STK Push.');
        }
    }

    /**
     * Verify the final state of an STK checkout directly with Daraja.
     */
    public function queryMpesaStkPush(string $checkoutRequestId): array
    {
        $mpesa = config('services.mpesa', []);
        $environment = $mpesa['environment'] ?? 'sandbox';
        $host = $environment === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
        $shortcode = $mpesa['shortcode'] ?? null;
        $passkey = $mpesa['passkey'] ?? null;

        if (!$shortcode || !$passkey) {
            throw new \RuntimeException('M-Pesa credentials are not configured.');
        }

        $timestamp = now()->format('YmdHis');
        $token = $this->mpesaAccessToken($host, $mpesa);
        $response = Http::withToken($token)
            ->acceptJson()
            ->post("{$host}/mpesa/stkpushquery/v1/query", [
                'BusinessShortCode' => $shortcode,
                'Password' => base64_encode($shortcode.$passkey.$timestamp),
                'Timestamp' => $timestamp,
                'CheckoutRequestID' => $checkoutRequestId,
            ])
            ->throw()
            ->json();

        if (!is_array($response) || (string) ($response['ResponseCode'] ?? '') !== '0') {
            throw new \RuntimeException('M-Pesa checkout verification was not accepted.');
        }

        return $response;
    }

    private function mpesaAccessToken(string $host, array $mpesa): string
    {
        $consumerKey = $mpesa['consumer_key'] ?? null;
        $consumerSecret = $mpesa['consumer_secret'] ?? null;
        if (!$consumerKey || !$consumerSecret) {
            throw new \RuntimeException('M-Pesa credentials are not configured.');
        }

        $token = Http::withBasicAuth($consumerKey, $consumerSecret)
            ->acceptJson()
            ->get("{$host}/oauth/v1/generate?grant_type=client_credentials")
            ->throw()
            ->json('access_token');

        if (!$token) {
            throw new \RuntimeException('M-Pesa authentication returned no access token.');
        }

        return $token;
    }

    /**
     * Get total amount paid by a resident.
     */
    public function getTotalPayments(Resident $resident): float
    {
        return Payment::where('resident_id', $resident->id)
            ->where('status', 'completed')
            ->sum('amount');
    }
}
