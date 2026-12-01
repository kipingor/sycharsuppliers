<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Billing\PaymentReconciliationService;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MpesaCallbackController extends Controller
{
    public function __construct(
        private PaymentReconciliationService $reconciliationService,
        private PaymentService $paymentService
    )
    {
    }

    public function handle(Request $request): JsonResponse
    {
        $callback = $request->input('Body.stkCallback');
        if (!is_array($callback) || empty($callback['CheckoutRequestID'])) {
            return response()->json(['message' => 'Invalid M-Pesa callback payload.'], 400);
        }

        $payment = Payment::where('reference', $callback['CheckoutRequestID'])->first();
        if (!$payment) {
            Log::warning('M-Pesa callback did not match a pending mobile payment.', [
                'checkout_request_id' => $callback['CheckoutRequestID'],
            ]);

            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        if ($payment->status !== 'pending') {
            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        try {
            $verification = $this->paymentService->queryMpesaStkPush($callback['CheckoutRequestID']);
        } catch (\Throwable $exception) {
            Log::error('M-Pesa callback could not be verified with Daraja.', [
                'payment_id' => $payment->id,
                'error' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'Payment callback verification is temporarily unavailable.'], 503);
        }

        if (
            !array_key_exists('ResultCode', $verification) ||
            (int) $verification['ResultCode'] !== (int) ($callback['ResultCode'] ?? -1)
        ) {
            Log::warning('M-Pesa callback result did not match Daraja checkout status.', [
                'payment_id' => $payment->id,
            ]);

            return response()->json(['message' => 'Payment callback verification did not match.'], 503);
        }

        if ((int) $verification['ResultCode'] !== 0) {
            Payment::whereKey($payment->id)->where('status', 'pending')->update(['status' => 'failed']);

            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        $items = collect($callback['CallbackMetadata']['Item'] ?? [])
            ->pluck('Value', 'Name');
        $receipt = $items->get('MpesaReceiptNumber');
        $amount = $items->get('Amount');
        $phone = preg_replace('/\D+/', '', (string) $items->get('PhoneNumber'));
        $expectedPhone = preg_replace('/\D+/', '', (string) $payment->mpesa_phone);

        if (!$receipt || $amount === null || (float) $amount !== (float) $payment->amount || $phone !== $expectedPhone) {
            Log::warning('M-Pesa callback details did not match the pending payment.', [
                'payment_id' => $payment->id,
            ]);

            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        $updated = DB::transaction(function () use ($payment, $receipt): ?Payment {
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (!$lockedPayment || $lockedPayment->status !== 'pending') {
                return null;
            }

            $lockedPayment->update([
                'status' => 'completed',
                'transaction_id' => $receipt,
                'payment_date' => now()->toDateString(),
            ]);

            return $lockedPayment->fresh();
        });

        if ($updated) {
            try {
                $this->reconciliationService->reconcilePayment($updated);
            } catch (\Throwable $exception) {
                Log::error('M-Pesa payment completed but automatic reconciliation failed.', [
                    'payment_id' => $updated->id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
