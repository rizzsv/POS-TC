import { Head, router } from '@inertiajs/react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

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
                        <Label htmlFor="inv-location">Lokasi</Label>
                        <NativeSelect
                            id="inv-location"
                            value={filters.location}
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
                            defaultValue={filters.search}
                            placeholder="Tekan Enter untuk mencari"
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    applyFilter({ search: (e.target as HTMLInputElement).value });
                                }
                            }}
                        />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="inv-category">Kategori</Label>
                        <NativeSelect
                            id="inv-category"
                            value={filters.category}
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
                </section>

                <section id="valuation-summary" className="grid gap-4 rounded-lg border border-border bg-card p-4 sm:grid-cols-2">
                    <div>
                        <p className="text-xs font-medium text-muted-foreground">Total nilai persediaan (lokasi ini)</p>
                        <p className="text-2xl font-semibold tabular-nums">
                            {formatDecimal(valuation.inventory_value, 4)}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs font-medium text-muted-foreground">Total kuantitas (satuan dasar)</p>
                        <p className="text-2xl font-semibold tabular-nums">
                            {formatDecimal(valuation.total_quantity, 6)}
                        </p>
                    </div>
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Saldo persediaan</h2>

                    {balances.length === 0 ? (
                        <EmptyState
                            id="inventory-empty"
                            title="Belum ada saldo persediaan pada lokasi ini."
                        />
                    ) : (
                        <Table id="inventory-table">
                            <TableHeader>
                                <tr>
                                    <TableHead>SKU</TableHead>
                                    <TableHead>Nama</TableHead>
                                    <TableHead numeric>Kuantitas</TableHead>
                                    <TableHead numeric>Nilai</TableHead>
                                    <TableHead numeric>HPP / unit</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Aksi</TableHead>
                                </tr>
                            </TableHeader>
                            <TableBody>
                                {balances.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-mono text-xs">{row.sku}</TableCell>
                                        <TableCell className="font-medium">{row.name}</TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(row.quantity, 6)}
                                        </TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(row.inventory_value, 4)}
                                        </TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(row.average_unit_cost, 8)}
                                        </TableCell>
                                        <TableCell>
                                            {row.is_low ? (
                                                <Badge variant="warning">Menipis</Badge>
                                            ) : (
                                                <Badge variant="success">Cukup</Badge>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <Button type="button" size="sm" variant="ghost" onClick={() => openCard(row)}>
                                                Kartu stok
                                            </Button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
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
