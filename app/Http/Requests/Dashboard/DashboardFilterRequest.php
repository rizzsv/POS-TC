<?php

namespace App\Http\Requests\Dashboard;

use App\Models\User;
use App\Services\RequestAccessContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Filter periode dan lokasi dashboard (FT-17).
 *
 * Sebelumnya filter dibaca mentah dari query string lalu dipulihkan diam-diam
 * ke nilai default ketika tidak masuk akal (`from >= to`, lokasi di luar
 * akses). Akibatnya pengguna melihat angka untuk periode yang tidak pernah ia
 * minta tanpa penjelasan. Sekarang masukan yang tidak sah ditolak dengan
 * respons validasi biasa, dan tidak ada query agregasi yang dijalankan.
 *
 * Batas periode: `from` inklusif, `to` eksklusif — sama dengan `whereDate`
 * di `DashboardService`, sehingga tidak ada hari yang dihitung dua kali atau
 * hilang di antara kartu dan drill-down.
 */
class DashboardFilterRequest extends FormRequest
{
    /**
     * Otorisasi sudah ditegakkan middleware `permission:dashboard.view`;
     * request ini tidak menambah aturan akses baru.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'location' => ['nullable', 'string', Rule::in($this->allowedLocationIds())],
        ];
    }

    /**
     * `from` tidak boleh melewati `to`. Sama dengan berarti periode kosong,
     * bukan periode penuh, jadi tetap ditolak.
     */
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
     * ID lokasi yang boleh difilter: hanya lokasi milik business dan yang
     * diizinkan untuk aktor. Lokasi lain ditolak, bukan diabaikan.
     *
     * @return array<int, string>
     */
    private function allowedLocationIds(): array
    {
        /** @var User|null $actor */
        $actor = $this->user();

        if ($actor === null) {
            return [];
        }

        return app(RequestAccessContext::class)->allowedLocationIds($this, $actor);
    }
}
