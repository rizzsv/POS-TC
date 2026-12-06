<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CostEvent;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseDocument;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Endpoint HTTP pembelian (FT-05).
 *
 * Membuktikan otorisasi `purchases.manage`, business/location scope, validasi,
 * dan idempotency lewat jalur HTTP yang sebenarnya dipakai pengguna.
 */
class PurchaseHttpTest extends TestCase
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

    // ------------------------------------------------------- otorisasi

    public function test_guest_is_redirected_from_purchases(): void
    {
        $this->get('/purchases')->assertRedirect('/login');
        $this->post('/purchases', [])->assertRedirect('/login');
    }

    public function test_user_without_purchases_manage_is_forbidden(): void
    {
        // Pemilik permission master lain tetap tidak boleh membuat pembelian:
        // `products.update`/`suppliers.manage` bukan wewenang pembelian.
        [$actor, , , , , $pu] = $this->fixture(['products.update', 'suppliers.manage', 'accounts.manage']);

        $this->asActor($actor)->get('/purchases')->assertForbidden();
        $this->asActor($actor)->post('/purchases', $this->payload($actor, $pu))->assertForbidden();

        $this->assertSame(0, PurchaseDocument::query()->count());
    }

    public function test_owner_with_purchases_manage_can_open_page(): void
    {
        [$actor] = $this->fixture(['purchases.manage']);

        $this->asActor($actor)->get('/purchases')->assertOk();
    }

    // ------------------------------------------------------- jalur sukses

    public function test_purchase_is_stored_and_redirects(): void
    {
        [$actor, $loc, $sup, $acc, , $pu] = $this->fixture(['purchases.manage']);

        $this->asActor($actor)
            ->post('/purchases', $this->payload($actor, $pu, ['shipping_cost' => '50']))
            ->assertRedirect('/purchases');

        $document = PurchaseDocument::query()->sole();

        $this->assertSame('PB-'.str_replace('-', '', '2026-12-08').'-0001', $document->document_number);
        $this->assertSame('2000.0000', (string) $document->gross_amount);
        $this->assertSame('50.0000', (string) $document->shipping_cost);
        $this->assertSame('2050.0000', (string) $document->total_amount);
        $this->assertSame(1, StockMovement::query()->count());
        $this->assertSame(1, CostEvent::query()->count());
        $this->assertSame(1, CashMovement::query()->where('source_type', 'purchase')->count());
    }

    public function test_repeated_request_with_same_key_is_idempotent(): void
    {
        [$actor, , , , , $pu] = $this->fixture(['purchases.manage']);

        $payload = $this->payload($actor, $pu, ['idempotency_key' => 'same-key']);

        $this->asActor($actor)->post('/purchases', $payload)->assertRedirect('/purchases');
        $this->asActor($actor)->post('/purchases', $payload)->assertRedirect('/purchases');

        $this->assertSame(1, PurchaseDocument::query()->count(), 'klik simpan berulang tidak menggandakan');
        $this->assertSame(1, StockMovement::query()->count());
        $this->assertSame(1, CashMovement::query()->count());
    }

    // ------------------------------------------------------- validasi

    public function test_required_fields_are_validated(): void
    {
        [$actor] = $this->fixture(['purchases.manage']);

        $this->asActor($actor)
            ->post('/purchases', [])
            ->assertSessionHasErrors(['location_id', 'supplier_id', 'account_id', 'transaction_date', 'idempotency_key', 'lines']);
    }

    public function test_zero_quantity_is_rejected_by_validation(): void
    {
        [$actor, , , , , $pu] = $this->fixture(['purchases.manage']);

        $payload = $this->payload($actor, $pu);
        $payload['lines'][0]['quantity'] = '0';

        $this->asActor($actor)->post('/purchases', $payload)->assertSessionHasErrors('lines.0.quantity');
        $this->assertSame(0, PurchaseDocument::query()->count());
    }

    public function test_zero_price_is_rejected_by_validation(): void
    {
        [$actor, , , , , $pu] = $this->fixture(['purchases.manage']);

        $payload = $this->payload($actor, $pu);
        $payload['lines'][0]['unit_price'] = '0';

        $this->asActor($actor)->post('/purchases', $payload)->assertSessionHasErrors('lines.0.unit_price');
    }

    public function test_negative_shipping_is_rejected_by_validation(): void
    {
        [$actor, , , , , $pu] = $this->fixture(['purchases.manage']);

        $payload = $this->payload($actor, $pu, ['shipping_cost' => '-1']);

        $this->asActor($actor)->post('/purchases', $payload)->assertSessionHasErrors('shipping_cost');
    }

    public function test_excess_decimals_are_rejected_not_rounded(): void
    {
        [$actor, , , , , $pu] = $this->fixture(['purchases.manage']);

        $payload = $this->payload($actor, $pu);
        $payload['lines'][0]['unit_price'] = '100.12345';

        $this->asActor($actor)->post('/purchases', $payload)->assertSessionHasErrors('lines.0.unit_price');
    }

    public function test_foreign_supplier_is_rejected(): void
    {
        [$actor, , , , , $pu] = $this->fixture(['purchases.manage']);
        [, , $foreignSupplier] = $this->fixture(['purchases.manage']);

        $payload = $this->payload($actor, $pu);
        $payload['supplier_id'] = $foreignSupplier->id;

        $this->asActor($actor)->post('/purchases', $payload)->assertSessionHasErrors('supplier_id');
    }

    public function test_foreign_account_is_rejected(): void
    {
        [$actor, , , , , $pu] = $this->fixture(['purchases.manage']);
        [, , , $foreignAccount] = $this->fixture(['purchases.manage']);

        $payload = $this->payload($actor, $pu);
        $payload['account_id'] = $foreignAccount->id;

        $this->asActor($actor)->post('/purchases', $payload)->assertSessionHasErrors('account_id');
    }

    public function test_location_outside_access_is_rejected(): void
    {
        [$actor, , , , , $pu] = $this->fixture(['purchases.manage']);
        [, $foreignLocation] = $this->fixture(['purchases.manage']);

        $payload = $this->payload($actor, $pu);
        $payload['location_id'] = $foreignLocation->id;

        $this->asActor($actor)->post('/purchases', $payload)->assertSessionHasErrors('location_id');
    }

    public function test_foreign_product_unit_is_rejected(): void
    {
        [$actor] = $this->fixture(['purchases.manage']);
        [, , , , , $foreignUnit] = $this->fixture(['purchases.manage']);

        $payload = $this->payload($actor, $foreignUnit);

        // Satuan produk business lain bukan kesalahan input pengguna yang
        // pantas dipetakan ke field: service mengembalikan 404
        // `BUSINESS_SCOPE_DENIED` agar keberadaan objek tidak bocor.
        $response = $this->asActor($actor)->post('/purchases', $payload);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(0, PurchaseDocument::query()->count());
    }

    // --------------------------------------------------------- halaman

    public function test_page_lists_only_allowed_location_purchases(): void
    {
        [$actor, , , , , $pu] = $this->fixture(['purchases.manage']);

        $this->asActor($actor)->post('/purchases', $this->payload($actor, $pu))->assertRedirect('/purchases');

        $this->asActor($actor)->get('/purchases')->assertInertia(fn ($page) => $page
            ->component('purchases/Index')
            ->has('recent', 1)
            ->has('locations', 1));
    }

    // ---------------------------------------------------- helpers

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
    private function payload(User $actor, ProductUnit $pu, array $overrides = []): array
    {
        $location = Location::query()->where('business_id', $actor->business_id)->firstOrFail();
        $supplier = Supplier::query()->where('business_id', $actor->business_id)->firstOrFail();
        $account = Account::query()->where('business_id', $actor->business_id)->firstOrFail();

        return array_merge([
            'location_id' => $location->id,
            'supplier_id' => $supplier->id,
            'account_id' => $account->id,
            'transaction_date' => '2026-12-08',
            'shipping_cost' => '0',
            'idempotency_key' => 'http-'.Str::random(8),
            'lines' => [
                ['product_unit_id' => $pu->id, 'quantity' => '2', 'unit_price' => '1000'],
            ],
        ], $overrides);
    }

    /**
     * @param  array<int, string>  $codes
     * @return array<int, mixed>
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

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS-'.Str::upper(Str::random(3)),
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => 'PUR-'.Str::upper(Str::random(6)),
            'name' => 'Produk',
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        $productUnit = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => 0,
        ]);

        return [$actor, $location, $supplier, $account, $product, $productUnit];
    }
}
