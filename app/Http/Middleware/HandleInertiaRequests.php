<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * Root Blade template rendered for every Inertia response.
     */
    protected $rootView = 'app';

    /**
     * Determine the asset version (forces a full reload when the build changes).
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Nilai yang dibagikan ke setiap halaman Inertia.
     *
     * `flash` membawa pesan status dan ringkasan singkat hasil aksi yang baru
     * selesai — mis. ringkasan pembelian FT-05. Flash hanya hidup untuk satu
     * request berikutnya, jadi halaman menampilkannya sekali lalu hilang.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'flash' => [
                'status' => fn (): ?string => $request->session()->get('status'),
                'purchase' => fn (): mixed => $request->session()->get('purchase'),
            ],
        ];
    }
}
