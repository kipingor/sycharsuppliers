<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\MeterHandover;
use App\Services\Billing\AccountStatementGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;

class AccountStatementController extends Controller
{
    public function __construct(
        private AccountStatementGenerator $generator
    ) {}

    // ── Show the statement page (preview + controls) ───────────────────────
    public function show(Request $request, Account $account)
    {
        $this->authorize('view', $account);
        $request->validate([
            'start' => 'nullable|date',
            'end'   => 'nullable|date|after_or_equal:start',
        ]);

        $end   = $request->input('end',   now()->toDateString());
        $start = $request->input('start', now()->startOfYear()->toDateString());

        $data = $this->generator->buildData($account, $start, $end);

        return Inertia::render('accounts/accounts-statement', [
            'account'    => $account->only('id', 'name', 'account_number', 'email', 'extra_emails', 'phone', 'address'),
            'statement'  => $data,
            'start_date' => $start,
            'end_date'   => $end,
        ]);
    }

    // ── Download PDF ───────────────────────────────────────────────────────
    public function download(Request $request, Account $account)
    {
        $this->authorize('view', $account);
        $request->validate([
            'start' => 'nullable|date',
            'end'   => 'nullable|date|after_or_equal:start',
        ]);

        $end   = $request->input('end',   now()->toDateString());
        $start = $request->input('start', now()->startOfYear()->toDateString());

        return $this->generator
            ->generatePdf($account, $start, $end)
            ->download("account_statement_{$account->account_number}_{$start}_to_{$end}.pdf");
    }

    // ── Clearance letter for a holder who passed the house on ──────────────
    public function clearance(Account $account)
    {
        $this->authorize('view', $account);

        if (!$account->isCleared()) {
            return back()->with('error', 'A clearance letter is available once the account is closed and nothing is owing.');
        }

        $handovers = MeterHandover::with(['meter', 'reading'])
            ->where('from_account_id', $account->id)
            ->orderBy('handover_date')
            ->get();

        return Pdf::loadView('statements.clearance', ['account' => $account, 'handovers' => $handovers])
            ->setPaper('a4')
            ->download("clearance_{$account->account_number}.pdf");
    }

    // ── Email statement ────────────────────────────────────────────────────
    public function send(Request $request, Account $account)
    {
        $this->authorize('view', $account);
        $request->merge(['email' => Account::splitEmails($request->string('email'))]);
        $request->validate([
            'email' => 'required|array|max:10',
            'email.*' => 'email',
            'start' => 'nullable|date',
            'end'   => 'nullable|date|after_or_equal:start',
        ]);

        $end   = $request->input('end',   now()->toDateString());
        $start = $request->input('start', now()->startOfYear()->toDateString());

        $pdfBinary = $this->generator
            ->generatePdf($account, $start, $end)
            ->output();

        $data = $this->generator->buildData($account, $start, $end);

        // Separate emails, so recipients don't see each other's address.
        foreach ($request->email as $email) {
            Mail::to($email)->send(new \App\Mail\AccountStatement($pdfBinary, $account, $data));
        }

        return back()->with('success', 'Account statement sent to ' . implode(', ', $request->email) . '.');
    }
}