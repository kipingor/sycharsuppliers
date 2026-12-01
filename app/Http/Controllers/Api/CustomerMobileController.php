<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BillingResource;
use App\Http\Resources\PaymentResource;
use App\Models\Billing;
use App\Models\Payment;
use App\Models\Resident;
use App\Models\Account;
use App\Services\Payment\MobileStkPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerMobileController extends Controller
{
    public function __construct(private MobileStkPaymentService $mobileStkPaymentService)
    {
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['customer' => $this->profile($request->user())]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $resident = $request->user();
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'address' => 'sometimes|nullable|string|max:255',
        ]);

        $resident->update($validated);

        return response()->json(['customer' => $this->profile($resident->fresh())]);
    }

    public function meters(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $request->user()->meters()->with(['account', 'readings' => fn ($query) => $query->latest('reading_date')->limit(1)])->get(),
        ]);
    }

    public function bills(Request $request): JsonResponse
    {
        $accountIds = $this->accountIds($request->user());
        $query = Billing::whereIn('account_id', $accountIds)->with(['account', 'details.meter']);

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        return response()->json([
            'data' => BillingResource::collection($query->latest('issued_at')->paginate(50)),
        ]);
    }

    public function payments(Request $request): JsonResponse
    {
        $payments = Payment::whereIn('account_id', $this->accountIds($request->user()))
            ->with(['account', 'allocations.billing'])
            ->latest('payment_date')
            ->paginate(50);

        return response()->json(['data' => PaymentResource::collection($payments)]);
    }

    public function payment(Request $request, Payment $payment): JsonResponse
    {
        $accountIds = array_map('intval', $this->accountIds($request->user()));
        abort_unless(in_array((int) $payment->account_id, $accountIds, true), 404);

        $payment->load(['account', 'allocations.billing']);

        return response()->json(['data' => new PaymentResource($payment)]);
    }

    public function initiateMpesaStkPush(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'account_id' => 'required|integer|exists:accounts,id',
            'amount' => 'required|integer|min:1|max:9999999',
            'phone_number' => 'required|string|max:20',
        ]);

        $account = Account::findOrFail($validated['account_id']);
        $payment = $this->mobileStkPaymentService->initiate(
            $request->user(),
            $account,
            $validated['phone_number'],
            (float) $validated['amount']
        );

        return response()->json([
            'message' => 'M-Pesa payment prompt requested. The payment remains pending until Safaricom confirms it.',
            'data' => new PaymentResource($payment),
        ], 202);
    }

    public function dashboard(Request $request): JsonResponse
    {
        $accountIds = $this->accountIds($request->user());
        $billings = Billing::whereIn('account_id', $accountIds)->whereNotIn('status', ['voided']);
        $payments = Payment::whereIn('account_id', $accountIds)->where('status', 'completed');
        $meters = $request->user()->meters();

        return response()->json([
            'metrics' => [
                'total_meters' => (clone $meters)->count(),
                'active_meters' => (clone $meters)->where('status', 'active')->count(),
                'total_billed' => (float) (clone $billings)->sum('total_amount'),
                'total_collected' => (float) (clone $payments)->sum('amount'),
                'outstanding_balance' => (float) (clone $billings)->get()->sum(fn (Billing $bill) => $bill->balance),
            ],
        ]);
    }

    private function profile(Resident $resident): array
    {
        $meters = $resident->meters()->with('account')->get();
        $accounts = $meters->pluck('account')->filter()->unique('id')->values();

        return [
            'id' => $resident->id,
            'name' => $resident->name,
            'email' => $resident->email,
            'phone' => $resident->phone,
            'address' => $resident->address,
            'account_number' => $resident->account_number,
            'account_id' => $accounts->first()?->id,
            'meters' => $meters,
            'is_first_login' => blank($resident->address),
        ];
    }

    private function accountIds(Resident $resident): array
    {
        return $resident->meters()
            ->whereNotNull('account_id')
            ->pluck('account_id')
            ->unique()
            ->all();
    }
}
