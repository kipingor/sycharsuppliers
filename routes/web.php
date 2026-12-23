<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountRepairController;
use App\Http\Controllers\AccountStatementController;
use App\Http\Controllers\ContactCheckController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmailLogController;
use App\Http\Controllers\PayLinkController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ResidentController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn() => Inertia::render('welcome'))->name('home');

// ── Pay links on bills (public) ─────────────────────────────────────────────
Route::middleware('throttle:30,1')->group(function () {
    Route::get('pay/return', [PayLinkController::class, 'return'])->name('pay.return');
    Route::get('pay/{billing}/{code}', [PayLinkController::class, 'pay'])->name('pay.bill');
});

Route::middleware(['auth', 'verified'])->group(function () {
    require __DIR__ . '/billing.php';

    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ── Accounts ────────────────────────────────────────────────────────────
    // Before the resource, so "repairs" is not read as an account id.
    Route::get('accounts/repairs', [AccountRepairController::class, 'index'])->name('accounts.repairs');
    Route::post('accounts/repairs/{audit}/dismiss', [AccountRepairController::class, 'dismiss'])->name('accounts.repairs.dismiss');
    Route::prefix('accounts/contact-check')->name('contact-check.')->controller(ContactCheckController::class)->group(function () {
        Route::get('/',                      'index')->name('index');
        Route::post('/confirm',              'confirm')->name('confirm');
        Route::put('/accounts/{account}',    'updateAccount')->name('account');
        Route::put('/residents/{resident}',  'updateResident')->name('resident');
    });
    Route::resource('accounts', AccountController::class);
    Route::post('accounts/generate-from-residents', [AccountController::class, 'generateFromResidents'])
        ->name('accounts.generate-from-residents');
    Route::prefix('accounts/{account}')->name('accounts.')->group(function () {
        Route::get('/statement',          [AccountStatementController::class, 'show'])->name('statement');
        Route::get('/statement/download', [AccountStatementController::class, 'download'])->name('statement.download');
        Route::post('/statement/send',    [AccountStatementController::class, 'send'])->name('statement.send');
        Route::get('/clearance',          [AccountStatementController::class, 'clearance'])->name('clearance');
        Route::get('/repair',             [AccountRepairController::class, 'create'])->name('repair.create');
        Route::post('/repair',            [AccountRepairController::class, 'store'])->name('repair');
    });

    // ── Residents ────────────────────────────────────────────────────────────
    Route::resource('residents', ResidentController::class);

    // ── Expenses ────────────────────────────────────────────────────────────
    Route::resource('expenses', \App\Http\Controllers\ExpenseController::class);
    Route::post('expenses/{expense}/approve',  [\App\Http\Controllers\ExpenseController::class, 'approve'])->name('expenses.approve');
    Route::post('expenses/{expense}/reject',   [\App\Http\Controllers\ExpenseController::class, 'reject'])->name('expenses.reject');
    Route::get('expense-budgets',              [\App\Http\Controllers\ExpenseController::class, 'budgets'])->name('expenses.budgets');
    Route::post('expense-budgets',             [\App\Http\Controllers\ExpenseController::class, 'storeBudget'])->name('expenses.budgets.store');
    Route::delete('expense-budgets/{budget}',  [\App\Http\Controllers\ExpenseController::class, 'destroyBudget'])->name('expenses.budgets.destroy');

    // ── Employees ────────────────────────────────────────────────────────────
    Route::resource('employees', \App\Http\Controllers\EmployeeController::class);

    // ── Emails ──────────────────────────────────────────────────────────────
    Route::prefix('emails')->name('emails.')->group(function () {
        Route::get('/',                  [EmailLogController::class, 'index'])->name('index');
        Route::get('/compose',           [EmailLogController::class, 'compose'])->name('compose');
        Route::post('/send',             [EmailLogController::class, 'send'])->name('send');
        Route::post('/send-bulk',        [EmailLogController::class, 'sendBulk'])->name('send-bulk');
        Route::post('/send-overdue',     [EmailLogController::class, 'sendOverdue'])->name('send-overdue');
        Route::post('/{emailLog}/claim', [EmailLogController::class, 'claim'])->name('claim');
        Route::get('/{emailLog}',        [EmailLogController::class, 'show'])->name('show');
        Route::get('/{emailLog}/reply',  [EmailLogController::class, 'reply'])->name('reply');
        Route::post('/{emailLog}/read',  [EmailLogController::class, 'markRead'])->name('mark-read');
        Route::delete('/{emailLog}',     [EmailLogController::class, 'destroy'])->name('destroy');
    });

    // ── Reports ──────────────────────────────────────────────────────────────
    Route::prefix('reports')->name('reports.')->middleware('role_or_permission:admin|accountant|view-reports')->group(function () {
        Route::get('/',              [ReportsController::class, 'index'])->name('index');
        Route::get('/tax',           [ReportsController::class, 'taxReport'])->name('tax');
        Route::get('/tax/download',  [ReportsController::class, 'downloadTaxReport'])->name('tax.download');
        Route::get('/expenses',      [ReportsController::class, 'expenseReport'])->name('expenses');
        Route::get('/pl',            [ReportsController::class, 'plReport'])->name('pl');
        Route::get('/aging',         [ReportsController::class, 'agingReport'])->name('aging');
        Route::get('/debtors',       [ReportsController::class, 'debtorsReport'])->name('debtors');
        Route::get('/conflicts',     [ReportsController::class, 'conflicts'])->name('conflicts');
    });
});

require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';