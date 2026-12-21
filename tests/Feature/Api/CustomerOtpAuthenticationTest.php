<?php

namespace Tests\Feature\Api;

use App\Models\Resident;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CustomerOtpAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_resident_can_authenticate_with_the_code_sent_to_their_email(): void
    {
        Cache::flush();
        $resident = Resident::factory()->create([
            'phone' => '0712345678',
            'status' => true,
        ]);
        $otp = null;
        Mail::shouldReceive('raw')
            ->once()
            ->withArgs(function (string $message, callable $callback) use (&$otp): bool {
                preg_match('/\b(\d{6})\b/', $message, $matches);
                $otp = $matches[1] ?? null;

                return $otp !== null && is_callable($callback);
            });

        $this->postJson('/api/v1/auth/customer-login', ['phone' => $resident->phone])
            ->assertOk()
            ->assertJsonMissingPath('otp');

        $this->assertNotNull($otp);

        $this->postJson('/api/v1/auth/customer-login', [
            'phone' => $resident->phone,
            'otp' => $otp,
        ])
            ->assertOk()
            ->assertJsonPath('customer.id', $resident->id)
            ->assertJsonStructure(['token']);
    }

    public function test_code_is_burned_after_five_wrong_guesses(): void
    {
        Cache::flush();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $resident = Resident::factory()->create([
            'phone' => '0712345679',
            'status' => true,
        ]);
        $otp = null;
        Mail::shouldReceive('raw')
            ->once()
            ->withArgs(function (string $message) use (&$otp): bool {
                preg_match('/\b(\d{6})\b/', $message, $matches);
                $otp = $matches[1] ?? null;

                return $otp !== null;
            });

        $this->postJson('/api/v1/auth/customer-login', ['phone' => $resident->phone])->assertOk();
        $wrong = $otp === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/customer-login', ['phone' => $resident->phone, 'otp' => $wrong])
                ->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/customer-login', ['phone' => $resident->phone, 'otp' => $otp])
            ->assertStatus(422)
            ->assertJsonMissingPath('token');
    }
}
