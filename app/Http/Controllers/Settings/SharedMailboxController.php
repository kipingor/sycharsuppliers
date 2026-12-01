<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\SharedMailboxRequest;
use App\Models\SharedMailbox;
use App\Models\SystemSetting;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SharedMailboxController extends Controller
{
    use AuthorizesRequests;

    public function store(SharedMailboxRequest $request): RedirectResponse
    {
        SharedMailbox::create($request->validated());

        return back()->with('success', 'Shared mailbox added.');
    }

    public function update(SharedMailboxRequest $request, SharedMailbox $sharedMailbox): RedirectResponse
    {
        $sharedMailbox->update($request->validated());

        return back()->with('success', 'Shared mailbox updated.');
    }

    public function destroy(Request $request, SharedMailbox $sharedMailbox): RedirectResponse
    {
        $this->authorize('manage', SystemSetting::class);
        $sharedMailbox->delete();

        return back()->with('success', 'Shared mailbox removed.');
    }
}
