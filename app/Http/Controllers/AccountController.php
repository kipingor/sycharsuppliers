<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\EmailLog;
use App\Models\Resident;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

class AccountController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('viewAny', Account::class);
        $accounts = Account::query()
            ->when($request->search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('account_number', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->status, function ($query, $status) {
                $query->where('status', $status);
            })
            ->with('meters:id,account_id,meter_number,status')
            ->withCount(['billings', 'payments'])
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('accounts/index', [
            'accounts' => $accounts,
            'filters' => $request->only(['search', 'status']),
            'can' => [
                'create' => $request->user()->can('create', Account::class),
                'checkContacts' => $request->user()->can('update', new Account),
                'generateFromResidents' => $request->user()->can('generateFromResidents', Account::class),
            ],
        ]);
    }

    public function create()
    {
        $this->authorize('create', Account::class);
        return Inertia::render('accounts/create');
    }

    public function store(Request $request)
    {
        $this->authorize('create', Account::class);
        $this->splitExtraEmails($request);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'extra_emails' => 'sometimes|array|max:10',
            'extra_emails.*' => 'email|max:255',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string',
            'status' => 'required|in:active,suspended,inactive',
        ], ['extra_emails.*.email' => ':input is not a valid email address.']);

        // Generate unique account number
        $lastAccount = Account::orderBy('id', 'desc')->first();
        $nextId = $lastAccount ? $lastAccount->id + 1 : 1;
        $validated['account_number'] = 'ACC' . str_pad($nextId, 6, '0', STR_PAD_LEFT);
        $validated['activated_at'] = $validated['status'] === 'active' ? now() : null;

        $account = Account::create($validated);

        return redirect()
            ->route('accounts.show', $account)
            ->with('success', 'Account created successfully');
    }

    public function show(Account $account)
    {
        $this->authorize('view', $account);
        $account->load([
            'meters' => function($query) {
                $query->with('readings')->latest();
            },
            'billings' => function($query) {
                $query->latest()->limit(10);
            },
            'payments' => function($query) {
                $query->latest()->limit(10);
            }
        ]);

        $balance = $account->getCurrentBalance();
        $overdueAmount = $account->billings()
            ->whereIn('status', ['pending', 'overdue', 'partially_paid'])
            ->where('due_date', '<', today())
            ->where('amount_due', '>', 0)
            ->sum('amount_due');

        return Inertia::render('accounts/show', [
            'account' => $account->makeVisible('extra_emails'),
            'balance' => $balance,
            'overdueAmount' => $overdueAmount,
            'can' => [
                'update' => Auth::user()->can('update', $account),
                'delete' => Auth::user()->can('delete', $account),
                'sendEmail' => Auth::user()->can('create', EmailLog::class),
            ],
        ]);
    }

    public function edit(Account $account)
    {
        $this->authorize('update', $account);
        return Inertia::render('accounts/edit', [
            'account' => $account->makeVisible('extra_emails'),
        ]);
    }

    public function update(Request $request, Account $account)
    {
        $this->authorize('update', $account);
        $this->splitExtraEmails($request);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|max:255',
            'extra_emails' => 'sometimes|array|max:10',
            'extra_emails.*' => 'email|max:255',
            'phone' => 'nullable|string|max:50',
            'address' => 'nullable|string',
            'status' => 'required|in:active,suspended,inactive',
        ], ['extra_emails.*.email' => ':input is not a valid email address.']);

        // Handle status changes
        if ($validated['status'] !== $account->status) {
            if ($validated['status'] === 'active') {
                $validated['activated_at'] = now();
                $validated['suspended_at'] = null;
            } elseif ($validated['status'] === 'suspended') {
                $validated['suspended_at'] = now();
            }
        }

        $account->update($validated);

        return redirect()
            ->route('accounts.show', $account)
            ->with('success', 'Account updated successfully');
    }

    /** The form sends the extra addresses as one comma-separated text. */
    private function splitExtraEmails(Request $request): void
    {
        if ($request->has('extra_emails')) {
            $request->merge(['extra_emails' => Account::splitEmails($request->string('extra_emails'))]);
        }
    }

    public function destroy(Account $account)
    {
        $this->authorize('delete', $account);
        // Soft delete
        $account->delete();

        return redirect()
            ->route('accounts.index')
            ->with('success', 'Account deleted successfully');
    }

    /**
     * Generate accounts from existing residents
     */
    public function generateFromResidents(Request $request)
    {
        $this->authorize('generateFromResidents', Account::class);
        $created = 0;
        $skipped = 0;

        DB::transaction(function () use (&$created, &$skipped) {
            $residents = Resident::whereDoesntHave('account')->get();

            foreach ($residents as $resident) {
                // Check if account with same name already exists
                if (Account::where('name', $resident->name)->exists()) {
                    $skipped++;
                    continue;
                }

                $lastAccount = Account::orderBy('id', 'desc')->first();
                $nextId = $lastAccount ? $lastAccount->id + 1 : 1;

                Account::create([
                    'account_number' => 'ACC' . str_pad($nextId, 6, '0', STR_PAD_LEFT),
                    'name' => $resident->name,
                    'email' => $resident->email,
                    'phone' => $resident->phone,
                    'address' => $resident->address,
                    'status' => 'active',
                    'activated_at' => now(),
                ]);

                // Link resident to account
                $resident->update([
                    'account_id' => Account::where('name', $resident->name)->first()->id
                ]);

                $created++;
            }
        });

        return redirect()
            ->route('accounts.index')
            ->with('success', "Created {$created} accounts. Skipped {$skipped} duplicates.");
    }
}