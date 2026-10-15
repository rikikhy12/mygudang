<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        if (! auth()->check()) {
            return redirect()->route('login');
        }

        $user = auth()->user();

        // Superadmin bypass
        if ($user->hasRole('admin')) {
            return $next($request);
        }

        $parsedPermissions = [];
        foreach ($permissions as $p) {
            foreach (explode(',', $p) as $single) {
                $trimmed = trim($single);
                if ($trimmed !== '') {
                    $parsedPermissions[] = $trimmed;
                }
            }
        }

        foreach ($parsedPermissions as $permission) {
            if ($user->hasPermission($permission)) {
                return $next($request);
            }
        }

        abort(403, 'Anda tidak memiliki hak akses untuk tindakan atau halaman ini.');
    }
}
