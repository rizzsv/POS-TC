import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

type Summary = {
    period: { from: string; to: string };
    location_id: string | null;
    sales: { gross: string; net: string; count: number };
    sales_hpp: string;
    gross_profit: string;
    operational_cost: string;
    operating_profit: string;
    purchases: string;
    stock_value: string;
    cash_flow: {
        sales_in: string;
        purchase_out: string;
        expense_out: string;
        net: string;
    };
    low_stock: {
        product_id: string;
        location_id: string;
        sku: string;
        name: string;
        quantity: string;
        minimum_stock: string;
    }[];
};

type Props = {
    summary: Summary;
    locations: { id: string; code: string; name: string }[];
    filters: { from: string; to: string; location: string };
    timezone: string;
};

function formatDecimal(value: string, maxFraction: number): string {
    const normalized = value.includes('.') ? value : `${value}.0`;
    const negative = normalized.startsWith('-');
    const [rawInteger = '0', rawFraction = ''] = normalized.replace('-', '').split('.');
    const grouped = rawInteger.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const trimmed = rawFraction.replace(/0+$/, '').slice(0, maxFraction);
    const body = trimmed.length > 0 ? `${grouped},${trimmed}` : grouped;

    return negative ? `-${body}` : body;
}

/**
 * Kartu indikator. Drill-down membuka transaksi sumber dengan filter yang
 * sama, sehingga angka kartu dapat dijumlahkan ulang di sisi drill-down.
 */
function Card({
    id,
    label,
    value,
    hint,
    indicator,
    filters,
    tone,
}: {
    id: string;
    label: string;
    value: string;
    hint?: string;
    /** Tanpa `indicator`, kartu tidak punya rincian dan tidak memerlukan filter. */
    indicator?: string;
    filters?: Props['filters'];
    tone?: 'default' | 'strong' | 'negative';
}) {
    const toneClass =
        tone === 'strong' ? 'text-lg font-semibold' : tone === 'negative' ? 'text-lg font-semibold text-destructive' : 'text-lg font-medium';

    return (
        <div id={id} className="space-y-1 rounded-md border p-4">
            <p className="text-xs text-muted-foreground">{label}</p>
            <p className={`tabular-nums ${toneClass}`} data-testid={`${id}-value`}>
                {value}
            </p>
            {hint ? <p className="text-xs text-muted-foreground">{hint}</p> : null}
            {indicator ? (
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    onClick={() =>
                        router.get(`/dashboard/${indicator}`, {
                            from: filters?.from ?? '',
                            to: filters?.to ?? '',
                            location: filters?.location ?? '',
                        })
                    }
                >
                    Rincian
                </Button>
            ) : null}
        </div>
    );
}

