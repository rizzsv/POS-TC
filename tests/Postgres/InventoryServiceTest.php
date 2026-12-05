<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\InventoryMath;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Domain persediaan FT-07 lewat service produksi.
 *
 * Yang dibuktikan: saldo awal tercatat di ledger dan saldo, idempotency,
 * atomicity, penolakan inisialisasi ganda, dan pembatasan business/lokasi.
 *
 * Tidak ada test untuk mutasi `receipt`/`issue` lewat HTTP: jalur itu belum
 * dibuka sampai FT-05/FT-10 tersedia, sehingga menulisnya di sini akan
 * menguji sesuatu yang tidak ada di aplikasi.
 */
class InventoryServiceTest extends TestCase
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

    // ------------------------------------------------------- saldo awal

    public function test_opening_stock_writes_ledger_and_balance(): void
    {
        [$business, $user, $location, $product] = $this->fixture();

        $movements = $this->service()->initializeOpeningStock(
            $user,
            $location,
            [$this->line($product, '10', '10000.0000')],
            'open-1',
        );

        $this->assertCount(1, $movements);

        $balance = $this->balance($business, $location, $product);

        $this->assertSame('10.000000', (string) $balance->quantity);
        $this->assertSame('10000.0000', (string) $balance->inventory_value);
        $this->assertSame('1000.00000000', (string) $balance->average_unit_cost);

        $movement = $movements[0];
        $this->assertSame('opening', $movement->movement_type);
        $this->assertSame('10.000000', (string) $movement->quantity_delta);
        $this->assertSame('10000.0000', (string) $movement->value_delta);
        $this->assertSame('10.000000', (string) $movement->quantity_after);
        $this->assertNotNull($movement->source_reference);
    }

    /**
     * Balance harus selalu sama dengan agregasi ledger (FR-INV-003).
     */
    public function test_balance_matches_ledger_aggregation(): void
    {
        [$business, $user, $location, $productA, $productB] = $this->fixture(2);

        $this->service()->initializeOpeningStock($user, $location, [
            $this->line($productA, '7', '3500.0000'),
            $this->line($productB, '3', '900.0000'),
        ], 'open-agg');

        $aggregated = StockMovement::query()
            ->where('location_id', $location->id)
            ->selectRaw('product_id, sum(quantity_delta) as qty, sum(value_delta) as val')
            ->groupBy('product_id')
            ->get()
            ->keyBy('product_id');

        foreach (InventoryBalance::query()->where('location_id', $location->id)->get() as $balance) {
            $row = $aggregated->get($balance->product_id);

            $this->assertNotNull($row, 'saldo tanpa mutasi ledger tidak boleh ada');
            $this->assertSame(
                (string) $balance->quantity,
                (string) InventoryMath::qty($row->qty),
            );
            $this->assertSame(
                (string) $balance->inventory_value,
                (string) InventoryMath::value($row->val),
            );
        }

        $this->assertSame(2, InventoryBalance::query()->count());
    }

    public function test_same_idempotency_key_returns_previous_result_without_duplicating(): void
    {
        [$business, $user, $location, $product] = $this->fixture();

        $lines = [$this->line($product, '5', '5000.0000')];

        $first = $this->service()->initializeOpeningStock($user, $location, $lines, 'same-key');
        $second = $this->service()->initializeOpeningStock($user, $location, $lines, 'same-key');

        $this->assertSame($first[0]->id, $second[0]->id, 'harus mengembalikan mutasi yang sama');
        $this->assertSame(1, StockMovement::query()->count(), 'tidak boleh ada mutasi ganda');
        $this->assertSame('5.000000', (string) $this->balance($business, $location, $product)->quantity);
    }

    public function test_same_key_with_different_payload_is_rejected(): void
    {
        [$business, $user, $location, $product] = $this->fixture();

        $this->service()->initializeOpeningStock(
            $user,
            $location,
            [$this->line($product, '5', '5000.0000')],
            'mismatch-key',
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('payload yang berbeda');

        $this->service()->initializeOpeningStock(
            $user,
            $location,
            [$this->line($product, '9', '9000.0000')],
            'mismatch-key',
        );
    }

    public function test_line_order_does_not_change_idempotency_hash(): void
    {
        [$business, $user, $location, $productA, $productB] = $this->fixture(2);

        $lines = [
            $this->line($productA, '2', '200.0000'),
            $this->line($productB, '4', '800.0000'),
        ];

        $first = $this->service()->initializeOpeningStock($user, $location, $lines, 'order-key');
        $second = $this->service()->initializeOpeningStock($user, $location, array_reverse($lines), 'order-key');

        $this->assertEqualsCanonicalizing(
            array_map(static fn ($m) => $m->id, $first),
            array_map(static fn ($m) => $m->id, $second),
            'urutan masukan tidak boleh mengubah hasil idempotency',
        );
    }

    // ------------------------------------------------------- atomicity

    public function test_failure_on_second_line_rolls_back_first_line(): void
    {
        [$business, $user, $location, $productA, $productB] = $this->fixture(2);

        // Produk kedua milik business lain → gagal di tengah posting.
        [$otherBusiness] = $this->fixture();

        $this->expectException(DomainException::class);

        try {
            $this->service()->initializeOpeningStock($user, $location, [
                $this->line($productA, '5', '5000.0000'),
                $this->line($productB, '1', '100.0000'),
                $this->line(Product::query()->where('business_id', $otherBusiness->id)->first(), '1', '1.0000'),
            ], 'atomic-key');
        } finally {
            $this->assertSame(0, StockMovement::query()->count(), 'tidak boleh ada mutasi tersisa');
            $this->assertSame(0, InventoryBalance::query()->where('business_id', $business->id)->count());
            $this->assertSame(
                0,
                DB::table('inventory_idempotency_keys')->where('idempotency_key', 'atomic-key')->count(),
                'kunci idempotency tidak boleh tersisa setelah rollback',
            );
        }
    }

    // --------------------------------------------------- saldo ganda

    public function test_second_opening_for_same_product_is_rejected(): void
    {
        [$business, $user, $location, $product] = $this->fixture();

        $this->service()->initializeOpeningStock(
            $user,
            $location,
            [$this->line($product, '5', '5000.0000')],
            'first-open',
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('hanya boleh diinisialisasi sekali');

        // Kunci berbeda, produk sama: saldo awal tidak boleh ditimpa.
        $this->service()->initializeOpeningStock(
            $user,
            $location,
            [$this->line($product, '3', '3000.0000')],
            'second-open',
        );
    }

    public function test_opening_rejects_zero_and_negative_quantity(): void
    {
        [$business, $user, $location, $product] = $this->fixture();

        foreach (['0', '-5'] as $bad) {
            try {
                $this->service()->initializeOpeningStock(
                    $user,
                    $location,
                    [$this->line($product, $bad, '100.0000')],
                    'bad-'.$bad,
                );
                $this->fail("kuantitas {$bad} harus ditolak");
            } catch (DomainException $e) {
                $this->assertSame('INVENTORY_QUANTITY_INVALID', $e->errorCode);
            }
        }

        $this->assertSame(0, InventoryBalance::query()->count());
    }

    public function test_opening_rejects_negative_value(): void
    {
        [$business, $user, $location, $product] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->initializeOpeningStock(
            $user,
            $location,
            [$this->line($product, '1', '-0.0001')],
            'neg-value',
        );
    }

    // --------------------------------------------------------- scope

    public function test_location_of_other_business_is_rejected(): void
    {
        [$business, $user] = $this->fixture();
        [$otherBusiness, , $otherLocation] = $this->fixture();
        $product = Product::query()->where('business_id', $business->id)->first();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Objek tidak ditemukan');

        $this->service()->initializeOpeningStock(
            $user,
            $otherLocation,
            [$this->line($product, '1', '100.0000')],
            'cross-biz',
        );
    }

    public function test_location_outside_user_access_is_rejected(): void
    {
        [$business, $user, $location, $product] = $this->fixture();

        $foreign = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'NOACC',
            'name' => 'Tanpa Akses',
            'is_active' => true,
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('lokasi');

        $this->service()->initializeOpeningStock(
            $user,
            $foreign,
            [$this->line($product, '1', '100.0000')],
            'no-loc-access',
        );
    }

    public function test_product_of_other_business_is_rejected(): void
    {
        [$business, $user, $location] = $this->fixture();
        [, , , $foreignProduct] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->initializeOpeningStock(
            $user,
            $location,
            [$this->line($foreignProduct, '1', '100.0000')],
            'foreign-product',
        );
    }

    // ------------------------------------------------------ HPP baca

    public function test_average_cost_is_zero_for_unknown_balance(): void
    {
        [$business, $user, $location, $product] = $this->fixture();

        $this->assertSame(
            '0.00000000',
            (string) $this->service()->averageCostFor($user, $location, $product->id),
        );
    }

    public function test_average_cost_reflects_balance_not_recomputation(): void
    {
        [$business, $user, $location, $product] = $this->fixture();

        $this->service()->initializeOpeningStock(
            $user,
            $location,
            [$this->line($product, '3', '100.0000')],
            'avg-cost',
        );

        $this->assertSame(
            '33.33333333',
            (string) $this->service()->averageCostFor($user, $location, $product->id),
        );
    }

    // ------------------------------------------------------- helpers

    private function service(): InventoryService
    {
        return $this->app->make(InventoryService::class);
    }

    private function balance(Business $business, Location $location, Product $product): InventoryBalance
    {
        return InventoryBalance::query()
            ->where('business_id', $business->id)
            ->where('location_id', $location->id)
            ->where('product_id', $product->id)
            ->sole();
    }

    /**
     * @return array<int|string, mixed>
     */
    private function line(Product $product, string $quantity, string $value): array
    {
        return [
            'product_id' => $product->id,
            'quantity' => $quantity,
            'inventory_value' => $value,
            'physical_date' => now()->format('Y-m-d'),
        ];
    }

    /**
     * @return array<int, mixed>
     */
    private function fixture(int $products = 1): array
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

        $user = User::query()->create([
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
            'user_id' => $user->id,
            'role_id' => $role->id,
            'created_at' => now(),
        ]);

        foreach (['products.view', 'products.update'] as $code) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                [
                    'id' => (string) Str::orderedUuid(),
                    'module' => Str::before($code, '.'),
                    'description' => $code,
                ],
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
            'user_id' => $user->id,
            'location_id' => $location->id,
            'created_at' => now(),
        ]);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $created = [];

        for ($i = 1; $i <= $products; $i++) {
            $created[] = Product::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $business->id,
                'base_unit_id' => $unit->id,
                'sku' => 'INV-'.Str::upper(Str::random(6)),
                'name' => 'Produk '.$i,
                'minimum_stock' => 0,
                'is_active' => true,
            ]);
        }

        return [$business, $user, $location, ...$created];
    }
}
