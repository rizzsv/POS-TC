<?php

namespace Tests\Feature\Security;

use App\Services\LoginRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Pengujian P0 Trusted Proxies:
 *
 * A. Request melalui proxy tepercaya -> IP klien asli, isSecure=true, URL HTTPS.
 * B. Request dari sumber tidak tepercaya -> header X-Forwarded-* diabaikan.
 * C. URL generation mengikuti HTTPS saat lewat proxy tepercaya.
 * D. Login rate limiting memakai IP klien asli & kebal terhadap header palsu.
 */
class TrustedProxyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/proxy-inspect', static function (Request $request) {
            return response()->json([
                'ip' => $request->ip(),
                'is_secure' => $request->isSecure(),
                'login_url' => route('login'),
                'app_url' => url('/dashboard'),
            ]);
        });
    }

    public function test_trusted_proxy_resolves_client_ip_https_and_https_urls(): void
    {
        config()->set('trustedproxy.proxies', '10.0.0.10');

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.10',
        ])->withHeaders([
            'X-Forwarded-For' => '203.0.113.50',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'pos.example.test',
            'X-Forwarded-Port' => '443',
        ])->getJson('/_test/proxy-inspect');

        $response->assertOk();
        $response->assertExactJson([
            'ip' => '203.0.113.50',
            'is_secure' => true,
            'login_url' => 'https://pos.example.test/login',
            'app_url' => 'https://pos.example.test/dashboard',
        ]);
    }

    public function test_untrusted_source_cannot_spoof_ip_or_https(): void
    {
        config()->set('trustedproxy.proxies', '10.0.0.10');

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '198.51.100.9',
        ])->withHeaders([
            'X-Forwarded-For' => '203.0.113.99',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'evil.example.test',
            'X-Forwarded-Port' => '443',
        ])->getJson('/_test/proxy-inspect');

        $response->assertOk();
        $this->assertSame('198.51.100.9', $response->json('ip'));
        $this->assertFalse($response->json('is_secure'));
        $this->assertStringStartsWith('http://', (string) $response->json('login_url'));
        $this->assertStringNotContainsString('evil.example.test', (string) $response->json('login_url'));
    }

    public function test_empty_trusted_proxies_ignores_all_forwarded_headers(): void
    {
        config()->set('trustedproxy.proxies', null);

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '127.0.0.1',
        ])->withHeaders([
            'X-Forwarded-For' => '203.0.113.11',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => 'spoof.example.test',
        ])->getJson('/_test/proxy-inspect');

        $response->assertOk();
        $this->assertSame('127.0.0.1', $response->json('ip'));
        $this->assertFalse($response->json('is_secure'));
    }

    public function test_rate_limiter_uses_real_client_ip_behind_trusted_proxy_and_blocks_untrusted_spoofing(): void
    {
        config()->set('trustedproxy.proxies', '10.0.0.10');

        $limiter = app(LoginRateLimiter::class);
        $email = 'kasir-proxy@example.test';
        $clientA = '203.0.113.10';
        $clientB = '203.0.113.20';
        $attacker = '198.51.100.77';

        $limiter->clear($limiter->key($email, $clientA));
        $limiter->clear($limiter->key($email, $clientB));
        $limiter->clear($limiter->key($email, $attacker));

        // 1. Klien A di balik proxy tepercaya menghabiskan batas percobaan login.
        for ($i = 0; $i < LoginRateLimiter::MAX_ATTEMPTS; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])
                ->withHeaders(['X-Forwarded-For' => $clientA])
                ->post('/login', ['email' => $email, 'password' => 'salah']);
        }

        // Percobaan ke-6 Klien A harus terkena throttle.
        $throttledA = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])
            ->withHeaders(['X-Forwarded-For' => $clientA])
            ->post('/login', ['email' => $email, 'password' => 'salah']);
        $throttledA->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan', (string) session('errors')->first('email'));

        // Klien B di balik proxy yang SAMA tidak boleh ikut terkena throttle Klien A.
        $allowedB = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])
            ->withHeaders(['X-Forwarded-For' => $clientB])
            ->post('/login', ['email' => $email, 'password' => 'salah']);
        $allowedB->assertSessionHasErrors('email');
        $this->assertStringNotContainsString('Terlalu banyak percobaan', (string) session('errors')->first('email'));

        // 2. Penyerang dari IP tidak tepercaya memalsukan X-Forwarded-For berbeda tiap request:
        // tetap harus terblokir setelah MAX_ATTEMPTS karena IP asli (198.51.100.77) dipakai.
        for ($i = 0; $i < LoginRateLimiter::MAX_ATTEMPTS; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $attacker])
                ->withHeaders(['X-Forwarded-For' => '192.0.2.'.($i + 1)])
                ->post('/login', ['email' => $email, 'password' => 'salah']);
        }

        $throttledAttacker = $this->withServerVariables(['REMOTE_ADDR' => $attacker])
            ->withHeaders(['X-Forwarded-For' => '192.0.2.250'])
            ->post('/login', ['email' => $email, 'password' => 'salah']);
        $throttledAttacker->assertSessionHasErrors('email');
        $this->assertStringContainsString('Terlalu banyak percobaan', (string) session('errors')->first('email'));

        $limiter->clear($limiter->key($email, $clientA));
        $limiter->clear($limiter->key($email, $clientB));
        $limiter->clear($limiter->key($email, $attacker));
    }
}