export default function DashboardIndex({ summary, locations, filters, timezone }: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    // Filter yang sedang berlaku di server, bukan nilai input yang belum diterapkan.
    const { location: locationId } = filters;
    const [location, setLocation] = useState(filters.location);

    const apply = (patch: Partial<Props['filters']>) => {
        router.get('/dashboard', { ...filters, ...patch }, { preserveState: true, replace: true });
    };

    const netNegative = summary.cash_flow.net.startsWith('-');
    const profitNegative = summary.operating_profit.startsWith('-');

    return (
        <>
            <Head title="Dashboard" />

            <main className="mx-auto flex min-h-screen w-full max-w-6xl flex-col gap-6 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Dashboard</h1>
                        <p className="text-sm text-muted-foreground">
                            Ringkasan usaha pada periode terpilih. Zona waktu {timezone}.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/pos')}>
                            Kasir
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.get('/inventory')}>
                            Persediaan
                        </Button>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.post('/logout');
                            }}
                        >
                            <Button type="submit" variant="outline">
                                Keluar
                            </Button>
                        </form>
                    </div>
                </header>

                <section id="dashboard-filters" className="grid gap-3 sm:grid-cols-4">
                    <div className="space-y-1.5">
                        <label htmlFor="dash-from" className="text-sm font-medium">
                            Dari tanggal
                        </label>
                        <input
                            id="dash-from"
                            type="date"
                            value={from}
                            onChange={(e) => setFrom(e.target.value)}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        />
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="dash-to" className="text-sm font-medium">
                            Sampai sebelum
                        </label>
                        <input
                            id="dash-to"
                            type="date"
                            value={to}
                            onChange={(e) => setTo(e.target.value)}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        />
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="dash-location" className="text-sm font-medium">
                            Lokasi
                        </label>
                        <select
                            id="dash-location"
                            value={location}
                            onChange={(e) => {
                                setLocation(e.target.value);
                                apply({ location: e.target.value });
                            }}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">Semua lokasi</option>
                            {locations.map((l) => (
                                <option key={l.id} value={l.id}>
                                    {l.code} — {l.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="flex items-end">
                        <Button id="dash-apply" type="button" onClick={() => apply({ from, to })}>
                            Terapkan periode
                        </Button>
                    </div>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-medium">Penjualan dan laba</h2>
                    {/*
                        R2: biaya operasional tidak punya location_id, sehingga
                        tidak ada alokasi per lokasi yang jujur bisa dibuat.
                    */}
                    {locationId !== '' ? (
                        <p id="cost-location-warning" className="rounded-md border border-dashed px-4 py-3 text-sm">
                            Biaya operasional belum dapat dipisahkan berdasarkan lokasi; angka biaya dan laba operasional
                            di bawah mencakup seluruh business.
                        </p>
                    ) : null}
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <Card
                            id="kpi-sales-gross"
                            label="Penjualan kotor"
                            value={formatDecimal(summary.sales.gross, 4)}
                            hint={`${summary.sales.count} transaksi`}
                            indicator="penjualan"
                            filters={filters}
                        />
                        <Card
                            id="kpi-sales-net"
                            label="Penjualan neto"
                            value={formatDecimal(summary.sales.net, 4)}
                            hint="Tanpa diskon dan retur (scope v2.0)"
                            indicator="penjualan"
                            filters={filters}
                        />
                        <Card
                            id="kpi-sales-hpp"
                            label="HPP penjualan"
                            value={formatDecimal(summary.sales_hpp, 4)}
                            hint="Dari snapshot HPP transaksi"
                            indicator="hpp"
                            filters={filters}
                        />
                        <Card
                            id="kpi-gross-profit"
                            label="Laba kotor"
                            value={formatDecimal(summary.gross_profit, 4)}
                            hint="Penjualan neto − HPP penjualan"
                            tone="strong"
                        />
                        <Card
                            id="kpi-operational-cost"
                            label="Biaya operasional"
                            value={formatDecimal(summary.operational_cost, 4)}
                            hint={
                                locationId === ''
                                    ? 'Biaya yang sudah dibayar'
                                    : 'Seluruh business — biaya belum dapat dipisahkan per lokasi'
                            }
                            indicator="biaya"
                            filters={filters}
                        />
                        <Card
                            id="kpi-operating-profit"
                            label="Laba operasional"
                            value={formatDecimal(summary.operating_profit, 4)}
                            hint="Laba kotor − biaya operasional"
                            tone={profitNegative ? 'negative' : 'strong'}
                        />
                    </div>
                </section>

                <section className="space-y-2">
                    <h2 className="text-lg font-medium">Persediaan, pembelian, dan kas</h2>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <Card
                            id="kpi-purchases"
                            label="Pembelian"
                            value={formatDecimal(summary.purchases, 4)}
                            hint="Nilai barang masuk termasuk ongkir"
                            indicator="pembelian"
                            filters={filters}
                        />
                        <Card
                            id="kpi-stock-value"
                            label="Nilai Stok Saat Ini"
                            value={formatDecimal(summary.stock_value, 4)}
                            hint="Kondisi saat ini, bukan nilai historis pada tanggal filter"
                            indicator="stok"
                            filters={filters}
                        />
                        <Card
                            id="kpi-cash-flow"
                            label="Arus kas usaha"
                            value={formatDecimal(summary.cash_flow.net, 4)}
                            hint={`Masuk ${formatDecimal(summary.cash_flow.sales_in, 4)} · keluar ${formatDecimal(
                                summary.cash_flow.purchase_out,
                                4,
                            )} pembelian + ${formatDecimal(summary.cash_flow.expense_out, 4)} biaya`}
                            indicator="kas"
                            filters={filters}
                            tone={netNegative ? 'negative' : 'strong'}
                        />
                    </div>
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Stok minimum</h2>

                    {summary.low_stock.length === 0 ? (
                        <p
                            id="low-stock-empty"
                            className="rounded-md border border-dashed px-4 py-6 text-center text-sm text-muted-foreground"
                        >
                            Tidak ada barang yang mencapai batas stok minimum.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table id="low-stock-table" className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">SKU</th>
                                        <th className="px-3 py-2 font-medium">Barang</th>
                                        <th className="px-3 py-2 text-right font-medium">Saldo</th>
                                        <th className="px-3 py-2 text-right font-medium">Minimum</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {summary.low_stock.map((row) => (
                                        <tr key={`${row.product_id}-${row.location_id}`} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{row.sku}</td>
                                            <td className="px-3 py-2">{row.name}</td>
                                            <td className="px-3 py-2 text-right tabular-nums text-destructive">
                                                {formatDecimal(row.quantity, 6)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(row.minimum_stock, 6)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </main>
        </>
    );
}
