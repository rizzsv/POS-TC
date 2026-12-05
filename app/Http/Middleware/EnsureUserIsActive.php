<?php

namespace App\Http\Middleware;

use App\Services\SessionRevocationService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menolak session yang tidak lagi sah.
 *
 * Dua kondisi diperiksa:
 * 1. Pengguna nonaktif, termasuk yang sesinya masih hidup setelah dinonaktifkan
 *    oleh admin lain.
 * 2. Versi hak akses session tidak cocok dengan versi pengguna, yaitu session
 *    lama setelah role, location access, atau status berubah.
 *
 * Keduanya mengakhiri session sehingga pengguna harus login ulang dan
 * memperoleh hak akses terbaru.
 */
class EnsureUserIsActive
{
    /**
     * Kunci session untuk menyimpan versi hak akses saat autentikasi.
     */
    public const VERSION_KEY = 'auth.access_version';

    public function __construct(private readonly SessionRevocationService $revocation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            return $next($request);
        }

        if (! $user->is_active) {
            $this->endSession($request);

            abort(Response::HTTP_FORBIDDEN, 'Akun tidak aktif.');
        }

        $sessionVersion = $request->session()->get(self::VERSION_KEY);

        if (! $this->revocation->isVersionCurrent($user, $sessionVersion)) {
            $this->endSession($request);

            abort(Response::HTTP_FORBIDDEN, 'Hak akses Anda berubah. Silakan masuk kembali.');
        }

        return $next($request);
    }

    private function endSession(Request $request): void
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}
