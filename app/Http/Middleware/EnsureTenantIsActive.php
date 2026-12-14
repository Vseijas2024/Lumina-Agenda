<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return redirect()->route('login');
        }

        if ($user->role === 'super_admin') {
            return $next($request);
        }

        $tenant = $user->tenant;

        if (! $tenant || ! ($tenant->is_active ?? true)) {
            abort(403, 'Tu negocio se encuentra temporalmente suspendido. Contacta con administración.');
        }

        return $next($request);
    }
}