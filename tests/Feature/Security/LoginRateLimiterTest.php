<?php

namespace Tests\Feature\Security;

use App\Services\LoginRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

/**
 * Rate limiter login pada Redis sungguhan.
 *
 * Tidak memakai Redis fake maupun array cache: setiap test memeriksa kunci
 * yang benar-benar ada di server Redis melalui koneksi phpredis, lalu
 * membersihkan kunci milik test ini saja (bukan FLUSHDB) agar tidak
 * mengganggu data service lain.
 *
 * Server Redis: container pos-tc-redis (REDIS_HOST=redis).
 */
class LoginRateLimiterTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    /**
     * @var array<int, string>
     */
    private array $usedKeys = [];

    private ?\Redis $raw = null;

    /**
     * Koneksi phpredis mentah ke database cache.
     *
     * Facade Redis menerapkan prefix opsi secara otomatis sehingga nama kunci
     * akan ter-prefix dua kali. Untuk memeriksa kunci apa adanya, test memakai
     * koneksi mentah ini.
     */
    private function rawRedis(): \Redis
    {
        if ($this->raw === null) {
            $this->raw = new \Redis;
            $this->raw->connect(
                (string) config('database.redis.cache.host'),
                (int) config('database.redis.cache.port'),
                2.0,
            );
            $this->raw->select((int) config('database.redis.cache.database'));
        }

        return $this->raw;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan Redis benar-benar tersedia dan terhubung.
        $pong = $this->rawRedis()->ping();
        $this->assertTrue((bool) $pong, 'Redis tidak dapat dihubungi');
    }

    protected function tearDown(): void
    {
        foreach ($this->usedKeys as $key) {
            $this->rawRedis()->del([$key]);
        }

        $this->usedKeys = [];

        parent::tearDown();
    }

    /**
     * Pesan error email dari sebuah response.
     *
     * Error bag menjadi array setelah beberapa request pada test yang sama,
     * sehingga kedua bentuk harus ditangani.
     */
    private function emailError(TestResponse $response): string
    {
        $errors = $response->getSession()->get('errors');

        if ($errors === null) {
            return '';
        }

        if (is_array($errors)) {
            $first = $errors['email'] ?? '';

            return is_array($first) ? (string) reset($first) : (string) $first;
        }

        return (string) $errors->first('email');
    }

    /**
     * Kirim satu percobaan login gagal dari IP tertentu.
     */
    private function attemptLogin(string $email, string $ip = '10.0.0.1', string $password = 'wrong-password'): TestResponse
    {
        $this->usedKeys[] = $this->redisKey($email, $ip);

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/login', ['email' => $email, 'password' => $password]);
    }

    /**
     * Nama kunci Redis yang sebenarnya dipakai Laravel.
     *
     * Laravel membentuk kunci cache sebagai:
     * {redis.prefix}{cache.prefix}{logical-key}
     * dengan redis.prefix dari config/database.php dan cache.prefix dari
     * config/cache.php. Contoh nyata: tc-pos-database-tc-pos-cache-login:...
     */
    private function redisKey(string $email, string $ip): string
    {
        return (string) config('database.redis.options.prefix')
            .(string) config('cache.prefix')
            .app(LoginRateLimiter::class)->key($email, $ip);
    }

    /**
     * Jumlah percobaan tercatat pada Redis untuk kombinasi email+IP.
     */
    private function redisAttempts(string $email, string $ip): int
    {
        $base = $this->redisKey($email, $ip);

        $this->usedKeys[] = $base;
        $this->usedKeys[] = $base.':timer';

        $raw = $this->rawRedis()->get($base);

        return $raw === null ? 0 : (int) $raw;
    }

    public function test_attempts_below_limit_are_allowed(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        for ($i = 1; $i <= 4; $i++) {
            $this->attemptLogin($user->email)
                ->assertSessionHasErrors('email');
        }

        // Masih di bawah ambang: percobaan ke-5 dihitung sebagai kredensial salah,
        // bukan sebagai penolakan rate limit.
        $response = $this->attemptLogin($user->email);
        $response->assertSessionHasErrors('email');

        $this->assertStringNotContainsString(
            'Terlalu banyak percobaan',
            $this->emailError($response),
        );
    }

    public function test_attempts_over_limit_are_rejected(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        for ($i = 1; $i <= 5; $i++) {
            $this->attemptLogin($user->email)->assertSessionHasErrors('email');
        }

        $response = $this->attemptLogin($user->email);
        $response->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'Terlalu banyak percobaan',
            $this->emailError($response),
        );
    }

    public function test_blocked_response_does_not_reveal_account_existence(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        for ($i = 1; $i <= LoginRateLimiter::MAX_ATTEMPTS + 1; $i++) {
            $this->attemptLogin($user->email);
        }

        $registered = $this->attemptLogin($user->email);

        for ($i = 1; $i <= LoginRateLimiter::MAX_ATTEMPTS + 1; $i++) {
            $this->attemptLogin('ghost@example.test');
        }

        $unregistered = $this->attemptLogin('ghost@example.test');

        $this->assertSame(
            $this->emailError($registered),
            $this->emailError($unregistered),
        );
    }

    public function test_different_emails_on_same_ip_have_separate_counters(): void
    {
        $business = $this->makeBusiness();
        [$a] = $this->makeOwner($business);
        [$b] = $this->makeOwner($business);

        for ($i = 1; $i <= LoginRateLimiter::MAX_ATTEMPTS + 1; $i++) {
            $this->attemptLogin($a->email, '10.1.1.1');
        }

        // Email A terblokir pada IP ini: counter mencapai ambang.
        $this->assertGreaterThanOrEqual(
            LoginRateLimiter::MAX_ATTEMPTS,
            $this->redisAttempts($a->email, '10.1.1.1'),
        );

        $blocked = $this->attemptLogin($a->email, '10.1.1.1');
        $blocked->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Terlalu banyak percobaan',
            $this->emailError($blocked),
        );

        // Email B pada IP yang sama tidak terpengaruh.
        $other = $this->attemptLogin($b->email, '10.1.1.1');
        $this->assertStringNotContainsString(
            'Terlalu banyak percobaan',
            $this->emailError($other),
        );
    }

    public function test_same_email_on_different_ips_have_separate_counters(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        for ($i = 1; $i <= LoginRateLimiter::MAX_ATTEMPTS + 1; $i++) {
            $this->attemptLogin($user->email, '10.2.2.2');
        }

        $otherIp = $this->attemptLogin($user->email, '10.3.3.3');
        $this->assertStringNotContainsString(
            'Terlalu banyak percobaan',
            $this->emailError($otherIp),
        );
    }

    public function test_keys_do_not_mix_between_email_and_ip_combinations(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        $this->attemptLogin($user->email, '10.4.4.4');

        $service = app(LoginRateLimiter::class);

        $k1 = $service->key($user->email, '10.4.4.4');
        $k2 = $service->key($user->email, '10.5.5.5');
        $k3 = $service->key('lain@example.test', '10.4.4.4');

        $this->assertNotSame($k1, $k2);
        $this->assertNotSame($k1, $k3);
        $this->assertSame($k1, $service->key(mb_strtoupper($user->email), '10.4.4.4'));
    }

    public function test_access_recovers_after_window_expires(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        for ($i = 1; $i <= LoginRateLimiter::MAX_ATTEMPTS + 1; $i++) {
            $this->attemptLogin($user->email, '10.6.6.6');
        }

        $blocked = $this->attemptLogin($user->email, '10.6.6.6');
        $blocked->assertSessionHasErrors('email');
        $this->assertStringContainsString(
            'Terlalu banyak percobaan',
            $this->emailError($blocked),
        );

        // Simulasikan window habis dengan menghapus kunci limiter.
        $base = $this->redisKey($user->email, '10.6.6.6');
        $this->rawRedis()->del([$base.':timer']);

        $recovered = $this->attemptLogin($user->email, '10.6.6.6');
        $this->assertStringNotContainsString(
            'Terlalu banyak percobaan',
            $this->emailError($recovered),
        );
    }

    public function test_successful_login_clears_counter(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        for ($i = 1; $i <= 3; $i++) {
            $this->attemptLogin($user->email, '10.7.7.7');
        }

        $this->assertGreaterThan(0, $this->redisAttempts($user->email, '10.7.7.7'));

        $this->withServerVariables(['REMOTE_ADDR' => '10.7.7.7'])->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertSame(0, $this->redisAttempts($user->email, '10.7.7.7'));
    }

    public function test_counter_is_stored_in_redis_not_database(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        $this->attemptLogin($user->email, '10.8.8.8');

        $base = $this->redisKey($user->email, '10.8.8.8');
        $this->usedKeys[] = $base;
        $this->usedKeys[] = $base.':timer';

        // Bukti nyata: kunci ada di Redis.
        $this->assertSame(1, (int) $this->rawRedis()->get($base));

        // Dan tidak ada di cache database.
        $this->assertSame(0, DB::table('cache')->count());
    }
}
