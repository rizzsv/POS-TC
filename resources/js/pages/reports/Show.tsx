import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Download } from 'lucide-react';
import { useState, type FormEvent } from 'react';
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
import { formatDecimalString } from '@/lib/decimal';

type Column = { key: string; label: string; align: string; hpp: boolean };
type Row = Record<string, string>;
type Total = { label: string; value: string };
type Option = { id: string; name: string; code?: string; sku?: string };

type Pagination = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
};

type ExportRow = {
    id: string;
    report: string;
    report_title: string;
    format: string;
    status: string;
    row_count: number | null;
    size: number | null;
    file_name: string | null;
    expires_at: string | null;
    created_at: string | null;
    downloadable: boolean;
};

type Props = {
    report: string;
    title: string;
    note: string;
    location_wide_note: string | null;
    requires_product: boolean;
    columns: Column[];
    rows: Row[];
    pagination?: Pagination;
    totals: Total[];
    filters: Record<string, string>;
    filter_values: Record<string, string>;
    options: Record<string, Option[]>;
    active_filters: string[];
    capabilities: { include_hpp: boolean; can_export: boolean };
    exports: ExportRow[];
    timezone: string;
};

const STATUS_LABEL: Record<string, string> = {
    queued: 'Dalam antrean',
    processing: 'Diproses',
    completed: 'Selesai',
    failed: 'Gagal',
};

const STATUS_VARIANT: Record<string, 'neutral' | 'success' | 'warning' | 'destructive'> = {
    queued: 'neutral',
    processing: 'warning',
    completed: 'success',
    failed: 'destructive',
};

