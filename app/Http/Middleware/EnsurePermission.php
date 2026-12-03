<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak pengguna nonaktif dan memastikan permission ada di backend.
 *
 * Permission dihitung per request dari role aktif, tanpa cache lintas
 * pengguna, sehingga perubahan hak akses langsung berlaku dan tidak bocor.
 */
class EnsurePermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if ($user === null) {
            return redirect()->guest(route('login'));
        }

        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(Response::HTTP_FORBIDDEN, 'Akun tidak aktif.');
        }

        if ($permissions !== [] && ! $user->hasAnyPermission($permissions)) {
            abort(Response::HTTP_FORBIDDEN, 'Anda tidak memiliki izin untuk aksi ini.');
        }

        return $next($request);
    }
}
