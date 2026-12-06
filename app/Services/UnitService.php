<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aturan domain master satuan (FT-02).
 *
 * Seluruh operasi dibatasi business aktor: satuan dari business lain tidak
 * dapat dibaca maupun diubah, dan tidak dapat dipakai sebagai satuan dasar
 * produk.
 */
class UnitService
{
    /**
     * @param  array{code: string, name: string, allows_decimal?: bool}  $data
     */
    public function create(User $actor, array $data): Unit
    {
        try {
            return Unit::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $actor->business_id,
                'code' => $data['code'],
                'name' => $data['name'],
                'allows_decimal' => $data['allows_decimal'] ?? false,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateCode($data['code']);
        }
    }

    /**
     * @param  array{code?: string, name?: string, allows_decimal?: bool}  $data
     */
    public function update(User $actor, Unit $unit, array $data): Unit
    {
        $this->assertInBusiness($actor, $unit);

        try {
            $unit->fill([
                'code' => $data['code'] ?? $unit->code,
                'name' => $data['name'] ?? $unit->name,
                'allows_decimal' => array_key_exists('allows_decimal', $data)
                    ? (bool) $data['allows_decimal']
                    : $unit->allows_decimal,
            ])->save();

            return $unit;
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateCode($data['code'] ?? $unit->code);
        }
    }

    /**
     * Menghapus satuan yang belum dipakai.
     *
     * Satuan yang masih menjadi satuan dasar produk atau masih terpasang
     * pada `product_units` ditolak: menghapusnya akan memutus arti konversi
     * kuantitas yang sudah tercatat.
     */
    public function delete(User $actor, Unit $unit): void
    {
        $this->assertInBusiness($actor, $unit);

        if (Product::query()->where('base_unit_id', $unit->id)->exists()) {
            throw new DomainException(
                'Satuan tidak dapat dihapus karena masih menjadi satuan dasar produk.',
                'UNIT_IN_USE',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        if (ProductUnit::query()->where('unit_id', $unit->id)->exists()) {
            throw new DomainException(
                'Satuan tidak dapat dihapus karena masih dipakai produk sebagai satuan kemasan.',
                'UNIT_IN_USE',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        DB::transaction(fn () => $unit->delete());
    }

    private function assertInBusiness(User $actor, Unit $unit): void
    {
        if ($unit->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }
    }

    private function duplicateCode(string $code): DomainException
    {
        return new DomainException(
            "Kode satuan \"{$code}\" sudah dipakai pada business ini.",
            'UNIT_CODE_DUPLICATE',
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
