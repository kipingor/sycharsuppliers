<?php

namespace App\Http\Controllers;

use App\Models\Billing;
use App\Services\Payment\PaystackService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/** The public "pay this bill" link: off to Paystack, back again, and Paystack's notification. */
class PayLinkController extends Controller
{
    public function __construct(private PaystackService $paystack) {}

    public function pay(Billing $billing, string $code): RedirectResponse|View
    {
        abort_unless(hash_equals(PaystackService::code($billing), $code), 404);

        if (! $this->paystack->isPayable($billing)) {
            return $this->message('Nothing to pay', $billing->isVoided()
                ? 'This bill was cancelled. Please use the link on your latest bill.'
                : "Your bill for {$billing->getFormattedPeriod()} is already settled. Thank you.");
        }

        try {
            if ($this->paystack->ready()) {
                return redirect()->away($this->paystack->checkoutUrl($billing));
            }
        } catch (\Throwable $exception) {
            Log::error('Paystack checkout could not start.', ['billing_id' => $billing->id, 'error' => $exception->getMessage()]);
        }

        return $this->message('Online payment is not available right now', sprintf(
            'Please pay KES %s to PayBill %s, account %s.',
            number_format($billing->balance, 2),
            config('billing.company.paybill_number'),
            config('billing.company.bank_account_number'),
        ));
    }

    public function return(Request $request): View
    {
        try {
            $payment = $this->paystack->settle($request->string('reference')->toString());
        } catch (\Throwable $exception) {
            Log::error('Paystack payment could not be checked on return.', ['error' => $exception->getMessage()]);
            $payment = null;
        }

        return $payment
            ? $this->message('Payment received', 'Thank you. We received KES '.number_format($payment->amount, 2).' for your water bill.')
            : $this->message('Payment not confirmed yet', 'If you completed the payment, it will be recorded automatically within a few minutes. Otherwise, open the link on your bill to try again.');
    }

    /**
     * The body is only a hint: settle() asks Paystack itself, so a forged call cannot record a payment.
     * Errors reach Paystack as a 5xx, and it then retries for up to 72 hours.
     */
    public function webhook(Request $request): JsonResponse
    {
        if ($request->input('event') === 'charge.success' && is_string($reference = $request->input('data.reference'))) {
            $this->paystack->settle($reference);
        }

        return response()->json(['ok' => true]);
    }

    private function message(string $title, string $text): View
    {
        return view('pay.message', ['title' => $title, 'text' => $text]);
    }
}
