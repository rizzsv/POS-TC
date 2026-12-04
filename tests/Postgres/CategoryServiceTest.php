<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Business;
use App\Models\Unit;
use App\Models\User;
use App\Services\CategoryService;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Aturan domain master kategori.
 *
 * Keputusan Project Owner §D: tanpa hierarki, tanpa kode kategori.
 */
class CategoryServiceTest extends TestCase
{
    use DatabaseTruncation;

    private CategoryService $service;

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

        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->service = app(CategoryService::class);
    }

    public function test_create_category_belongs_to_actor_business(): void
    {
        [$business, $actor] = $this->actorWithBusiness();

        $category = $this->service->create($actor, [
            'name' => 'Minuman',
            'description' => 'Produk minuman',
        ]);

        $this->assertSame($business->id, $category->business_id);
        $this->assertSame('Minuman', $category->name);
        $this->assertSame('Produk minuman', $category->description);
    }

    public function test_category_has_no_hierarchy_or_code_columns(): void
    {
        $columns = DB::select(
            'select column_name from information_schema.columns where table_name = ?',
            ['categories'],
        );
        $names = array_map(fn ($row) => (string) $row->column_name, $columns);

        $this->assertNotContains('parent_id', $names);
        $this->assertNotContains('code', $names);
    }

    public function test_duplicate_name_in_same_business_is_domain_error(): void
    {
        [, $actor] = $this->actorWithBusiness();

        $this->service->create($actor, ['name' => 'Snack']);

        try {
            $this->service->create($actor, ['name' => 'Snack']);
            $this->fail('Nama kategori duplikat seharusnya ditolak');
        } catch (DomainException $e) {
            $this->assertSame('CATEGORY_NAME_DUPLICATE', $e->errorCode);
            $this->assertSame(422, $e->status);
        }
    }

    public function test_same_name_allowed_in_different_business(): void
    {
        [, $actorA] = $this->actorWithBusiness();
        [, $actorB] = $this->actorWithBusiness();

        $a = $this->service->create($actorA, ['name' => 'Sembako']);
        $b = $this->service->create($actorB, ['name' => 'Sembako']);

        $this->assertNotSame($a->id, $b->id);
    }

    public function test_update_category_changes_name(): void
    {
        [, $actor] = $this->actorWithBusiness();

        $category = $this->service->create($actor, ['name' => 'Lama']);

        $updated = $this->service->update($actor, $category, ['name' => 'Baru']);

        $this->assertSame('Baru', $updated->name);
    }

    public function test_update_rejects_other_business(): void
    {
        [, $actor] = $this->actorWithBusiness();
        $category = $this->service->create($actor, ['name' => 'Milik']);

        [, $intruder] = $this->actorWithBusiness();

        $this->expectException(DomainException::class);

        $this->service->update($intruder, $category, ['name' => 'Bajak']);
    }

    public function test_delete_unused_category_succeeds(): void
    {
        [, $actor] = $this->actorWithBusiness();
        $category = $this->service->create($actor, ['name' => 'Kosong']);

        $this->service->delete($actor, $category);

        $this->assertSoftDeleted('categories', ['id' => $category->id]);
    }

    public function test_delete_category_in_use_by_product_is_rejected(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $category = $this->service->create($actor, ['name' => 'Dipakai']);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'Pieces',
            'allows_decimal' => false,
        ]);

        app(ProductService::class)->create($actor, [
            'base_unit_id' => $unit->id,
            'category_id' => $category->id,
            'sku' => 'SKU-CAT',
            'name' => 'Produk Berkategori',
        ]);

        try {
            $this->service->delete($actor, $category);
            $this->fail('Kategori yang dipakai produk seharusnya ditolak');
        } catch (DomainException $e) {
            $this->assertSame('CATEGORY_IN_USE', $e->errorCode);
        }

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'deleted_at' => null]);
    }

    public function test_delete_rejects_other_business(): void
    {
        [, $actor] = $this->actorWithBusiness();
        $category = $this->service->create($actor, ['name' => 'Proteksi']);

        [, $intruder] = $this->actorWithBusiness();

        $this->expectException(DomainException::class);

        $this->service->delete($intruder, $category);
    }

    /**
     * @return array{0: Business, 1: User}
     */
    private function actorWithBusiness(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $user = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Aktor',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        return [$business, $user];
    }
}
