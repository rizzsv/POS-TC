import { Head, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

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
                        <label htmlFor="card-location" className="text-sm font-medium">
                            Lokasi
                        </label>
                        <select
                            id="card-location"
                            value={filters.location}
                            onChange={(e) => apply({ location: e.target.value })}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        >
                            {locations.length === 0 ? <option value="">Tidak ada lokasi</option> : null}
                            {locations.map((location) => (
                                <option key={location.id} value={location.id}>
                                    {location.code} — {location.name}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="card-product" className="text-sm font-medium">
                            Produk
                        </label>
                        <select
                            id="card-product"
                            value={filters.product}
                            onChange={(e) => apply({ product: e.target.value })}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">Pilih produk</option>
                            {products.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.sku} — {p.name}
                                </option>
                            ))}
                        </select>
                    </div>
                </section>

                {product && balance ? (
                    <section id="card-summary" className="grid gap-4 rounded-md border p-4 sm:grid-cols-3">
                        <div>
                            <p className="text-xs text-muted-foreground">Kuantitas</p>
                            <p className="text-lg font-medium tabular-nums">{formatDecimal(balance.quantity, 6)}</p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">Nilai persediaan</p>
                            <p className="text-lg font-medium tabular-nums">{formatDecimal(balance.inventory_value, 4)}</p>
                        </div>
                        <div>
                            <p className="text-xs text-muted-foreground">HPP per unit</p>
                            <p className="text-lg font-medium tabular-nums">
                                {formatDecimal(balance.average_unit_cost, 8)}
                            </p>
                        </div>
                    </section>
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">
                        Mutasi {product ? `— ${product.sku}` : ''}
                    </h2>

                    {movements.length === 0 ? (
                        <p
                            id="card-empty"
                            className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
                        >
                            {product ? 'Belum ada mutasi stok untuk produk ini.' : 'Pilih produk untuk melihat kartu stok.'}
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table id="card-table" className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Waktu</th>
                                        <th className="px-3 py-2 font-medium">Jenis</th>
                                        <th className="px-3 py-2 font-medium">Referensi</th>
                                        <th className="px-3 py-2 text-right font-medium">Masuk/Keluar</th>
                                        <th className="px-3 py-2 text-right font-medium">Nilai</th>
                                        <th className="px-3 py-2 text-right font-medium">Saldo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {movements.map((m) => (
                                        <tr key={m.id} className="border-t">
                                            <td className="px-3 py-2 text-xs text-muted-foreground">
                                                {m.posted_at ? m.posted_at.slice(0, 19).replace('T', ' ') : '—'}
                                            </td>
                                            <td className="px-3 py-2">{TYPE_LABEL[m.movement_type] ?? m.movement_type}</td>
                                            <td className="px-3 py-2 font-mono text-xs">{m.source_reference}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(m.quantity_delta, 6)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(m.value_delta, 4)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(m.quantity_after, 6)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                <section id="cost-history" className="space-y-3">
                    <h2 className="text-lg font-medium">Histori HPP</h2>

                    {costEvents.length === 0 ? (
                        <p
                            id="cost-empty"
                            className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
                        >
                            Belum ada perubahan HPP untuk produk ini.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table id="cost-table" className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Waktu</th>
                                        <th className="px-3 py-2 font-medium">Jenis</th>
                                        <th className="px-3 py-2 text-right font-medium">HPP sebelum</th>
                                        <th className="px-3 py-2 text-right font-medium">HPP sesudah</th>
                                        <th className="px-3 py-2 text-right font-medium">Nilai sebelum</th>
                                        <th className="px-3 py-2 text-right font-medium">Nilai sesudah</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {costEvents.map((e) => (
                                        <tr key={e.id} className="border-t">
                                            <td className="px-3 py-2 text-xs text-muted-foreground">
                                                {e.posted_at ? e.posted_at.slice(0, 19).replace('T', ' ') : '—'}
                                            </td>
                                            <td className="px-3 py-2">{TYPE_LABEL[e.event_type] ?? e.event_type}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(e.average_cost_before, 8)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(e.unit_cost_snapshot, 8)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(e.inventory_value_before, 4)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(e.inventory_value_after, 4)}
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