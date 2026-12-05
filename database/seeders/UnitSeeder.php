<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\Unit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Satuan dasar umum untuk business yang sudah ada.
 *
 * Baseline satuan yang wajar untuk grosir. Idempotent: satuan yang sudah ada
 * tidak diubah atau diduplikasi. Ditolak pada environment production.
 */
class UnitSeeder extends Seeder
{
    private const ENVIRONMENTS = ['local', 'testing', 'development'];

    /**
     * @var array<int, array{code: string, name: string, allows_decimal: bool}>
     */
    public const UNITS = [
        ['code' => 'PCS', 'name' => 'Pieces', 'allows_decimal' => false],
        ['code' => 'DUS', 'name' => 'Dus', 'allows_decimal' => false],
        ['code' => 'PAK', 'name' => 'Pak', 'allows_decimal' => false],
        ['code' => 'BOX', 'name' => 'Kotak', 'allows_decimal' => false],
        ['code' => 'KG', 'name' => 'Kilogram', 'allows_decimal' => true],
        ['code' => 'LTR', 'name' => 'Liter', 'allows_decimal' => true],
    ];

    public function run(): void
    {
        $environment = (string) app()->environment();

        if (! in_array($environment, self::ENVIRONMENTS, true)) {
            $this->command?->warn(
                "UnitSeeder dilewati: APP_ENV={$environment} bukan environment development."
            );

            return;
        }

        foreach (Business::query()->cursor() as $business) {
            foreach (self::UNITS as $unit) {
                Unit::query()->firstOrCreate(
                    ['business_id' => $business->id, 'code' => $unit['code']],
                    [
                        'id' => (string) Str::orderedUuid(),
                        'name' => $unit['name'],
                        'allows_decimal' => $unit['allows_decimal'],
                    ],
                );
            }

            $this->command?->info("Business {$business->code}: satuan dasar dipastikan tersedia.");
        }
    }
}
