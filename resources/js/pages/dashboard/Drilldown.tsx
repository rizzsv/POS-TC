import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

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

type Column = { key: string; label: string; numeric?: boolean; kind?: 'decimal' | 'quantity'; mono?: boolean };

const COLUMNS: Record<string, Column[]> = {
    penjualan: [
        { key: 'document_number', label: 'Nomor', mono: true },
        { key: 'date', label: 'Tanggal' },
        { key: 'amount', label: 'Nilai', numeric: true, kind: 'decimal' },
    ],
    hpp: [
        { key: 'sku', label: 'SKU', mono: true },
        { key: 'name', label: 'Barang' },
        { key: 'quantity', label: 'Qty', numeric: true, kind: 'quantity' },
        { key: 'unit_cost', label: 'HPP/unit', numeric: true, kind: 'decimal' },
        { key: 'amount', label: 'Nilai', numeric: true, kind: 'decimal' },
    ],
    biaya: [
        { key: 'document_number', label: 'Nomor', mono: true },
        { key: 'date', label: 'Dibayar' },
        { key: 'description', label: 'Keterangan' },
        { key: 'amount', label: 'Nilai', numeric: true, kind: 'decimal' },
    ],
    pembelian: [
        { key: 'document_number', label: 'Nomor', mono: true },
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
        { key: 'sku', label: 'SKU', mono: true },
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

                <section id="drilldown-filters" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div className="space-y-1.5">
                        <Label htmlFor="dd-from">Dari tanggal</Label>
                        <Input
                            id="dd-from"
                            type="date"
                            value={from}
                            onChange={(e) => setFrom(e.target.value)}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="dd-to">Sampai sebelum</Label>
                        <Input
                            id="dd-to"
                            type="date"
                            value={to}
                            onChange={(e) => setTo(e.target.value)}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="dd-location">Lokasi</Label>
                        <NativeSelect
                            id="dd-location"
                            value={location}
                            onChange={(e) => {
                                setLocation(e.target.value);
                                apply({ location: e.target.value });
                            }}
                        >
                            <option value="">Semua lokasi</option>
                            {locations.map((l) => (
                                <option key={l.id} value={l.id}>
                                    {l.code} — {l.name}
                                </option>
                            ))}
                        </NativeSelect>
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
                    <Alert id="drilldown-scope-warning" variant="info">
                        Biaya operasional belum dapat dipisahkan per lokasi. Angka di bawah mencakup seluruh business, bukan
                        hanya lokasi yang dipilih.
                    </Alert>
                ) : null}

                <section className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card p-4">
                    <p className="text-xs font-medium text-muted-foreground">{totalLabel}</p>
                    <p id="drilldown-total" className="tabular-nums text-lg font-semibold">
                        {formatDecimal(data.total, 4)}
                    </p>
                </section>

                {data.rows.length === 0 ? (
                    <EmptyState
                        id="drilldown-empty"
                        title="Tidak ada transaksi pada periode dan lokasi ini."
                        className="py-6"
                    />
                ) : (
                    <Table id="drilldown-table">
                        <TableHeader>
                            <tr>
                                {columns.map((c) => (
                                    <TableHead key={c.key} numeric={Boolean(c.numeric)}>
                                        {c.label}
                                    </TableHead>
                                ))}
                            </tr>
                        </TableHeader>
                        <TableBody>
                            {data.rows.map((row) => (
                                <TableRow key={row.id ?? JSON.stringify(row)}>
                                    {columns.map((c) => (
                                        <TableCell
                                            key={c.key}
                                            numeric={Boolean(c.numeric)}
                                            className={c.mono ? 'font-mono text-xs' : undefined}
                                        >
                                            {cellText(row, c)}
                                        </TableCell>
                                    ))}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </main>
        </>
    );
}
