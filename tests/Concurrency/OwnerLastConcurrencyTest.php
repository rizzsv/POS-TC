<?php

namespace Tests\Concurrency;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

/**
 * Pembuktian concurrency nyata pada PostgreSQL.
 *
 * Dua proses PHP terpisah membuka koneksi masing-masing, menyinkronkan diri
 * lewat file barrier, lalu menonaktifkan Owner yang berbeda secara bersamaan.
 * Invarian: setelah keduanya selesai, minimal satu Owner aktif harus tersisa.
 *
 * Suite ini memakai phpunit.concurrency.xml (PostgreSQL temancanggih_test),
 * bukan SQLite, karena SQLite tidak mendukung SELECT ... FOR UPDATE.
 */
class OwnerLastConcurrencyTest extends TestCase
{
    use BuildsIdentityData, DatabaseTruncation;

    private function assertPgsql(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName(), 'Concurrency test wajib PostgreSQL');

        $version = DB::selectOne('select version()');
        $this->assertStringContainsString('PostgreSQL', (string) $version->version);
    }

    /**
     * Suite ini memakai PostgreSQL temancanggih_test, bukan SQLite.
     *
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

    /**
     * Jalankan dua worker paralel yang mencoba menonaktifkan dua Owner berbeda.
     *
     * @return array{results: array<int, array<string, mixed>>, overlap: bool}
     */
    private function runRace(User $ownerA, User $ownerB): array
    {
        $barrierDir = sys_get_temp_dir().'/owner-race-'.Str::random(12);
        mkdir($barrierDir, 0777, true);

        $worker = __DIR__.'/workers/deactivate_owner_worker.php';
        $php = PHP_BINARY;

        $specs = [
            ['user' => $ownerA->id, 'result' => $barrierDir.'/result-a.json'],
            ['user' => $ownerB->id, 'result' => $barrierDir.'/result-b.json'],
        ];

        $procs = [];
        foreach ($specs as $spec) {
            $cmd = escapeshellarg($php).' '.escapeshellarg($worker).' '
                .escapeshellarg($spec['user']).' '
                .escapeshellarg($barrierDir).' '
                .escapeshellarg('2').' '
                .escapeshellarg($spec['result']);

            $proc = proc_open($cmd, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes);

            $this->assertIsResource($proc, 'Gagal menjalankan worker concurrency');

            fclose($pipes[0]);
            $procs[] = ['proc' => $proc, 'pipes' => $pipes, 'result' => $spec['result']];
        }

        $results = [];
        foreach ($procs as $p) {
            stream_get_contents($p['pipes'][1]);
            $stderr = stream_get_contents($p['pipes'][2]);
            fclose($p['pipes'][1]);
            fclose($p['pipes'][2]);
            $exit = proc_close($p['proc']);

            $raw = is_file($p['result']) ? file_get_contents($p['result']) : '';
            $decoded = json_decode($raw, true);

            $this->assertIsArray($decoded, "Worker tidak menghasilkan output JSON. exit={$exit} stderr={$stderr}");
            $this->assertNotSame('error', $decoded['outcome'] ?? null, 'Worker error: '.json_encode($decoded));

            $results[] = $decoded;
        }

        // Bukti overlap: rentang waktu kedua worker saling bertumpuk.
        $overlap = $results[0]['started_at'] < $results[1]['finished_at']
            && $results[1]['started_at'] < $results[0]['finished_at'];

        foreach (glob($barrierDir.'/*') as $f) {
            @unlink($f);
        }
        @rmdir($barrierDir);

        return ['results' => $results, 'overlap' => $overlap];
    }

    private function activeOwnerCount(string $businessId): int
    {
        return User::query()
            ->where('business_id', $businessId)
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q
                ->where('roles.name', Role::OWNER)
                ->where('roles.business_id', $businessId))
            ->count();
    }

    public function test_two_parallel_deactivations_leave_at_least_one_active_owner(): void
    {
        $this->assertPgsql();

        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$ownerA] = $this->makeOwner($business, [$location]);
        [$ownerB] = $this->makeOwner($business, [$location]);

        $this->assertSame(2, $this->activeOwnerCount($business->id));

        $race = $this->runRace($ownerA, $ownerB);

        // Kedua transaksi benar-benar overlap.
        $this->assertTrue($race['overlap'], 'Transaksi tidak overlap: '.json_encode($race['results']));

        $this->assertSame(
            1,
            $this->activeOwnerCount($business->id),
            'Invarian dilanggar: jumlah Owner aktif = '.$this->activeOwnerCount($business->id)
            .' hasil='.json_encode($race['results'])
        );

        // Tepat satu berhasil, satu diblokir guard.
        $outcomes = array_column($race['results'], 'outcome');
        sort($outcomes);
        $this->assertSame(['blocked', 'deactivated'], $outcomes);
    }
}
