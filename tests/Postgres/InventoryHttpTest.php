<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Endpoint HTTP persediaan FT-07.
 *
 * Membuktikan authorization, business/location scope, validasi, dan bahwa
 * tidak ada endpoint pengguna yang dapat mengubah saldo secara langsung.
 */
class InventoryHttpTest extends TestCase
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

    // ------------------------------------------------------ authorization

    public function test_guest_is_redirected_from_inventory(): void
    {
        $this->get('/inventory')->assertRedirect('/login');
        $this->get('/inventory/card')->assertRedirect('/login');
        $this->post('/inventory/opening', [])->assertRedirect('/login');
    }

    public function test_user_without_products_view_cannot_read_inventory(): void
    {
        [$business, $user, $location] = $this->fixture(['units.manage']);

        $this->asActor($user)->get('/inventory')->assertForbidden();
        $this->asActor($user)->get('/inventory/card')->assertForbidden();
    }

    public function test_user_without_products_update_cannot_initialize_opening(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'no-perm',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '5', 'inventory_value' => '500']],
        ])->assertForbidden();

        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_actor_with_both_permissions_can_read_inventory(): void
    {
        [$business, $user, $location] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)->get('/inventory')->assertOk();
    }

    // ------------------------------------------------------------ validasi

    public function test_opening_requires_location_and_lines(): void
    {
        [$business, $user, $location] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)
            ->post('/inventory/opening', [])
            ->assertSessionHasErrors(['location_id', 'idempotency_key', 'physical_date', 'lines']);
    }

    public function test_negative_quantity_is_rejected_by_validation(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'neg',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '-1', 'inventory_value' => '100']],
        ])->assertSessionHasErrors('lines.0.quantity');
    }

    public function test_zero_quantity_is_rejected_by_validation(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'zero',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '0', 'inventory_value' => '100']],
        ])->assertSessionHasErrors('lines.0.quantity');
    }

    public function test_excess_decimals_are_rejected_not_rounded(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        // Kuantitas numeric(20,6) dan nilai numeric(20,4).
        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'qty-dec',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '1.1234567', 'inventory_value' => '100']],
        ])->assertSessionHasErrors('lines.0.quantity');

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'val-dec',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '1', 'inventory_value' => '100.12345']],
        ])->assertSessionHasErrors('lines.0.inventory_value');
    }

    public function test_overflow_value_returns_validation_error_not_500(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        $response = $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'overflow',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '1', 'inventory_value' => '1e30']],
        ]);

        $response->assertSessionHasErrors('lines.0.inventory_value');
        $this->assertNotSame(500, $response->getStatusCode());
    }

    public function test_foreign_product_in_lines_is_rejected(): void
    {
        [$business, $user, $location] = $this->fixture(['products.view', 'products.update']);
        [, , , $foreignProduct] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'foreign',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $foreignProduct->id, 'quantity' => '1', 'inventory_value' => '10']],
        ])->assertSessionHasErrors('lines.0.product_id');
    }

    public function test_location_of_other_business_is_rejected(): void
    {
        [$business, $user] = $this->fixture(['products.view', 'products.update'], createLocation: false);
        [$otherBusiness, , $otherLocation, $otherProduct] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $otherLocation->id,
            'idempotency_key' => 'foreign-loc',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $otherProduct->id, 'quantity' => '1', 'inventory_value' => '10']],
        ])->assertSessionHasErrors('location_id');
    }

    public function test_location_outside_user_access_is_rejected(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        $noAccess = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'NOACC',
            'name' => 'Tanpa Akses',
            'is_active' => true,
        ]);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $noAccess->id,
            'idempotency_key' => 'no-access',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '1', 'inventory_value' => '10']],
        ])->assertSessionHasErrors('location_id');
    }

    // ---------------------------------------------------------- jalur sukses

    public function test_opening_stock_is_stored_and_redirects(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'http-open',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '4', 'inventory_value' => '2000']],
        ])->assertRedirect('/inventory?location='.$location->id);

        $balance = InventoryBalance::query()
            ->where('location_id', $location->id)
            ->where('product_id', $product->id)
            ->sole();

        $this->assertSame('4.000000', (string) $balance->quantity);
        $this->assertSame('2000.0000', (string) $balance->inventory_value);
        $this->assertSame(1, StockMovement::query()->count());
    }

    public function test_repeated_opening_with_same_key_does_not_duplicate(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        $payload = [
            'location_id' => $location->id,
            'idempotency_key' => 'repeat-key',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '4', 'inventory_value' => '2000']],
        ];

        $this->asActor($user)->post('/inventory/opening', $payload)->assertRedirect();
        $this->asActor($user)->post('/inventory/opening', $payload)->assertRedirect();

        $this->assertSame(1, StockMovement::query()->count(), 'klik simpan berulang tidak boleh menambah mutasi');
    }

    // ------------------------------------------------- tidak ada jalur ubah

    /**
     * Handbook v2.0 menghapus opname, adjustment, dan transfer. Tidak boleh ada
     * endpoint pengguna yang menulis saldo selain inisialisasi sekali pakai.
     */
    public function test_no_endpoint_can_alter_existing_balance(): void
    {
        $routes = collect(app('router')->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'inventory'))
            ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
            ->values()
            ->all();

        $this->assertSame([
            'GET|HEAD inventory',
            'GET|HEAD inventory/card',
            'POST inventory/opening',
        ], $routes, 'hanya tiga route persediaan yang boleh ada');
    }

    public function test_adjustment_and_transfer_routes_do_not_exist(): void
    {
        foreach (['inventory/adjust', 'inventory/transfer', 'inventory/adjustment', 'inventory/opname'] as $uri) {
            $this->asActor($this->fixture(['products.view', 'products.update'])[1]);
            $this->post($uri, [])->assertStatus(404);
        }
    }

    // ------------------------------------------------------ halaman Inertia

    public function test_inventory_page_lists_balance_of_allowed_location_only(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'page',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '2', 'inventory_value' => '500']],
        ]);

        $response = $this->asActor($user)->get('/inventory?location='.$location->id);

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('inventory/Index')
            ->has('balances', 1)
            ->where('balances.0.sku', $product->sku)
            ->where('balances.0.quantity', '2.000000'));
    }

    public function test_card_page_shows_movements(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'card',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '2', 'inventory_value' => '500']],
        ]);

        $response = $this->asActor($user)
            ->get('/inventory/card?location='.$location->id.'&product='.$product->id);

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('inventory/Card')
            ->has('movements', 1)
            ->where('movements.0.movement_type', 'opening'));
    }

    /**
     * CRIT-01: pengguna tanpa `dashboard.view` tidak boleh menerima HPP,
     * valuasi persediaan, maupun histori cost_events pada payload Inertia.
     */
    public function test_inventory_and_card_omit_cost_and_valuation_without_dashboard_view(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'crit01-no-cost',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '5', 'inventory_value' => '2500']],
        ])->assertRedirect();

        $this->asActor($user)
            ->get('/inventory?location='.$location->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('inventory/Index')
                ->has('balances', 1)
                ->where('balances.0.quantity', '5.000000')
                ->missing('balances.0.inventory_value')
                ->missing('balances.0.average_unit_cost')
                ->where('valuation.total_quantity', '5.000000')
                ->missing('valuation.inventory_value'));

        $this->asActor($user)
            ->get('/inventory/card?location='.$location->id.'&product='.$product->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('inventory/Card')
                ->where('balance.quantity', '5.000000')
                ->missing('balance.inventory_value')
                ->missing('balance.average_unit_cost')
                ->has('movements', 1)
                ->where('movements.0.quantity_after', '5.000000')
                ->missing('movements.0.value_delta')
                ->missing('movements.0.inventory_value_after')
                ->missing('movements.0.average_cost_after')
                ->has('costEvents', 0));
    }

    /**
     * CRIT-01: pengguna dengan `products.view` + `dashboard.view` tetap
     * menerima data HPP, valuasi persediaan, dan histori HPP lengkap.
     */
    public function test_inventory_and_card_include_cost_and_valuation_with_dashboard_view(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update', 'dashboard.view']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'crit01-with-cost',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '5', 'inventory_value' => '2500']],
        ])->assertRedirect();

        $this->asActor($user)
            ->get('/inventory?location='.$location->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('inventory/Index')
                ->has('balances', 1)
                ->where('balances.0.inventory_value', '2500.0000')
                ->where('balances.0.average_unit_cost', '500.00000000')
                ->where('valuation.inventory_value', '2500.0000'));

        $this->asActor($user)
            ->get('/inventory/card?location='.$location->id.'&product='.$product->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('inventory/Card')
                ->where('balance.inventory_value', '2500.0000')
                ->where('balance.average_unit_cost', '500.00000000')
                ->has('movements', 1)
                ->where('movements.0.value_delta', '2500.0000')
                ->where('movements.0.average_cost_after', '500.00000000')
                ->has('costEvents', 1));
    }

    /**
     * Produk yang sudah punya histori stok tidak boleh dihapus (R6).
     */
    public function test_product_with_stock_history_cannot_be_deleted(): void
    {
        [$business, $user, $location, $product] = $this->fixture(['products.view', 'products.update', 'products.delete']);

        $this->asActor($user)->post('/inventory/opening', [
            'location_id' => $location->id,
            'idempotency_key' => 'ref',
            'physical_date' => now()->format('Y-m-d'),
            'lines' => [['product_id' => $product->id, 'quantity' => '2', 'inventory_value' => '500']],
        ]);

        $this->asActor($user)
            ->delete("/products/{$product->id}")
            ->assertSessionHasErrors('product');

        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    // ------------------------------------------------------------- helpers

    private function asActor(User $user): static
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, mixed>
     */
    private function fixture(array $codes, bool $createLocation = true): array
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

        foreach ($codes as $code) {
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

        if ($createLocation) {
            DB::table('user_location_access')->insert([
                'id' => (string) Str::orderedUuid(),
                'user_id' => $user->id,
                'location_id' => $location->id,
                'created_at' => now(),
            ]);
        }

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
            'sku' => 'INV-'.Str::upper(Str::random(6)),
            'name' => 'Produk',
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        return [$business, $user, $location, $product];
    }
}
