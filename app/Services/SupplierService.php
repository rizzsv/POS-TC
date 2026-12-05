<?php

namespace App\Services;

use App\Models\Supplier;
use App\Services\Concerns\ManagesBusinessMaster;

/**
 * Aturan domain master pemasok (FT-03).
 */
class SupplierService
{
    use ManagesBusinessMaster;

    protected function modelClass(): string
    {
        return Supplier::class;
    }

    protected function errorCode(): string
    {
        return 'SUPPLIER_CODE_DUPLICATE';
    }

    protected function label(): string
    {
        return 'pemasok';
    }

    protected function fillableFields(): array
    {
        return ['code', 'name', 'phone', 'email', 'address', 'default_due_days', 'is_active', 'notes'];
    }
}
