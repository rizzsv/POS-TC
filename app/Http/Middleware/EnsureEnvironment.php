<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengizinkan request hanya pada environment tertentu.
 *
 * Laravel 13 tidak lagi menyediakan middleware `env:*` di `bootstrap/app.php`,
 * jadi pembatasan akses dokumentasi API memakai middleware sendiri. Nama
 * environment diambil dari `app()->environment()`, artinya `APP_ENV=local`.
 * Di luar daftar environment, request berakhir 404 lewat `abort(404)` agar
 * keberadaan route dokumentasi tidak bocor.
 */
class EnsureEnvironment
{
    public function handle(Request $request, Closure $next, string ...$environments): Response
    {
        abort_unless(app()->environment($environments), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
