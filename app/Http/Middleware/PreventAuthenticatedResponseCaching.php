<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencegah halaman terautentikasi dipulihkan dari cache browser.
 *
 * Tanpa ini, tombol Back setelah logout dapat menampilkan kembali halaman
 * privat dari back-forward cache atau cache HTTP, sehingga data pengguna
 * terlihat walau sesi sudah berakhir.
 *
 * Respons terautentikasi diberi `Cache-Control: no-store` agar tidak disimpan
 * maupun dipulihkan. Respons publik (login) tidak disentuh supaya perilaku
 * cache normal tetap berlaku.
 */
class PreventAuthenticatedResponseCaching
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->user() === null) {
            return $response;
        }

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }
}
