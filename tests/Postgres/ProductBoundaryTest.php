<?php

namespace Tests\Postgres;

use App\Models\Business;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Boundary test faktor konversi dan teks FT-02 pada PostgreSQL.
 *
 * Membuktikan pagar database, bukan hanya validasi aplikasi: nilai yang
 * diterima dan ditolak diuji langsung pada penyimpanan, lalu dibaca kembali
 * untuk memastikan tidak ada pembulatan diam-diam.
 *
 * Requirement: R3 (numerik presisi, NaN ditolak), BR-INV-09 (faktor bulat),
 * FR-MD-002 (faktor satuan tambahan > 1).
 */
class ProductBoundaryTest extends TestCase
{
    use DatabaseTruncation;

    private Business $business;

    private User $actor;

    private Unit $baseUnit;

    private Product $product;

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

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('pgsql', DB::connection()->getDriverName(), 'Boundary test wajib PostgreSQL');

        $this->business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(6)),
            'name' => 'Business Boundary',
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $this->actor = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $this->business->id,
            'name' => 'Aktor Boundary',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        $this->baseUnit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $this->business->id,
            'code' => 'PCS',
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $this->product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $this->business->id,
            'base_unit_id' => $this->baseUnit->id,
            'sku' => 'SKU-BASE',
            'name' => 'Produk Boundary',
            'is_active' => true,
        ]);
    }

    /**
     * Menyisipkan baris product_units mentah melewati service, agar pagar
     * database terbukti mandiri.
     */
    private function insertRawFactor(string $factor): void
    {
        DB::table('product_units')->insert([
            'id' => (string) Str::uuid(),
            'product_id' => $this->product->id,
            'unit_id' => $this->newUnit()->id,
            'conversion_factor' => DB::raw("'{$factor}'::numeric"),
            'is_base_unit' => false,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => 0,
        ]);
    }

    private function newUnit(): Unit
    {
        return Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $this->business->id,
            'code' => 'U'.Str::upper(Str::random(5)),
            'name' => 'Satuan',
            'allows_decimal' => false,
        ]);
    }

    // ---------------------------------------------------------------
    // R3 — NaN dan Infinity ditolak pada tingkat database
    // ---------------------------------------------------------------

    public function test_nan_conversion_factor_is_rejected_by_database(): void
    {
        $this->expectException(QueryException::class);

        $this->insertRawFactor('NaN');
    }

    public function test_nan_minimum_stock_is_rejected_by_database(): void
    {
        $this->expectException(QueryException::class);

        DB::statement(
            "update products set minimum_stock = 'NaN'::numeric where id = ?",
            [$this->product->id],
        );
    }

    public function test_infinity_and_negative_infinity_are_rejected_by_database(): void
    {
        foreach (['Infinity', '-Infinity'] as $value) {
            try {
                $this->insertRawFactor($value);
                $this->fail("Nilai {$value} seharusnya ditolak database");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_zero_and_negative_factor_are_rejected_by_database(): void
    {
        foreach (['0', '-1', '-0.000001'] as $value) {
            try {
                $this->insertRawFactor($value);
                $this->fail("Faktor {$value} seharusnya ditolak database");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_fractional_factor_is_rejected_by_database(): void
    {
        foreach (['1.5', '0.5', '12.000001', '2.999999'] as $value) {
            try {
                $this->insertRawFactor($value);
                $this->fail("Faktor pecahan {$value} seharusnya ditolak database");
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    // ---------------------------------------------------------------
    // Presisi: nilai tersimpan dan terbaca kembali identik
    // ---------------------------------------------------------------

    public function test_valid_integer_factor_round_trips_exactly(): void
    {
        foreach ([2, 12, 24, 1000] as $factor) {
            $unit = $this->newUnit();

            DB::table('product_units')->insert([
                'id' => (string) Str::uuid(),
                'product_id' => $this->product->id,
                'unit_id' => $unit->id,
                'conversion_factor' => $factor,
                'is_base_unit' => false,
                'allows_decimal' => false,
                'is_active' => true,
                'purchase_price' => 0,
                'sale_price' => 0,
            ]);

            $stored = DB::selectOne(
                'select conversion_factor::text as v from product_units where unit_id = ?',
                [$unit->id],
            );

            $this->assertSame(
                number_format($factor, 6, '.', ''),
                $stored->v,
                "Faktor {$factor} harus tersimpan tanpa kehilangan presisi",
            );
        }
    }

    public function test_maximum_precision_factor_is_stored_exactly(): void
    {
        // numeric(20,6): 14 digit bulat + 6 digit pecahan.
        $max = '99999999999999';

        $unit = $this->newUnit();
        DB::table('product_units')->insert([
            'id' => (string) Str::uuid(),
            'product_id' => $this->product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => DB::raw("'{$max}'::numeric"),
            'is_base_unit' => false,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => 0,
        ]);

        $stored = DB::selectOne(
            'select conversion_factor::text as v from product_units where unit_id = ?',
            [$unit->id],
        );

        $this->assertSame($max.'.000000', $stored->v);
    }

    public function test_factor_one_step_above_precision_is_rejected(): void
    {
        $this->expectException(QueryException::class);

        // 15 digit bulat melebihi numeric(20,6).
        $this->insertRawFactor('100000000000000');
    }

    public function test_minimum_stock_keeps_six_decimal_places(): void
    {
        DB::statement(
            "update products set minimum_stock = '12.345678'::numeric where id = ?",
            [$this->product->id],
        );

        $stored = DB::selectOne(
            'select minimum_stock::text as v from products where id = ?',
            [$this->product->id],
        );

        $this->assertSame('12.345678', $stored->v);
    }

    public function test_models_read_decimal_columns_as_strings_not_float(): void
    {
        $unit = $this->newUnit();
        DB::table('product_units')->insert([
            'id' => (string) Str::uuid(),
            'product_id' => $this->product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 12,
            'is_base_unit' => false,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => '1234567890123.4567',
            'sale_price' => '9999999999999999.9999',
        ]);

        $row = $this->product->productUnits()->where('unit_id', $unit->id)->firstOrFail();

        // Casting decimal menghasilkan string agar tidak melewati float.
        $this->assertIsString($row->conversion_factor);
        $this->assertIsString($row->purchase_price);
        $this->assertIsString($row->sale_price);
        $this->assertSame('12.000000', $row->conversion_factor);
        $this->assertSame('1234567890123.4567', $row->purchase_price);
        $this->assertSame('9999999999999999.9999', $row->sale_price);
    }

    // ---------------------------------------------------------------
    // SKU dan teks: batas panjang dan duplikasi
    // ---------------------------------------------------------------

    public function test_sku_at_maximum_length_is_accepted(): void
    {
        $sku = str_repeat('A', 80);

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $this->business->id,
            'base_unit_id' => $this->baseUnit->id,
            'sku' => $sku,
            'name' => 'Nama',
            'is_active' => true,
        ]);

        $this->assertSame($sku, $product->fresh()->sku);
    }

    public function test_sku_one_character_over_maximum_is_rejected_by_database(): void
    {
        $this->expectException(QueryException::class);

        Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $this->business->id,
            'base_unit_id' => $this->baseUnit->id,
            'sku' => str_repeat('A', 81),
            'name' => 'Nama',
            'is_active' => true,
        ]);
    }

    public function test_sku_uniqueness_is_case_sensitive_per_business(): void
    {
        // Aturan normalisasi SKU tidak ditetapkan PRD; kolom memakai
        // perbandingan case-sensitive bawaan PostgreSQL. Test ini mengunci
        // perilaku aktual agar perubahan di masa depan terdeteksi, bukan
        // mengklaim aturan baru.
        Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $this->business->id,
            'base_unit_id' => $this->baseUnit->id,
            'sku' => 'abc-123',
            'name' => 'Huruf kecil',
            'is_active' => true,
        ]);

        $upper = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $this->business->id,
            'base_unit_id' => $this->baseUnit->id,
            'sku' => 'ABC-123',
            'name' => 'Huruf besar',
            'is_active' => true,
        ]);

        $this->assertNotNull($upper->fresh());
    }

    public function test_sku_with_surrounding_whitespace_is_stored_verbatim(): void
    {
        // PRD tidak menetapkan trimming SKU. Perilaku aktual dikunci di sini
        // agar tidak berubah tanpa keputusan.
        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $this->business->id,
            'base_unit_id' => $this->baseUnit->id,
            'sku' => '  SKU-SPASI  ',
            'name' => 'Nama',
            'is_active' => true,
        ]);

        $this->assertSame('  SKU-SPASI  ', $product->fresh()->sku);
    }

    // ---------------------------------------------------------------
    // Satuan: konversi ke diri sendiri, duplikasi, satuan dasar kedua
    // ---------------------------------------------------------------

    public function test_second_base_unit_is_rejected_by_partial_unique_index(): void
    {
        try {
            DB::table('product_units')->insert([
                'id' => (string) Str::uuid(),
                'product_id' => $this->product->id,
                'unit_id' => $this->baseUnit->id,
                'conversion_factor' => 1,
                'is_base_unit' => true,
                'allows_decimal' => false,
                'is_active' => true,
                'purchase_price' => 0,
                'sale_price' => 0,
            ]);

            // Baris kedua dengan is_base_unit = true harus ditolak.
            DB::table('product_units')->insert([
                'id' => (string) Str::uuid(),
                'product_id' => $this->product->id,
                'unit_id' => $this->newUnit()->id,
                'conversion_factor' => 1,
                'is_base_unit' => true,
                'allows_decimal' => false,
                'is_active' => true,
                'purchase_price' => 0,
                'sale_price' => 0,
            ]);

            $this->fail('Data produktif kedua dengan is_base_unit harus ditolak');
        } catch (QueryException) {
            $this->assertSame(
                1,
                DB::table('product_units')
                    ->where('product_id', $this->product->id)
                    ->where('is_base_unit', true)
                    ->count(),
                'Tepat satu satuan dasar boleh tersimpan',
            );
        }
    }

    public function test_base_unit_with_factor_other_than_one_is_rejected(): void
    {
        $unit = $this->newUnit();

        // Satuan dasar dengan faktor 12 melanggar arti satuan dasar.
        try {
            DB::table('product_units')->insert([
                'id' => (string) Str::uuid(),
                'product_id' => $this->product->id,
                'unit_id' => $unit->id,
                'conversion_factor' => 12,
                'is_base_unit' => true,
                'allows_decimal' => false,
                'is_active' => true,
                'purchase_price' => 0,
                'sale_price' => 0,
            ]);

            $this->fail('Satuan dasar dengan faktor selain 1 seharusnya ditolak database');
        } catch (QueryException) {
            $this->assertSame(
                0,
                DB::table('product_units')
                    ->where('product_id', $this->product->id)
                    ->where('is_base_unit', true)
                    ->count(),
            );
        }
    }

    public function test_duplicate_unit_on_same_product_is_rejected(): void
    {
        $unit = $this->newUnit();

        DB::table('product_units')->insert([
            'id' => (string) Str::uuid(),
            'product_id' => $this->product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 12,
            'is_base_unit' => false,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => 0,
        ]);

        $this->expectException(QueryException::class);

        DB::table('product_units')->insert([
            'id' => (string) Str::uuid(),
            'product_id' => $this->product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 24,
            'is_base_unit' => false,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => 0,
        ]);
    }
}
