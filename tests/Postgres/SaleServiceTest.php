<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CostEvent;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockMovement;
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
 * Penjualan POS (FT-10) pada PostgreSQL asli.
 *
 * Angka diuji persis. Setiap checkout harus menghasilkan dokumen, item,
 * pembayaran, stok keluar, snapshot HPP, dan kas masuk sekaligus — atau tidak
 * sama sekali.
 */
class SaleServiceTest extends TestCase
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

    // ------------------------------------------- contoh wajib: pembayaran

    /**
     * Total 47.000; tunai 27.000, QRIS 20.000; tunai diterima 50.000.
     * Kembalian 23.000, kas tunai bersih 27.000, akun QRIS 20.000.
     */
    public function test_mixed_payment_with_change(): void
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
            'mix-1',
        );

        $this->assertSame('47000.0000', (string) $sale->total_amount);
        $this->assertSame('47000.0000', (string) $sale->paid_amount);
        $this->assertSame('23000.0000', (string) $sale->change_amount);

        $payments = $sale->payments->keyBy(fn (SalePayment $p) => (string) $p->account_id);

        // Kas tunai bersih = alokasi tunai, bukan uang diterima.
        $this->assertSame('27000.0000', (string) $payments[$f['cashAccount']->id]->amount);
        $this->assertSame('50000.0000', (string) $payments[$f['cashAccount']->id]->cash_received);
        $this->assertSame('23000.0000', (string) $payments[$f['cashAccount']->id]->change_amount);
        $this->assertSame('20000.0000', (string) $payments[$f['qrisAccount']->id]->amount);
        $this->assertSame('0.0000', (string) $payments[$f['qrisAccount']->id]->change_amount);

        $cash = $this->app->make(CashService::class);
        $this->assertSame('27000.0000', (string) $cash->balanceOf($f['cashAccount']));
        $this->assertSame('20000.0000', (string) $cash->balanceOf($f['qrisAccount']));
    }

    public function test_non_cash_payment_never_produces_change(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '10');

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
            [['payment_method_id' => $f['qrisMethod']->id, 'account_id' => $f['qrisAccount']->id, 'amount' => '10000']],
            'qris-1',
        );

        $this->assertSame('0.0000', (string) $sale->change_amount);
        $this->assertSame('10000.0000', (string) $this->app->make(CashService::class)->balanceOf($f['qrisAccount']));
    }

    public function test_cash_received_below_allocation_is_rejected(): void
    {
        $f = $this->fixture();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('kurang dari alokasi tunai');

        $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
            [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '10000', 'cash_received' => '9999']],
            'less-1',
        );
    }

    public function test_payment_total_must_equal_sale_total(): void
    {
        $f = $this->fixture();

        foreach (['9999', '10001'] as $i => $amount) {
            try {
                $this->service()->create(
                    $f['actor'], $f['location'], '2026-12-09',
                    [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
                    [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => $amount]],
                    'mismatch-'.$i,
                );
                $this->fail("alokasi {$amount} harus ditolak");
            } catch (DomainException $e) {
                $this->assertSame('SALE_PAYMENT_MISMATCH', $e->errorCode);
            }
        }

        $this->assertSame(0, Sale::query()->count());
    }

    // --------------------------------------- contoh wajib: stok dan HPP

    /**
     * HPP dasar 1.100; jual 2 kemasan isi 3 → 6 satuan dasar, snapshot
     * HPP transaksi 6.600. Pembelian sesudahnya tidak mengubah snapshot.
     */
    public function test_packaging_sale_uses_base_quantity_and_freezes_snapshot(): void
    {
        $f = $this->fixture(packFactor: '3', baseUnitPrice: '1100');

        // Seed HPP dasar 1.100 lewat kontrak FT-07.
        $this->app->make(InventoryService::class)->postReceipt(
            $f['actor'], $f['location'],
            [[
                'product_id' => $f['product']->id,
                'quantity' => '60',
                'inventory_value' => '66000.0000',
                'physical_date' => '2026-12-09',
            ]],
            'seed-hpp',
        );

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pack']->id, 'quantity' => '2', 'unit_price' => '2000']],
            [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '4000']],
            'pack-1',
        );

        $item = $sale->items->first();

        $this->assertSame('6.000000', (string) $item->base_quantity);
        $this->assertSame('3.000000', (string) $item->conversion_factor_snapshot);
        $this->assertSame('1100.00000000', (string) $item->hpp_unit_cost_snapshot);
        $this->assertSame('6600.0000', (string) $item->hpp_total_snapshot);

        // Pembelian mahal sesudah penjualan.
        $this->app->make(InventoryService::class)->postReceipt(
            $f['actor'], $f['location'],
            [[
                'product_id' => $f['product']->id,
                'quantity' => '54',
                'inventory_value' => '108000.0000',
                'physical_date' => '2026-12-10',
            ]],
            'later-purchase',
        );

        $this->assertSame(
            '1100.00000000',
            (string) $item->fresh()->hpp_unit_cost_snapshot,
            'snapshot HPP transaksi lama tidak boleh berubah',
        );
        $this->assertSame('6600.0000', (string) $item->fresh()->hpp_total_snapshot);
    }

    public function test_sale_reduces_stock_by_base_quantity(): void
    {
        $f = $this->fixture(packFactor: '12');

        $this->app->make(InventoryService::class)->postReceipt(
            $f['actor'], $f['location'],
            [['product_id' => $f['product']->id, 'quantity' => '100', 'inventory_value' => '100000.0000', 'physical_date' => '2026-12-09']],
            'seed',
        );

        $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pack']->id, 'quantity' => '2', 'unit_price' => '2000']],
            [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '4000']],
            'stock-1',
        );

        $balance = $this->balance($f['location'], $f['product']->id);
        $this->assertSame('76.000000', (string) $balance->quantity, '100 - (2 x 12)');

        $issue = StockMovement::query()->where('movement_type', 'issue')->sole();
        $this->assertSame('-24.000000', (string) $issue->quantity_delta);
        $this->assertSame('SJ-20261209-0001:'.$f['product']->sku, $issue->source_reference);
    }

    public function test_same_product_in_two_units_is_summed_before_stock_check(): void
    {
        $f = $this->fixture(packFactor: '12');

        // Stok 20 satuan dasar; keranjang butuh 12 + 12 = 24 → harus ditolak.
        $this->app->make(InventoryService::class)->postReceipt(
            $f['actor'], $f['location'],
            [['product_id' => $f['product']->id, 'quantity' => '20', 'inventory_value' => '20000.0000', 'physical_date' => '2026-12-09']],
            'seed-sum',
        );

        $this->expectException(DomainException::class);

        $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [
                ['product_unit_id' => $f['pack']->id, 'quantity' => '1', 'unit_price' => '2000'],
                ['product_unit_id' => $f['pack']->id, 'quantity' => '1', 'unit_price' => '2000'],
            ],
            [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '4000']],
            'sum-1',
        );
    }

    // --------------------------------------- harga dari server

    public function test_changed_price_is_rejected_not_silently_used(): void
    {
        $f = $this->fixture();

        // Harga master dinaikkan setelah keranjang dibuat.
        ProductUnit::query()->where('id', $f['pcs']->id)->update(['sale_price' => '1500']);

        try {
            $this->service()->create(
                $f['actor'], $f['location'], '2026-12-09',
                [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
                [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '10000']],
                'price-1',
            );
            $this->fail('harga lama harus ditolak');
        } catch (DomainException $e) {
            $this->assertSame('SALE_PRICE_CHANGED', $e->errorCode);
            $this->assertSame(409, $e->status);
        }

        $this->assertSame(0, Sale::query()->count());
    }

    public function test_missing_price_is_rejected(): void
    {
        $f = $this->fixture(baseUnitPrice: '0');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Harga jual belum tersedia');

        $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '1', 'unit_price' => '0']],
            [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '0']],
            'noprice-1',
        );
    }

    // --------------------------------------------------- stok negatif

    public function test_insufficient_stock_is_rejected(): void
    {
        $f = $this->fixture();

        $this->app->make(InventoryService::class)->postReceipt(
            $f['actor'], $f['location'],
            [['product_id' => $f['product']->id, 'quantity' => '5', 'inventory_value' => '5000.0000', 'physical_date' => '2026-12-09']],
            'seed-short',
        );

        try {
            $this->service()->create(
                $f['actor'], $f['location'], '2026-12-09',
                [['product_unit_id' => $f['pcs']->id, 'quantity' => '6', 'unit_price' => '1000']],
                [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '6000']],
                'short-1',
            );
            $this->fail('stok kurang harus ditolak');
        } catch (DomainException) {
            // diharapkan
        }

        $this->assertSame('5.000000', (string) $this->balance($f['location'], $f['product']->id)->quantity);
        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(0, CashMovement::query()->where('source_type', 'sale')->count());
    }

    public function test_zero_and_negative_quantity_are_rejected(): void
    {
        $f = $this->fixture();

        foreach (['0', '-1'] as $i => $qty) {
            try {
                $this->service()->create(
                    $f['actor'], $f['location'], '2026-12-09',
                    [['product_unit_id' => $f['pcs']->id, 'quantity' => $qty, 'unit_price' => '1000']],
                    [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '1000']],
                    'qty-'.$i,
                );
                $this->fail("kuantitas {$qty} harus ditolak");
            } catch (DomainException $e) {
                $this->assertSame('SALE_QUANTITY_INVALID', $e->errorCode);
            }
        }
    }

    public function test_empty_cart_is_rejected(): void
    {
        $f = $this->fixture();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Keranjang tidak boleh kosong');

        $this->service()->create($f['actor'], $f['location'], '2026-12-09', [], [], 'empty-1');
    }

    // ------------------------------------------------ idempotency

    public function test_same_key_returns_same_sale_without_duplicating(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '50');

        $args = [
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
            [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '10000']],
        ];

        $first = $this->service()->create($f['actor'], $f['location'], '2026-12-09', $args[0], $args[1], 'dup');
        $second = $this->service()->create($f['actor'], $f['location'], '2026-12-09', $args[0], $args[1], 'dup');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(1, StockMovement::query()->where('movement_type', 'issue')->count());
        $this->assertSame(1, CashMovement::query()->where('source_type', 'sale')->count());
        $this->assertSame('40.000000', (string) $this->balance($f['location'], $f['product']->id)->quantity);
    }

    public function test_same_key_different_payload_is_rejected(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '50');

        $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
            [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '10000']],
            'same-key',
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('payload yang berbeda');

        $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '5', 'unit_price' => '1000']],
            [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '5000']],
            'same-key',
        );
    }

    // ---------------------------------------------------- nomor

    public function test_document_number_sequence(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '100');

        $line = [['product_unit_id' => $f['pcs']->id, 'quantity' => '1', 'unit_price' => '1000']];
        $pay = [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '1000']];

        $a = $this->service()->create($f['actor'], $f['location'], '2026-12-09', $line, $pay, 'n1');
        $b = $this->service()->create($f['actor'], $f['location'], '2026-12-09', $line, $pay, 'n2');

        $this->assertSame('SJ-20261209-0001', $a->document_number);
        $this->assertSame('SJ-20261209-0002', $b->document_number);
    }

    // ------------------------------------------------- atomicity

    public function test_failed_cash_step_rolls_back_everything(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '50');

        try {
            DB::transaction(function () use ($f): void {
                DB::table('accounts')->where('id', $f['cashAccount']->id)->delete();

                $this->service()->create(
                    $f['actor'], $f['location'], '2026-12-09',
                    [['product_unit_id' => $f['pcs']->id, 'quantity' => '10', 'unit_price' => '1000']],
                    [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '10000']],
                    'atomic-1',
                );
            });
            $this->fail('penjualan seharusnya gagal');
        } catch (\Throwable) {
            // diharapkan
        }

        $this->assertSame(0, Sale::query()->count(), 'dokumen batal');
        $this->assertSame(0, SaleItem::query()->count(), 'item batal');
        $this->assertSame(0, SalePayment::query()->count(), 'pembayaran batal');
        $this->assertSame(0, StockMovement::query()->where('movement_type', 'issue')->count(), 'stok batal');
        $this->assertSame(0, CashMovement::query()->where('source_type', 'sale')->count(), 'kas batal');
        $this->assertSame('50.000000', (string) $this->balance($f['location'], $f['product']->id)->quantity, 'stok utuh');
    }

    // -------------------------------------------------- konsistensi

    public function test_cost_event_matches_sale_hpp_snapshot(): void
    {
        $f = $this->fixture();
        $this->seedStock($f, '20', '1100');

        $sale = $this->service()->create(
            $f['actor'], $f['location'], '2026-12-09',
            [['product_unit_id' => $f['pcs']->id, 'quantity' => '6', 'unit_price' => '1000']],
            [['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '6000']],
            'event-1',
        );

        $item = $sale->items->first();
        $issue = StockMovement::query()->where('movement_type', 'issue')->sole();
        $event = CostEvent::query()->where('stock_movement_id', $issue->id)->sole();

        $this->assertSame((string) $event->unit_cost_snapshot, (string) $item->hpp_unit_cost_snapshot);
        $this->assertSame((string) $item->hpp_total_snapshot, (string) InventoryMath::value($issue->value_delta)->abs());
    }

    // ---------------------------------------------------- helpers

    private function service(): SaleService
    {
        return $this->app->make(SaleService::class);
    }

    private function balance(Location $location, string $productId): InventoryBalance
    {
        return InventoryBalance::query()
            ->where('location_id', $location->id)
            ->where('product_id', $productId)
            ->sole();
    }

    /**
     * @param  array<string, mixed>  $f
     */
    private function seedStock(array $f, string $quantity, string $unitCost = '1000'): void
    {
        $value = InventoryMath::value(InventoryMath::of($quantity)->multipliedBy($unitCost));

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
    private function fixture(?string $packFactor = null, string $baseUnitPrice = '1000'): array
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

        $makeAccount = function (string $type) use ($business): Account {
            return Account::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $business->id,
                'code' => 'ACC-'.Str::upper(Str::random(4)),
                'name' => 'Akun '.$type,
                'account_type' => $type,
                'is_active' => true,
            ]);
        };

        $makeMethod = function (string $type) use ($business): PaymentMethod {
            return PaymentMethod::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $business->id,
                'code' => 'PM-'.Str::upper(Str::random(4)),
                'name' => 'Metode '.$type,
                'method_type' => $type,
                'is_active' => true,
            ]);
        };

        $cashAccount = $makeAccount('cash');
        $qrisAccount = $makeAccount('bank');
        $cashMethod = $makeMethod('cash');
        $qrisMethod = $makeMethod('qris_manual');

        $pcs = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $pcs->id,
            'sku' => 'SL-'.Str::upper(Str::random(6)),
            'name' => 'Produk Jual',
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        $pcsRow = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $pcs->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => $baseUnitPrice,
        ]);

        $pack = $pcsRow;

        if ($packFactor !== null) {
            $dus = Unit::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $business->id,
                'code' => 'DUS',
                'name' => 'DUS',
                'allows_decimal' => false,
            ]);

            $pack = ProductUnit::query()->create([
                'id' => (string) Str::orderedUuid(),
                'product_id' => $product->id,
                'unit_id' => $dus->id,
                'conversion_factor' => $packFactor,
                'is_base_unit' => false,
                'allows_decimal' => false,
                'is_active' => true,
                'purchase_price' => 0,
                'sale_price' => '2000',
            ]);
        }

        return [
            'actor' => $actor,
            'location' => $location,
            'product' => $product,
            'pcs' => $pcsRow,
            'pack' => $pack,
            'cashAccount' => $cashAccount,
            'qrisAccount' => $qrisAccount,
            'cashMethod' => $cashMethod,
            'qrisMethod' => $qrisMethod,
        ];
    }
}
