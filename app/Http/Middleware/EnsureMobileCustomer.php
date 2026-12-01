<?php

namespace App\Http\Middleware;

use App\Models\Resident;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $resident = $request->user();
        $token = $resident?->currentAccessToken();

        abort_unless(
            $resident instanceof Resident && $token && $token->can('customer'),
            403
        );

        return $next($request);
    }
}
