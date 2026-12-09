import { Head, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { AppShell } from '@/layouts/app-shell';

type AuthShared = {
    user: { name: string };
    permissions: string[];
} | null;

type BalanceRow = {
    id: string;
    product_id: string;
    sku: string | null;
    name: string | null;
    minimum_stock: string;
    quantity: string;
    inventory_value?: string;
    average_unit_cost?: string;
    is_low: boolean;
};

type LocationRow = { id: string; code: string; name: string };
type CategoryRow = { id: string; name: string };

type Props = {
    balances: BalanceRow[];
    locations: LocationRow[];
    categories: CategoryRow[];
    filters: { location: string; search: string; category: string };
    valuation: { inventory_value?: string; total_quantity: string };
    can: { view: boolean; manage: boolean };
};

/**
 * Angka decimal dikirim server sebagai string agar tidak kehilangan presisi.
 * Format tampilan Indonesia hanya mengubah cara baca, bukan nilainya.
 */
function formatDecimal(value: string, maxFraction: number): string {
    const normalized = value.includes('.') ? value : `${value}.0`;
    const negative = normalized.startsWith('-');
    const [rawInteger = '0', rawFraction = ''] = normalized.replace('-', '').split('.');
    const grouped = rawInteger.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const trimmed = rawFraction.replace(/0+$/, '').slice(0, maxFraction);
    const body = trimmed.length > 0 ? `${grouped},${trimmed}` : grouped;

    return negative ? `-${body}` : body;
}

function isZeroDecimal(value: string): boolean {
    return /^-?0+(?:\.0+)?$/.test(value.trim());
}

export default function InventoryIndex({ balances, locations, categories, filters, valuation, can }: Props) {
    const page = usePage<{ auth?: AuthShared }>();
    const permissions = page.props.auth?.permissions ?? [];
    const canViewCost = permissions.includes('dashboard.view');

    const [prevFilterSearch, setPrevFilterSearch] = useState(filters.search);
    const [search, setSearch] = useState(filters.search);
    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);

    if (prevFilterSearch !== filters.search) {
        setPrevFilterSearch(filters.search);
        setSearch(filters.search);
    }

    const applyFilter = (patch: Partial<Props['filters']>) => {
        setLoadError(null);
        router.get(
            '/inventory',
            { ...filters, ...patch },
            {
                preserveState: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
                onError: () => setLoadError('Gagal memuat saldo persediaan. Silakan coba lagi.'),
            },
        );
    };

    const handleSearchSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        applyFilter({ search: search.trim() });
    };

    const hasActiveFilter = filters.search !== '' || filters.category !== '';

    const openCard = (row: BalanceRow) => {
        router.get('/inventory/card', { location: filters.location, product: row.product_id });
    };

    const showCostColumns = canViewCost && valuation.inventory_value !== undefined;

    return (
        <>
            <Head title="Persediaan" />

            <AppShell
                title="Persediaan"
                subtitle="Saldo barang per lokasi. Angka mengikuti ledger mutasi stok."
            >
                <div className="flex flex-col gap-6">
                    <form
                        id="inventory-filters"
                        onSubmit={handleSearchSubmit}
                        className="grid gap-3 border-b border-border pb-5 sm:grid-cols-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.25fr)_minmax(0,1fr)_auto]"
                    >
                        <div className="space-y-1.5">
                            <Label htmlFor="inv-location">Lokasi</Label>
                            <NativeSelect
                                id="inv-location"
                                value={filters.location}
                                disabled={loading}
                                onChange={(e) => applyFilter({ location: e.target.value })}
                            >
                                {locations.length === 0 ? <option value="">Tidak ada lokasi</option> : null}
                                {locations.map((location) => (
                                    <option key={location.id} value={location.id}>
                                        {location.code} — {location.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="inv-search">Cari SKU atau nama</Label>
                            <Input
                                id="inv-search"
                                value={search}
                                disabled={loading}
                                placeholder="Ketik SKU atau nama barang"
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="inv-category">Kategori</Label>
                            <NativeSelect
                                id="inv-category"
                                value={filters.category}
                                disabled={loading}
                                onChange={(e) => applyFilter({ category: e.target.value })}
                            >
                                <option value="">Semua kategori</option>
                                {categories.map((category) => (
                                    <option key={category.id} value={category.id}>
                                        {category.name}
                                    </option>
                                ))}
                            </NativeSelect>
                        </div>

                        <div className="flex items-end gap-2">
                            <Button id="inv-search-submit" type="submit" loading={loading}>
                                {loading ? 'Memuat…' : 'Cari'}
                            </Button>
                            {hasActiveFilter ? (
                                <Button
                                    id="inv-filter-reset"
                                    type="button"
                                    variant="outline"
                                    disabled={loading}
                                    onClick={() => {
                                        setSearch('');
                                        applyFilter({ search: '', category: '' });
                                    }}
                                >
                                    Reset
                                </Button>
                            ) : null}
                        </div>
                    </form>

                    {loadError ? (
                        <Alert id="inventory-error" variant="destructive">
                            {loadError}
                        </Alert>
                    ) : null}

                    <section
                        id="valuation-summary"
                        aria-busy={loading}
                        className={`grid gap-4 rounded-lg border border-border border-t-2 border-t-surface-taupe bg-card p-4 ${
                            showCostColumns ? 'sm:grid-cols-2' : 'sm:grid-cols-1'
                        }`}
                    >
                        {showCostColumns && valuation.inventory_value !== undefined ? (
                            <div id="valuation-inventory-value">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Total nilai persediaan (lokasi ini)
                                </p>
                                <p
                                    className="text-2xl font-semibold tabular-nums"
                                    data-testid="valuation-inventory-value"
                                >
                                    {formatDecimal(valuation.inventory_value, 4)}
                                </p>
                            </div>
                        ) : null}
                        <div>
                            <p className="text-xs font-medium text-muted-foreground">
                                Total kuantitas (satuan dasar)
                            </p>
                            <p
                                className="text-2xl font-semibold tabular-nums"
                                data-testid="valuation-total-quantity"
                            >
                                {formatDecimal(valuation.total_quantity, 6)}
                            </p>
                        </div>
                    </section>

                    <section className="space-y-3" aria-busy={loading}>
                        <div className="flex items-baseline justify-between gap-2">
                            <h2 className="text-sm font-semibold tracking-tight text-foreground">
                                Saldo persediaan
                            </h2>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {loading ? 'Memuat data…' : `${balances.length} barang`}
                            </span>
                        </div>

                        {balances.length === 0 ? (
                            <EmptyState
                                id="inventory-empty"
                                title={
                                    hasActiveFilter
                                        ? 'Tidak ada barang yang cocok dengan filter pencarian.'
                                        : 'Belum ada saldo persediaan pada lokasi ini.'
                                }
                            />
                        ) : (
                            <Table id="inventory-table">
                                <TableHeader>
                                    <tr>
                                        <TableHead>SKU</TableHead>
                                        <TableHead>Nama</TableHead>
                                        <TableHead numeric>Kuantitas</TableHead>
                                        <TableHead numeric>Minimum</TableHead>
                                        {showCostColumns ? <TableHead numeric>Nilai</TableHead> : null}
                                        {showCostColumns ? <TableHead numeric>HPP / unit</TableHead> : null}
                                        <TableHead>Status</TableHead>
                                        <TableHead>Aksi</TableHead>
                                    </tr>
                                </TableHeader>
                                <TableBody>
                                    {balances.map((row) => {
                                        const isEmpty = isZeroDecimal(row.quantity);
                                        const qtyClass = isEmpty
                                            ? 'font-medium text-destructive-text'
                                            : row.is_low
                                              ? 'font-medium text-warning-text'
                                              : undefined;

                                        return (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-mono text-xs">{row.sku}</TableCell>
                                                <TableCell className="font-medium">{row.name}</TableCell>
                                                <TableCell numeric className={qtyClass}>
                                                    {formatDecimal(row.quantity, 6)}
                                                </TableCell>
                                                <TableCell numeric className="text-muted-foreground">
                                                    {formatDecimal(row.minimum_stock, 6)}
                                                </TableCell>
                                                {showCostColumns ? (
                                                    <TableCell numeric>
                                                        {row.inventory_value !== undefined
                                                            ? formatDecimal(row.inventory_value, 4)
                                                            : '—'}
                                                    </TableCell>
                                                ) : null}
                                                {showCostColumns ? (
                                                    <TableCell numeric>
                                                        {row.average_unit_cost !== undefined
                                                            ? formatDecimal(row.average_unit_cost, 8)
                                                            : '—'}
                                                    </TableCell>
                                                ) : null}
                                                <TableCell>
                                                    {isEmpty ? (
                                                        <Badge variant="destructive">Habis</Badge>
                                                    ) : row.is_low ? (
                                                        <Badge variant="warning">Menipis</Badge>
                                                    ) : (
                                                        <Badge variant="success">Cukup</Badge>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        disabled={loading}
                                                        onClick={() => openCard(row)}
                                                    >
                                                        Kartu stok
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        )}
                    </section>

                    {!can.manage ? (
                        <p className="text-xs text-muted-foreground">
                            Anda hanya dapat melihat persediaan.
                        </p>
                    ) : null}
                </div>
            </AppShell>
        </>
    );
}
