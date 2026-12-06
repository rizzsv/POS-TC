<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Business;
use App\Models\CostEvent;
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
 * Moving weighted average FT-08.
 *
 * Seluruh angka diuji persis, bukan dengan toleransi: keputusan Project Owner
 * menetapkan HALF_UP dengan skala 8 untuk HPP dan skala 4 untuk nilai
 * persediaan, sehingga hasilnya deterministik.
 *
 * Perhitungan diverifikasi pada PostgreSQL asli. `receipt` dan `issue` dipanggil
 * lewat kontrak service karena modul pembelian/penjualan belum ada; tidak ada
 * endpoint transaksi yang dibuat.
 */
class CostingTest extends TestCase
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

    // ------------------------------------------------ contoh wajib Owner

    /**
     * Opening 3 unit senilai 100.0000, lalu keluar bertahap.
     *
     * Angka yang diharapkan ditetapkan Project Owner dan tidak boleh
     * disesuaikan agar test lulus:
     *   out1 33.3333 -> sisa 66.6667
     *   out2 33.3334 -> sisa 33.3333
     *   out3 33.3333 -> sisa 0.0000
     * Total value_delta tepat 100.0000.
     */
    public function test_residual_value_is_absorbed_on_final_issue(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [
            $this->line($product, '3', '100.0000'),
        ]);

        $issue = fn () => $this->service()->postIssue($actor, $location, [
            $this->line($product, '1'),
        ]);

        $out1 = $issue()[0];
        $this->assertSame('-33.3333', (string) $out1->value_delta, 'out1');
        $this->assertSame('66.6667', (string) $out1->inventory_value_after, 'sisa setelah out1');

        $out2 = $issue()[0];
        $this->assertSame('-33.3334', (string) $out2->value_delta, 'out2');
        $this->assertSame('33.3333', (string) $out2->inventory_value_after, 'sisa setelah out2');

        $out3 = $issue()[0];
        $this->assertSame('-33.3333', (string) $out3->value_delta, 'out3');
        $this->assertSame('0.0000', (string) $out3->inventory_value_after, 'sisa setelah out3');
        $this->assertSame('0.000000', (string) $out3->quantity_after, 'kuantitas nol');

        $total = InventoryMath::value(InventoryMath::of('33.3333')
            ->plus('33.3334')
            ->plus('33.3333'));

        $this->assertSame('100.0000', (string) $total, 'total value_delta tepat 100.0000');

        $balance = $this->balance($location, $product);
        $this->assertSame('0.000000', (string) $balance->quantity);
        $this->assertSame('0.0000', (string) $balance->inventory_value);
    }

    /**
     * Contoh Handbook v2.0 §6: 100 PCS @10.000 masuk 50 PCS @12.000,
     * lalu terjual 15 PCS.
     */
    public function test_handbook_example_matches_expected_numbers(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [
            $this->line($product, '100', '1000000.0000'),
        ]);

        $this->assertSame('10000.00000000', (string) $this->balance($location, $product)->average_unit_cost);

        $this->service()->postReceipt($actor, $location, [
            $this->line($product, '50', '600000.0000'),
        ]);

        $afterReceipt = $this->balance($location, $product);
        $this->assertSame('150.000000', (string) $afterReceipt->quantity);
        $this->assertSame('1600000.0000', (string) $afterReceipt->inventory_value);
        $this->assertSame('10666.66666667', (string) $afterReceipt->average_unit_cost);

        $sale = $this->service()->postIssue($actor, $location, [
            $this->line($product, '15'),
        ])[0];

        $this->assertSame('-160000.0000', (string) $sale->value_delta, 'HPP penjualan Rp160.000');

        $final = $this->balance($location, $product);
        $this->assertSame('135.000000', (string) $final->quantity);
        $this->assertSame('1440000.0000', (string) $final->inventory_value);
    }

    // ------------------------------------------------------- MWA umum

    public function test_second_receipt_recomputes_average_from_value(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [$this->line($product, '10', '10000.0000')]);
        $this->assertSame('1000.00000000', (string) $this->balance($location, $product)->average_unit_cost);

        $this->service()->postReceipt($actor, $location, [$this->line($product, '5', '6500.0000')]);

        $balance = $this->balance($location, $product);
        $this->assertSame('15.000000', (string) $balance->quantity);
        $this->assertSame('16500.0000', (string) $balance->inventory_value);
        $this->assertSame('1100.00000000', (string) $balance->average_unit_cost);
    }

    public function test_partial_issue_uses_running_average(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [$this->line($product, '10', '10000.0000')]);
        $this->service()->postReceipt($actor, $location, [$this->line($product, '5', '6500.0000')]);

        $issue = $this->service()->postIssue($actor, $location, [$this->line($product, '6')])[0];

        $this->assertSame('-6600.0000', (string) $issue->value_delta);
        $this->assertSame('9.000000', (string) $issue->quantity_after);
        $this->assertSame('9900.0000', (string) $issue->inventory_value_after);
    }

    public function test_issue_of_entire_remainder_zeros_the_value(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [$this->line($product, '10', '10000.0000')]);
        $this->service()->postReceipt($actor, $location, [$this->line($product, '5', '6500.0000')]);

        $this->service()->postIssue($actor, $location, [$this->line($product, '6')]);
        $last = $this->service()->postIssue($actor, $location, [$this->line($product, '9')])[0];

        $this->assertSame('0.000000', (string) $last->quantity_after);
        $this->assertSame('0.0000', (string) $last->inventory_value_after);
        $this->assertSame('-9900.0000', (string) $last->value_delta);
    }

    // ------------------------------------------------------ stok negatif

    public function test_issue_beyond_available_stock_is_rejected(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [$this->line($product, '2', '2000.0000')]);

        try {
            $this->service()->postIssue($actor, $location, [$this->line($product, '3')]);
            $this->fail('pengeluaran melebihi stok harus ditolak');
        } catch (DomainException $e) {
            $this->assertSame('INVENTORY_INSUFFICIENT_STOCK', $e->errorCode);
        }

        $balance = $this->balance($location, $product);
        $this->assertSame('2.000000', (string) $balance->quantity, 'saldo tidak berubah');
        $this->assertSame('2000.0000', (string) $balance->inventory_value);
    }

    public function test_issue_from_empty_balance_is_rejected(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->expectException(DomainException::class);

        $this->service()->postIssue($actor, $location, [$this->line($product, '1')]);
    }

    // -------------------------------------------------- cost events

    public function test_every_movement_writes_one_cost_event(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [$this->line($product, '10', '10000.0000')]);
        $this->service()->postReceipt($actor, $location, [$this->line($product, '5', '6500.0000')]);
        $this->service()->postIssue($actor, $location, [$this->line($product, '4')]);

        $this->assertSame(3, StockMovement::query()->count());
        $this->assertSame(3, CostEvent::query()->count());

        // Setiap cost event menunjuk mutasi yang berbeda.
        $this->assertSame(
            3,
            CostEvent::query()->distinct()->count('stock_movement_id'),
        );
    }

    public function test_cost_event_records_before_and_after_state(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [$this->line($product, '10', '10000.0000')]);

        $second = CostEvent::query()
            ->where('event_type', CostEvent::TYPE_OPENING)
            ->orWhere('event_type', CostEvent::TYPE_RECEIPT)
            ->orderBy('posted_at')
            ->orderBy('id')
            ->first();

        $this->assertSame('0.000000', (string) $second->quantity_before);
        $this->assertSame('0.0000', (string) $second->inventory_value_before);
        $this->assertSame('10.000000', (string) $second->quantity_after);
        $this->assertSame('10000.0000', (string) $second->inventory_value_after);
        $this->assertSame('1000.00000000', (string) $second->unit_cost_snapshot);

        // Rantai sebelum-sesudah harus menyambung antar event.
        $this->service()->postReceipt($actor, $location, [$this->line($product, '5', '6500.0000')]);

        $events = CostEvent::query()->orderBy('posted_at')->orderBy('id')->get();

        $this->assertSame($events[0]->quantity_after, $events[1]->quantity_before);
        $this->assertSame($events[0]->inventory_value_after, $events[1]->inventory_value_before);
        $this->assertSame($events[1]->inventory_value_after, (string) $this->balance($location, $product)->inventory_value);
    }

    /**
     * Snapshot HPP transaksi lama tidak boleh berubah ketika pembelian
     * berikutnya mengubah rata-rata.
     */
    public function test_snapshot_is_not_rewritten_by_later_receipt(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [$this->line($product, '10', '10000.0000')]);
        $sale = $this->service()->postIssue($actor, $location, [$this->line($product, '5')])[0];

        $snapshotBefore = (string) CostEvent::query()
            ->where('stock_movement_id', $sale->id)
            ->sole()
            ->unit_cost_snapshot;

        $this->assertSame('1000.00000000', $snapshotBefore);

        // Pembelian mahal berikutnya mengubah HPP berjalan...
        $this->service()->postReceipt($actor, $location, [$this->line($product, '10', '20000.0000')]);

        // ...tetapi snapshot transaksi lama tetap.
        $snapshotAfter = (string) CostEvent::query()
            ->where('stock_movement_id', $sale->id)
            ->sole()
            ->unit_cost_snapshot;

        $this->assertSame($snapshotBefore, $snapshotAfter);
        $this->assertSame('-5000.0000', (string) $sale->fresh()->value_delta);
    }

    public function test_cost_event_cannot_be_updated_or_deleted(): void
    {
        [$actor, $location, $product] = $this->fixture();
        $this->service()->postReceipt($actor, $location, [$this->line($product, '1', '100.0000')]);

        $event = CostEvent::query()->sole();

        try {
            DB::update('update cost_events set value_delta = 0 where id = ?', [$event->id]);
            $this->fail('cost_events harus append-only');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        try {
            DB::delete('delete from cost_events where id = ?', [$event->id]);
            $this->fail('DELETE pada cost_events harus ditolak');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        $this->assertSame(1, CostEvent::query()->count());
    }

    /**
     * Negative control: tanpa trigger, UPDATE pada cost_events berhasil.
     */
    public function test_negative_control_cost_event_update_passes_without_trigger(): void
    {
        [$actor, $location, $product] = $this->fixture();
        $this->service()->postReceipt($actor, $location, [$this->line($product, '1', '100.0000')]);

        $event = CostEvent::query()->sole();

        DB::statement('ALTER TABLE cost_events DISABLE TRIGGER cost_events_append_only_row');

        try {
            DB::update('update cost_events set value_delta = 0 where id = ?', [$event->id]);
            $this->assertSame('0.0000', (string) $event->fresh()->value_delta);
        } finally {
            DB::statement('ALTER TABLE cost_events ENABLE TRIGGER cost_events_append_only_row');
        }

        $this->expectExceptionMessage('append-only');

        DB::update('update cost_events set value_delta = 1 where id = ?', [$event->id]);
    }

    // ------------------------------------------------------- atomicity

    public function test_failed_line_rolls_back_whole_receipt(): void
    {
        [$actor, $location, $productA, $productB] = $this->fixture(2);
        [, , $foreignProduct] = $this->fixture();

        try {
            $this->service()->postReceipt($actor, $location, [
                $this->line($productA, '5', '5000.0000'),
                $this->line($productB, '3', '3000.0000'),
                $this->line($foreignProduct, '1', '100.0000'),
            ]);
            $this->fail('produk lintas business harus menolak seluruh posting');
        } catch (DomainException) {
            // diharapkan
        }

        $this->assertSame(0, StockMovement::query()->count(), 'tidak ada mutasi tersisa');
        $this->assertSame(0, CostEvent::query()->count(), 'tidak ada cost event tersisa');
        $this->assertSame(0, InventoryBalance::query()->where('location_id', $location->id)->count());
    }

    // ------------------------------------------------------- konsistensi

    public function test_balance_value_equals_sum_of_ledger_value_deltas(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [$this->line($product, '7', '3500.0000')]);
        $this->service()->postReceipt($actor, $location, [$this->line($product, '3', '1800.0000')]);
        $this->service()->postIssue($actor, $location, [$this->line($product, '4')]);

        $sumValue = (string) InventoryMath::value(
            StockMovement::query()->sum('value_delta') ?: '0',
        );
        $sumQty = (string) InventoryMath::qty(
            StockMovement::query()->sum('quantity_delta') ?: '0',
        );

        $balance = $this->balance($location, $product);

        $this->assertSame((string) $balance->inventory_value, $sumValue);
        $this->assertSame((string) $balance->quantity, $sumQty);
    }

    public function test_cost_event_snapshots_match_movement_snapshots(): void
    {
        [$actor, $location, $product] = $this->fixture();

        $this->service()->postReceipt($actor, $location, [$this->line($product, '10', '10000.0000')]);
        $this->service()->postIssue($actor, $location, [$this->line($product, '3')]);

        foreach (CostEvent::query()->get() as $event) {
            $movement = $event->movement;

            $this->assertSame((string) $movement->quantity_after, (string) $event->quantity_after);
            $this->assertSame((string) $movement->inventory_value_after, (string) $event->inventory_value_after);
            $this->assertSame((string) $movement->average_cost_after, (string) $event->unit_cost_snapshot);
            $this->assertSame((string) $movement->value_delta, (string) $event->value_delta);
        }
    }

    // ------------------------------------------------------ helpers

    private function service(): InventoryService
    {
        return $this->app->make(InventoryService::class);
    }

    private function balance(Location $location, Product $product): InventoryBalance
    {
        return InventoryBalance::query()
            ->where('location_id', $location->id)
            ->where('product_id', $product->id)
            ->sole();
    }

    /**
     * @return array<string, string>
     */
    private function line(Product $product, string $quantity, ?string $value = null): array
    {
        $line = [
            'product_id' => $product->id,
            'quantity' => $quantity,
            'physical_date' => now()->format('Y-m-d'),
        ];

        if ($value !== null) {
            $line['inventory_value'] = $value;
        }

        return $line;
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
                'sku' => 'COST-'.Str::upper(Str::random(6)),
                'name' => 'Produk '.$i,
                'minimum_stock' => 0,
                'is_active' => true,
            ]);
        }

        return [$user, $location, ...$created];
    }
}
