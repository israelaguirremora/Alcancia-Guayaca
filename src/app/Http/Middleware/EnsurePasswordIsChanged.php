<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * After `usuario:restablecer-clave`, the user can only change the temporary
 * password or sign out: every other request goes to /cambiar-clave.
 */
class EnsurePasswordIsChanged
{
    /** Routes still allowed while the change is pending. */
    private const ALLOWED = ['password.change', 'password.change.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && $user->must_change_password && ! $request->routeIs(...self::ALLOWED)) {
            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
