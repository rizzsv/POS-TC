<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Requests\Products\StoreCategoryRequest;
use App\Http\Requests\Products\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\User;
use App\Services\CategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryService $categories) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        // withCount mencegah N+1 saat menampilkan jumlah produk per kategori.
        $categories = Category::query()
            ->where('business_id', $actor->business_id)
            ->withCount('products')
            ->orderBy('name')
            ->get(['id', 'name', 'description']);

        return Inertia::render('categories/Index', [
            'categories' => $categories,
            'can' => [
                'manage' => $actor->hasPermission('categories.manage'),
            ],
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->categories->create($actor, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('categories.index')->with('status', 'Kategori berhasil dibuat.');
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->categories->update($actor, $category, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('categories.index')->with('status', 'Kategori berhasil diperbarui.');
    }

    public function destroy(Request $request, Category $category): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->categories->delete($actor, $category);
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('categories.index')->with('status', 'Kategori berhasil dihapus.');
    }

    /**
     * Memetakan domain error ke pesan validasi pada field yang tepat.
     *
     * `DomainException` FT-01 merender pesan pada key `authorization` lewat
     * `back()->withErrors()`, yang tidak di-share ke props Inertia sehingga
     * pengguna hanya melihat 422 tanpa penjelasan. `ValidationException`
     * memakai jalur validasi standar dan menaruh pesan pada field yang benar.
     */
    private function fail(DomainException $e): never
    {
        $field = match ($e->errorCode) {
            'CATEGORY_NAME_DUPLICATE' => 'name',
            'CATEGORY_IN_USE' => 'name',
            'UNIT_CODE_DUPLICATE' => 'code',
            'UNIT_IN_USE' => 'code',
            default => 'authorization',
        };

        throw ValidationException::withMessages([$field => $e->getMessage()]);
    }
}
