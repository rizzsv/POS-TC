<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Services\Concerns\ManagesBusinessMaster;

/**
 * Aturan domain master metode pembayaran (FT-03).
 */
class PaymentMethodService
{
    use ManagesBusinessMaster;

    protected function modelClass(): string
    {
        return PaymentMethod::class;
    }

    protected function errorCode(): string
    {
        return 'PAYMENT_METHOD_CODE_DUPLICATE';
    }

    protected function label(): string
    {
        return 'metode pembayaran';
    }

    protected function fillableFields(): array
    {
        return ['code', 'name', 'method_type', 'is_active'];
    }
}
