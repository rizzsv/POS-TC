<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Business;
use App\Models\Unit;
use App\Models\User;
use App\Services\ProductService;
use App\Services\UnitService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Aturan domain master satuan.
 */
class UnitServiceTest extends TestCase
{
    use DatabaseTruncation;

    private UnitService $service;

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
        $this->service = app(UnitService::class);
    }

    public function test_create_unit_belongs_to_actor_business(): void
    {
        [$business, $actor] = $this->actorWithBusiness();

        $unit = $this->service->create($actor, [
            'code' => 'PCS',
            'name' => 'Pieces',
        ]);

        $this->assertSame($business->id, $unit->business_id);
        $this->assertSame('PCS', $unit->code);
        $this->assertFalse($unit->allows_decimal);
    }

    public function test_create_unit_accepts_decimal_flag(): void
    {
        [, $actor] = $this->actorWithBusiness();

        $unit = $this->service->create($actor, [
            'code' => 'KG',
            'name' => 'Kilogram',
            'allows_decimal' => true,
        ]);

        $this->assertTrue($unit->allows_decimal);
    }

    public function test_duplicate_code_in_same_business_is_domain_error(): void
    {
        [, $actor] = $this->actorWithBusiness();

        $this->service->create($actor, ['code' => 'DUS', 'name' => 'Dus']);

        try {
            $this->service->create($actor, ['code' => 'DUS', 'name' => 'Dus Lain']);
            $this->fail('Kode satuan duplikat seharusnya ditolak');
        } catch (DomainException $e) {
            $this->assertSame('UNIT_CODE_DUPLICATE', $e->errorCode);
            $this->assertSame(422, $e->status);
        }

        $this->assertSame(1, Unit::query()->where('code', 'DUS')->count());
    }

    public function test_same_code_allowed_in_different_business(): void
    {
        [, $actorA] = $this->actorWithBusiness();
        [, $actorB] = $this->actorWithBusiness();

        $a = $this->service->create($actorA, ['code' => 'PCS', 'name' => 'Pieces']);
        $b = $this->service->create($actorB, ['code' => 'PCS', 'name' => 'Pieces']);

        $this->assertNotSame($a->id, $b->id);
        $this->assertSame(2, Unit::query()->where('code', 'PCS')->count());
    }

    public function test_update_unit_changes_name(): void
    {
        [, $actor] = $this->actorWithBusiness();

        $unit = $this->service->create($actor, ['code' => 'BOX', 'name' => 'Box']);

        $updated = $this->service->update($actor, $unit, ['name' => 'Kotak']);

        $this->assertSame('Kotak', $updated->name);
        $this->assertSame('BOX', $updated->code);
    }

    public function test_update_unit_rejects_other_business(): void
    {
        [, $actor] = $this->actorWithBusiness();
        $unit = $this->service->create($actor, ['code' => 'SACK', 'name' => 'Karung']);

        [, $intruder] = $this->actorWithBusiness();

        $this->expectException(DomainException::class);

        $this->service->update($intruder, $unit, ['name' => 'Dibajak']);
    }

    public function test_delete_unused_unit_succeeds(): void
    {
        [, $actor] = $this->actorWithBusiness();
        $unit = $this->service->create($actor, ['code' => 'TMP', 'name' => 'Sementara']);

        $this->service->delete($actor, $unit);

        $this->assertSoftDeleted('units', ['id' => $unit->id]);
    }

    public function test_delete_unit_used_as_base_unit_is_rejected(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->service->create($actor, ['code' => 'PCS', 'name' => 'Pieces']);

        app(ProductService::class)->create($actor, [
            'base_unit_id' => $unit->id,
            'sku' => 'SKU-UNIT-USE',
            'name' => 'Produk',
        ]);

        try {
            $this->service->delete($actor, $unit);
            $this->fail('Satuan dasar yang dipakai seharusnya ditolak');
        } catch (DomainException $e) {
            $this->assertSame('UNIT_IN_USE', $e->errorCode);
        }

        $this->assertDatabaseHas('units', ['id' => $unit->id, 'deleted_at' => null]);
    }

    public function test_delete_unit_used_as_packaging_is_rejected(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->service->create($actor, ['code' => 'PCS', 'name' => 'Pieces']);
        $dus = $this->service->create($actor, ['code' => 'DUS', 'name' => 'Dus']);

        $product = app(ProductService::class)->create($actor, [
            'base_unit_id' => $base->id,
            'sku' => 'SKU-PACK',
            'name' => 'Produk Kemasan',
        ]);

        app(ProductService::class)->addUnit($actor, $product, $dus->id, 12);

        try {
            $this->service->delete($actor, $dus);
            $this->fail('Satuan kemasan yang dipakai seharusnya ditolak');
        } catch (DomainException $e) {
            $this->assertSame('UNIT_IN_USE', $e->errorCode);
        }
    }

    public function test_delete_rejects_other_business(): void
    {
        [, $actor] = $this->actorWithBusiness();
        $unit = $this->service->create($actor, ['code' => 'OWN', 'name' => 'Milik']);

        [, $intruder] = $this->actorWithBusiness();

        $this->expectException(DomainException::class);

        $this->service->delete($intruder, $unit);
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
