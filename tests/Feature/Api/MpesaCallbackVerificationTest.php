<?php

namespace Tests\Feature\Api;

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MpesaCallbackVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_callback_is_not_applied_when_daraja_reports_a_different_result(): void
    {
        config([
            'services.mpesa.consumer_key' => 'test-key',
            'services.mpesa.consumer_secret' => 'test-secret',
            'services.mpesa.passkey' => 'test-passkey',
            'services.mpesa.shortcode' => '123456',
            'services.mpesa.environment' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.safaricom.co.ke/oauth/v1/generate*' => Http::response([
                'access_token' => 'test-access-token',
            ]),
            'https://sandbox.safaricom.co.ke/mpesa/stkpushquery/v1/query' => Http::response([
                'ResponseCode' => '0',
                'ResultCode' => '0',
            ]),
        ]);

        $checkoutId = 'ws_CO_test_checkout';
        $payment = Payment::factory()->create([
            'reference' => $checkoutId,
            'status' => 'pending',
            'method' => 'M-Pesa',
            'amount' => 500,
            'mpesa_phone' => '254712345678',
        ]);

        $this->postJson('/api/webhooks/mpesa', [
            'Body' => [
                'stkCallback' => [
                    'CheckoutRequestID' => $checkoutId,
                    'ResultCode' => 1,
                    'ResultDesc' => 'Payment failed',
                ],
            ],
        ])->assertStatus(503);

        $this->assertSame('pending', $payment->fresh()->status);
        Http::assertSent(fn (Request $request) =>
            $request->url() === 'https://sandbox.safaricom.co.ke/mpesa/stkpushquery/v1/query' &&
            $request['CheckoutRequestID'] === $checkoutId
        );
    }
}
