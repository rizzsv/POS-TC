import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

/**
 * Satu baris drill-down. Bentuknya berbeda per indikator, jadi kolomnya
 * ditentukan di sini, bukan dari server: server mengirim data sumber apa
 * adanya dan halaman memilih cara menampilkannya.
 */
type Row = Record<string, string>;

type Region = { rows: Row[]; total: string; scoped_to_business?: boolean };

type Props = {
    indicator: string;
    data: Region;
    filters: { from: string; to: string; location: string };
    timezone: string;
    locations: { id: string; code: string; name: string }[];
    labels: Record<string, { title: string; note: string }>;
};

type Column = { key: string; label: string; numeric?: boolean; kind?: 'decimal' | 'quantity' };

const COLUMNS: Record<string, Column[]> = {
    penjualan: [
        { key: 'document_number', label: 'Nomor' },
        { key: 'date', label: 'Tanggal' },
        { key: 'amount', label: 'Nilai', numeric: true, kind: 'decimal' },
    ],
    hpp: [
        { key: 'sku', label: 'SKU' },
        { key: 'name', label: 'Barang' },
        { key: 'quantity', label: 'Qty', numeric: true, kind: 'quantity' },
        { key: 'unit_cost', label: 'HPP/unit', numeric: true, kind: 'decimal' },
        { key: 'amount', label: 'Nilai', numeric: true, kind: 'decimal' },
    ],
    biaya: [
        { key: 'document_number', label: 'Nomor' },
        { key: 'date', label: 'Dibayar' },
        { key: 'description', label: 'Keterangan' },
        { key: 'amount', label: 'Nilai', numeric: true, kind: 'decimal' },
    ],
    pembelian: [
        { key: 'document_number', label: 'Nomor' },
        { key: 'date', label: 'Tanggal' },
        { key: 'amount', label: 'Nilai', numeric: true, kind: 'decimal' },
    ],
    kas: [
        { key: 'date', label: 'Waktu' },
        { key: 'source_type', label: 'Sumber' },
        { key: 'direction', label: 'Arah' },
        { key: 'amount', label: 'Nilai', numeric: true, kind: 'decimal' },
    ],
    stok: [
        { key: 'sku', label: 'SKU' },
        { key: 'name', label: 'Barang' },
        { key: 'quantity', label: 'Saldo', numeric: true, kind: 'quantity' },
        { key: 'minimum_stock', label: 'Minimum', numeric: true, kind: 'quantity' },
    ],
};

const TOTAL_LABEL: Record<string, string> = {
    penjualan: 'Total penjualan',
    hpp: 'Total HPP',
    biaya: 'Total biaya',
    pembelian: 'Total pembelian',
    kas: 'Arus kas neto',
    stok: 'Nilai stok saat ini',
};

/** Sama dengan formatter dashboard: pemisah ribuan titik, pecahan koma. */
function formatDecimal(value: string, maxFraction: number): string {
    const normalized = value.includes('.') ? value : `${value}.0`;
    const negative = normalized.startsWith('-');
    const [rawInteger = '0', rawFraction = ''] = normalized.replace('-', '').split('.');
    const grouped = rawInteger.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const trimmed = rawFraction.replace(/0+$/, '').slice(0, maxFraction);
    const body = trimmed.length > 0 ? `${grouped},${trimmed}` : grouped;

    return negative ? `-${body}` : body;
}

function cellText(row: Row, column: Column): string {
    const raw = row[column.key] ?? '';

    if (!column.kind) {
        return raw;
    }

    return formatDecimal(raw, column.kind === 'quantity' ? 6 : 4);
}

export default function DashboardDrilldown({ indicator, data, filters, timezone, locations, labels }: Props) {
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [location, setLocation] = useState(filters.location);

    const label = labels[indicator] ?? { title: indicator, note: '' };
    const columns = COLUMNS[indicator] ?? [];
    const totalLabel = TOTAL_LABEL[indicator] ?? 'Total';
    const backParams = { from: filters.from, to: filters.to, location: filters.location };

    const apply = (patch: Partial<Props['filters']>) => {
        router.get(`/dashboard/${indicator}`, { ...filters, ...patch }, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title={`Rincian ${label.title}`} />

            <main className="mx-auto flex min-h-screen w-full max-w-6xl flex-col gap-6 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Rincian {label.title}</h1>
                        <p className="text-sm text-muted-foreground">
                            {filters.from} sampai sebelum {filters.to}. Zona waktu {timezone}.
                        </p>
                        {label.note ? <p className="text-xs text-muted-foreground">{label.note}</p> : null}
                    </div>

                    <Button type="button" variant="ghost" onClick={() => router.get('/dashboard', backParams)}>
                        Kembali ke dashboard
                    </Button>
                </header>

                <section id="drilldown-filters" className="grid gap-3 sm:grid-cols-4">
                    <div className="space-y-1.5">
                        <label htmlFor="dd-from" className="text-sm font-medium">
                            Dari tanggal
                        </label>
                        <input
                            id="dd-from"
                            type="date"
                            value={from}
                            onChange={(e) => setFrom(e.target.value)}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        />
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="dd-to" className="text-sm font-medium">
                            Sampai sebelum
                        </label>
                        <input
                            id="dd-to"
                            type="date"
                            value={to}
                            onChange={(e) => setTo(e.target.value)}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        />
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="dd-location" className="text-sm font-medium">
                            Lokasi
                        </label>
                        <select
                            id="dd-location"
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
                        <Button id="dd-apply" type="button" onClick={() => apply({ from, to })}>
                            Terapkan periode
                        </Button>
                    </div>
                </section>

                {/*
                    R2: biaya operasional tidak punya location_id, jadi totalnya
                    selalu seluruh business walau lokasi dipilih.
                */}
                {data.scoped_to_business ? (
                    <p id="drilldown-scope-warning" className="rounded-md border border-dashed px-4 py-3 text-sm">
                        Biaya operasional belum dapat dipisahkan per lokasi. Angka di bawah mencakup seluruh business, bukan
                        hanya lokasi yang dipilih.
                    </p>
                ) : null}

                <section className="flex flex-wrap items-center justify-between gap-3 rounded-md border p-4">
                    <p className="text-xs text-muted-foreground">{totalLabel}</p>
                    <p id="drilldown-total" className="tabular-nums text-lg font-semibold">
                        {formatDecimal(data.total, 4)}
                    </p>
                </section>

                {data.rows.length === 0 ? (
                    <p
                        id="drilldown-empty"
                        className="rounded-md border border-dashed px-4 py-6 text-center text-sm text-muted-foreground"
                    >
                        Tidak ada transaksi pada periode dan lokasi ini.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table id="drilldown-table" className="w-full text-left text-sm">
                            <thead className="bg-muted text-muted-foreground">
                                <tr>
                                    {columns.map((c) => (
                                        <th
                                            key={c.key}
                                            className={`px-3 py-2 font-medium ${c.numeric ? 'text-right' : ''}`}
                                        >
                                            {c.label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {data.rows.map((row) => (
                                    <tr key={row.id ?? JSON.stringify(row)} className="border-t">
                                        {columns.map((c) => (
                                            <td
                                                key={c.key}
                                                className={`px-3 py-2 ${c.numeric ? 'text-right tabular-nums' : ''}`}
                                            >
                                                {cellText(row, c)}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </main>
        </>
    );
}
