<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Penyaji dokumentasi API untuk environment development.
 *
 * Spesifikasi dibaca langsung dari `docs/api/openapi.yaml` yang merupakan
 * satu-satunya sumber kebenaran, sehingga tidak ada salinan yang bisa basi.
 *
 * `local.only` didaftarkan bersamaan dengan route ini di
 * `bootstrap/app.php`, jadi di luar `APP_ENV=local` kedua route tidak
 * terdaftar sama sekali (404 dari router), bukan sekadar disembunyikan.
 */
class ApiDocumentationController extends Controller
{
    public function spec(): Response
    {
        $path = base_path('docs/api/openapi.yaml');

        abort_unless(is_file($path), 404, 'OpenAPI specification belum tersedia.');

        return response((string) file_get_contents($path), 200, [
            'Content-Type' => 'application/yaml; charset=utf-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function ui(): Response
    {
        return response()->view('docs.swagger', [
            'specUrl' => route('docs.openapi'),
        ], 200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            // Halaman dokumentasi tidak boleh dipakai sebagai base URL relatif
            // oleh pengunjung yang membuka langsung aset vendor.
            'X-Frame-Options' => 'DENY',
        ]);
    }
}
