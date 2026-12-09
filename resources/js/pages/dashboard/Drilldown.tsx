import { Head, router, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useFocusFirstInvalid } from '@/components/master-data/edit-dialog';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { AppShell } from '@/layouts/app-shell';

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

function formatDecimal(value: string, maxFraction: number): string {
    const trimmedInput = value.trim();

    if (!/^-?\d+(?:\.\d+)?$/.test(trimmedInput)) {
        return value;
    }

    const negative = trimmedInput.startsWith('-');
    const unsigned = negative ? trimmedInput.slice(1) : trimmedInput;
    const [rawInteger = '0', rawFraction = ''] = unsigned.split('.');
    const normalizedInteger = rawInteger.replace(/^0+(?=\d)/, '');
    const grouped = normalizedInteger.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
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
    const errors = usePage<{ errors?: Record<string, string> }>().props.errors ?? {};
    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [location, setLocation] = useState(filters.location);
    const [loading, setLoading] = useState(false);

    const formRef = useFocusFirstInvalid(errors, loading);
    const label = labels[indicator] ?? { title: indicator, note: '' };
    const columns = COLUMNS[indicator] ?? [];
    const totalLabel = TOTAL_LABEL[indicator] ?? 'Total';
    const backParams = { from: filters.from, to: filters.to, location: filters.location };

    const apply = (patch: Partial<Props['filters']>) => {
        if (loading) return;
        router.get(
            `/dashboard/${indicator}`,
            { ...filters, ...patch },
            {
                preserveState: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        apply({ from, to, location });
    };

    return (
        <>
            <Head title={`Rincian ${label.title}`} />

            <AppShell
                title={`Rincian ${label.title}`}
                subtitle={`${filters.from} s.d. sebelum ${filters.to} · Zona waktu ${timezone}`}
                actions={
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="gap-1.5"
                        onClick={() => router.get('/dashboard', backParams)}
                    >
                        <ArrowLeft aria-hidden="true" className="size-4" />
                        Kembali ke dashboard
                    </Button>
                }
            >
                {label.note ? <p className="text-sm text-muted-foreground">{label.note}</p> : null}

                <form
                    ref={formRef}
                    id="drilldown-filters"
                    onSubmit={handleSubmit}
                    noValidate
                    className="grid gap-3 border-b border-border pb-5 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div className="space-y-1.5">
                        <Label htmlFor="dd-from">Dari tanggal</Label>
                        <Input
                            id="dd-from"
                            type="date"
                            value={from}
                            onChange={(e) => setFrom(e.target.value)}
                            aria-invalid={errors.from ? true : undefined}
                            aria-describedby={errors.from ? 'dd-from-error' : undefined}
                            disabled={loading}
                        />
                        <FieldError id="dd-from-error" message={errors.from} />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="dd-to">Sampai sebelum</Label>
                        <Input
                            id="dd-to"
                            type="date"
                            value={to}
                            onChange={(e) => setTo(e.target.value)}
                            aria-invalid={errors.to ? true : undefined}
                            aria-describedby={errors.to ? 'dd-to-error' : undefined}
                            disabled={loading}
                        />
                        <FieldError id="dd-to-error" message={errors.to} />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="dd-location">Lokasi</Label>
                        <NativeSelect
                            id="dd-location"
                            value={location}
                            disabled={loading}
                            aria-invalid={errors.location ? true : undefined}
                            aria-describedby={errors.location ? 'dd-location-error' : undefined}
                            onChange={(e) => {
                                setLocation(e.target.value);
                                apply({ from, to, location: e.target.value });
                            }}
                        >
                            <option value="">Semua lokasi</option>
                            {locations.map((l) => (
                                <option key={l.id} value={l.id}>
                                    {l.code} — {l.name}
                                </option>
                            ))}
                        </NativeSelect>
                        <FieldError id="dd-location-error" message={errors.location} />
                    </div>

                    <div className="flex items-end">
                        <Button id="dd-apply" type="submit" loading={loading} className="w-full sm:w-auto">
                            {loading ? 'Memuat…' : 'Terapkan periode'}
                        </Button>
                    </div>
                </form>

                {data.scoped_to_business ? (
                    <Alert id="drilldown-scope-warning" variant="info">
                        Biaya operasional belum dapat dipisahkan per lokasi. Angka di bawah mencakup seluruh business,
                        bukan hanya lokasi yang dipilih.
                    </Alert>
                ) : null}

                <section className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-primary bg-primary p-4 text-primary-foreground">
                    <p className="text-xs font-medium text-primary-foreground/90">{totalLabel}</p>
                    <p id="drilldown-total" className="text-lg font-semibold tabular-nums text-primary-foreground">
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
            </AppShell>
        </>
    );
}
