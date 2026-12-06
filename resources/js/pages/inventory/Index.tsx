import { Head, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

type BalanceRow = {
    id: string;
    product_id: string;
    sku: string | null;
    name: string | null;
    minimum_stock: string;
    quantity: string;
    inventory_value: string;
    average_unit_cost: string;
    is_low: boolean;
};

type LocationRow = { id: string; code: string; name: string };
type CategoryRow = { id: string; name: string };

type Props = {
    balances: BalanceRow[];
    locations: LocationRow[];
    categories: CategoryRow[];
    filters: { location: string; search: string; category: string };
    valuation: { inventory_value: string; total_quantity: string };
    can: { view: boolean; manage: boolean };
};

/**
 * Angka decimal dikirim server sebagai string agar tidak kehilangan presisi.
 * Format tampilan Indonesia hanya mengubah cara baca, bukan nilainya.
 */
function formatDecimal(value: string, maxFraction: number): string {
    const normalized = value.includes('.') ? value : `${value}.0`;
    const [rawInteger = '0', rawFraction = ''] = normalized.split('.');
    const grouped = rawInteger.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const trimmed = rawFraction.replace(/0+$/, '').slice(0, maxFraction);

    return trimmed.length > 0 ? `${grouped},${trimmed}` : grouped;
}

export default function InventoryIndex({ balances, locations, categories, filters, valuation, can }: Props) {
    const applyFilter = (patch: Partial<Props['filters']>) => {
        router.get('/inventory', { ...filters, ...patch }, { preserveState: true, replace: true });
    };

    const openCard = (row: BalanceRow) => {
        router.get('/inventory/card', { location: filters.location, product: row.product_id });
    };

    return (
        <>
            <Head title="Persediaan" />

            <main className="mx-auto flex min-h-screen w-full max-w-6xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Persediaan</h1>
                        <p className="text-sm text-muted-foreground">
                            Saldo barang per lokasi. Angka mengikuti ledger mutasi stok.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/products')}>
                            Produk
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

                <section className="grid gap-4 sm:grid-cols-3">
                    <div className="space-y-1.5">
                        <label htmlFor="inv-location" className="text-sm font-medium">
                            Lokasi
                        </label>
                        <select
                            id="inv-location"
                            value={filters.location}
                            onChange={(e) => applyFilter({ location: e.target.value })}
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
                        <label htmlFor="inv-search" className="text-sm font-medium">
                            Cari SKU atau nama
                        </label>
                        <input
                            id="inv-search"
                            defaultValue={filters.search}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    applyFilter({ search: (e.target as HTMLInputElement).value });
                                }
                            }}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        />
                    </div>

                    <div className="space-y-1.5">
                        <label htmlFor="inv-category" className="text-sm font-medium">
                            Kategori
                        </label>
                        <select
                            id="inv-category"
                            value={filters.category}
                            onChange={(e) => applyFilter({ category: e.target.value })}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">Semua kategori</option>
                            {categories.map((category) => (
                                <option key={category.id} value={category.id}>
                                    {category.name}
                                </option>
                            ))}
                        </select>
                    </div>
                </section>

                <section id="valuation-summary" className="grid gap-4 rounded-md border p-4 sm:grid-cols-2">
                    <div>
                        <p className="text-xs text-muted-foreground">Total nilai persediaan (lokasi ini)</p>
                        <p className="text-2xl font-semibold tabular-nums">
                            {formatDecimal(valuation.inventory_value, 4)}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-muted-foreground">Total kuantitas (satuan dasar)</p>
                        <p className="text-2xl font-semibold tabular-nums">
                            {formatDecimal(valuation.total_quantity, 6)}
                        </p>
                    </div>
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Saldo persediaan</h2>

                    {balances.length === 0 ? (
                        <p
                            id="inventory-empty"
                            className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
                        >
                            Belum ada saldo persediaan pada lokasi ini.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table id="inventory-table" className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">SKU</th>
                                        <th className="px-3 py-2 font-medium">Nama</th>
                                        <th className="px-3 py-2 text-right font-medium">Kuantitas</th>
                                        <th className="px-3 py-2 text-right font-medium">Nilai</th>
                                        <th className="px-3 py-2 text-right font-medium">HPP / unit</th>
                                        <th className="px-3 py-2 font-medium">Status</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {balances.map((row) => (
                                        <tr key={row.id} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{row.sku}</td>
                                            <td className="px-3 py-2">{row.name}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(row.quantity, 6)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(row.inventory_value, 4)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(row.average_unit_cost, 8)}
                                            </td>
                                            <td className="px-3 py-2">
                                                {row.is_low ? (
                                                    <span className="text-destructive">Menipis</span>
                                                ) : (
                                                    <span className="text-muted-foreground">Cukup</span>
                                                )}
                                            </td>
                                            <td className="px-3 py-2">
                                                <Button type="button" size="sm" variant="ghost" onClick={() => openCard(row)}>
                                                    Kartu stok
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                {!can.manage ? (
                    <p className="text-xs text-muted-foreground">
                        Anda hanya dapat melihat persediaan.
                    </p>
                ) : null}
            </main>
        </>
    );
}
