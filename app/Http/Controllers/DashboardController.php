<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Dashboard\DashboardFilterRequest;
use App\Models\Location;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\RequestAccessContext;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dashboard & KPI (FT-17).
 *
 * Otorisasi memakai `dashboard.view`. Seluruh angka dihitung di backend dari
 * tabel transaksi; halaman hanya menampilkan. HPP dan margin ikut dalam
 * payload karena `dashboard.view` memang mencakupnya (keputusan Owner) — dan
 * saat ini hanya role Owner yang memegang permission itu.
 *
 * Periode default: bulan berjalan dalam zona waktu business. Batas atas
 * eksklusif, sehingga transaksi pada hari terakhir ikut dan hari sesudahnya
 * tidak. Filter yang tidak sah ditolak `DashboardFilterRequest`, bukan
 * dipulihkan diam-diam.
 */
class DashboardController extends Controller
{
    use MapsDomainErrors;

    /**
     * Indikator yang punya drill-down. KPI turunan (laba kotor, laba
     * operasional, penjualan neto) memakai drill-down komponennya karena
     * tidak punya tabel sumber sendiri.
     */
    private const INDICATORS = ['penjualan', 'hpp', 'biaya', 'pembelian', 'kas', 'stok'];

    public function __construct(
        private readonly DashboardService $dashboard,
        private readonly RequestAccessContext $access,
    ) {}

    public function index(DashboardFilterRequest $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        [$from, $to] = $this->period($request, $actor);

        return Inertia::render('dashboard/Index', [
            'summary' => $this->dashboard->summary($actor, $from, $to, $this->location($request)),
            'locations' => $this->locations($request, $actor),
            'filters' => [
                'from' => $from,
                'to' => $to,
                'location' => $this->location($request) ?? '',
            ],
            'timezone' => $this->timezone($actor),
        ]);
    }

    /**
     * Drill-down satu indikator ke transaksi sumbernya.
     *
     * Periode dan lokasi dibaca lewat request yang sama dengan dashboard,
     * sehingga angka kartu dan total drill-down selalu dapat dibandingkan.
     */
    public function drilldown(DashboardFilterRequest $request, string $indicator): Response
    {
        abort_unless(in_array($indicator, self::INDICATORS, true), 404);

        /** @var User $actor */
        $actor = $request->user();

        [$from, $to] = $this->period($request, $actor);
        $locationId = $this->location($request);

        return Inertia::render('dashboard/Drilldown', [
            'indicator' => $indicator,
            'data' => $this->dashboard->drilldown($actor, $indicator, $from, $to, $locationId),
            'filters' => ['from' => $from, 'to' => $to, 'location' => $locationId ?? ''],
            'timezone' => $this->timezone($actor),
            'locations' => $this->locations($request, $actor),
            'labels' => DashboardService::LABELS,
        ]);
    }

    private function timezone(User $actor): string
    {
        return $actor->business?->timezone ?: 'Asia/Jakarta';
    }

    /**
     * Periode yang sudah tervalidasi; yang kosong memakai bulan berjalan.
     *
     * @return array{0: string, 1: string}
     */
    private function period(DashboardFilterRequest $request, User $actor): array
    {
        $today = now($this->timezone($actor));

        $from = $request->input('from') ?: $today->copy()->startOfMonth()->toDateString();
        $to = $request->input('to') ?: $today->copy()->addDay()->startOfDay()->toDateString();

        return [(string) $from, (string) $to];
    }

    private function location(DashboardFilterRequest $request): ?string
    {
        $locationId = $request->input('location');

        return is_string($locationId) && $locationId !== '' ? $locationId : null;
    }

    /**
     * @return Collection<int, Location>
     */
    private function locations(Request $request, User $actor): Collection
    {
        return Location::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', $this->access->allowedLocationIds($request, $actor))
            ->orderBy('code')
            ->get(['id', 'code', 'name']);
    }
}
