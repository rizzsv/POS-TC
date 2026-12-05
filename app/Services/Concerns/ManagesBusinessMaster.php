<?php

namespace App\Services\Concerns;

use App\Exceptions\DomainException;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Operasi CRUD standar master data per business (FT-03).
 *
 * Master pemasok, akun kas/bank, kategori biaya, dan metode pembayaran
 * berbagi invariant yang sama:
 *
 * 1. `business_id` selalu diambil dari aktor, tidak pernah dari request.
 * 2. Objek dari business lain ditolak sebagai "tidak ditemukan"
 *    (`BUSINESS_SCOPE_DENIED`, 404) agar keberadaannya tidak bocor.
 * 3. Kode unik per business dijaga unique constraint database; pelanggaran
 *    diterjemahkan ke domain error 422, bukan 500.
 * 4. Penghapusan memakai soft delete supaya rujukan lama tetap dapat
 *    ditampilkan. Master yang masih direferensikan transaksi harus
 *    dinonaktifkan, bukan dihapus; modul transaksi belum ada sehingga
 *    pemeriksaan rujukan tinggal ditambahkan di `assertDeletable()`.
 *
 * Trait ini dipakai oleh empat master FT-03 yang memang seragam. Ia tidak
 * ditawarkan sebagai kerangka umum: setiap master baru harus dievaluasi
 * apakah invariant-nya benar-benar sama.
 */
trait ManagesBusinessMaster
{
    /**
     * Nama model yang dikelola, mis. `App\Models\Supplier`, `App\Models\Account`.
     *
     * @return class-string<Model>
     */
    abstract protected function modelClass(): string;

    /**
     * Kode entitas untuk domain error, mis. `SUPPLIER`, `ACCOUNT`.
     */
    abstract protected function errorCode(): string;

    /**
     * Label entitas untuk pesan pengguna, mis. "pemasok", "akun".
     */
    abstract protected function label(): string;

    /**
     * Kolom yang boleh diisi dari request, sudah divalidasi FormRequest.
     *
     * @return array<int, string>
     */
    abstract protected function fillableFields(): array;

    /**
     * Dipanggil sebelum delete. Default: tidak ada referensi yang memblokir.
     */
    protected function assertDeletable(User $actor, Model $model): void {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): Model
    {
        $attributes = $this->onlyFillable($data);
        $attributes['id'] = (string) Str::orderedUuid();
        $attributes['business_id'] = $actor->business_id;

        try {
            /** @var Model $model */
            $model = $this->modelClass()::query()->create($attributes);
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateCode((string) ($attributes['code'] ?? ''));
        }

        return $model;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Model $model, array $data): Model
    {
        $this->assertInBusiness($actor, $model);

        $attributes = $this->onlyFillable($data);

        if ($attributes === []) {
            return $model;
        }

        try {
            $model->fill($attributes)->save();
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateCode((string) ($attributes['code'] ?? $model->getAttribute('code')));
        }

        return $model;
    }

    public function delete(User $actor, Model $model): void
    {
        $this->assertInBusiness($actor, $model);
        $this->assertDeletable($actor, $model);

        DB::transaction(static fn () => $model->delete());
    }

    /**
     * Menonaktifkan atau mengaktifkan master tanpa menghapus datanya.
     */
    public function setActive(User $actor, Model $model, bool $active): Model
    {
        return $this->update($actor, $model, ['is_active' => $active]);
    }

    private function assertInBusiness(User $actor, Model $model): void
    {
        if ($model->getAttribute('business_id') !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function onlyFillable(array $data): array
    {
        return array_intersect_key($data, array_flip($this->fillableFields()));
    }

    private function duplicateCode(string $code): DomainException
    {
        return new DomainException(
            "Kode {$this->label()} \"{$code}\" sudah dipakai pada business ini.",
            $this->errorCode(),
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
