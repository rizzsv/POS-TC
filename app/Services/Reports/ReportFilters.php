<?php

namespace App\Services\Reports;

use App\Models\User;

/**
 * Definisi filter dan periode satu laporan (FT-18).
 *
 * Objek ini adalah satu-satunya tempat filter laporan diterjemahkan menjadi
 * parameter query. Halaman laporan dan pembuat berkas ekspor memakai objek yang
 * sama, sehingga isi berkas tidak dapat menyimpang dari yang terlihat di layar.
 *
 * Tanggal: `from` inklusif, `to` eksklusif. Batas atas eksklusif dipilih agar
 * satu transaksi tidak pernah terhitung dua kali di antara dua periode
 * bersambung, dan `to` dapat dibaca sebagai "sampai sebelum tanggal ini" —
 * sama dengan dashboard FT-17.
 *
 * Lokasi: `locationId` null berarti seluruh lokasi yang diizinkan. Penyaringan
 * terhadap izin aktor sudah dilakukan pemanggil (`RequestAccessContext`); objek
 * ini hanya membawa nilai yang sudah sah.
 */
final class ReportFilters
{
    /**
     * @param  array<string, string>  $extra  Filter spesifik laporan (mis. supplier, kategori, akun).
     */
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly ?string $locationId = null,
        public readonly array $extra = [],
    ) {}

    public function hasLocation(): bool
    {
        return $this->locationId !== null;
    }

    public function extra(string $key): ?string
    {
        $value = $this->extra[$key] ?? null;

        return $value === null || $value === '' ? null : $value;
    }

    /**
     * Uraian filter untuk metadata berkas ekspor.
     *
     * Hanya filter yang benar-benar dipakai laporan tersebut, bukan seluruh
     * kemungkinan filter. Nilai kosong ditulis apa adanya sebagai "semua" agar
     * berkas tidak ambigu.
     *
     * @param  array<string, string>  $labels  Nama tampilan per kunci filter.
     * @return array<int, array{0: string, 1: string}>
     */
    public function describe(array $labels): array
    {
        $rows = [
            ['Periode', "{$this->from} sampai sebelum {$this->to}"],
        ];

        foreach ($labels as $key => $label) {
            $value = $this->extra($key);
            $rows[] = [$label, $value ?? 'Semua'];
        }

        return $rows;
    }

    /**
     * Sidik jari filter, dipakai untuk mencegah permintaan ekspor ganda atas
     * isi yang sama persis dalam satu jendela waktu.
     */
    public function fingerprint(): string
    {
        $extra = $this->extra;
        ksort($extra);

        return hash('sha256', json_encode([$this->from, $this->to, $this->locationId, $extra], JSON_THROW_ON_ERROR));
    }

    /**
     * Zona waktu transaksi. Selalu mengikuti konfigurasi business aktor, dengan
     * Asia/Jakarta sebagai fallback yang sama dengan FT-17.
     */
    public static function timezoneOf(User $actor): string
    {
        return $actor->business?->timezone ?: 'Asia/Jakarta';
    }

    /**
     * Tanggal hari ini pada zona waktu business. Dipakai sebagai batas atas
     * bawaan laporan tanpa periode, bukan `now()` UTC.
     */
    public static function todayFor(User $actor): string
    {
        return now(self::timezoneOf($actor))->toDateString();
    }
}
