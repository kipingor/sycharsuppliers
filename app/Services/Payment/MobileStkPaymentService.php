<?php

namespace App\Services\Payment;

use App\Models\Account;
use App\Models\Payment;
use App\Models\Resident;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class MobileStkPaymentService
{
    public function __construct(private PaymentService $paymentService)
    {
    }

    public function initiate(Resident $resident, Account $account, string $phone, float $amount): Payment
    {
        $phone = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($phone, '0')) {
            $phone = '254'.substr($phone, 1);
        } elseif (!str_starts_with($phone, '254')) {
            $phone = '254'.$phone;
        }

        if (!preg_match('/^254[17]\d{8}$/', $phone)) {
            throw ValidationException::withMessages([
                'phone_number' => ['Enter a valid Kenyan mobile number.'],
            ]);
        }

        $payable = $account->isActive() || ($account->hasBeenHandedOver() && $account->ledgerBalance() > 0);

        if (!in_array($account->id, $resident->accountIds(), true) || !$payable) {
            throw ValidationException::withMessages([
                'account_id' => ['This account is not available to the signed-in resident.'],
            ]);
        }

        $payment = Payment::create([
            'account_id' => $account->id,
            'amount' => $amount,
            'payment_date' => now()->toDateString(),
            'method' => 'M-Pesa',
            'reference' => (string) Str::uuid(),
            'mpesa_phone' => $phone,
            'status' => 'pending',
            'reconciliation_status' => 'pending',
        ]);

        try {
            $stkResponse = $this->paymentService->sendMpesaStkPush($resident, $amount, $phone);
        } catch (\Throwable $exception) {
            $payment->update(['status' => 'failed']);
            throw $exception;
        }

        $payment->update([
            'reference' => $stkResponse['CheckoutRequestID'],
            'transaction_id' => $stkResponse['MerchantRequestID'] ?? null,
        ]);

        return $payment->fresh(['account']);
    }
}
