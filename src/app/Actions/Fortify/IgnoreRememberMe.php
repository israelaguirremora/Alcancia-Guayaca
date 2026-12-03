<?php

namespace App\Actions\Fortify;

use Closure;
use Illuminate\Http\Request;

/**
 * First step of the login pipeline: there is no "remember me", so a
 * "remember" field sent by hand is ignored (no remember cookie is created).
 */
class IgnoreRememberMe
{
    public function handle(Request $request, Closure $next): mixed
    {
        $request->merge(['remember' => false]);

        return $next($request);
    }
}
