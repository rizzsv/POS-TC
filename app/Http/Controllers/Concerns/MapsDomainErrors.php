<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\DomainException;
use Illuminate\Validation\ValidationException;

/**
 * Memetakan domain error master data ke pesan validasi pada field yang tepat.
 *
 * `DomainException` FT-01 merender pesan pada key `authorization` lewat
 * `back()->withErrors()`, yang tidak di-share ke props Inertia sehingga
 * pengguna hanya melihat 422 tanpa penjelasan. `ValidationException` memakai
 * jalur validasi standar dan menaruh pesan pada field yang benar.
 *
 * Hanya pelanggaran aturan input yang diterjemahkan ke validasi. Domain
 * error yang menyatakan objek tidak ada pada business aktor
 * (`BUSINESS_SCOPE_DENIED`) tetap dilempar supaya `DomainException::render()`
 * menghasilkan **404**, bukan redirect dengan pesan validasi. Mengubahnya
 * menjadi 302 akan menyamarkan objek lintas business sebagai input salah,
 * dan status 404 sengaja dipakai agar keberadaan objek tidak bocor.
 */
trait MapsDomainErrors
{
    /**
     * @param  array<string, string>  $overrides  peta kode error → field
     */
    protected function fail(DomainException $e, array $overrides = []): never
    {
        if ($e->errorCode === 'BUSINESS_SCOPE_DENIED') {
            throw $e;
        }

        $field = $overrides[$e->errorCode]
            ?? (str_ends_with($e->errorCode, '_CODE_DUPLICATE') ? 'code' : 'authorization');

        throw ValidationException::withMessages([$field => $e->getMessage()]);
    }
}
