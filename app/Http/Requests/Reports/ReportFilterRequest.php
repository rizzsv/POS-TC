<?php

namespace App\Http\Requests\Reports;

use App\Models\Account;
use App\Models\ReportExport;
use App\Models\User;
use App\Services\Reports\ReportCatalog;
use App\Services\Reports\ReportFilters;
use App\Services\RequestAccessContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Filter halaman laporan (FT-18).
 *
 * Sama seperti dashboard FT-17: masukan yang tidak sah ditolak dengan respons
 * validasi, bukan dipulihkan diam-diam ke nilai bawaan. Pengguna harus tahu
 * bahwa filternya tidak dipakai, bukan menerima angka untuk periode lain.
 *
 * Filter yang relevan dibatasi per laporan. Filter yang tidak dipakai laporan
 * (mis. `account` pada laporan penjualan) ditolak bila dikirim, supaya
 * permukaan input tidak melebar tanpa alasan.
 *
 * Setiap ID filter diperiksa ke dalam business aktor: ID milik business lain
 * gagal validasi, bukan menghasilkan laporan kosong yang membingungkan.
 */
class ReportFilterRequest extends FormRequest
{
    /** Batas bawah periode default: awal bulan berjalan. */
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('reports.view') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User $actor */
        $actor = $this->user();
        $report = $this->reportCode();

        $rules = [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'location' => ['nullable', 'string', Rule::in($this->allowedLocationIds($actor))],
            'format' => ['nullable', Rule::in(ReportExport::FORMATS)],
        ];

        if ($this->usesFilter($report, 'product')) {
            $rules['product'] = ['nullable', 'uuid', Rule::exists('products', 'id')->where('business_id', $actor->business_id)];
        }

        if ($this->usesFilter($report, 'category')) {
            // Laporan biaya memakai kategori biaya (`expense_categories`),
            // laporan lain memakai kategori barang (`categories`). Keduanya
            // bukan tabel yang sama dan tidak boleh dipertukarkan.
            $rules['category'] = $report === ReportCatalog::EXPENSES
                ? ['nullable', 'uuid', Rule::exists('expense_categories', 'id')->where('business_id', $actor->business_id)->whereNull('deleted_at')]
                : ['nullable', 'uuid', Rule::exists('categories', 'id')->where('business_id', $actor->business_id)];
        }

        if ($this->usesFilter($report, 'supplier')) {
            $rules['supplier'] = ['nullable', 'uuid', Rule::exists('suppliers', 'id')->where('business_id', $actor->business_id)->whereNull('deleted_at')];
        }

        if ($this->usesFilter($report, 'account')) {
            $rules['account'] = ['nullable', 'uuid', Rule::exists('accounts', 'id')->where('business_id', $actor->business_id)->whereNull('deleted_at')];
        }

        if ($this->usesFilter($report, 'cashier')) {
            $rules['cashier'] = ['nullable', 'uuid', Rule::exists('users', 'id')->where('business_id', $actor->business_id)];
        }

        if ($this->usesFilter($report, 'payment_method')) {
            $rules['payment_method'] = ['nullable', 'uuid', Rule::exists('payment_methods', 'id')->where('business_id', $actor->business_id)];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $from = $this->input('from');
            $to = $this->input('to');

            if (is_string($from) && is_string($to) && $from >= $to) {
                $validator->errors()->add('to', 'Tanggal akhir harus setelah tanggal awal.');
            }
        });
    }

    /**
     * Periode tervalidasi. Yang kosong memakai awal bulan sampai hari ini
     * (eksklusif besok) dalam zona waktu business — sama dengan FT-17.
     */
    public function filters(): ReportFilters
    {
        /** @var User $actor */
        $actor = $this->user();
        $timezone = ReportFilters::timezoneOf($actor);

        $today = now($timezone);
        $from = (string) ($this->input('from') ?: $today->copy()->startOfMonth()->toDateString());
        $to = (string) ($this->input('to') ?: $today->copy()->addDay()->startOfDay()->toDateString());

        $extra = [];

        // Hanya filter yang benar-benar dipakai laporan ini yang diteruskan.
        // Tanpa saringan ini, parameter asing seperti `?account=...` pada
        // laporan penjualan akan menyusup ke query dan menggagalkannya.
        $allowed = ReportCatalog::has($this->reportCode())
            ? ReportCatalog::definition($this->reportCode())['filters']
            : [];

        foreach (['product', 'category', 'supplier', 'account', 'cashier', 'payment_method'] as $key) {
            if (! in_array($key, $allowed, true)) {
                continue;
            }

            $value = $this->input($key);

            if (is_string($value) && $value !== '') {
                $extra[$key] = $value;
            }
        }

        $location = $this->input('location');

        return new ReportFilters(
            from: $from,
            to: $to,
            locationId: is_string($location) && $location !== '' ? $location : null,
            extra: $extra,
        );
    }

    /**
     * Format berkas yang diminta. Nama sengaja bukan `format()` karena method
     * itu milik `FormRequest` untuk respons negosiasi konten.
     */
    public function exportFormat(): string
    {
        $format = $this->input('format');

        return is_string($format) && in_array($format, ReportExport::FORMATS, true)
            ? $format
            : ReportExport::FORMAT_CSV;
    }

    /**
     * Kode laporan dari segmen rute, dipakai untuk menentukan filter yang sah.
     */
    private function reportCode(): string
    {
        $report = (string) $this->route('report', '');

        return ReportCatalog::has($report) ? $report : '';
    }

    private function usesFilter(string $report, string $filter): bool
    {
        if (! ReportCatalog::has($report)) {
            return false;
        }

        return in_array($filter, ReportCatalog::definition($report)['filters'], true);
    }

    /**
     * @return array<int, string>
     */
    private function allowedLocationIds(User $actor): array
    {
        return app(RequestAccessContext::class)->allowedLocationIds($this, $actor);
    }

    /**
     * Apakah pemohon boleh melihat kolom HPP, margin, laba, dan nilai stok berbasis HPP.
     *
     * Keputusan Owner:
     * - `reports.view` = akses laporan umum
     * - `reports.export` = izin ekspor
     * - `dashboard.view` = akses data sensitif HPP, laba, margin, dan nilai stok berbasis HPP
     */
    public static function allowsHpp(User $actor): bool
    {
        return $actor->hasPermission('dashboard.view');
    }

    /**
     * Kapabilitas pemohon terhadap laporan yang sedang dibuka.
     *
     * @return array{include_hpp: bool, can_export: bool}
     */
    public function capabilities(): array
    {
        /** @var User $actor */
        $actor = $this->user();

        return [
            'include_hpp' => self::allowsHpp($actor),
            'can_export' => $actor->hasPermission('reports.export'),
        ];
    }
}