export default function ReportsShow({
    report,
    title,
    note,
    location_wide_note,
    requires_product,
    columns,
    rows,
    pagination,
    totals,
    filters,
    filter_values,
    options,
    active_filters,
    capabilities,
    exports,
    timezone,
}: Props) {
    const [from, setFrom] = useState<string>(filters.from ?? '');
    const [to, setTo] = useState<string>(filters.to ?? '');
    const [location, setLocation] = useState<string>(filters.location ?? '');
    const [product, setProduct] = useState<string>(filters.product ?? '');
    const [category, setCategory] = useState<string>(filters.category ?? '');
    const [supplier, setSupplier] = useState<string>(filters.supplier ?? '');
    const [account, setAccount] = useState<string>(filters.account ?? '');
    const [cashier, setCashier] = useState<string>(filters.cashier ?? '');
    const [paymentMethod, setPaymentMethod] = useState<string>(filters.payment_method ?? '');

    const [loading, setLoading] = useState(false);
    const [rangeError, setRangeError] = useState<string | null>(null);
    const [loadError, setLoadError] = useState<string | null>(null);

    const has = (key: string) => active_filters.includes(key);

    const currentQuery = (): Record<string, string> => ({
        from,
        to,
        location: has('location') ? location : '',
        product: has('product') ? product : '',
        category: has('category') ? category : '',
        supplier: has('supplier') ? supplier : '',
        account: has('account') ? account : '',
        cashier: has('cashier') ? cashier : '',
        payment_method: has('payment_method') ? paymentMethod : '',
    });

    const apply = (patch: Record<string, string> = {}) => {
        const merged = { ...currentQuery(), ...patch };
        if (merged.from && merged.to && merged.from >= merged.to) {
            setRangeError('Tanggal akhir harus setelah tanggal awal.');
            return;
        }
        setRangeError(null);
        setLoadError(null);
        const clean = Object.fromEntries(Object.entries(merged).filter(([, v]) => v !== ''));
        setLoading(true);
        router.get(`/reports/${report}`, clean, {
            preserveState: true,
            replace: true,
            onError: () => {
                setLoadError('Gagal memuat laporan. Periksa filter dan coba lagi.');
            },
            onNetworkError: () => {
                setLoadError('Gangguan jaringan saat memuat laporan. Coba lagi.');
                return false;
            },
            onHttpException: () => {
                setLoadError('Server gagal memproses permintaan laporan. Coba lagi.');
                return false;
            },
            onFinish: () => setLoading(false),
        });
    };

    const handleFilterSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        apply({ page: '' });
    };

    const exportAs = (format: string) => {
        const merged = currentQuery();
        if (merged.from && merged.to && merged.from >= merged.to) {
            setRangeError('Tanggal akhir harus setelah tanggal awal.');
            return;
        }
        setRangeError(null);
        const clean = Object.fromEntries(Object.entries({ ...merged, format }).filter(([, v]) => v !== ''));
        window.location.href = `/reports/${report}/export?${new URLSearchParams(clean).toString()}`;
    };

    const numericKeys = columns.filter((c) => c.align === 'right').map((c) => c.key);
    const pendingExports = exports.filter(
        (e) => e.report === report && (e.status === 'queued' || e.status === 'processing'),
    );

    const renderSelect = (
        id: string,
        paramKey: string,
        label: string,
        value: string,
        onChange: (v: string) => void,
        items: Option[],
        renderLabel: (o: Option) => string,
    ) => (
        <div key={id} className="min-w-0 space-y-1.5">
            <Label htmlFor={id}>{label}</Label>
            <NativeSelect
                id={id}
                value={value}
                disabled={loading}
                onChange={(e) => {
                    onChange(e.target.value);
                    apply({ [paramKey]: e.target.value, page: '' });
                }}
            >
                <option value="">Semua</option>
                {items.map((o) => (
                    <option key={o.id} value={o.id}>
                        {renderLabel(o)}
                    </option>
                ))}
            </NativeSelect>
        </div>
    );

    return (
        <>
            <Head title={title} />

            <AppShell
                title={title}
                subtitle={`${filters.from} sampai sebelum ${filters.to} · Zona waktu ${timezone}`}
                actions={
                    <Button
                        type="button"
                        size="sm"
                        variant="outline"
                        onClick={() => router.get('/reports')}
                    >
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Daftar laporan
                    </Button>
                }
            >
                <div className="space-y-5">
                    <p className="text-xs text-muted-foreground">{note}</p>

                    {location_wide_note ? (
                        <Alert id="report-scope-warning" variant="warning">
                            {location_wide_note}
                        </Alert>
                    ) : null}

                    {requires_product ? (
                        <Alert id="report-needs-product" variant="info">
                            Pilih barang untuk menampilkan kartu stok.
                        </Alert>
                    ) : null}

                    {loadError ? (
                        <Alert id="report-load-error" variant="destructive">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span>{loadError}</span>
                                <Button
                                    id="report-retry"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={loading}
                                    onClick={() => apply()}
                                >
                                    Coba lagi
                                </Button>
                            </div>
                        </Alert>
                    ) : null}

                    <form
                        id="report-filters"
                        onSubmit={handleFilterSubmit}
                        className="space-y-3 rounded-lg border border-border bg-card p-4"
                    >
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="filter-from">Dari tanggal</Label>
                                <Input
                                    id="filter-from"
                                    type="date"
                                    disabled={loading}
                                    value={from}
                                    onChange={(e) => {
                                        setFrom(e.target.value);
                                        setRangeError(null);
                                    }}
                                    aria-invalid={rangeError ? true : undefined}
                                    aria-describedby={rangeError ? 'report-range-error' : undefined}
                                />
                            </div>

                            <div className="min-w-0 space-y-1.5">
                                <Label htmlFor="filter-to">Sampai sebelum</Label>
                                <Input
                                    id="filter-to"
                                    type="date"
                                    disabled={loading}
                                    value={to}
                                    onChange={(e) => {
                                        setTo(e.target.value);
                                        setRangeError(null);
                                    }}
                                    aria-invalid={rangeError ? true : undefined}
                                    aria-describedby={rangeError ? 'report-range-error' : undefined}
                                />
                            </div>

                            {has('location')
                                ? renderSelect(
                                      'filter-location',
                                      'location',
                                      'Lokasi',
                                      location,
                                      setLocation,
                                      options.locations ?? [],
                                      (o) => [o.code, o.name].filter(Boolean).join(' — '),
                                  )
                                : null}

                            {has('product')
                                ? renderSelect(
                                      'filter-product',
                                      'product',
                                      'Barang',
                                      product,
                                      setProduct,
                                      options.products ?? [],
                                      (o) => [o.sku, o.name].filter(Boolean).join(' — '),
                                  )
                                : null}

                            {has('category')
                                ? renderSelect(
                                      'filter-category',
                                      'category',
                                      report === 'biaya' ? 'Kategori biaya' : 'Kategori',
                                      category,
                                      setCategory,
                                      report === 'biaya'
                                          ? (options.expense_categories ?? [])
                                          : (options.categories ?? []),
                                      (o) => o.name,
                                  )
                                : null}

                            {has('supplier')
                                ? renderSelect(
                                      'filter-supplier',
                                      'supplier',
                                      'Pemasok',
                                      supplier,
                                      setSupplier,
                                      options.suppliers ?? [],
                                      (o) => o.name,
                                  )
                                : null}

                            {has('account')
                                ? renderSelect(
                                      'filter-account',
                                      'account',
                                      'Akun kas/bank',
                                      account,
                                      setAccount,
                                      options.accounts ?? [],
                                      (o) => [o.code, o.name].filter(Boolean).join(' — '),
                                  )
                                : null}

                            {has('cashier')
                                ? renderSelect(
                                      'filter-cashier',
                                      'cashier',
                                      'Kasir',
                                      cashier,
                                      setCashier,
                                      options.cashiers ?? [],
                                      (o) => o.name,
                                  )
                                : null}

                            {has('payment_method')
                                ? renderSelect(
                                      'filter-payment_method',
                                      'payment_method',
                                      'Metode bayar',
                                      paymentMethod,
                                      setPaymentMethod,
                                      options.payment_methods ?? [],
                                      (o) => o.name,
                                  )
                                : null}

                            <div className="flex items-end gap-2">
                                <Button id="filter-apply" type="submit" loading={loading}>
                                    {loading ? 'Memuat…' : 'Terapkan'}
                                </Button>
                            </div>
                        </div>

                        <FieldError id="report-range-error" message={rangeError ?? undefined} />
                    </form>

                    {capabilities.can_export ? (
                        <section
                            id="report-export"
                            className="flex flex-wrap items-center gap-2 rounded-lg border border-border bg-card px-4 py-3"
                        >
                            <span className="text-xs font-medium text-muted-foreground">Ekspor seluruh hasil filter:</span>
                            <Button
                                id="export-csv"
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={loading}
                                onClick={() => exportAs('csv')}
                            >
                                <Download className="size-3.5" aria-hidden="true" />
                                CSV
                            </Button>
                            <Button
                                id="export-xlsx"
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={loading}
                                onClick={() => exportAs('xlsx')}
                            >
                                <Download className="size-3.5" aria-hidden="true" />
                                XLSX
                            </Button>
                            <Button
                                id="export-pdf"
                                type="button"
                                size="sm"
                                variant="outline"
                                disabled={loading}
                                onClick={() => exportAs('pdf')}
                            >
                                <Download className="size-3.5" aria-hidden="true" />
                                PDF
                            </Button>
                        </section>
                    ) : null}

                    {pendingExports.length > 0 ? (
                        <Alert id="report-export-pending" variant="info">
                            {pendingExports.length} ekspor sedang diproses. Berkas tersedia di daftar laporan setelah selesai.
                        </Alert>
                    ) : null}

                    {Object.keys(filter_values).length > 0 ? (
                        <p id="report-filter-values" className="text-xs text-muted-foreground">
                            Filter aktif:{' '}
                            {Object.entries(filter_values)
                                .map(([key, value]) => `${key} = ${value}`)
                                .join(' · ')}
                        </p>
                    ) : null}

                    {totals.length > 0 ? (
                        <section
                            id="report-totals"
                            aria-busy={loading}
                            className="grid gap-4 rounded-lg border border-border bg-card p-4 sm:grid-cols-2 lg:grid-cols-4"
                        >
                            {totals.map((total) => (
                                <div key={total.label} className="space-y-1">
                                    <p className="text-xs text-muted-foreground">{total.label}</p>
                                    <p className="text-lg font-semibold tracking-tight text-foreground tabular-nums">
                                        {formatDecimalString(total.value, 4)}
                                    </p>
                                </div>
                            ))}
                        </section>
                    ) : null}

                    <section className="space-y-3" aria-busy={loading}>
                        {rows.length === 0 ? (
                            <EmptyState id="report-empty" title="Tidak ada data pada periode dan filter ini." />
                        ) : (
                            <Table id="report-table">
                                <TableHeader>
                                    <tr>
                                        {columns.map((c) => (
                                            <TableHead key={c.key} numeric={c.align === 'right'}>
                                                {c.label}
                                            </TableHead>
                                        ))}
                                    </tr>
                                </TableHeader>
                                <TableBody>
                                    {rows.map((row, index) => (
                                        <TableRow key={row.id ?? index}>
                                            {columns.map((c) => (
                                                <TableCell key={c.key} numeric={c.align === 'right'}>
                                                    {numericKeys.includes(c.key)
                                                        ? formatDecimalString(row[c.key] ?? '', 6)
                                                        : (row[c.key] ?? '')}
                                                </TableCell>
                                            ))}
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}

                        {pagination && pagination.last_page > 1 ? (
                            <div
                                id="report-pagination"
                                className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground"
                            >
                                <span className="tabular-nums">
                                    Halaman {pagination.current_page} dari {pagination.last_page} ({pagination.total}{' '}
                                    baris)
                                </span>
                                <div className="flex items-center gap-2">
                                    <Button
                                        id="report-page-prev"
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={loading || pagination.current_page <= 1}
                                        onClick={() => apply({ page: String(pagination.current_page - 1) })}
                                    >
                                        Sebelumnya
                                    </Button>
                                    <Button
                                        id="report-page-next"
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={loading || pagination.current_page >= pagination.last_page}
                                        onClick={() => apply({ page: String(pagination.current_page + 1) })}
                                    >
                                        Berikutnya
                                    </Button>
                                </div>
                            </div>
                        ) : null}
                    </section>

                    {capabilities.can_export && exports.length > 0 ? (
                        <section className="space-y-3">
                            <h2 className="text-sm font-semibold tracking-tight text-foreground">Ekspor Anda</h2>
                            <Table id="report-exports-table">
                                <TableHeader>
                                    <tr>
                                        <TableHead>Format</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead>Kedaluwarsa</TableHead>
                                        <TableHead>Unduh</TableHead>
                                    </tr>
                                </TableHeader>
                                <TableBody>
                                    {exports.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell className="font-mono text-xs uppercase">{row.format}</TableCell>
                                            <TableCell>
                                                <Badge variant={STATUS_VARIANT[row.status] ?? 'neutral'}>
                                                    {STATUS_LABEL[row.status] ?? row.status}
                                                </Badge>
                                            </TableCell>
                                            <TableCell className="text-xs text-muted-foreground tabular-nums">
                                                {row.expires_at ?? '—'}
                                            </TableCell>
                                            <TableCell>
                                                {row.downloadable ? (
                                                    <a
                                                        className="inline-flex items-center gap-1 text-xs font-medium text-primary-text hover:underline"
                                                        href={`/reports/downloads/${row.id}`}
                                                    >
                                                        <Download className="size-3.5" aria-hidden="true" />
                                                        Unduh
                                                    </a>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">—</span>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </section>
                    ) : null}
                </div>
            </AppShell>
        </>
    );
}
