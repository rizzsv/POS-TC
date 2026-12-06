<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashService;
use App\Services\Inventory\InventoryMath;
use App\Services\Inventory\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kombinasi metode pembayaran POS (FT-10) pada PostgreSQL asli.
 *
 * Menguji setiap kombinasi yang diizinkan Owner: tunai, transfer, QRIS, dan
 * campurannya. Alokasi harus tepat sama dengan total; kembalian hanya dari
 * tunai; kas masuk tercatat per akun sebesar alokasinya.
 */
class SalePaymentMethodTest extends TestCase
{
    use DatabaseTruncation;

    /**
     * @return array<string, string>
     */
    protected function suiteEnvironment(): array
    {
        return [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => 'temancanggih_test',
            'DB_URL' => '',
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'BCRYPT_ROUNDS' => '4',
        ];
    }

    // ------------------------------------------------- tunai saja

    public function test_cash_only_payment(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '10');

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
            [[
                'payment_method_id' => $f['cashMethod']->id,
                'account_id' => $f['cashAccount']->id,
                'amount' => '10000',
                'cash_received' => '12000',
            ]],
            'cash-1',
        );

        $this->assertSame('10000.0000', (string) $sale->total_amount);
        $this->assertSame('2000.0000', (string) $sale->change_amount);

        // Kas bersih = alokasi tunai, bukan uang diterima.
        $this->assertSame('10000.0000', (string) $this->cash()->balanceOf($f['cashAccount']));
    }

    // ------------------------------------------------- transfer saja

    public function test_transfer_only_payment_is_recorded_immediately(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '5');

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '5', 'unit_price' => '1000']],
            [[
                'payment_method_id' => $f['transferMethod']->id,
                'account_id' => $f['bankAccount']->id,
                'amount' => '5000',
            ]],
            'transfer-1',
        );

        $this->assertSame('0.0000', (string) $sale->change_amount);
        $payment = $sale->payments->first();
        $this->assertNull($payment->cash_received, 'nontunai tidak mengirim uang diterima');
        $this->assertSame('5000.0000', (string) $this->cash()->balanceOf($f['bankAccount']));
    }

    // -------------------------------------------------- QRIS saja

    public function test_qris_only_payment(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '3');

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '3', 'unit_price' => '1000']],
            [[
                'payment_method_id' => $f['qrisMethod']->id,
                'account_id' => $f['qrisAccount']->id,
                'amount' => '3000',
            ]],
            'qris-1',
        );

        $this->assertSame('0.0000', (string) $sale->change_amount);
        $this->assertSame('3000.0000', (string) $this->cash()->balanceOf($f['qrisAccount']));
    }

    // ------------------------------------------- campuran tunai + qris

    public function test_cash_and_qris_mixed(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '47');

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '47', 'unit_price' => '1000']],
            [
                ['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '27000', 'cash_received' => '50000'],
                ['payment_method_id' => $f['qrisMethod']->id, 'account_id' => $f['qrisAccount']->id, 'amount' => '20000'],
            ],
            'cash-qris',
        );

        $this->assertSame('47000.0000', (string) $sale->total_amount);
        $this->assertSame('47000.0000', (string) $sale->paid_amount);
        $this->assertSame('23000.0000', (string) $sale->change_amount);

        // Kembalian hanya dari tunai; QRIS tidak menambah kembalian.
        $this->assertSame('27000.0000', (string) $this->cash()->balanceOf($f['cashAccount']));
        $this->assertSame('20000.0000', (string) $this->cash()->balanceOf($f['qrisAccount']));
        $this->assertSame(2, SalePayment::query()->count());
    }

    // ---------------------------------------- campuran tunai + transfer

    public function test_cash_and_transfer_mixed(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '80');

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '80', 'unit_price' => '1000']],
            [
                ['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '30000', 'cash_received' => '30000'],
                ['payment_method_id' => $f['transferMethod']->id, 'account_id' => $f['bankAccount']->id, 'amount' => '50000'],
            ],
            'cash-transfer',
        );

        $this->assertSame('80000.0000', (string) $sale->total_amount);
        $this->assertSame('0.0000', (string) $sale->change_amount, 'uang tunai pas → tanpa kembalian');
        $this->assertSame('30000.0000', (string) $this->cash()->balanceOf($f['cashAccount']));
        $this->assertSame('50000.0000', (string) $this->cash()->balanceOf($f['bankAccount']));
    }

    // ------------------------------------------- alokasi kurang/lebih

    public function test_allocation_short_by_one_is_rejected(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '10');

        try {
            $this->service()->create(
                $f['actor'], $f['location'], '2026-12-09',
                [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
                [
                    ['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '5000', 'cash_received' => '5000'],
                    ['payment_method_id' => $f['qrisMethod']->id, 'account_id' => $f['qrisAccount']->id, 'amount' => '4999'],
                ],
                'short-1',
            );
            $this->fail('alokasi kurang harus ditolak');
        } catch (DomainException $e) {
            $this->assertSame('SALE_PAYMENT_MISMATCH', $e->errorCode);
        }

        $this->assertSame(0, Sale::query()->count());
    }

    public function test_allocation_over_by_one_is_rejected(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '10');

        try {
            $this->service()->create(
                $f['actor'], $f['location'], '2026-12-09',
                [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
                [
                    ['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '5000', 'cash_received' => '5000'],
                    ['payment_method_id' => $f['qrisMethod']->id, 'account_id' => $f['qrisAccount']->id, 'amount' => '5001'],
                ],
                'over-1',
            );
            $this->fail('alokasi lebih harus ditolak');
        } catch (DomainException $e) {
            $this->assertSame('SALE_PAYMENT_MISMATCH', $e->errorCode);
        }

        $this->assertSame(0, Sale::query()->count());
    }

    // ------------------------------------------ kembalian & akun berbeda

    public function test_change_only_comes_from_cash_even_with_mixed_payment(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '40');

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '40', 'unit_price' => '1000']],
            [
                ['payment_method_id' => $f['qrisMethod']->id, 'account_id' => $f['qrisAccount']->id, 'amount' => '10000'],
                ['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '30000', 'cash_received' => '35000'],
            ],
            'change-mixed',
        );

        $this->assertSame('5000.0000', (string) $sale->change_amount);
        $this->assertSame('30000.0000', (string) $this->cash()->balanceOf($f['cashAccount']));
        $this->assertSame('10000.0000', (string) $this->cash()->balanceOf($f['qrisAccount']));
    }

    /**
     * Regresi: dua metode berbeda ke akun yang sama pada satu penjualan.
     *
     * Ledger punya unique index `(business_id, account_id, source_type,
     * source_id)`. Sebelum perbaikan, alokasi kedua ditolak sebagai duplikat
     * dan penjualan campuran ke satu akun tidak pernah bisa disimpan.
     */
    public function test_two_methods_to_the_same_account_are_merged_into_one_movement(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '20');

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '20', 'unit_price' => '1000']],
            [
                ['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '12000', 'cash_received' => '12000'],
                ['payment_method_id' => $f['qrisMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '8000'],
            ],
            'same-account',
        );

        $this->assertSame('20000.0000', (string) $sale->total_amount);
        $this->assertSame(2, SalePayment::query()->count(), 'dua alokasi tetap tercatat pada penjualan');

        // Satu mutasi kas untuk akun itu, bernilai jumlah kedua alokasi.
        $movements = CashMovement::query()->where('source_type', 'sale')->get();
        $this->assertSame(1, $movements->count());
        $this->assertSame('20000.0000', (string) $movements->first()->amount);
        $this->assertSame('20000.0000', (string) $this->cash()->balanceOf($f['cashAccount']));
    }

    public function test_same_payment_method_can_use_two_different_accounts(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '20');

        $secondBank = Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $f['actor']->business_id,
            'code' => 'BANK2-'.Str::upper(Str::random(4)),
            'name' => 'Bank Kedua',
            'account_type' => 'bank',
            'is_active' => true,
        ]);

        $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '20', 'unit_price' => '1000']],
            [
                ['payment_method_id' => $f['transferMethod']->id, 'account_id' => $f['bankAccount']->id, 'amount' => '12000'],
                ['payment_method_id' => $f['transferMethod']->id, 'account_id' => $secondBank->id, 'amount' => '8000'],
            ],
            'two-accounts',
        );

        $this->assertSame('12000.0000', (string) $this->cash()->balanceOf($f['bankAccount']));
        $this->assertSame('8000.0000', (string) $this->cash()->balanceOf($secondBank));
        $this->assertSame(2, CashMovement::query()->where('source_type', 'sale')->count());
    }

    // ------------------------------------------------- atomicity

    public function test_failed_second_cash_account_rolls_back_whole_sale(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '50');

        try {
            DB::transaction(function () use ($f): void {
                // Akun QRIS dihapus di tengah: mutasi kas kedua gagal.
                DB::table('accounts')->where('id', $f['qrisAccount']->id)->delete();

                $this->service()->create(
                    $f['actor'], $f['location'], '2026-12-09',
                    [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
                    [
                        ['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '5000', 'cash_received' => '5000'],
                        ['payment_method_id' => $f['qrisMethod']->id, 'account_id' => $f['qrisAccount']->id, 'amount' => '5000'],
                    ],
                    'atomic-mixed',
                );
            });
            $this->fail('penjualan seharusnya gagal');
        } catch (\Throwable) {
            // diharapkan
        }

        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(0, SalePayment::query()->count());
        $this->assertSame(0, CashMovement::query()->where('source_type', 'sale')->count());
        $this->assertSame('50.000000', (string) InventoryBalance::query()->sole()->quantity);
    }

    // --------------------------------------------------- idempotency

    public function test_mixed_payment_idempotency(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '50');

        $lines = [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']];
        $payments = [
            ['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '4000', 'cash_received' => '4000'],
            ['payment_method_id' => $f['qrisMethod']->id, 'account_id' => $f['qrisAccount']->id, 'amount' => '6000'],
        ];

        $a = $this->service()->create($f['actor'], $f['location'], '2026-12-09', $lines, $payments, 'idem-mix');
        $b = $this->service()->create($f['actor'], $f['location'], '2026-12-09', $lines, $payments, 'idem-mix');

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(2, SalePayment::query()->count(), 'dua alokasi, bukan empat');
        $this->assertSame(2, CashMovement::query()->where('source_type', 'sale')->count());
    }

    // -------------------------------------------------------- helpers

    private function service(): SaleService
    {
        return $this->app->make(SaleService::class);
    }

    private function cash(): CashService
    {
        return $this->app->make(CashService::class);
    }

    /**
     * @param  array<string, mixed>  $f
     */
    private function seedStock(array $f, string $quantity): void
    {
        $value = InventoryMath::value(InventoryMath::of($quantity)->multipliedBy('1000'));

        $this->app->make(InventoryService::class)->postReceipt(
            $f['actor'], $f['location'],
            [[
                'product_id' => $f['product']->id,
                'quantity' => $quantity,
                'inventory_value' => (string) $value,
                'physical_date' => '2026-12-09',
            ]],
            'seed-'.Str::random(6),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $actor = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Kasir',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        $location = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-'.Str::upper(Str::random(4)),
            'name' => 'Toko',
            'is_active' => true,
        ]);

        DB::table('user_location_access')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $actor->id,
            'location_id' => $location->id,
            'created_at' => now(),
        ]);

        $makeAccount = fn (string $type, string $code): ?Account => Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => $code.'-'.Str::upper(Str::random(4)),
            'name' => 'Akun '.$code,
            'account_type' => $type,
            'is_active' => true,
        ]);

        $makeMethod = fn (string $type, string $label): PaymentMethod => PaymentMethod::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => $label.'-'.Str::upper(Str::random(4)),
            'name' => $label,
            'method_type' => $type,
            'is_active' => true,
        ]);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => 'SL-'.Str::upper(Str::random(6)),
            'name' => 'Produk Uji',
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        $pcs = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => '1000',
        ]);

        return [
            'actor' => $actor,
            'location' => $location,
            'product' => $product,
            'pcs' => $pcs,
            'cashAccount' => $makeAccount('cash', 'KAS'),
            'bankAccount' => $makeAccount('bank', 'BANK'),
            'qrisAccount' => $makeAccount('bank', 'QRIS'),
            'cashMethod' => $makeMethod('cash', 'Tunai'),
            'transferMethod' => $makeMethod('bank_transfer', 'Transfer'),
            'qrisMethod' => $makeMethod('qris_manual', 'QRIS'),
        ];
    }
}
