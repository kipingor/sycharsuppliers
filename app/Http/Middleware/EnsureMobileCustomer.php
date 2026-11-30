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
        abort_unless($request->user() instanceof Resident, 403);

        return $next($request);
    }
}
