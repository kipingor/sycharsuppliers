<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureMobileStaff;
use App\Models\User;
use App\Models\Resident;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class AuthController extends Controller
{
    /**
     * Authenticate internal staff user and issue API bearer token.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'nullable|string',
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => 'The provided credentials do not match our records.',
                'errors' => [
                    'email' => ['The provided credentials do not match our records.']
                ]
            ], 422);
        }

        if (!$user->hasAnyRole(EnsureMobileStaff::ROLES)) {
            return response()->json([
                'message' => 'Your account has no staff role yet. Ask an administrator to assign one.',
            ], 403);
        }

        $deviceName = $validated['device_name'] ?? 'sychar-mobile-app';
        $token = $user->createToken($deviceName)->plainTextToken;

        return response()->json([
            'message' => 'Login successful',
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name'),
            ],
        ]);
    }

    /**
     * Customer / Resident mobile phone login.
     * Allows residents to sign in with their phone number and receive an OTP or login token.
     */
    public function customerLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => 'required|string|max:30',
            'otp' => 'nullable|string|digits:6',
        ]);

        $digits = preg_replace('/\D+/', '', $validated['phone']);
        $international = str_starts_with($digits, '0')
            ? '254'.substr($digits, 1)
            : (str_starts_with($digits, '254') ? $digits : '254'.$digits);
        $phoneVariants = array_unique([
            $digits,
            $international,
            '+'.$international,
            '0'.substr($international, 3),
        ]);
        $resident = Resident::whereIn('phone', $phoneVariants)
            ->where('status', true)
            ->first();

        if (empty($validated['otp'])) {
            if ($resident && $resident->email) {
                $otp = (string) random_int(100000, 999999);
                $cacheKey = 'mobile-customer-otp:'.$resident->id;
                $cooldownKey = 'mobile-customer-otp-cooldown:'.$resident->id;

                if (!Cache::has($cooldownKey)) {
                    Cache::put($cacheKey, Hash::make($otp), now()->addMinutes(5));
                    Cache::put($cooldownKey, true, now()->addSeconds(60));

                    try {
                        Mail::raw(
                            "Your Sychar Water sign-in code is {$otp}. It expires in 5 minutes.",
                            fn ($message) => $message->to($resident->email)->subject('Sychar Water sign-in code')
                        );
                    } catch (\Throwable $exception) {
                        Cache::forget($cacheKey);
                        Cache::forget($cooldownKey);
                        throw $exception;
                    }
                }
            }

            return response()->json([
                'message' => 'If the phone number belongs to an active resident account, a verification code has been sent to its registered email.',
            ]);
        }

        $cacheKey = $resident ? 'mobile-customer-otp:'.$resident->id : null;
        $storedOtp = $cacheKey ? Cache::get($cacheKey) : null;

        if (!$resident || !$storedOtp || !Hash::check($validated['otp'], $storedOtp)) {
            if ($storedOtp) {
                // Five wrong guesses burn the code, whichever IPs they come from.
                $attemptsKey = 'mobile-customer-otp-attempts:'.$resident->id;
                RateLimiter::hit($attemptsKey, 300);
                if (RateLimiter::tooManyAttempts($attemptsKey, 5)) {
                    Cache::forget($cacheKey);
                    RateLimiter::clear($attemptsKey);
                }
            }

            return response()->json(['message' => 'The verification code is invalid or expired.'], 422);
        }

        Cache::forget($cacheKey);
        RateLimiter::clear('mobile-customer-otp-attempts:'.$resident->id);
        $resident->load(['meters.account', 'meters.readings' => fn ($query) => $query->latest('reading_date')->limit(1)]);
        $accounts = $resident->meters->pluck('account')->filter()->unique('id')->values();

        return response()->json([
            'message' => 'Customer verified successfully',
            'token' => $resident->createToken('sychar-mobile-customer', ['customer'])->plainTextToken,
            'is_first_login' => empty($resident->address),
            'customer' => [
                'id' => $resident->id,
                'name' => $resident->name,
                'email' => $resident->email,
                'phone' => $resident->phone,
                'address' => $resident->address,
                'account_number' => $resident->account_number,
                'status' => $resident->status,
                'account_id' => $accounts->first()?->id,
                'meters' => $resident->meters,
            ],
        ]);
    }

    /**
     * Get the authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name'),
            ],
        ]);
    }

    /**
     * Update internal staff user profile.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:users,email,' . $user->id,
        ]);

        $user->update($validated);

        return response()->json([
            'message' => 'Profile updated successfully',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $user->getRoleNames(),
            ],
        ]);
    }

    /**
     * Revoke current access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'message' => 'Logged out successfully',
        ]);
    }
}
