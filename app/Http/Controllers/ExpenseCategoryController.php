<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Partners\StoreExpenseCategoryRequest;
use App\Http\Requests\Partners\UpdateExpenseCategoryRequest;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\ExpenseCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Master kategori biaya (FT-03).
 *
 * Seluruh query dibatasi `business_id` aktor; objek dari business lain
 * ditolak service sebagai 404 `BUSINESS_SCOPE_DENIED` agar keberadaannya
 * tidak bocor lewat 403.
 */
class ExpenseCategoryController extends Controller
{
    use MapsDomainErrors;

    public function __construct(private readonly ExpenseCategoryService $expenseCategories) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $expenseCategories = ExpenseCategory::query()
            ->where('business_id', $actor->business_id)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'description', 'is_operating_expense', 'is_active']);

        return Inertia::render('partners/ExpenseCategories', [
            'expenseCategories' => $expenseCategories,
            'can' => [
                'manage' => $actor->hasPermission('expense_categories.manage'),
            ],
        ]);
    }

    public function store(StoreExpenseCategoryRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->expenseCategories->create($actor, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('expense-categories.index')->with('status', 'Kategori biaya berhasil dibuat.');
    }

    public function update(UpdateExpenseCategoryRequest $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->expenseCategories->update($actor, $expenseCategory, $request->validated());
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('expense-categories.index')->with('status', 'Kategori biaya berhasil diperbarui.');
    }

    public function destroy(Request $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $this->expenseCategories->delete($actor, $expenseCategory);
        } catch (DomainException $e) {
            $this->fail($e);
        }

        return redirect()->route('expense-categories.index')->with('status', 'Kategori biaya berhasil dihapus.');
    }
}
