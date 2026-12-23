<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MeterReadingController;
use App\Http\Controllers\Api\MeterController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\ResidentController;
use App\Http\Controllers\Api\CustomerMobileController;
use App\Http\Controllers\Api\MpesaCallbackController;
use App\Http\Controllers\PayLinkController;
use App\Http\Controllers\ResendWebhookController;
use App\Models\Meter;
use App\Models\Billing;
use App\Models\Payment;
use App\Models\Resident;

// Public health check
Route::get('/health', fn() => response()->json(['status' => 'ok', 'app' => 'SycharSuppliers API']));

/*
|--------------------------------------------------------------------------
| Resend Webhooks
|--------------------------------------------------------------------------
*/
Route::post('/webhooks/resend', [ResendWebhookController::class, 'handle'])
    ->name('webhooks.resend');
Route::post('/webhooks/mpesa', [MpesaCallbackController::class, 'handle'])
    ->name('webhooks.mpesa');
Route::post('/webhooks/paystack', [PayLinkController::class, 'webhook'])
    ->middleware('throttle:60,1')
    ->name('webhooks.paystack');

/*
|--------------------------------------------------------------------------
| Public API routes
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('api.auth.login');
    Route::post('/auth/customer-login', [AuthController::class, 'customerLogin'])
        ->middleware('throttle:6,1')
        ->name('api.auth.customer-login');
});

/*
|--------------------------------------------------------------------------
| Authenticated API (Sanctum)
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'mobile.staff'])->prefix('v1')->group(function () {

    // Auth
    Route::prefix('auth')->name('api.auth.')->group(function () {
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::put('/profile', [AuthController::class, 'updateProfile'])->name('profile');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    });

    // Dashboard Overview
    Route::get('/dashboard/summary', function (Request $request) {
        // Same rule as the web dashboard: money totals need billing or payment access.
        $canSeeMoney = $request->user()->can('viewAny', Billing::class) || $request->user()->can('viewAny', Payment::class);
        $totalMeters = Meter::count();
        $activeMeters = Meter::where('status', 'active')->count();
        $totalResidents = Resident::count();
        $totalBilled = Billing::whereNotIn('status', ['voided'])->sum('total_amount');
        $totalCollected = Payment::where('status', 'completed')->sum('amount');
        $pendingAmount = max(0, $totalBilled - $totalCollected);

        return response()->json([
            'metrics' => [
                'total_meters' => $totalMeters,
                'active_meters' => $activeMeters,
                'total_residents' => $totalResidents,
            ] + ($canSeeMoney ? [
                'total_billed' => (float)$totalBilled,
                'total_collected' => (float)$totalCollected,
                'outstanding_balance' => (float)$pendingAmount,
                'collection_rate' => $totalBilled > 0 ? round(($totalCollected / $totalBilled) * 100, 1) : 0,
            ] : []),
        ]);
    })->name('api.dashboard.summary');

    // Meters
    Route::prefix('meters')->name('api.meters.')->group(function () {
        Route::get('/',                              [MeterController::class, 'index'])->name('index');
        Route::get('/{meter}',                       [MeterController::class, 'show'])->name('show');
        Route::get('/{meter}/last-reading',          [MeterReadingController::class, 'getLastReading'])->name('last-reading');
        Route::get('/{meter}/consumption-stats',     [MeterReadingController::class, 'getConsumptionStats'])->name('consumption-stats');
    });

    // Meter Readings (Offline-first & Bulk supported)
    Route::prefix('meter-readings')->name('api.meter-readings.')->group(function () {
        Route::get('/',                              [MeterReadingController::class, 'index'])->name('index');
        Route::post('/',                             [MeterReadingController::class, 'store'])->name('store');
        Route::post('/bulk',                         [MeterReadingController::class, 'bulkStore'])->name('bulk.store');
        Route::post('/photo',                        [MeterReadingController::class, 'storePhoto'])->name('photo.store');
        Route::get('/{meterReading}',                [MeterReadingController::class, 'show'])->name('show');
        Route::put('/{meterReading}',               [MeterReadingController::class, 'update'])->name('update');
        Route::delete('/{meterReading}',            [MeterReadingController::class, 'destroy'])->name('destroy');
        Route::get('/meter/{meter}',                 [MeterReadingController::class, 'forMeter'])->name('for-meter');
    });

    // Residents
    Route::prefix('residents')->name('api.residents.')->group(function () {
        Route::get('/',                              [ResidentController::class, 'index'])->name('index');
        Route::post('/',                             [ResidentController::class, 'store'])->name('store');
        Route::get('/{id}',                          [ResidentController::class, 'show'])->name('show');
    });

    // Billings
    Route::prefix('billings')->name('api.billings.')->group(function () {
        Route::get('/',                              [BillingController::class, 'index'])->name('index');
        Route::post('/',                             [BillingController::class, 'store'])->name('store');
        Route::get('/{billing}',                     [BillingController::class, 'show'])->name('show');
        Route::post('/{billing}/void',               [BillingController::class, 'void'])->name('void');
        Route::get('/statistics/period',             [BillingController::class, 'periodStatistics'])->name('statistics.period');
        Route::get('/overdue/list',                  [BillingController::class, 'overdue'])->name('overdue');
        Route::get('/account/{account}/summary',     [BillingController::class, 'accountSummary'])->name('account.summary');
    });

    // Payments
    Route::prefix('payments')->name('api.payments.')->group(function () {
        Route::post('/stk-push', [PaymentController::class, 'initiateMpesaStkPush'])->name('stk-push');
        Route::get('/',                              [PaymentController::class, 'index'])->name('index');
        Route::post('/',                             [PaymentController::class, 'store'])->name('store');
        Route::get('/{payment}',                     [PaymentController::class, 'show'])->name('show');
        Route::post('/{payment}/reconcile',          [PaymentController::class, 'reconcile'])->name('reconcile');
        Route::post('/{payment}/reverse',            [PaymentController::class, 'reverseReconciliation'])->name('reverse');
        Route::post('/bulk-reconcile',               [PaymentController::class, 'bulkReconcile'])->name('bulk-reconcile');
        Route::get('/statistics/overview',           [PaymentController::class, 'statistics'])->name('statistics');
        Route::get('/unreconciled/list',             [PaymentController::class, 'unreconciled'])->name('unreconciled');
        Route::get('/account/{account}/history',     [PaymentController::class, 'accountHistory'])->name('account.history');
    });

});

Route::middleware(['auth:sanctum', 'mobile.customer'])
    ->prefix('v1/customer')
    ->name('api.customer.')
    ->group(function () {
        Route::get('/me', [CustomerMobileController::class, 'me'])->name('me');
        Route::put('/profile', [CustomerMobileController::class, 'updateProfile'])->name('profile');
        Route::get('/dashboard', [CustomerMobileController::class, 'dashboard'])->name('dashboard');
        Route::get('/meters', [CustomerMobileController::class, 'meters'])->name('meters');
        Route::get('/billings', [CustomerMobileController::class, 'bills'])->name('billings');
        Route::get('/payments', [CustomerMobileController::class, 'payments'])->name('payments');
        Route::get('/payments/{payment}', [CustomerMobileController::class, 'payment'])->name('payments.show');
        Route::post('/payments/stk-push', [CustomerMobileController::class, 'initiateMpesaStkPush'])->name('payments.stk-push');
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    });
