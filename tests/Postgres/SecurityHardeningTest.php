<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Account;
use App\Models\Business;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ReportExport;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Suite terpusat FT-21 Security Hardening pada PostgreSQL asli.
 *
 * Memverifikasi:
 * - Pengguna tanpa `dashboard.view` tidak menerima HPP, margin, atau
 *   `purchase_price` pada seluruh endpoint & jalur ekspor relevan.
 * - Pengguna dengan `dashboard.view` tetap menerima data sesuai haknya.
 * - Validasi upload ekstensi CSV eksplisit menolak file non-CSV (.php, .exe, .sh).
 * - Disk privat `local` tidak menyajikan file secara langsung (`serve === false`).
 * - Unduhan ekspor menegakkan izin `reports.export`, anti-IDOR (404), dan expiry (410).
 */
class SecurityHardeningTest extends TestCase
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

    public function test_private_local_disk_disables_direct_serving(): void
    {
        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
    }

    public function test_hpp_margin_and_purchase_price_never_leak_without_dashboard_view(): void
    {
        $f = $this->seedOperationalFixture();

        // Pembelian @ 13.579 (nilai unik agar mudah dideteksi bila bocor) + penjualan @ 25.000.
        $this->app->make(PurchaseService::class)->create(
            $f['owner'],
            $f['location'],
            $f['supplier'],
            $f['account'],
            '2026-12-10',
            '0',
            [['product_unit_id' => $f['productUnit']->id, 'quantity' => '10', 'unit_price' => '13579.0000']],
            null,
            'ft21-sec-pur',
        );

        $this->app->make(SaleService::class)->create(
            $f['owner'],
            $f['location'],
            '2026-12-10',
            [['product_unit_id' => $f['productUnit']->id, 'quantity' => '2', 'unit_price' => '25000.0000']],
            [['payment_method_id' => $f['method']->id, 'account_id' => $f['account']->id, 'amount' => '50000.0000', 'cash_received' => '50000.0000']],
            'ft21-sec-sale',
        );

        $nonHpp = $f['nonHpp'];

        // 1. /products — tidak ada key purchase_price maupun nilai 13579.
        $productsRes = $this->actAs($nonHpp)->get('/products');
        $productsRes->assertOk();
        $productsBody = (string) $productsRes->getContent();
        $this->assertStringNotContainsString('purchase_price', $productsBody);
        $this->assertStringNotContainsString('13579', $productsBody);

        // 2. /inventory — tidak ada average_unit_cost, inventory_value, maupun nilai HPP 13579.
        $invRes = $this->actAs($nonHpp)->get('/inventory');
        $invRes->assertOk();
        $invBody = (string) $invRes->getContent();
        $this->assertStringNotContainsString('average_unit_cost', $invBody);
        $this->assertStringNotContainsString('inventory_value', $invBody);
        $this->assertStringNotContainsString('13579', $invBody);

        // 3. /inventory/card — tidak ada average_cost_after / value_delta / unit_cost_snapshot.
        $cardRes = $this->actAs($nonHpp)->get("/inventory/card?location_id={$f['location']->id}&product_id={$f['product']->id}");
        $cardRes->assertOk();
        $cardBody = (string) $cardRes->getContent();
        $this->assertStringNotContainsString('average_cost_after', $cardBody);
        $this->assertStringNotContainsString('unit_cost_snapshot', $cardBody);
        $this->assertStringNotContainsString('13579', $cardBody);

        // 4. /pos — kasir tidak pernah menerima purchase_price maupun HPP.
        $posRes = $this->actAs($nonHpp)->get('/pos');
        $posRes->assertOk();
        $posBody = (string) $posRes->getContent();
        $this->assertStringNotContainsString('purchase_price', $posBody);
        $this->assertStringNotContainsString('13579', $posBody);

        // 5. /dashboard — ditolak 403 tanpa dashboard.view.
        $this->actAs($nonHpp)->get('/dashboard')->assertForbidden();

        // 6. /reports/laba & /reports/laba/export — ditolak 403 tanpa dashboard.view.
        $this->actAs($nonHpp)->get('/reports/laba')->assertForbidden();
        $this->actAs($nonHpp)->get('/reports/laba/export?format=csv')->assertForbidden();

        // 7. /reports/penjualan/export?format=csv — kolom dan nilai HPP/margin tidak ada di berkas ekspor.
        $csvRes = $this->actAs($nonHpp)->get('/reports/penjualan/export?format=csv&from=2026-12-10&to=2026-12-11');
        $csvRes->assertOk();
        $csvContent = $csvRes->streamedContent();
        $this->assertStringNotContainsString('13579', $csvContent);
        $this->assertStringNotContainsString('27158', $csvContent);
        $this->assertStringNotContainsStringIgnoringCase('HPP', $csvContent);
        $this->assertStringNotContainsStringIgnoringCase('Laba', $csvContent);

        // 8. Pengguna DENGAN dashboard.view tetap menerima data HPP pada /products dan /reports/laba.
        $ownerProducts = $this->actAs($f['owner'])->get('/products');
        $ownerProducts->assertOk();
        $this->assertStringContainsString('purchase_price', (string) $ownerProducts->getContent());
        $this->actAs($f['owner'])->get('/reports/laba')->assertOk();
    }

    public function test_upload_rejects_executable_and_non_csv_extensions(): void
    {
        $f = $this->seedOperationalFixture();

        foreach (['shell.php', 'payload.sh', 'malware.exe', 'script.js'] as $filename) {
            $file = UploadedFile::fake()->createWithContent($filename, "<?php echo 'hack'; ?>");
            $this->actAs($f['owner'])
                ->post('/products/import', ['file' => $file])
                ->assertSessionHasErrors('file');
        }
    }

    public function test_report_export_download_enforces_idor_expiry_and_permission(): void
    {
        $f = $this->seedOperationalFixture();

        $path = 'exports/'.Str::uuid()->toString().'.csv';
        Storage::disk('local')->put($path, "kolom\nnilai\n");

        $validExport = ReportExport::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $f['business']->id,
            'requested_by' => $f['owner']->id,
            'report' => 'penjualan',
            'format' => ReportExport::FORMAT_CSV,
            'status' => ReportExport::STATUS_COMPLETED,
            'filters' => ['from' => '2026-12-10', 'to' => '2026-12-10'],
            'disk' => 'local',
            'path' => $path,
            'original_name' => 'penjualan.csv',
            'size' => 12,
            'row_count' => 1,
            'completed_at' => now(),
            'expires_at' => now()->addHour(),
        ]);

        // Pemilik sah dapat mengunduh.
        $this->actAs($f['owner'])->get("/reports/downloads/{$validExport->id}")->assertOk();

        // Anti-IDOR: pengguna lain dengan reports.export mendapat 404 (tidak membocorkan keberadaan ID).
        $this->actAs($f['nonHpp'])->get("/reports/downloads/{$validExport->id}")->assertNotFound();

        // Pengguna tanpa reports.export mendapat 403.
        $this->actAs($f['noExport'])->get("/reports/downloads/{$validExport->id}")->assertForbidden();

        // Berkas kedaluwarsa mendapat 410 Gone.
        $validExport->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->actAs($f['owner'])->get("/reports/downloads/{$validExport->id}")->assertStatus(410);

        Storage::disk('local')->delete($path);
    }

    private function actAs(User $user): self
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }

    /**
     * @return array{
     *     business: Business,
     *     location: Location,
     *     owner: User,
     *     nonHpp: User,
     *     noExport: User,
     *     supplier: Supplier,
     *     account: Account,
     *     method: PaymentMethod,
     *     product: Product,
     *     productUnit: ProductUnit
     * }
     */
    private function seedOperationalFixture(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'SEC-'.Str::upper(Str::random(4)),
            'name' => 'Toko Security FT21',
            'timezone' => 'Asia/Jakarta',
        ]);

        $location = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-SEC',
            'name' => 'Toko Utama',
            'is_active' => true,
        ]);

        $owner = $this->makeUserWithPermissions($business, $location, [
            'dashboard.view',
            'products.view',
            'products.create',
            'products.update',
            'purchases.manage',
            'sales.manage',
            'reports.view',
            'reports.export',
        ]);

        $nonHpp = $this->makeUserWithPermissions($business, $location, [
            'products.view',
            'sales.manage',
            'reports.view',
            'reports.export',
        ]);

        $noExport = $this->makeUserWithPermissions($business, $location, [
            'products.view',
            'reports.view',
        ]);

        $supplier = Supplier::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'SUP-SEC',
            'name' => 'Pemasok Sec',
            'is_active' => true,
        ]);

        $account = Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'KAS-SEC',
            'name' => 'Kas Sec',
            'account_type' => Account::TYPE_CASH,
            'is_active' => true,
        ]);

        $method = PaymentMethod::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'TUNAI',
            'name' => 'Tunai',
            'method_type' => PaymentMethod::TYPE_CASH,
            'is_active' => true,
        ]);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'Pcs',
            'allows_decimal' => false,
        ]);

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => 'SKU-SEC-01',
            'name' => 'Barang Security',
            'is_active' => true,
        ]);

        $productUnit = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'purchase_price' => '13579.0000',
            'sale_price' => '25000.0000',
            'is_active' => true,
        ]);

        return [
            'business' => $business,
            'location' => $location,
            'owner' => $owner,
            'nonHpp' => $nonHpp,
            'noExport' => $noExport,
            'supplier' => $supplier,
            'account' => $account,
            'method' => $method,
            'product' => $product,
            'productUnit' => $productUnit,
        ];
    }

    /**
     * @param  array<int, string>  $codes
     */
    private function makeUserWithPermissions(Business $business, Location $location, array $codes): User
    {
        $role = Role::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Role '.Str::upper(Str::random(5)),
            'is_system_role' => false,
        ]);

        foreach ($codes as $code) {
            $perm = Permission::query()->firstOrCreate(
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
                'permission_id' => $perm->id,
                'created_at' => now(),
            ]);
        }

        $user = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'User '.Str::upper(Str::random(4)),
            'email' => Str::uuid().'@sec.test',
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

        DB::table('user_location_access')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $user->id,
            'location_id' => $location->id,
            'created_at' => now(),
        ]);

        return $user;
    }
}
