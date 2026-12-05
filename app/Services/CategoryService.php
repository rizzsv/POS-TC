<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aturan domain master kategori (FT-02).
 *
 * Keputusan Project Owner §D: tanpa hierarki dan tanpa kode kategori.
 * Kategori yang masih dipakai produk menolak penghapusan.
 */
class CategoryService
{
    /**
     * @param  array{name: string, description?: string|null}  $data
     */
    public function create(User $actor, array $data): Category
    {
        try {
            return Category::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $actor->business_id,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateName($data['name']);
        }
    }

    /**
     * @param  array{name?: string, description?: string|null}  $data
     */
    public function update(User $actor, Category $category, array $data): Category
    {
        $this->assertInBusiness($actor, $category);

        try {
            $category->fill([
                'name' => $data['name'] ?? $category->name,
                'description' => array_key_exists('description', $data)
                    ? $data['description']
                    : $category->description,
            ])->save();

            return $category;
        } catch (UniqueConstraintViolationException) {
            throw $this->duplicateName($data['name'] ?? $category->name);
        }
    }

    /**
     * Menghapus kategori yang tidak lagi dipakai produk.
     */
    public function delete(User $actor, Category $category): void
    {
        $this->assertInBusiness($actor, $category);

        if (Product::query()->where('category_id', $category->id)->exists()) {
            throw new DomainException(
                'Kategori tidak dapat dihapus karena masih dipakai produk.',
                'CATEGORY_IN_USE',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        DB::transaction(fn () => $category->delete());
    }

    private function assertInBusiness(User $actor, Category $category): void
    {
        if ($category->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }
    }

    private function duplicateName(string $name): DomainException
    {
        return new DomainException(
            "Nama kategori \"{$name}\" sudah dipakai pada business ini.",
            'CATEGORY_NAME_DUPLICATE',
            Response::HTTP_UNPROCESSABLE_ENTITY,
        );
    }
}
