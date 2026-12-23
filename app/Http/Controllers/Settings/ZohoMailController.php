<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Services\ZohoMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ZohoMailController extends Controller
{
    public function __construct(private ZohoMail $zoho) {}

    public function connect(Request $request): RedirectResponse
    {
        abort_unless($this->zoho->configured(), 404);

        $request->session()->put('zoho_state', $state = Str::random(40));

        return redirect()->away($this->zoho->authorizeUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $state = (string) $request->session()->pull('zoho_state');
        abort_unless($state !== '' && hash_equals($state, $request->string('state')->toString()), 403);

        if (! $request->filled('code')) {
            return to_route('profile.edit')->with('error', 'Zoho Mail was not connected.');
        }

        try {
            $this->zoho->connect($request->user(), $request->string('code')->toString());
        } catch (Throwable $e) {
            Log::warning('Zoho Mail could not be connected', ['user_id' => $request->user()->id, 'error' => $e->getMessage()]);

            return to_route('profile.edit')->with('error', 'Zoho Mail could not be connected. Please try again.');
        }

        return to_route('profile.edit')->with('success', 'Zoho Mail connected.');
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $this->zoho->disconnect($request->user());

        return to_route('profile.edit')->with('success', 'Zoho Mail disconnected.');
    }
}
