<?php

namespace App\Services;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;

/**
 * Rate limiter login berbasis Redis.
 *
 * Rekomendasi Handbook FT-01 poin 4: "Rate limit login memakai cache Redis
 * dengan key per email+IP". Handbook tidak menetapkan angka batas, sehingga
 * nilai di bawah adalah nilai yang sudah berlaku pada implementasi sebelumnya
 * dan belum pernah disetujui sebagai angka bisnis. Menunggu keputusan
 * Project Owner (dicatat sebagai OQ baru di laporan).
 *
 * Key menggabungkan email ternormalisasi dan alamat IP, dengan pemisah yang
 * tidak dapat muncul pada email, sehingga:
 * - email berbeda pada IP sama memiliki counter terpisah;
 * - email sama pada IP berbeda memiliki counter terpisah.
 */
class LoginRateLimiter
{
    public const MAX_ATTEMPTS = 5;

    public const DECAY_SECONDS = 60;

    /**
     * Store cache yang dipakai limiter. Redis sesuai handbook.
     */
    public const STORE = 'redis';

    private readonly RateLimiter $limiter;

    public function __construct()
    {
        // Instance sendiri, bukan singleton container, agar konfigurasi store
        // tidak bocor ke pemakai RateLimiter lain atau antar request.
        $this->limiter = new RateLimiter(app('cache')->store(self::STORE));
    }

    /**
     * Key unik per kombinasi email+IP.
     *
     * Email di-lowercase dan di-trim agar variasi kapitalisasi tidak
     * menghindari pembatasan.
     */
    public function key(string $email, ?string $ip): string
    {
        return 'login:'.mb_strtolower(trim($email)).'|'.($ip ?? 'unknown');
    }

    public function keyForRequest(Request $request): string
    {
        return $this->key($request->string('email')->toString(), $request->ip());
    }

    /**
     * Bangun definisi limit untuk RateLimiter::for().
     */
    public function limitFor(string $email, ?string $ip): Limit
    {
        return new Limit($this->key($email, $ip), self::MAX_ATTEMPTS, self::DECAY_SECONDS)
            ->by($this->key($email, $ip));
    }

    public function tooManyAttempts(string $key): bool
    {
        return $this->limiter->tooManyAttempts($key, self::MAX_ATTEMPTS);
    }

    public function availableIn(string $key): int
    {
        return $this->limiter->availableIn($key);
    }

    public function hit(string $key): void
    {
        $this->limiter->hit($key, self::DECAY_SECONDS);
    }

    public function clear(string $key): void
    {
        $this->limiter->clear($key);
    }

    public function attempts(string $key): int
    {
        return $this->limiter->attempts($key);
    }
}
