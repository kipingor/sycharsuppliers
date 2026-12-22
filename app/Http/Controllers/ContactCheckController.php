<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Resident;
use App\Services\ContactChecker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ContactCheckController extends Controller
{
    public function __construct(private ContactChecker $checker) {}

    public function index()
    {
        $this->authorize('update', new Account);

        return Inertia::render('accounts/contact-check', [
            'rows' => $this->checker->rows(),
            'totalAccounts' => Account::count(),
        ]);
    }

    public function updateAccount(Request $request, Account $account)
    {
        $this->authorize('update', $account);
        $changes = $this->changes($request, $account);

        DB::transaction(function () use ($account, $changes) {
            // Residents on this account that hold the same contact are fixed with it,
            // unless another resident already has the new one (it must be unique).
            $residents = Resident::whereHas('meters', fn ($q) => $q->where('account_id', $account->id))->get();
            foreach ($changes as $field => $value) {
                foreach ($residents->whereStrict($field, $account->$field) as $resident) {
                    if ($value === null || Resident::where($field, $value)->doesntExist()) {
                        $resident->update([$field => $value]);
                    }
                }
            }

            $this->save($account, $changes);
        });

        return back()->with('success', "Contacts updated for {$account->name}");
    }

    public function updateResident(Request $request, Resident $resident)
    {
        $this->authorize('update', $resident);
        $changes = $this->changes($request, $resident);

        DB::transaction(fn () => $this->save($resident, $changes));

        return back()->with('success', "Contacts updated for {$resident->name}");
    }

    public function confirm(Request $request)
    {
        $this->authorize('update', new Account);
        $validated = $request->validate(['value' => 'required|string|max:255']);

        $this->checker->confirm($validated['value'], $request->user()->id);

        return back()->with('success', "{$validated['value']} marked as correct");
    }

    /** Validates the submitted contacts and returns only the ones that differ from the record. */
    private function changes(Request $request, Account|Resident $record): array
    {
        $request->merge(['email' => $request->filled('email') ? strtolower($request->input('email')) : null]);
        $unchanged = fn (string $field, $value) => strcasecmp(trim((string) $value), trim((string) $record->$field)) === 0;

        // Only a new value is checked, so one contact can be fixed while the other is still wrong.
        $rules = function (string $field, array $rules) use ($request, $record, $unchanged) {
            if ($unchanged($field, $request->input($field))) {
                return ['nullable'];
            }
            if ($record instanceof Resident) {
                $rules[] = Rule::unique('residents', $field)->ignore($record->id);
            }
            $rules[] = function ($attribute, $value, $fail) use ($field) {
                $issue = $field === 'email' ? $this->checker->checkEmail($value) : $this->checker->checkPhone($value);
                if ($issue && $issue['level'] === 'fake') {
                    $fail($issue['reason'].'.');
                }
            };

            return $rules;
        };

        $validated = $request->validate([
            'email' => $rules('email', ['present', 'nullable', 'email', 'max:255']),
            'phone' => $rules('phone', ['present', 'nullable', 'string', 'max:20']),
        ]);

        return array_filter($validated, fn ($value, $field) => ! $unchanged($field, $value), ARRAY_FILTER_USE_BOTH);
    }

    private function save(Account|Resident $record, array $changes): void
    {
        $record->update($changes);

        // Staff just typed these in, so there is no need to ask about them again.
        foreach (array_filter($changes) as $value) {
            $this->checker->confirm($value, auth()->id());
        }
    }
}
