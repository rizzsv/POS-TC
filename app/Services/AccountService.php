<?php

namespace App\Services;

use App\Models\Account;
use App\Services\Concerns\ManagesBusinessMaster;

/**
 * Aturan domain master akun kas dan bank (FT-03).
 *
 * Akun tidak menyimpan saldo: `opening_balance` bukan kolom yang dapat diisi
 * dari form. Saldo berasal dari transaksi (lihat model Account).
 */
class AccountService
{
    use ManagesBusinessMaster;

    protected function modelClass(): string
    {
        return Account::class;
    }

    protected function errorCode(): string
    {
        return 'ACCOUNT_CODE_DUPLICATE';
    }

    protected function label(): string
    {
        return 'akun';
    }

    protected function fillableFields(): array
    {
        return ['code', 'name', 'account_type', 'is_active'];
    }
}
