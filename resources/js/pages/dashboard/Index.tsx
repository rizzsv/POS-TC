import { Head, router, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { useFocusFirstInvalid } from '@/components/master-data/edit-dialog';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { AppShell } from '@/layouts/app-shell';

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

function isZeroDecimal(value: string): boolean {
    const cleaned = value.trim().replace('-', '');
    return /^0+(?:\.0+)?$/.test(cleaned);
}

function DrilldownLink({ indicator, filters }: { indicator: string; filters: Props['filters'] }) {
    return (
        <Button
            type="button"
            size="sm"
            variant="ghost"
            className="h-7 gap-1 px-2 text-xs text-primary-text hover:bg-primary-subtle hover:text-primary-text"
            onClick={() =>
                router.get(`/dashboard/${indicator}`, {
                    from: filters.from,
                    to: filters.to,
                    location: filters.location,
                })
            }
        >
            Rincian
            <ArrowRight aria-hidden="true" className="size-3" />
        </Button>
    );
}

function MetricCell({
    id,
    label,
    value,
    hint,
    indicator,
    filters,
    tone = 'default',
}: {
    id: string;
    label: string;
    value: string;
    hint?: string;
    indicator?: string;
    filters: Props['filters'];
    tone?: 'default' | 'strong' | 'negative';
}) {
    const valueClass =
        tone === 'negative'
            ? 'text-lg font-semibold text-destructive-text'
            : tone === 'strong'
              ? 'text-lg font-semibold text-foreground'
              : 'text-lg font-medium text-foreground';

    return (
        <div id={id} className="flex flex-col justify-between gap-1.5 p-4">
            <div className="flex items-center justify-between gap-2">
                <p className="text-xs font-medium text-muted-foreground">{label}</p>
                {indicator ? <DrilldownLink indicator={indicator} filters={filters} /> : null}
            </div>
            <p className={`tabular-nums tracking-tight ${valueClass}`} data-testid={`${id}-value`}>
                {value}
            </p>
            {hint ? <p className="text-xs text-muted-foreground">{hint}</p> : null}
        </div>
    );
}

export default function DashboardIndex({ summary, locations, filters, timezone }: Props) {
    const pageProps = usePage<{
        errors?: Record<string, string>;
        auth?: { user: { name: string }; permissions: string[] } | null;
    }>().props;
    const errors = pageProps.errors ?? {};
    const permissions = pageProps.auth?.permissions ?? [];
    const canViewDashboard = pageProps.auth === undefined || permissions.includes('dashboard.view');

    const [from, setFrom] = useState(filters.from);
    const [to, setTo] = useState(filters.to);
    const [location, setLocation] = useState(filters.location);
    const [loading, setLoading] = useState(false);

    const { location: locationId } = filters;
    const formRef = useFocusFirstInvalid(errors, loading);

    const apply = (patch: Partial<Props['filters']>) => {
        if (loading) return;
        router.get(
            '/dashboard',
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

    const netNegative = summary.cash_flow.net.startsWith('-');
    const profitNegative = summary.operating_profit.startsWith('-');

    return (
        <>
            <Head title="Dashboard" />

            <AppShell
                title="Dashboard"
                subtitle={`Periode ${summary.period.from} s.d. sebelum ${summary.period.to} · Zona waktu ${timezone}`}
            >
                {/* Inline Filter Toolbar — datar tanpa card berat (Linear/Stripe) */}
                <form
                    ref={formRef}
                    id="dashboard-filters"
                    onSubmit={handleSubmit}
                    noValidate
                    className="grid gap-3 border-b border-border pb-5 sm:grid-cols-2 lg:grid-cols-4"
                >
                    <div className="space-y-1.5">
                        <Label htmlFor="dash-from">Dari tanggal</Label>
                        <Input
                            id="dash-from"
                            type="date"
                            value={from}
                            onChange={(e) => setFrom(e.target.value)}
                            aria-invalid={errors.from ? true : undefined}
                            aria-describedby={errors.from ? 'dash-from-error' : undefined}
                            disabled={loading}
                        />
                        <FieldError id="dash-from-error" message={errors.from} />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="dash-to">Sampai sebelum</Label>
                        <Input
                            id="dash-to"
                            type="date"
                            value={to}
                            onChange={(e) => setTo(e.target.value)}
                            aria-invalid={errors.to ? true : undefined}
                            aria-describedby={errors.to ? 'dash-to-error' : undefined}
                            disabled={loading}
                        />
                        <FieldError id="dash-to-error" message={errors.to} />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="dash-location">Lokasi</Label>
                        <NativeSelect
                            id="dash-location"
                            value={location}
                            disabled={loading}
                            aria-invalid={errors.location ? true : undefined}
                            aria-describedby={errors.location ? 'dash-location-error' : undefined}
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
                        <FieldError id="dash-location-error" message={errors.location} />
                    </div>

                    <div className="flex items-end">
                        <Button id="dash-apply" type="submit" loading={loading} className="w-full sm:w-auto">
                            {loading ? 'Memuat…' : 'Terapkan periode'}
                        </Button>
                    </div>
                </form>

                {locationId !== '' ? (
                    <Alert id="cost-location-warning" variant="info">
                        Biaya operasional belum dapat dipisahkan berdasarkan lokasi; angka biaya dan laba operasional di
                        bawah mencakup seluruh business.
                    </Alert>
                ) : null}

                {/* Komposisi asimetris 2-kolom operasional (Zoho + Mercury + Linear) */}
                <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_21rem]">
                    {/* Kolom Utama: 1 Panel Ringkasan Finansial Terpadu + Tabel Stok Minimum */}
                    <div className="min-w-0 space-y-6">
                        <section aria-labelledby="section-sales-profit" className="space-y-2.5">
                            <div className="flex items-baseline justify-between gap-2">
                                <h2 id="section-sales-profit" className="text-sm font-semibold tracking-tight text-foreground">
                                    Ringkasan penjualan dan laba
                                </h2>
                                <span className="text-xs text-muted-foreground">
                                    {summary.sales.count} transaksi pada periode terpilih
                                </span>
                            </div>

                            <div className="overflow-hidden rounded-lg border border-border bg-card">
                                {/* Pita Fokus Utama (Hero Band — 5 detik pertama) */}
                                <div className="grid divide-y divide-primary/15 border-b border-border bg-primary-subtle sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                                    <div id="kpi-sales-net" className="flex flex-col justify-between gap-2 p-5">
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="text-xs font-semibold tracking-wide text-primary-text uppercase">
                                                Penjualan neto
                                            </p>
                                            <DrilldownLink indicator="penjualan" filters={filters} />
                                        </div>
                                        <p
                                            className="text-2xl font-semibold tracking-tight tabular-nums text-foreground"
                                            data-testid="kpi-sales-net-value"
                                        >
                                            {formatDecimal(summary.sales.net, 4)}
                                        </p>
                                        <p className="text-xs text-text-secondary">
                                            {summary.sales.count} transaksi · tanpa diskon &amp; retur
                                        </p>
                                    </div>

                                    {canViewDashboard ? (
                                        <div id="kpi-operating-profit" className="flex flex-col justify-between gap-2 p-5">
                                            <p className="text-xs font-semibold tracking-wide text-primary-text uppercase">
                                                Laba operasional (sebelum pajak)
                                            </p>
                                            <p
                                                className={`text-2xl font-semibold tracking-tight tabular-nums ${
                                                    profitNegative ? 'text-destructive-text' : 'text-foreground'
                                                }`}
                                                data-testid="kpi-operating-profit-value"
                                            >
                                                {formatDecimal(summary.operating_profit, 4)}
                                            </p>
                                            <p className="text-xs text-text-secondary">
                                                Laba kotor − biaya operasional
                                            </p>
                                        </div>
                                    ) : null}
                                </div>

                                {/* Metrik Komponen Bersekat Hairline (tanpa card bertumpuk) */}
                                <div className="grid divide-y divide-border sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                                    <MetricCell
                                        id="kpi-sales-gross"
                                        label="Penjualan kotor"
                                        value={formatDecimal(summary.sales.gross, 4)}
                                        hint={`${summary.sales.count} transaksi`}
                                        indicator="penjualan"
                                        filters={filters}
                                    />
                                    {canViewDashboard ? (
                                        <MetricCell
                                            id="kpi-sales-hpp"
                                            label="HPP penjualan"
                                            value={formatDecimal(summary.sales_hpp, 4)}
                                            hint="Dari snapshot HPP transaksi"
                                            indicator="hpp"
                                            filters={filters}
                                        />
                                    ) : null}
                                </div>

                                <div className="grid divide-y divide-border border-t border-border sm:grid-cols-2 sm:divide-x sm:divide-y-0">
                                    {canViewDashboard ? (
                                        <MetricCell
                                            id="kpi-gross-profit"
                                            label="Laba kotor"
                                            value={formatDecimal(summary.gross_profit, 4)}
                                            hint="Penjualan neto − HPP penjualan"
                                            filters={filters}
                                            tone="strong"
                                        />
                                    ) : null}
                                    <MetricCell
                                        id="kpi-operational-cost"
                                        label="Biaya operasional"
                                        value={formatDecimal(summary.operational_cost, 4)}
                                        hint={
                                            locationId === ''
                                                ? 'Biaya yang sudah dibayar'
                                                : 'Seluruh business — belum dipisahkan per lokasi'
                                        }
                                        indicator="biaya"
                                        filters={filters}
                                    />
                                </div>
                            </div>
                        </section>

                        {/* Tabel Operasional Stok Minimum */}
                        <section aria-labelledby="section-low-stock" className="space-y-2.5">
                            <div className="flex items-baseline justify-between gap-2">
                                <h2 id="section-low-stock" className="text-sm font-semibold tracking-tight text-foreground">
                                    Stok minimum
                                </h2>
                                <span className="text-xs text-muted-foreground">
                                    {summary.low_stock.length} barang perlu perhatian
                                </span>
                            </div>

                            {summary.low_stock.length === 0 ? (
                                <EmptyState
                                    id="low-stock-empty"
                                    title="Tidak ada barang yang mencapai batas stok minimum."
                                    className="py-6"
                                />
                            ) : (
                                <Table id="low-stock-table">
                                    <TableHeader>
                                        <tr>
                                            <TableHead>SKU</TableHead>
                                            <TableHead>Barang</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead numeric>Saldo</TableHead>
                                            <TableHead numeric>Minimum</TableHead>
                                        </tr>
                                    </TableHeader>
                                    <TableBody>
                                        {summary.low_stock.map((row) => {
                                            const empty = isZeroDecimal(row.quantity);
                                            return (
                                                <TableRow key={`${row.product_id}-${row.location_id}`}>
                                                    <TableCell className="font-mono text-xs">{row.sku}</TableCell>
                                                    <TableCell className="font-medium">{row.name}</TableCell>
                                                    <TableCell>
                                                        <Badge variant={empty ? 'destructive' : 'warning'}>
                                                            {empty ? 'Habis' : 'Menipis'}
                                                        </Badge>
                                                    </TableCell>
                                                    <TableCell numeric className="font-medium text-destructive-text">
                                                        {formatDecimal(row.quantity, 6)}
                                                    </TableCell>
                                                    <TableCell numeric>{formatDecimal(row.minimum_stock, 6)}</TableCell>
                                                </TableRow>
                                            );
                                        })}
                                    </TableBody>
                                </Table>
                            )}
                        </section>
                    </div>

                    {/* Rail Kanan: Arus Kas Usaha + Pembelian & Nilai Persediaan */}
                    <div className="min-w-0 space-y-6">
                        <section aria-labelledby="section-cash-flow" className="space-y-2.5">
                            <h2 id="section-cash-flow" className="text-sm font-semibold tracking-tight text-foreground">
                                Arus kas usaha
                            </h2>

                            <div
                                id="kpi-cash-flow"
                                className="overflow-hidden rounded-lg border border-border border-t-2 border-t-surface-teal bg-card"
                            >
                                <div className="flex items-start justify-between gap-2 bg-surface-teal-subtle p-4">
                                    <div className="space-y-1">
                                        <p className="text-xs font-medium text-surface-teal-text">Arus kas bersih periode</p>
                                        <p
                                            className={`text-xl font-semibold tracking-tight tabular-nums ${
                                                netNegative ? 'text-destructive-text' : 'text-foreground'
                                            }`}
                                            data-testid="kpi-cash-flow-value"
                                        >
                                            {formatDecimal(summary.cash_flow.net, 4)}
                                        </p>
                                    </div>
                                    <DrilldownLink indicator="kas" filters={filters} />
                                </div>

                                <dl className="divide-y divide-border border-t border-border text-sm">
                                    <div className="flex items-center justify-between gap-2 px-4 py-2.5">
                                        <dt className="text-muted-foreground">Penjualan masuk</dt>
                                        <dd className="font-medium tabular-nums">
                                            {formatDecimal(summary.cash_flow.sales_in, 4)}
                                        </dd>
                                    </div>
                                    <div className="flex items-center justify-between gap-2 px-4 py-2.5">
                                        <dt className="text-muted-foreground">Pembelian keluar</dt>
                                        <dd className="tabular-nums text-text-secondary">
                                            {formatDecimal(summary.cash_flow.purchase_out, 4)}
                                        </dd>
                                    </div>
                                    <div className="flex items-center justify-between gap-2 px-4 py-2.5">
                                        <dt className="text-muted-foreground">Biaya keluar</dt>
                                        <dd className="tabular-nums text-text-secondary">
                                            {formatDecimal(summary.cash_flow.expense_out, 4)}
                                        </dd>
                                    </div>
                                </dl>

                                <p className="border-t border-border bg-surface-subtle px-4 py-2.5 text-xs text-muted-foreground">
                                    Penjualan − pembelian − biaya. Saldo awal tidak termasuk.
                                </p>
                            </div>
                        </section>

                        <section aria-labelledby="section-inventory-purchases" className="space-y-2.5">
                            <h2 id="section-inventory-purchases" className="text-sm font-semibold tracking-tight text-foreground">
                                Pembelian dan persediaan
                            </h2>

                            <div className="divide-y divide-border overflow-hidden rounded-lg border border-border border-t-2 border-t-surface-taupe bg-card">
                                <MetricCell
                                    id="kpi-purchases"
                                    label="Pembelian"
                                    value={formatDecimal(summary.purchases, 4)}
                                    hint="Nilai barang masuk termasuk ongkir"
                                    indicator="pembelian"
                                    filters={filters}
                                />
                                <MetricCell
                                    id="kpi-stock-value"
                                    label="Nilai Stok Saat Ini"
                                    value={formatDecimal(summary.stock_value, 4)}
                                    hint="Kondisi saat ini, bukan nilai historis periode filter"
                                    indicator="stok"
                                    filters={filters}
                                />
                            </div>
                        </section>
                    </div>
                </div>
            </AppShell>
        </>
    );
}
