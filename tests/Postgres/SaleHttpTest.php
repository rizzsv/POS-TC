<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Role;
use App\Models\Sale;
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
 * Endpoint HTTP POS (FT-10).
 *
 * Membuktikan otorisasi `sales.manage`, business/location scope, validasi,
 * idempotency, dan struktur struk lewat jalur HTTP sebenarnya.
 */
class SaleHttpTest extends TestCase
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

    // ------------------------------------------------------ otorisasi

    public function test_guest_is_redirected_from_pos(): void
    {
        $this->get('/pos')->assertRedirect('/login');
        $this->post('/pos', [])->assertRedirect('/login');
    }

    public function test_user_without_sales_manage_is_forbidden(): void
    {
        $actor = $this->fixture(['products.update', 'purchases.manage'])['actor'];

        $this->asActor($actor)->get('/pos')->assertForbidden();
        $this->asActor($actor)->post('/pos', [])->assertForbidden();

        $this->assertSame(0, Sale::query()->count());
    }

    public function test_actor_with_sales_manage_can_open_pos(): void
    {
        $actor = $this->fixture(['sales.manage'])['actor'];

        $this->asActor($actor)->get('/pos')->assertOk();
    }

    // ------------------------------------------------------ jalur sukses

    public function test_checkout_stores_sale_and_redirects_to_receipt(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20');

        $response = $this->asActor($f['actor'])->post('/pos', $this->payload($f));

        $sale = Sale::query()->sole();

        $response->assertRedirect('/pos/sales/'.$sale->id);
        $this->assertSame('SJ-20261209-0001', $sale->document_number);
        $this->assertSame('2000.0000', (string) $sale->total_amount);
        $this->assertSame(1, StockMovement::query()->where('movement_type', 'issue')->count());
        $this->assertSame(1, CashMovement::query()->where('source_type', 'sale')->count());
    }

    public function test_repeated_request_with_same_key_does_not_duplicate(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20');

        $payload = $this->payload($f, ['idempotency_key' => 'http-dup']);

        $this->asActor($f['actor'])->post('/pos', $payload);
        $this->asActor($f['actor'])->post('/pos', $payload);

        $this->assertSame(1, Sale::query()->count());
        $this->assertSame(1, StockMovement::query()->where('movement_type', 'issue')->count());
        $this->assertSame(1, CashMovement::query()->where('source_type', 'sale')->count());
    }

    // -------------------------------------------------------- validasi

    public function test_required_fields_are_validated(): void
    {
        $actor = $this->fixture(['sales.manage'])['actor'];

        $this->asActor($actor)
            ->post('/pos', [])
            ->assertSessionHasErrors(['location_id', 'transaction_date', 'idempotency_key', 'lines', 'payments']);
    }

    public function test_zero_quantity_is_rejected(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20');

        $payload = $this->payload($f);
        $payload['lines'][0]['quantity'] = '0';

        $this->asActor($f['actor'])->post('/pos', $payload)->assertSessionHasErrors('lines.0.quantity');
        $this->assertSame(0, Sale::query()->count());
    }

    public function test_excess_decimals_are_rejected(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20');

        $payload = $this->payload($f);
        $payload['lines'][0]['quantity'] = '1.1234567';

        $this->asActor($f['actor'])->post('/pos', $payload)->assertSessionHasErrors('lines.0.quantity');
    }

    public function test_payment_mismatch_is_rejected(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20');

        $payload = $this->payload($f);
        $payload['payments'][0]['amount'] = '1999';

        $this->asActor($f['actor'])->post('/pos', $payload)->assertSessionHasErrors('payments');
        $this->assertSame(0, Sale::query()->count());
    }

    public function test_location_outside_access_is_rejected(): void
    {
        $f = $this->fixture(['sales.manage']);
        $foreignLocation = $this->fixture(['sales.manage'])['location'];
        $this->seedStock($f, '20');

        $payload = $this->payload($f);
        $payload['location_id'] = $foreignLocation->id;

        $this->asActor($f['actor'])->post('/pos', $payload)->assertSessionHasErrors('location_id');
    }

    public function test_price_change_returns_conflict_not_silent_update(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20');

        // Harga master berubah setelah keranjang dibuat.
        ProductUnit::query()->where('id', $f['pcs']->id)->update(['sale_price' => '1500']);

        $this->asActor($f['actor'])
            ->post('/pos', $this->payload($f))
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, Sale::query()->count());
        $this->assertSame(0, CashMovement::query()->where('source_type', 'sale')->count());
    }

    public function test_insufficient_stock_is_rejected(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '1');

        $this->asActor($f['actor'])
            ->post('/pos', $this->payload($f))
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, Sale::query()->count());
    }

    // -------------------------------------------------- struk dan histori

    public function test_receipt_page_shows_items_and_totals(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20');

        $this->asActor($f['actor'])->post('/pos', $this->payload($f));
        $sale = Sale::query()->sole();

        $this->asActor($f['actor'])
            ->get('/pos/sales/'.$sale->id)
            ->assertInertia(fn ($page) => $page
                ->component('sales/Receipt')
                ->where('sale.document_number', $sale->document_number)
                ->where('sale.total_amount', '2000.0000')
                ->has('sale.items', 1)
                ->has('sale.payments', 1));
    }

    /**
     * HPP tidak boleh bocor ke payload struk yang dibaca kasir.
     */
    public function test_receipt_payload_does_not_expose_hpp(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20', '1100');

        $this->asActor($f['actor'])->post('/pos', $this->payload($f));
        $sale = Sale::query()->sole();

        $response = $this->asActor($f['actor'])->get('/pos/sales/'.$sale->id);
        $json = (string) json_encode($response->viewData('page'));

        $this->assertStringNotContainsString('hpp', strtolower($json));
        $this->assertStringNotContainsString('1100', $json, 'nilai HPP tidak boleh muncul di struk');
    }

    public function test_foreign_sale_receipt_returns_404(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20');
        $this->asActor($f['actor'])->post('/pos', $this->payload($f));
        $sale = Sale::query()->sole();

        $otherActor = $this->fixture(['sales.manage'])['actor'];

        $this->asActor($otherActor)->get('/pos/sales/'.$sale->id)->assertNotFound();
    }

    public function test_history_page_lists_sales_and_supports_search(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '20');
        $this->asActor($f['actor'])->post('/pos', $this->payload($f));

        $this->asActor($f['actor'])
            ->get('/pos/sales')
            ->assertInertia(fn ($page) => $page->component('sales/History')->has('sales', 1));

        $this->asActor($f['actor'])
            ->get('/pos/sales?search=SJ-20261209')
            ->assertInertia(fn ($page) => $page->has('sales', 1));

        $this->asActor($f['actor'])
            ->get('/pos/sales?search=TIDAK-ADA')
            ->assertInertia(fn ($page) => $page->has('sales', 0));
    }

    // ---------------------------------------------------------- helpers

    /**
     * CRIT-02-B: lookup idempotency read-only mematuhi auth, permission,
     * business & location scope, dan mengembalikan hasil minimal tanpa HPP.
     */
    public function test_idempotency_lookup_returns_persisted_sale_and_enforces_scope(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '10');

        // Guest ditolak
        $this->get('/pos/idempotency/any-key')->assertRedirect('/login');

        // User tanpa sales.manage ditolak 403
        $noPerm = $this->fixture(['products.view']);
        $this->asActor($noPerm['actor'])->get('/pos/idempotency/any-key')->assertForbidden();

        // Kunci belum ada -> found: false
        $this->asActor($f['actor'])
            ->getJson('/pos/idempotency/belum-ada')
            ->assertOk()
            ->assertExactJson(['found' => false, 'status' => 'not_found']);

        // Posting penjualan -> lookup mengembalikan transaksi tersimpan tanpa HPP
        $key = 'lookup-'.Str::random(8);
        $this->asActor($f['actor'])->post('/pos', $this->payload($f, ['idempotency_key' => $key]))->assertRedirect();

        $sale = Sale::query()->where('business_id', $f['actor']->business_id)->where('idempotency_key', $key)->sole();

        $res = $this->asActor($f['actor'])
            ->getJson("/pos/idempotency/{$key}")
            ->assertOk()
            ->assertJson([
                'found' => true,
                'status' => 'completed',
                'sale' => [
                    'id' => $sale->id,
                    'document_number' => $sale->document_number,
                    'total_amount' => '2000.0000',
                    'receipt_url' => "/pos/sales/{$sale->id}",
                ],
            ]);

        $this->assertStringNotContainsString('hpp', strtolower((string) $res->getContent()));

        // Business lain tidak bisa melihat kunci ini
        $other = $this->fixture(['sales.manage']);
        $this->asActor($other['actor'])
            ->getJson("/pos/idempotency/{$key}")
            ->assertOk()
            ->assertExactJson(['found' => false, 'status' => 'not_found']);
    }

    /**
     * GAP-02-B: halaman POS mengirim kuantitas stok tersedia per lokasi yang
     * diizinkan tanpa membocorkan HPP atau nilai persediaan.
     */
    public function test_pos_page_exposes_available_stock_quantity_only_without_cost(): void
    {
        $f = $this->fixture(['sales.manage']);
        $this->seedStock($f, '12.500000', '750');

        $locId = $f['location']->id;
        $prodId = $f['product']->id;

        $response = $this->asActor($f['actor'])->get('/pos')->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('sales/Index')
            ->where('catalog.0.product_id', $prodId)
            ->where("stockByLocation.{$locId}.{$prodId}", '12.500000'));

        $body = strtolower((string) $response->getContent());
        $this->assertStringNotContainsString('average_unit_cost', $body);
        $this->assertStringNotContainsString('inventory_value', $body);
    }

    private function asActor(User $user): static
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $f, array $overrides = []): array
    {
        return array_merge([
            'location_id' => $f['location']->id,
            'transaction_date' => '2026-12-09',
            'idempotency_key' => 'http-'.Str::random(8),
            'lines' => [
                ['product_unit_id' => $f['pcs']->id, 'quantity' => '2', 'unit_price' => '1000'],
            ],
            'payments' => [
                ['payment_method_id' => $f['cashMethod']->id, 'account_id' => $f['cashAccount']->id, 'amount' => '2000', 'cash_received' => '2000'],
            ],
        ], $overrides);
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
     * @param  array<int, string>  $codes
     * @return array<string, mixed>
     */
    private function fixture(array $codes): array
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
            'name' => 'Kasir',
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

        foreach ($codes as $code) {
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
            'name' => 'Toko',
            'is_active' => true,
        ]);

        DB::table('user_location_access')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $actor->id,
            'location_id' => $location->id,
            'created_at' => now(),
        ]);

        $cashAccount = Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'ACC-'.Str::upper(Str::random(4)),
            'name' => 'Kas',
            'account_type' => 'cash',
            'is_active' => true,
        ]);

        $cashMethod = PaymentMethod::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PM-'.Str::upper(Str::random(4)),
            'name' => 'Tunai',
            'method_type' => 'cash',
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
            'name' => 'Produk Jual',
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
            'cashAccount' => $cashAccount,
            'cashMethod' => $cashMethod,
        ];
    }
}
