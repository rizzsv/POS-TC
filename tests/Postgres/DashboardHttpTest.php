<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseDocument;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Dashboard & KPI FT-17 pada PostgreSQL asli.
 *
 * Data transaksi ditulis langsung lewat model, bukan lewat service FT-05/10/15:
 * yang diuji di sini adalah agregasi dashboard, dan memakai service akan
 * mencampur kegagalan modul lain ke dalam test ini. Baris yang ditulis adalah
 * baris final yang sama dengan yang dihasilkan service tersebut.
 *
 * Invarian yang diuji:
 * - batas periode: `from` inklusif, `to` eksklusif (tidak ada hari ganda/hilang)
 * - nilai stok tidak mengikuti periode (R3)
 * - biaya tidak mengikuti filter lokasi (R2)
 * - drill-down memakai filter yang sama sehingga totalnya cocok dengan kartu
 * - akses hanya lewat `dashboard.view`, dan lokasi di luar akses ditolak
 */
class DashboardHttpTest extends TestCase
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

    // ------------------------------------------------------------ akses

    public function test_owner_with_dashboard_view_can_open_dashboard(): void
    {
        $f = $this->fixture();

        $this->actingAsDashboard($f['owner'])
            ->get('/dashboard?from=2026-12-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('dashboard/Index'));
    }

    public function test_user_without_dashboard_view_is_forbidden(): void
    {
        $f = $this->fixture();

        $this->actingAsDashboard($f['clerk'])
            ->get('/dashboard')
            ->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    // ------------------------------------------------- periode & angka

    public function test_period_bounds_are_inclusive_from_and_exclusive_to(): void
    {
        $f = $this->fixture();

        $this->sale($f, '2026-12-01', '100.0000');
        $this->sale($f, '2026-12-05', '200.0000');
        // Hari sesudah `to` tidak boleh ikut.
        $this->sale($f, '2026-12-06', '400.0000');

        $this->summary($f, '2026-12-01', '2026-12-06')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.sales.net', '300.0000')
                ->where('summary.sales.gross', '300.0000')
                ->where('summary.sales.count', 2));
    }

    public function test_empty_period_returns_zeroes_without_error(): void
    {
        $f = $this->fixture();
        $this->sale($f, '2026-12-05', '500.0000');

        $this->summary($f, '2026-11-01', '2026-12-01')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.sales.net', '0.0000')
                ->where('summary.sales_hpp', '0.0000')
                ->where('summary.operating_profit', '0.0000')
                ->where('summary.low_stock', []));
    }

    public function test_gross_profit_is_sales_minus_hpp_and_operating_profit_subtracts_cost(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '1000.0000');
        $this->saleItem($f, $sale, '600.0000');
        $this->expense($f, '2026-12-05', '150.0000');
        $this->cashOut($f, CashMovement::SOURCE_EXPENSE, '150.0000', '2026-12-05');

        $this->summary($f, '2026-12-01', '2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.sales.net', '1000.0000')
                ->where('summary.sales_hpp', '600.0000')
                ->where('summary.gross_profit', '400.0000')
                ->where('summary.operational_cost', '150.0000')
                ->where('summary.operating_profit', '250.0000'));
    }

    public function test_hpp_uses_item_snapshot_not_current_master_cost(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '1000.0000');
        $this->saleItem($f, $sale, '600.0000');

        // Saldo tersimpan berubah setelah transaksi; HPP historis tidak boleh
        // ikut berubah karena dibaca dari snapshot.
        InventoryBalance::query()
            ->where('product_id', $f['product']->id)
            ->update(['average_unit_cost' => '99.00000000']);

        $this->summary($f, '2026-12-01', '2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.sales_hpp', '600.0000'));
    }

    public function test_stock_value_ignores_period_filter(): void
    {
        $f = $this->fixture();

        $this->balance($f['location'], $f['product'], '5.000000', '250.0000');

        // Periode yang tidak memuat transaksi apa pun: nilai stok tetap
        // kondisi saat ini (R3).
        $this->summary($f, '2026-01-01', '2026-02-01')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.stock_value', '250.0000'));
    }

    public function test_cash_flow_excludes_opening_balance_and_nets_correctly(): void
    {
        $f = $this->fixture();

        $this->cashIn($f, CashMovement::SOURCE_OPENING_BALANCE, '900.0000', '2026-12-01');
        $this->cashIn($f, CashMovement::SOURCE_SALE, '500.0000', '2026-12-05');
        $this->cashOut($f, CashMovement::SOURCE_PURCHASE, '200.0000', '2026-12-05');
        $this->cashOut($f, CashMovement::SOURCE_EXPENSE, '50.0000', '2026-12-05');

        $this->summary($f, '2026-12-01', '2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.cash_flow.sales_in', '500.0000')
                ->where('summary.cash_flow.purchase_out', '200.0000')
                ->where('summary.cash_flow.expense_out', '50.0000')
                ->where('summary.cash_flow.net', '250.0000'));
    }

    public function test_purchase_value_includes_shipping_cost(): void
    {
        $f = $this->fixture();

        $this->purchase($f, '2026-12-05', '800.0000', '50.0000');

        $this->summary($f, '2026-12-01', '2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.purchases', '850.0000'));
    }

    // ------------------------------------------------------------ lokasi

    public function test_location_filter_scopes_sales_purchases_and_stock(): void
    {
        $f = $this->fixture();
        $other = $this->location($f['business']);

        $this->sale($f, '2026-12-05', '300.0000', $f['location']);
        $this->sale($f, '2026-12-05', '700.0000', $other);

        $this->purchase($f, '2026-12-05', '100.0000', '0', $f['location']);
        $this->purchase($f, '2026-12-05', '900.0000', '0', $other);

        $this->balance($f['location'], $f['product'], '1.000000', '10.0000');
        $this->balance($other, $f['product'], '1.000000', '90.0000');

        $this->summary($f, '2026-12-01', '2027-01-01', $f['location']->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.sales.net', '300.0000')
                ->where('summary.purchases', '100.0000')
                ->where('summary.stock_value', '10.0000'));
    }

    public function test_operational_cost_is_not_split_by_location(): void
    {
        $f = $this->fixture();
        $other = $this->location($f['business']);

        // Owner perlu akses ke lokasi kedua agar filternya sah; yang diuji
        // adalah biaya tidak ikut terbagi, bukan aksesnya.
        $f['owner']->locations()->attach($other->id, [
            'id' => (string) Str::orderedUuid(),
            'created_at' => now(),
        ]);

        $this->expense($f, '2026-12-05', '400.0000');

        $this->summary($f, '2026-12-01', '2027-01-01', $other->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('summary.operational_cost', '400.0000'));
    }

    public function test_location_outside_access_is_rejected_not_silently_ignored(): void
    {
        $f = $this->fixture();
        $hidden = $this->location($f['business']);

        $this->actingAsDashboard($f['owner'])
            ->getJson("/dashboard?location={$hidden->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('location');
    }

    public function test_location_of_other_business_is_rejected(): void
    {
        $f = $this->fixture();
        $foreign = $this->location($this->business());

        $this->actingAsDashboard($f['owner'])
            ->getJson("/dashboard?location={$foreign->id}")
            ->assertStatus(422)
            ->assertJsonValidationErrors('location');
    }

    // ------------------------------------------------- validasi filter

    public function test_from_after_to_is_a_validation_error(): void
    {
        $f = $this->fixture();

        $this->actingAsDashboard($f['owner'])
            ->getJson('/dashboard?from=2026-12-10&to=2026-12-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }

    public function test_from_equal_to_is_a_validation_error(): void
    {
        $f = $this->fixture();

        $this->actingAsDashboard($f['owner'])
            ->getJson('/dashboard?from=2026-12-05&to=2026-12-05')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }

    public function test_malformed_dates_are_rejected(): void
    {
        $f = $this->fixture();

        $this->actingAsDashboard($f['owner'])
            ->getJson('/dashboard?from=05-12-2026')
            ->assertStatus(422)
            ->assertJsonValidationErrors('from');

        $this->actingAsDashboard($f['owner'])
            ->getJson('/dashboard?to=2026-13-01')
            ->assertStatus(422)
            ->assertJsonValidationErrors('to');
    }

    // -------------------------------------------------------- drill-down

    public function test_drilldown_returns_rows_and_total_matching_the_card(): void
    {
        $f = $this->fixture();

        $this->sale($f, '2026-12-05', '300.0000');
        $this->sale($f, '2026-12-04', '200.0000');
        $this->sale($f, '2026-12-20', '999.0000');

        $card = $this->summary($f, '2026-12-01', '2026-12-06')->assertOk();
        $cardTotal = $card->viewData('page')['props']['summary']['sales']['net'];

        $this->actingAsDashboard($f['owner'])
            ->get('/dashboard/penjualan?from=2026-12-01&to=2026-12-06')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('dashboard/Drilldown')
                ->where('data.total', $cardTotal)
                ->has('data.rows', 2));
    }

    #[DataProvider('drilldownIndicators')]
    public function test_every_indicator_has_a_working_drilldown(string $indicator, string $prop): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '1000.0000');
        $this->saleItem($f, $sale, '600.0000');
        $this->expense($f, '2026-12-05', '100.0000');
        $this->purchase($f, '2026-12-05', '700.0000', '0');
        $this->cashIn($f, CashMovement::SOURCE_SALE, '1000.0000', '2026-12-05');
        $this->balance($f['location'], $f['product'], '1.000000', '40.0000');

        $this->actingAsDashboard($f['owner'])
            ->get("/dashboard/{$indicator}?from=2026-12-01&to=2027-01-01")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('dashboard/Drilldown')
                ->where('indicator', $indicator)
                ->where('data.total', $prop));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function drilldownIndicators(): array
    {
        return [
            'penjualan' => ['penjualan', '1000.0000'],
            'hpp' => ['hpp', '600.0000'],
            'biaya' => ['biaya', '100.0000'],
            'pembelian' => ['pembelian', '700.0000'],
            // Hanya kas masuk penjualan pada fixture ini; tidak ada kas keluar.
            'kas' => ['kas', '1000.0000'],
            'stok' => ['stok', '40.0000'],
        ];
    }

    public function test_biaya_drilldown_flags_business_wide_scope_when_location_selected(): void
    {
        $f = $this->fixture();
        $this->expense($f, '2026-12-05', '100.0000');

        $this->actingAsDashboard($f['owner'])
            ->get("/dashboard/biaya?from=2026-12-01&to=2027-01-01&location={$f['location']->id}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->where('data.scoped_to_business', true));
    }

    public function test_unknown_indicator_is_not_found(): void
    {
        $f = $this->fixture();

        $this->actingAsDashboard($f['owner'])->get('/dashboard/laba-kotor')->assertNotFound();
    }

    public function test_drilldown_requires_dashboard_view(): void
    {
        $f = $this->fixture();

        $this->actingAsDashboard($f['clerk'])->get('/dashboard/penjualan')->assertForbidden();
    }

    // --------------------------------------- tanpa double counting & low stock

    public function test_sales_are_not_double_counted_across_items(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '1000.0000');
        $this->saleItem($f, $sale, '100.0000');
        $this->saleItem($f, $sale, '200.0000');
        $this->saleItem($f, $sale, '300.0000');

        $this->summary($f, '2026-12-01', '2027-01-01')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('summary.sales.net', '1000.0000')
                ->where('summary.sales_hpp', '600.0000'));
    }

    public function test_low_stock_compares_quantity_against_minimum_and_skips_locations_outside_business(): void
    {
        $f = $this->fixture();

        $low = $this->product($f['business'], 'SKU-LOW', '1.000000');
        $enough = $this->product($f['business'], 'SKU-ENOUGH', '1.000000');

        $this->balance($f['location'], $low, '0.500000', '0.0000');
        $this->balance($f['location'], $enough, '9.000000', '0.0000');

        // Saldo di lokasi milik business lain tidak boleh muncul.
        $otherBusiness = $this->business();
        $this->balance($this->location($otherBusiness), $low, '0.000000', '0.0000');

        $this->summary($f, '2026-12-01', '2027-01-01')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->has('summary.low_stock', 1)
                ->where('summary.low_stock.0.sku', $low->sku)
                ->where('summary.low_stock.0.quantity', '0.500000'));
    }

    // ---------------------------------------------------------- fixture

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        $business = $this->business();
        $location = $this->location($business);

        $permission = Permission::query()->firstOrCreate(
            ['code' => 'dashboard.view'],
            ['id' => (string) Str::orderedUuid(), 'module' => 'dashboard', 'description' => 'dashboard.view'],
        );

        $ownerRole = Role::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => Role::OWNER,
        ]);
        $ownerRole->permissions()->attach($permission->id, [
            'id' => (string) Str::orderedUuid(),
            'created_at' => now(),
        ]);

        $clerkRole = Role::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Kasir',
        ]);
        $clerkRole->permissions()->attach(
            Permission::query()->firstOrCreate(
                ['code' => 'sales.manage'],
                ['id' => (string) Str::orderedUuid(), 'module' => 'sales', 'description' => 'sales.manage'],
            )->id,
            ['id' => (string) Str::orderedUuid(), 'created_at' => now()],
        );

        $owner = $this->user($business, $ownerRole, [$location]);
        $clerk = $this->user($business, $clerkRole, [$location]);

        $product = $this->product($business, 'SKU-ONE', '1.000000');

        return compact('business', 'location', 'owner', 'clerk', 'product');
    }

    private function business(): Business
    {
        return Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);
    }

    private function location(Business $business): Location
    {
        return Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-'.Str::upper(Str::random(6)),
            'name' => 'Toko '.Str::random(3),
            'is_active' => true,
        ]);
    }

    private function user(Business $business, Role $role, array $locations): User
    {
        $user = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Pengguna',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        $user->roles()->attach($role->id, ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);

        foreach ($locations as $location) {
            $user->locations()->attach($location->id, ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);
        }

        return $user;
    }

    private function product(Business $business, string $sku, string $minimum): Product
    {
        $unit = Unit::query()->firstOrCreate(
            ['business_id' => $business->id, 'code' => 'PCS'],
            ['id' => (string) Str::orderedUuid(), 'name' => 'Pcs'],
        );

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => $sku.'-'.Str::upper(Str::random(4)),
            'name' => 'Barang '.$sku,
            'minimum_stock' => $minimum,
        ]);

        ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => '1',
            'is_base_unit' => true,
            'allows_decimal' => true,
            'is_active' => true,
            'purchase_price' => '0',
            'sale_price' => '0',
        ]);

        return $product;
    }

    private function sale(array $f, string $date, string $total, ?Location $location = null): Sale
    {
        $location ??= $f['location'];

        return Sale::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $f['business']->id,
            'location_id' => $location->id,
            'document_number' => 'SJ-'.Str::upper(Str::random(10)),
            'transaction_date' => $date,
            'gross_amount' => $total,
            'total_amount' => $total,
            'paid_amount' => $total,
            'change_amount' => '0',
            'status' => Sale::STATUS_POSTED,
            'idempotency_key' => (string) Str::uuid(),
            'payload_hash' => str_repeat('a', 64),
        ]);
    }

    private function saleItem(array $f, Sale $sale, string $hpp, ?Product $product = null): SaleItem
    {
        $product ??= $f['product'];

        $productUnit = ProductUnit::query()
            ->where('product_id', $product->id)
            ->where('is_base_unit', true)
            ->sole();

        return SaleItem::query()->create([
            'id' => (string) Str::orderedUuid(),
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'product_unit_id' => $productUnit->id,
            'product_name_snapshot' => $product->name,
            'sku_snapshot' => $product->sku,
            'unit_name_snapshot' => 'Pcs',
            'quantity' => '1',
            'conversion_factor_snapshot' => '1',
            'base_quantity' => '1',
            'unit_price_snapshot' => '1',
            'line_total' => '1',
            'hpp_unit_cost_snapshot' => $hpp,
            'hpp_total_snapshot' => $hpp,
        ]);
    }

    private function purchase(array $f, string $date, string $gross, string $shipping, ?Location $location = null): PurchaseDocument
    {
        $location ??= $f['location'];

        return PurchaseDocument::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $f['business']->id,
            'location_id' => $location->id,
            'supplier_id' => $this->supplier($f['business'])->id,
            'account_id' => $this->account($f['business'])->id,
            'document_number' => 'PB-'.Str::upper(Str::random(10)),
            'transaction_date' => $date,
            'gross_amount' => $gross,
            'shipping_cost' => $shipping,
            'total_amount' => $gross,
            'status' => 'posted',
            'idempotency_key' => (string) Str::uuid(),
            'payload_hash' => str_repeat('b', 64),
        ]);
    }

    private function expense(array $f, string $date, string $amount): Expense
    {
        $account = $this->account($f['business']);

        $category = ExpenseCategory::query()->firstOrCreate(
            ['business_id' => $f['business']->id, 'code' => 'OPS'],
            [
                'id' => (string) Str::orderedUuid(),
                'name' => 'Operasional',
                'is_operating_expense' => true,
                'is_active' => true,
            ],
        );

        return Expense::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $f['business']->id,
            'expense_category_id' => $category->id,
            'account_id' => $account->id,
            'document_number' => 'BY-'.Str::upper(Str::random(10)),
            'paid_at' => $date,
            'amount' => $amount,
            'description' => 'Biaya '.Str::random(4),
            'status' => Expense::STATUS_POSTED,
            'idempotency_key' => (string) Str::uuid(),
            'payload_hash' => str_repeat('c', 64),
        ]);
    }

    private function supplier(Business $business): Supplier
    {
        return Supplier::query()->firstOrCreate(
            ['business_id' => $business->id, 'code' => 'SUP'],
            ['id' => (string) Str::orderedUuid(), 'name' => 'Pemasok'],
        );
    }

    private function account(Business $business): Account
    {
        return Account::query()->firstOrCreate(
            ['business_id' => $business->id, 'code' => 'KAS'],
            ['id' => (string) Str::orderedUuid(), 'name' => 'Kas', 'account_type' => 'cash', 'is_active' => true],
        );
    }

    private function cashIn(array $f, string $source, string $amount, string $at): CashMovement
    {
        return $this->cash($f, CashMovement::DIRECTION_INBOUND, $source, $amount, $at);
    }

    private function cashOut(array $f, string $source, string $amount, string $at): CashMovement
    {
        return $this->cash($f, CashMovement::DIRECTION_OUTBOUND, $source, $amount, $at);
    }

    private function cash(array $f, string $direction, string $source, string $amount, string $at): CashMovement
    {
        return CashMovement::query()->forceCreate([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $f['business']->id,
            'account_id' => $this->account($f['business'])->id,
            'direction' => $direction,
            'amount' => $amount,
            'source_type' => $source,
            'source_id' => null,
            'occurred_at' => $at.' 10:00:00+07',
            'notes' => null,
            'created_by' => $f['owner']->id,
        ]);
    }

    private function balance(Location $location, Product $product, string $quantity, string $value): InventoryBalance
    {
        return InventoryBalance::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $location->business_id,
            'location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
            'inventory_value' => $value,
            'average_unit_cost' => '0',
        ]);
    }

    private function summary(array $f, string $from, string $to, ?string $locationId = null): TestResponse
    {
        $query = http_build_query(array_filter([
            'from' => $from,
            'to' => $to,
            'location' => $locationId ?? '',
        ], static fn (string $v): bool => $v !== ''));

        return $this->actingAsDashboard($f['owner'])->get('/dashboard?'.$query);
    }

    private function actingAsDashboard(User $user): self
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }
}
