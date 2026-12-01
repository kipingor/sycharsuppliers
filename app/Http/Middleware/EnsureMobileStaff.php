<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMobileStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless(
            $user instanceof User &&
                $user->hasAnyRole(['admin', 'accountant', 'field_officer', 'field_agent', 'manager', 'sales']),
            403
        );

        return $next($request);
    }
}
