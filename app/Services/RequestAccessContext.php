<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Konteks akses pengguna untuk satu request.
 *
 * Rekomendasi Handbook FT-01 poin 3: "Ambil daftar lokasi yang diizinkan sekali
 * per request dan simpan pada konteks user untuk dipakai seluruh query".
 *
 * Disimpan pada instance Request, bukan static property atau cache global:
 * - umurnya tepat satu request, sehingga tidak bocor ke request lain;
 * - tidak dibagi antar pengguna karena setiap request punya objek sendiri;
 * - perubahan hak akses langsung terlihat pada request berikutnya karena
 *   tidak ada cache yang bertahan lebih lama dari request.
 */
class RequestAccessContext
{
    private const KEY = 'ft01.allowed_location_ids';

    /**
     * ID lokasi yang diizinkan, diambil maksimal sekali per request.
     *
     * @return array<int, string>
     */
    public function allowedLocationIds(Request $request, User $user): array
    {
        if (! $request->attributes->has(self::KEY)) {
            $request->attributes->set(self::KEY, $user->allowedLocationIds());
        }

        /** @var array<int, string> $ids */
        $ids = $request->attributes->get(self::KEY);

        return $ids;
    }

    /**
     * Apakah pengguna boleh menyentuh lokasi ini pada request berjalan.
     */
    public function allowsLocation(Request $request, User $user, string $locationId): bool
    {
        return in_array($locationId, $this->allowedLocationIds($request, $user), true);
    }

    /**
     * Buang konteks, mis. setelah hak akses diubah pada request yang sama.
     */
    public function forget(Request $request): void
    {
        $request->attributes->remove(self::KEY);
    }
}
