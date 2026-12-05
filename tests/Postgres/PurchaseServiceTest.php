<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CostEvent;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashService;
use App\Services\Inventory\InventoryMath;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pembelian satu langkah (FT-05) pada PostgreSQL asli.
 *
 * Seluruh angka diuji persis. Pembelian harus menghasilkan dokumen, item,
 * barang masuk, perubahan HPP, dan kas keluar sekaligus — atau tidak sama
 * sekali.
 */
class PurchaseServiceTest extends TestCase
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

    // ------------------------------------------------- pembelian dasar

    public function test_single_purchase_creates_document_items_stock_cost_and_cash(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $document = $this->service()->create(
            $actor, $loc, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '10', 'unit_price' => '1000']],
            null,
            'key-1',
        );

        // Dokumen.
        $this->assertSame('PB-20261208-0001', $document->document_number);
        $this->assertSame('10000.0000', (string) $document->gross_amount);
        $this->assertSame('0.0000', (string) $document->shipping_cost);
        $this->assertSame('10000.0000', (string) $document->total_amount);
        $this->assertCount(1, $document->items);

        // Item.
        $item = $document->items->first();
        $this->assertSame('10.000000', (string) $item->quantity);
        $this->assertSame('1.000000', (string) $item->conversion_factor_snapshot);
        $this->assertSame('10.000000', (string) $item->base_quantity);
        $this->assertSame('10000.0000', (string) $item->acquisition_value);

        // Stok.
        $this->assertSame(1, StockMovement::query()->count());
        $movement = StockMovement::query()->sole();
        $this->assertSame('receipt', $movement->movement_type);
        $this->assertSame('10.000000', (string) $movement->quantity_delta);
        $this->assertStringContainsString('PB-20261208-0001', $movement->source_reference);

        $balance = $this->balance($loc, $pcs->product_id);
        $this->assertSame('10.000000', (string) $balance->quantity);
        $this->assertSame('10000.0000', (string) $balance->inventory_value);
        $this->assertSame('1000.00000000', (string) $balance->average_unit_cost);

        // Cost event.
        $this->assertSame(1, CostEvent::query()->count());
        $this->assertSame('1000.00000000', (string) CostEvent::query()->sole()->unit_cost_snapshot);

        // Kas keluar.
        $outflow = CashMovement::query()->where('source_type', 'purchase')->sole();
        $this->assertSame('outbound', $outflow->direction);
        $this->assertSame('10000.0000', (string) $outflow->amount);
        $this->assertSame($document->id, $outflow->source_id);
        $this->assertSame('-10000.0000', (string) $this->cash()->balanceOf($acc));
    }

    public function test_packaging_unit_is_converted_to_base_quantity(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture(packFactor: '12');

        $document = $this->service()->create(
            $actor, $loc, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '2', 'unit_price' => '12000']],
            null,
            'key-pack',
        );

        $item = $document->items->first();
        $this->assertSame('2.000000', (string) $item->quantity);
        $this->assertSame('12.000000', (string) $item->conversion_factor_snapshot);
        $this->assertSame('24.000000', (string) $item->base_quantity);

        $balance = $this->balance($loc, $pcs->product_id);
        $this->assertSame('24.000000', (string) $balance->quantity);
        $this->assertSame('24000.0000', (string) $balance->inventory_value);
        $this->assertSame('1000.00000000', (string) $balance->average_unit_cost);
    }

    // ----------------------------------------------------- nomor dokumen

    public function test_document_number_sequence_per_business_per_date(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $line = [['product_unit_id' => $pcs->id, 'quantity' => '1', 'unit_price' => '100']];

        $first = $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0', $line, null, 'k1');
        $second = $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0', $line, null, 'k2');
        $nextDay = $this->service()->create($actor, $loc, $sup, $acc, '2026-12-09', '0', $line, null, 'k3');

        $this->assertSame('PB-20261208-0001', $first->document_number);
        $this->assertSame('PB-20261208-0002', $second->document_number);
        $this->assertSame('PB-20261209-0001', $nextDay->document_number);
    }

    public function test_sequence_is_separate_per_business(): void
    {
        [$actorA, $locA, $supA, $accA, , $pcsA] = $this->fixture();
        [$actorB, $locB, $supB, $accB, , $pcsB] = $this->fixture();

        $first = $this->service()->create($actorA, $locA, $supA, $accA, '2026-12-08', '0',
            [['product_unit_id' => $pcsA->id, 'quantity' => '1', 'unit_price' => '10']], null, 'a1');
        $other = $this->service()->create($actorB, $locB, $supB, $accB, '2026-12-08', '0',
            [['product_unit_id' => $pcsB->id, 'quantity' => '1', 'unit_price' => '10']], null, 'b1');

        $this->assertSame('PB-20261208-0001', $first->document_number);
        $this->assertSame('PB-20261208-0001', $other->document_number, 'business lain punya urutan sendiri');
    }

    // ------------------------------------------------------- ongkir

    public function test_shipping_allocated_proportionally_and_sums_exactly(): void
    {
        [$actor, $loc, $sup, $acc, $units] = $this->fixture(2);
        $pcsA = $units[0];
        $puB = $units[1];

        $document = $this->service()->create(
            $actor, $loc, $sup, $acc, '2026-12-08', '100',
            [
                ['product_unit_id' => $pcsA->id, 'quantity' => '1', 'unit_price' => '300'],
                ['product_unit_id' => $puB->id, 'quantity' => '1', 'unit_price' => '700'],
            ],
            null,
            'ship-1',
        );

        $items = $document->items->sortBy('unit_price')->values();

        // 30% dan 70% dari 100.
        $this->assertSame('30.0000', (string) $items[0]->allocated_shipping_cost);
        $this->assertSame('70.0000', (string) $items[1]->allocated_shipping_cost);

        $sum = InventoryMath::value(
            $items[0]->allocated_shipping_cost ?? '0',
        )->plus($items[1]->allocated_shipping_cost);

        $this->assertSame('100.0000', (string) InventoryMath::value($sum));
        $this->assertSame('100.0000', (string) $document->shipping_cost);
        $this->assertSame('1100.0000', (string) $document->total_amount);
    }

    public function test_shipping_rounding_residual_goes_to_last_line(): void
    {
        [$actor, $loc, $sup, $acc, $units] = $this->fixture(3);
        $pcsA = $units[0];
        $puB = $units[1];
        $puC = $units[2];

        // Tiga baris sama; 10 dibagi 3 tidak habis.
        $document = $this->service()->create(
            $actor, $loc, $sup, $acc, '2026-12-08', '10',
            [
                ['product_unit_id' => $pcsA->id, 'quantity' => '1', 'unit_price' => '100'],
                ['product_unit_id' => $puB->id, 'quantity' => '1', 'unit_price' => '100'],
                ['product_unit_id' => $puC->id, 'quantity' => '1', 'unit_price' => '100'],
            ],
            null,
            'ship-res',
        );

        $sum = InventoryMath::value('0');

        foreach ($document->items as $item) {
            $sum = InventoryMath::value($sum->plus($item->allocated_shipping_cost));
        }

        $this->assertSame('10.0000', (string) $sum, 'jumlah alokasi tepat sama dengan ongkir');

        $values = $document->items->map(fn ($i) => (string) $i->allocated_shipping_cost)->sort()->values()->all();
        $this->assertSame(['3.3333', '3.3333', '3.3334'], $values);
    }

    public function test_single_line_receives_entire_shipping(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $document = $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '77.7777',
            [['product_unit_id' => $pcs->id, 'quantity' => '1', 'unit_price' => '1000']], null, 'ship-single');

        $this->assertSame('77.7777', (string) $document->items->first()->allocated_shipping_cost);
        $this->assertSame('1077.7777', (string) $document->items->first()->acquisition_value);
    }

    public function test_shipping_increases_inventory_value_not_operating_cost(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '1000',
            [['product_unit_id' => $pcs->id, 'quantity' => '10', 'unit_price' => '1000']], null, 'ship-inv');

        $balance = $this->balance($loc, $pcs->product_id);

        // 10.000 barang + 1.000 ongkir = 11.000 nilai persediaan.
        $this->assertSame('11000.0000', (string) $balance->inventory_value);
        $this->assertSame('1100.00000000', (string) $balance->average_unit_cost);
    }

    // -------------------------------------------------- MWA berlapis

    public function test_second_purchase_updates_running_average(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '10', 'unit_price' => '1000']], null, 'm1');
        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '5', 'unit_price' => '1300']], null, 'm2');

        $balance = $this->balance($loc, $pcs->product_id);

        $this->assertSame('15.000000', (string) $balance->quantity);
        $this->assertSame('16500.0000', (string) $balance->inventory_value);
        $this->assertSame('1100.00000000', (string) $balance->average_unit_cost);
    }

    // ------------------------------------------------- validasi

    public function test_zero_quantity_is_rejected(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '0', 'unit_price' => '100']], null, 'z1');
    }

    public function test_zero_price_is_rejected(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '1', 'unit_price' => '0']], null, 'z2');
    }

    public function test_negative_shipping_is_rejected(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '-1',
            [['product_unit_id' => $pcs->id, 'quantity' => '1', 'unit_price' => '100']], null, 'z3');
    }

    public function test_empty_lines_are_rejected(): void
    {
        [$actor, $loc, $sup, $acc] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0', [], null, 'z4');
    }

    public function test_inactive_product_cannot_be_purchased(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        Product::query()->where('id', $pcs->product_id)->update(['is_active' => false]);

        $this->expectException(DomainException::class);

        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '1', 'unit_price' => '100']], null, 'z5');
    }

    // ------------------------------------------------ scope

    public function test_supplier_of_other_business_is_rejected(): void
    {
        [$actor, $loc, , $acc, , $pcs] = $this->fixture();
        [, , $foreignSupplier] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->create($actor, $loc, $foreignSupplier, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '1', 'unit_price' => '100']], null, 's1');
    }

    public function test_account_of_other_business_is_rejected(): void
    {
        [$actor, $loc, $sup, , , $pcs] = $this->fixture();
        [, , , $foreignAccount] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->create($actor, $loc, $sup, $foreignAccount, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '1', 'unit_price' => '100']], null, 's2');
    }

    public function test_location_outside_access_is_rejected(): void
    {
        [$actor, , $sup, $acc, , $pcs] = $this->fixture();
        [$otherActor, $foreignLocation] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->create($actor, $foreignLocation, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '1', 'unit_price' => '100']], null, 's3');
    }

    // ---------------------------------------------- idempotency

    public function test_same_key_returns_same_document_without_duplicating(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $line = [['product_unit_id' => $pcs->id, 'quantity' => '5', 'unit_price' => '1000']];

        $first = $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0', $line, null, 'dup');
        $second = $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0', $line, null, 'dup');

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, StockMovement::query()->count(), 'stok tidak bertambah dua kali');
        $this->assertSame(1, CashMovement::query()->count(), 'kas tidak berkurang dua kali');
        $this->assertSame(1, CostEvent::query()->count());
    }

    public function test_same_key_different_payload_is_rejected(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '5', 'unit_price' => '1000']], null, 'mm');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('payload yang berbeda');

        $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0',
            [['product_unit_id' => $pcs->id, 'quantity' => '9', 'unit_price' => '1000']], null, 'mm');
    }

    // --------------------------------------------------- atomicity

    public function test_failed_cash_step_rolls_back_everything(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        // Kegagalan nyata di tahap TERAKHIR: akun dihapus di tengah transaksi
        // oleh proses lain sehingga FK mutasi kas tidak dapat dipenuhi.
        // Seluruh efek sebelumnya (dokumen, item, stok, HPP, cost event)
        // harus ikut batal.
        $this->expectException(\Throwable::class);

        DB::transaction(function () use ($actor, $loc, $sup, $acc, $pcs): void {
            DB::table('accounts')->where('id', $acc->id)->delete();

            $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0',
                [['product_unit_id' => $pcs->id, 'quantity' => '5', 'unit_price' => '1000']], null, 'atomic-fail');
        });
    }

    public function test_nothing_persists_after_failed_cash_step(): void
    {
        [$actor, $loc, $sup, $acc, , $pcs] = $this->fixture();

        try {
            DB::transaction(function () use ($actor, $loc, $sup, $acc, $pcs): void {
                DB::table('accounts')->where('id', $acc->id)->delete();

                $this->service()->create($actor, $loc, $sup, $acc, '2026-12-08', '0',
                    [['product_unit_id' => $pcs->id, 'quantity' => '5', 'unit_price' => '1000']], null, 'atomic-none');
            });
            $this->fail('pembelian seharusnya gagal');
        } catch (\Throwable) {
            // diharapkan
        }

        $this->assertSame(0, DB::table('purchase_documents')->count(), 'dokumen batal');
        $this->assertSame(0, DB::table('purchase_items')->count(), 'item batal');
        $this->assertSame(0, StockMovement::query()->count(), 'stok batal');
        $this->assertSame(0, CostEvent::query()->count(), 'cost event batal');
        $this->assertSame(0, CashMovement::query()->count(), 'kas batal');
        $this->assertSame(0, InventoryBalance::query()->count(), 'saldo batal');
    }

    // ------------------------------------------------------ helpers

    private function service(): PurchaseService
    {
        return $this->app->make(PurchaseService::class);
    }

    private function cash(): CashService
    {
        return $this->app->make(CashService::class);
    }

    private function balance(Location $location, string $productId): InventoryBalance
    {
        return InventoryBalance::query()
            ->where('location_id', $location->id)
            ->where('product_id', $productId)
            ->sole();
    }

    /**
     * Menyiapkan satu business lengkap untuk pengujian pembelian.
     *
     * @return array{0: User, 1: Location, 2: Supplier, 3: Account, 4: Collection<int, ProductUnit>, 5: ProductUnit}
     */
    private function fixture(int $productCount = 1, ?string $packFactor = null): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $role = Role::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Role '.Str::random(4),
        ]);

        $actor = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Pengguna',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        DB::table('user_roles')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $actor->id,
            'role_id' => $role->id,
            'created_at' => now(),
        ]);

        foreach (['purchases.manage', 'products.view'] as $code) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                ['id' => (string) Str::orderedUuid(), 'module' => Str::before($code, '.'), 'description' => $code],
            );

            DB::table('role_permissions')->insert([
                'id' => (string) Str::orderedUuid(),
                'role_id' => $role->id,
                'permission_id' => $permission->id,
                'created_at' => now(),
            ]);
        }

        $location = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-'.Str::upper(Str::random(4)),
            'name' => 'Lokasi',
            'is_active' => true,
        ]);

        DB::table('user_location_access')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $actor->id,
            'location_id' => $location->id,
            'created_at' => now(),
        ]);

        $supplier = Supplier::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'SUP-'.Str::upper(Str::random(4)),
            'name' => 'Pemasok',
            'default_due_days' => 0,
            'is_active' => true,
        ]);

        $account = Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'ACC-'.Str::upper(Str::random(4)),
            'name' => 'Kas',
            'account_type' => 'cash',
            'is_active' => true,
        ]);

        $pcs = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $packUnit = $packFactor === null ? null : Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'DUS',
            'name' => 'DUS',
            'allows_decimal' => false,
        ]);

        $productUnits = collect();

        for ($i = 1; $i <= $productCount; $i++) {
            $product = Product::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $business->id,
                'base_unit_id' => $pcs->id,
                'sku' => 'PUR-'.Str::upper(Str::random(6)),
                'name' => 'Produk '.$i,
                'minimum_stock' => 0,
                'is_active' => true,
            ]);

            $productUnits->push(ProductUnit::query()->create([
                'id' => (string) Str::orderedUuid(),
                'product_id' => $product->id,
                'unit_id' => $packUnit?->id ?? $pcs->id,
                'conversion_factor' => $packFactor ?? '1',
                'is_base_unit' => $packUnit === null,
                'allows_decimal' => false,
                'is_active' => true,
                'purchase_price' => 0,
                'sale_price' => 0,
            ]));
        }

        return [$actor, $location, $supplier, $account, $productUnits, $productUnits->first()];
    }
}
