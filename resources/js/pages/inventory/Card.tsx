import { Head, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

type MovementRow = {
    id: string;
    movement_type: string;
    source_reference: string;
    physical_date: string | null;
    posted_at: string | null;
    quantity_delta: string;
    value_delta: string;
    quantity_after: string;
    inventory_value_after: string;
    average_cost_after: string;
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
    balance: { quantity: string; inventory_value: string; average_unit_cost: string } | null;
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

export default function InventoryCard({ locations, products, filters, product, balance, movements, costEvents }: Props) {
    const apply = (patch: Partial<Props['filters']>) => {
        router.get('/inventory/card', { ...filters, ...patch }, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title="Kartu Stok" />

            <main className="mx-auto flex min-h-screen w-full max-w-6xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Kartu Stok</h1>
                        <p className="text-sm text-muted-foreground">
                            Seluruh mutasi stok beserta saldo berjalan.
                        </p>
                    </div>

                    <div className="flex gap-2">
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

                <section className="grid gap-4 sm:grid-cols-2">
                    <div className="space-y-1.5">
                        <Label htmlFor="card-location">Lokasi</Label>
                        <NativeSelect
                            id="card-location"
                            value={filters.location}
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
                        <NativeSelect
                            id="card-product"
                            value={filters.product}
                            onChange={(e) => apply({ product: e.target.value })}
                        >
                            <option value="">Pilih produk</option>
                            {products.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.sku} — {p.name}
                                </option>
                            ))}
                        </NativeSelect>
                    </div>
                </section>

                {product && balance ? (
                    <section id="card-summary" className="grid gap-4 rounded-lg border border-border bg-card p-4 sm:grid-cols-3">
                        <div>
                            <p className="text-xs font-medium text-muted-foreground">Kuantitas</p>
                            <p className="text-lg font-semibold tabular-nums">{formatDecimal(balance.quantity, 6)}</p>
                        </div>
                        <div>
                            <p className="text-xs font-medium text-muted-foreground">Nilai persediaan</p>
                            <p className="text-lg font-semibold tabular-nums">{formatDecimal(balance.inventory_value, 4)}</p>
                        </div>
                        <div>
                            <p className="text-xs font-medium text-muted-foreground">HPP per unit</p>
                            <p className="text-lg font-semibold tabular-nums">
                                {formatDecimal(balance.average_unit_cost, 8)}
                            </p>
                        </div>
                    </section>
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">
                        Mutasi {product ? `— ${product.sku}` : ''}
                    </h2>

                    {movements.length === 0 ? (
                        <EmptyState
                            id="card-empty"
                            title={product ? 'Belum ada mutasi stok untuk produk ini.' : 'Pilih produk untuk melihat kartu stok.'}
                        />
                    ) : (
                        <Table id="card-table">
                            <TableHeader>
                                <tr>
                                    <TableHead>Waktu</TableHead>
                                    <TableHead>Jenis</TableHead>
                                    <TableHead>Referensi</TableHead>
                                    <TableHead numeric>Masuk/Keluar</TableHead>
                                    <TableHead numeric>Nilai</TableHead>
                                    <TableHead numeric>Saldo</TableHead>
                                </tr>
                            </TableHeader>
                            <TableBody>
                                {movements.map((m) => (
                                    <TableRow key={m.id}>
                                        <TableCell className="text-xs tabular-nums text-muted-foreground">
                                            {m.posted_at ? m.posted_at.slice(0, 19).replace('T', ' ') : '—'}
                                        </TableCell>
                                        <TableCell>{TYPE_LABEL[m.movement_type] ?? m.movement_type}</TableCell>
                                        <TableCell className="font-mono text-xs">{m.source_reference}</TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(m.quantity_delta, 6)}
                                        </TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(m.value_delta, 4)}
                                        </TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(m.quantity_after, 6)}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </section>

                <section id="cost-history" className="space-y-3">
                    <h2 className="text-lg font-semibold">Histori HPP</h2>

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
                                        <TableCell numeric>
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
            </main>
        </>
    );
}
