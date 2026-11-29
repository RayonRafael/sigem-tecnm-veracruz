<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->activo) {
            Auth::logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                abort(403, 'Tu cuenta ha sido desactivada.');
            }

            $loginUrl = str_starts_with($request->path(), 'servicio-social')
                ? '/servicio-social/login'
                : '/admin/login';

            return redirect($loginUrl)->with('error', 'Tu cuenta ha sido desactivada.');
        }

        return $next($request);
    }
}
