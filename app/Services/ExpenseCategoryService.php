<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Services\Concerns\ManagesBusinessMaster;

/**
 * Aturan domain master kategori biaya (FT-03).
 */
class ExpenseCategoryService
{
    use ManagesBusinessMaster;

    protected function modelClass(): string
    {
        return ExpenseCategory::class;
    }

    protected function errorCode(): string
    {
        return 'EXPENSE_CATEGORY_CODE_DUPLICATE';
    }

    protected function label(): string
    {
        return 'kategori biaya';
    }

    protected function fillableFields(): array
    {
        return ['code', 'name', 'description', 'is_operating_expense', 'is_active'];
    }
}
