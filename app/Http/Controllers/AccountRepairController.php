<?php

namespace App\Http\Controllers;

use App\Events\Billing\BillGenerated;
use App\Models\Account;
use App\Models\Audit;
use App\Services\Handover\AccountSplitService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Finds accounts that were renamed for a new owner or tenant, and splits them into one account per person.
 */
class AccountRepairController extends Controller
{
    public function __construct(private AccountSplitService $splitService)
    {
    }

    public function index(): Response
    {
        $this->authorize('create', Account::class);

        $changes = $this->splitService->pendingNameChanges();
        $accounts = Account::whereIn('id', $changes->pluck('auditable_id'))->get()->keyBy('id');

        return Inertia::render('accounts/repairs', [
            'changes' => $changes
                ->filter(fn (Audit $change) => $accounts->has($change->auditable_id))
                ->map(fn (Audit $change) => [
                    'id' => $change->id,
                    'old_name' => $change->old_values['name'],
                    'new_name' => $change->new_values['name'],
                    'contact_changed' => isset($change->old_values['email']) || isset($change->old_values['phone']),
                    'changed_at' => $change->created_at->toDateString(),
                    'changed_by' => $change->user?->name,
                    'account' => $accounts[$change->auditable_id]->only(['id', 'name', 'account_number']),
                    'balance' => $accounts[$change->auditable_id]->ledgerBalance(),
                ])
                ->values(),
        ]);
    }

    /** The name change was only a spelling fix. */
    public function dismiss(int $audit): RedirectResponse
    {
        $this->authorize('create', Account::class);
        Audit::where('auditable_type', (new Account)->getMorphClass())->findOrFail($audit);
        $this->splitService->markReviewed($audit);

        return back()->with('success', 'Marked as a spelling fix.');
    }

    public function create(Request $request, Account $account): Response
    {
        $this->authorize('create', Account::class);
        $this->authorize('update', $account);

        return $this->form($request, $account);
    }

    public function store(Request $request, Account $account): Response|RedirectResponse
    {
        $this->authorize('create', Account::class);
        $this->authorize('update', $account);

        $person = fn (string $key) => [
            "{$key}.name" => 'required|string|max:255',
            "{$key}.email" => 'nullable|email|max:255',
            "{$key}.phone" => 'nullable|string|max:20',
            "{$key}.address" => 'nullable|string|max:255',
        ];
        $data = $request->validate([
            'change_date' => 'required|date|before_or_equal:today',
            ...$person('old'),
            ...$person('new'),
            'across' => 'required|in:old,new,split',
            'reading_value' => 'nullable|numeric|min:0|max:999999',
            'payment_ids' => 'array',
            'payment_ids.*' => 'integer',
            'audit_id' => 'nullable|integer',
        ]);
        $data['old'] += ['email' => null, 'phone' => null, 'address' => null];
        $data['new'] += ['email' => null, 'phone' => null, 'address' => null];

        if (!$request->boolean('confirm')) {
            return $this->form($request, $account, $this->preview($account, $data));
        }

        $result = DB::transaction(function () use ($account, $data) {
            $result = $this->splitService->split($account, $data);
            if ($data['audit_id'] ?? null) {
                $this->splitService->markReviewed($data['audit_id']);
            }

            return $result;
        });

        if ($result['final_bill']) {
            event(new BillGenerated($result['final_bill']));
        }

        return redirect()->route('accounts.show', $result['new'])
            ->with('success', "{$result['old']->name} keeps {$result['old']->account_number}. {$result['new']->name} now has {$result['new']->account_number}.");
    }

    /** Run the real repair and undo it, so the preview always matches the result. */
    private function preview(Account $account, array $data): array
    {
        $summary = fn (Account $person) => [
            ...$person->only(['name', 'account_number']),
            'balance' => $person->ledgerBalance(),
            'open_bills' => $person->getOutstandingBills()->map(fn ($bill) => [
                'id' => $bill->id,
                'period' => $bill->getFormattedPeriod(),
                'balance' => $bill->balance,
            ])->values(),
        ];
        $before = $account->ledgerBalance();

        DB::beginTransaction();
        try {
            $result = $this->splitService->split($account, $data);

            return [
                'before' => $before,
                'old' => $summary($result['old']),
                'new' => $summary($result['new']),
                'moved_bills' => $result['moved_bills'],
                'moved_payments' => $result['moved_payments'],
                'final_bill' => $result['final_bill'] ? (float) $result['final_bill']->total_amount : null,
            ];
        } finally {
            DB::rollBack();
        }
    }

    private function form(Request $request, Account $account, ?array $preview = null): Response
    {
        $change = $this->splitService->pendingNameChanges($account->id)->first();
        $current = $account->only(['name', 'email', 'phone', 'address']);
        $empty = ['name' => '', 'email' => '', 'phone' => '', 'address' => $account->address];
        $date = $request->filled('change_date') && strtotime($request->string('change_date'))
            ? Carbon::parse($request->string('change_date'))
            : ($change?->created_at ?? today());
        $across = $this->splitService->billAcrossChange($account, $date);

        return Inertia::render('accounts/repair', [
            'account' => $account->only(['id', 'name', 'account_number']),
            'change' => $change ? ['id' => $change->id, 'date' => $change->created_at->toDateString()] : null,
            // Renamed account: today's details are the new holder's. Otherwise they are still the old holder's.
            'oldHolder' => $change ? $this->splitService->detailsBefore($account, $change) : $current,
            'newHolder' => $change ? $current : $empty,
            'changeDate' => $date->toDateString(),
            'acrossBill' => $across ? [
                'id' => $across->id,
                'period' => $across->getFormattedPeriod(),
                'issued_at' => $across->issued_at->toDateString(),
                'total' => (float) $across->total_amount,
                'from_reading' => $across->details->count() === 1 ? (float) $across->details[0]->previous_reading_value : null,
                'to_reading' => $across->details->count() === 1 ? (float) $across->details[0]->current_reading_value : null,
            ] : null,
            'payments' => $account->payments()
                ->whereNotIn('status', ['failed', 'reversed'])
                ->orderByDesc('payment_date')
                ->get()
                ->map(fn ($payment) => [
                    'id' => $payment->id,
                    'date' => $payment->payment_date->toDateString(),
                    'amount' => (float) $payment->amount,
                    'method' => $payment->method,
                    'reference' => $payment->transaction_id ?? $payment->reference,
                ]),
            // Staff may have written the old debt off to protect the new holder.
            'previousDebtCredits' => (float) $account->billings()
                ->join('credit_notes', 'credit_notes.billing_id', '=', 'billings.id')
                ->where('credit_notes.type', 'previous_resident_debt')
                ->where('credit_notes.status', 'applied')
                ->sum('credit_notes.amount'),
            'preview' => $preview,
        ]);
    }
}
