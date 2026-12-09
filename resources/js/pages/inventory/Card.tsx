import { Head, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { EmptyState } from '@/components/ui/empty-state';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { AppShell } from '@/layouts/app-shell';

type AuthShared = {
    user: { name: string };
    permissions: string[];
} | null;

type MovementRow = {
    id: string;
    movement_type: string;
    source_reference: string;
    physical_date: string | null;
    posted_at: string | null;
    quantity_delta: string;
    value_delta?: string;
    quantity_after: string;
    inventory_value_after?: string;
    average_cost_after?: string;
};

type CostEventRow = {
    id: string;
    event_type: string;
    posted_at: string | null;
    average_cost_before: string;
    unit_cost_snapshot: string;
    inventory_value_before: string;
    inventory_value_after: string;
    value_delta: string;
};

type Props = {
    locations: { id: string; code: string; name: string }[];
    products: { id: string; sku: string; name: string }[];
    filters: { location: string; product: string };
    product: { id: string; sku: string; name: string } | null;
    balance: { quantity: string; inventory_value?: string; average_unit_cost?: string } | null;
    movements: MovementRow[];
    costEvents: CostEventRow[];
};

const TYPE_LABEL: Record<string, string> = {
    opening: 'Saldo awal',
    receipt: 'Masuk',
    issue: 'Keluar',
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

function unsignedDecimal(value: string): string {
    return value.startsWith('-') ? value.slice(1) : value;
}

export default function InventoryCard({
    locations,
    products,
    filters,
    product,
    balance,
    movements,
    costEvents,
}: Props) {
    const page = usePage<{ auth?: AuthShared }>();
    const permissions = page.props.auth?.permissions ?? [];
    const canViewCost = permissions.includes('dashboard.view');

    const [loading, setLoading] = useState(false);
    const [loadError, setLoadError] = useState<string | null>(null);

    const productOptions = useMemo(
        () =>
            products.map((p) => ({
                value: p.id,
                label: `${p.sku} — ${p.name}`,
                keywords: `${p.sku} ${p.name}`,
            })),
        [products],
    );

    const apply = (patch: Partial<Props['filters']>) => {
        setLoadError(null);
        router.get(
            '/inventory/card',
            { ...filters, ...patch },
            {
                preserveState: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
                onError: () => setLoadError('Gagal memuat kartu stok. Silakan coba lagi.'),
            },
        );
    };

    const showCost =
        canViewCost &&
        (balance === null || balance.inventory_value !== undefined || balance.average_unit_cost !== undefined);

    return (
        <>
            <Head title="Kartu Stok" />

            <AppShell
                title="Kartu Stok"
                subtitle="Seluruh mutasi stok beserta saldo berjalan dari ledger backend."
                actions={
                    <Button type="button" size="sm" variant="outline" onClick={() => router.get('/inventory')}>
                        Persediaan
                    </Button>
                }
            >
                <div className="flex flex-col gap-6">
                    <section className="grid gap-4 border-b border-border pb-5 sm:grid-cols-2">
                        <div className="space-y-1.5">
                            <Label htmlFor="card-location">Lokasi</Label>
                            <NativeSelect
                                id="card-location"
                                value={filters.location}
                                disabled={loading}
                                onChange={(e) => apply({ location: e.target.value })}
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
                            <Label htmlFor="card-product">Produk</Label>
                            <Combobox
                                id="card-product"
                                options={productOptions}
                                value={filters.product}
                                disabled={loading}
                                placeholder="Pilih produk"
                                searchPlaceholder="Cari SKU atau nama produk…"
                                emptyText="Produk tidak ditemukan."
                                ariaLabel="Pilih produk untuk kartu stok"
                                onValueChange={(nextValue) => apply({ product: nextValue })}
                            />
                        </div>
                    </section>

                    {loadError ? (
                        <Alert id="card-error" variant="destructive">
                            {loadError}
                        </Alert>
                    ) : null}

                    {product && balance ? (
                        <section
                            id="card-summary"
                            aria-busy={loading}
                            className={`grid gap-4 rounded-lg border border-border border-t-2 border-t-surface-teal bg-card p-4 ${
                                showCost ? 'sm:grid-cols-3' : 'sm:grid-cols-1'
                            }`}
                        >
                            <div>
                                <p className="text-xs font-medium text-muted-foreground">Kuantitas saat ini</p>
                                <p className="text-lg font-semibold tabular-nums" data-testid="card-balance-quantity">
                                    {formatDecimal(balance.quantity, 6)}
                                </p>
                            </div>
                            {showCost && balance.inventory_value !== undefined ? (
                                <div id="card-balance-value">
                                    <p className="text-xs font-medium text-muted-foreground">Nilai persediaan</p>
                                    <p className="text-lg font-semibold tabular-nums">
                                        {formatDecimal(balance.inventory_value, 4)}
                                    </p>
                                </div>
                            ) : null}
                            {showCost && balance.average_unit_cost !== undefined ? (
                                <div id="card-balance-hpp">
                                    <p className="text-xs font-medium text-muted-foreground">HPP per unit</p>
                                    <p className="text-lg font-semibold tabular-nums">
                                        {formatDecimal(balance.average_unit_cost, 8)}
                                    </p>
                                </div>
                            ) : null}
                        </section>
                    ) : null}

                    <section className="space-y-3" aria-busy={loading}>
                        <div className="flex items-baseline justify-between gap-2">
                            <h2 className="text-sm font-semibold tracking-tight text-foreground">
                                Mutasi {product ? `— ${product.sku} · ${product.name}` : ''}
                            </h2>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {loading ? 'Memuat mutasi…' : `${movements.length} mutasi`}
                            </span>
                        </div>

                        {movements.length === 0 ? (
                            <EmptyState
                                id="card-empty"
                                title={
                                    product
                                        ? 'Belum ada mutasi stok untuk produk ini.'
                                        : 'Pilih produk untuk melihat kartu stok.'
                                }
                            />
                        ) : (
                            <Table id="card-table">
                                <TableHeader>
                                    <tr>
                                        <TableHead>Waktu</TableHead>
                                        <TableHead>Jenis</TableHead>
                                        <TableHead>Referensi</TableHead>
                                        <TableHead numeric>Masuk</TableHead>
                                        <TableHead numeric>Keluar</TableHead>
                                        {showCost ? <TableHead numeric>Nilai</TableHead> : null}
                                        <TableHead numeric>Saldo</TableHead>
                                    </tr>
                                </TableHeader>
                                <TableBody>
                                    {movements.map((m) => {
                                        const isOutgoing = m.quantity_delta.startsWith('-');
                                        const badgeVariant =
                                            m.movement_type === 'issue'
                                                ? 'warning'
                                                : m.movement_type === 'receipt'
                                                  ? 'success'
                                                  : 'info';

                                        return (
                                            <TableRow key={m.id}>
                                                <TableCell className="text-xs tabular-nums text-muted-foreground">
                                                    {m.posted_at ? m.posted_at.slice(0, 19).replace('T', ' ') : '—'}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant={badgeVariant}>
                                                        {TYPE_LABEL[m.movement_type] ?? m.movement_type}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell className="font-mono text-xs">{m.source_reference}</TableCell>
                                                <TableCell numeric className={!isOutgoing ? 'text-success-text font-medium' : 'text-muted-foreground'}>
                                                    {!isOutgoing ? formatDecimal(m.quantity_delta, 6) : '—'}
                                                </TableCell>
                                                <TableCell numeric className={isOutgoing ? 'text-destructive-text font-medium' : 'text-muted-foreground'}>
                                                    {isOutgoing ? formatDecimal(unsignedDecimal(m.quantity_delta), 6) : '—'}
                                                </TableCell>
                                                {showCost ? (
                                                    <TableCell numeric>
                                                        {m.value_delta !== undefined
                                                            ? formatDecimal(m.value_delta, 4)
                                                            : '—'}
                                                    </TableCell>
                                                ) : null}
                                                <TableCell numeric className="font-medium">
                                                    {formatDecimal(m.quantity_after, 6)}
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        )}
                    </section>

                    {canViewCost ? (
                        <section id="cost-history" className="space-y-3" aria-busy={loading}>
                            <div className="flex items-baseline justify-between gap-2">
                                <h2 className="text-sm font-semibold tracking-tight text-foreground">Histori HPP</h2>
                                <span className="text-xs text-muted-foreground tabular-nums">
                                    {costEvents.length} peristiwa
                                </span>
                            </div>

                            {costEvents.length === 0 ? (
                                <EmptyState
                                    id="cost-empty"
                                    title="Belum ada perubahan HPP untuk produk ini."
                                />
                            ) : (
                                <Table id="cost-table">
                                    <TableHeader>
                                        <tr>
                                            <TableHead>Waktu</TableHead>
                                            <TableHead>Jenis</TableHead>
                                            <TableHead numeric>HPP sebelum</TableHead>
                                            <TableHead numeric>HPP sesudah</TableHead>
                                            <TableHead numeric>Nilai sebelum</TableHead>
                                            <TableHead numeric>Nilai sesudah</TableHead>
                                        </tr>
                                    </TableHeader>
                                    <TableBody>
                                        {costEvents.map((e) => (
                                            <TableRow key={e.id}>
                                                <TableCell className="text-xs tabular-nums text-muted-foreground">
                                                    {e.posted_at ? e.posted_at.slice(0, 19).replace('T', ' ') : '—'}
                                                </TableCell>
                                                <TableCell>{TYPE_LABEL[e.event_type] ?? e.event_type}</TableCell>
                                                <TableCell numeric>
                                                    {formatDecimal(e.average_cost_before, 8)}
                                                </TableCell>
                                                <TableCell numeric className="font-medium">
                                                    {formatDecimal(e.unit_cost_snapshot, 8)}
                                                </TableCell>
                                                <TableCell numeric>
                                                    {formatDecimal(e.inventory_value_before, 4)}
                                                </TableCell>
                                                <TableCell numeric>
                                                    {formatDecimal(e.inventory_value_after, 4)}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            )}
                        </section>
                    ) : null}
                </div>
            </AppShell>
        </>
    );
}
