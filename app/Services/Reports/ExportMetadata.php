<?php

namespace App\Services\Reports;

use App\Models\User;

/**
 * Metadata berkas ekspor (FR-RPT-008).
 *
 * Setiap berkas harus menyebut dirinya sendiri: judul, periode, filter yang
 * dipakai, basis tanggal, waktu dibuat, dan siapa pemohonnya. Tanpa ini berkas
 * yang berpindah tangan tidak dapat dipertanggungjawabkan.
 *
 * Basis tanggal ditulis eksplisit "inklusif" / "eksklusif" karena itulah yang
 * membedakan laporan ini dari rentang tanggal biasa.
 */
final class ExportMetadata
{
    /**
     * @param  array<int, array{0: string, 1: string}>  $filters
     */
    public function __construct(
        public readonly string $title,
        public readonly string $reportCode,
        public readonly array $filters,
        public readonly string $timezone,
        public readonly string $generatedAt,
        public readonly string $requesterName,
        public readonly string $requesterEmail,
        public readonly string $location = 'Semua lokasi',
    ) {}

    /**
     * @param  array<string, string>  $filterValues
     */
    public static function build(
        string $report,
        ReportFilters $filters,
        User $actor,
        array $filterValues,
    ): self {
        $timezone = ReportFilters::timezoneOf($actor);
        $labels = ReportCatalog::filterLabels();
        $used = [];

        // Periode selalu baris pertama: berkas tanpa periode tidak dapat
        // dipertanggungjawabkan. `to` eksklusif, ditulis apa adanya agar tidak
        // menimbulkan kesan tanggal terakhir berbeda.
        $used[] = ['Periode', "{$filters->from} sampai sebelum {$filters->to}"];

        foreach (ReportCatalog::definition($report)['filters'] as $key) {
            $label = $labels[$key] ?? $key;
            $used[] = [$label, $filterValues[$key] ?? 'Semua'];
        }

        $location = $filterValues['location'] ?? 'Semua lokasi';

        return new self(
            title: ReportCatalog::title($report),
            reportCode: $report,
            filters: $used,
            timezone: $timezone,
            generatedAt: now($timezone)->toDateTimeString(),
            requesterName: (string) $actor->name,
            requesterEmail: (string) $actor->email,
            location: $location,
        );
    }

    /**
     * Uraian metadata sebagai pasangan label–nilai berurutan. Bentuk yang sama
     * dipakai ketiga format supaya isinya tidak berbeda antar berkas.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public function lines(): array
    {
        $lines = [
            ['Laporan', $this->title],
            ['Basis tanggal', 'Tanggal awal inklusif, tanggal akhir eksklusif'],
            ['Zona waktu', $this->timezone],
            ['Dibuat', $this->generatedAt],
            ['Pemohon', "{$this->requesterName} ({$this->requesterEmail})"],
        ];

        foreach ($this->filters as [$label, $value]) {
            $lines[] = [$label, $value];
        }

        return $lines;
    }

    /**
     * Lokasi terpilih, atau "Semua lokasi" bila tidak ada. Periode ditulis
     * terpisah pada baris metadata pertama, bukan di sini.
     */
    public function period(): string
    {
        return $this->location;
    }
}
