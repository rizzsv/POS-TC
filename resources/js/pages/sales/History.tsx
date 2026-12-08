import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

type SaleRow = {
    id: string;
    document_number: string;
    transaction_date: string;
    gross_amount: string;
    total_amount: string;
    change_amount: string;
};

type Props = {
    sales: SaleRow[];
    filters: { search: string };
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

export default function SalesHistory({ sales, filters }: Props) {
    const [search, setSearch] = useState(filters.search);

    const applyFilter = () => {
        router.get('/pos/sales', { search }, { preserveState: true, replace: true });
    };

    return (
        <>
            <Head title="Histori Penjualan" />

            <main className="mx-auto flex min-h-screen w-full max-w-5xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Histori Penjualan</h1>
                        <p className="text-sm text-muted-foreground">Cari berdasarkan nomor transaksi.</p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/pos')}>
                            Kasir
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.get('/inventory')}>
                            Persediaan
                        </Button>
                    </div>
                </header>

                <section className="flex flex-wrap gap-2">
                    <Input
                        id="history-search"
                        aria-label="Cari nomor transaksi"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                applyFilter();
                            }
                        }}
                        placeholder="Nomor transaksi"
                        className="flex-1"
                    />
                    <Button type="button" variant="outline" onClick={applyFilter}>
                        Cari
                    </Button>
                </section>

                {sales.length === 0 ? (
                    <EmptyState id="history-empty" title="Tidak ada penjualan yang cocok." />
                ) : (
                    <Table id="history-table">
                        <TableHeader>
                            <tr>
                                <TableHead>Nomor</TableHead>
                                <TableHead>Tanggal</TableHead>
                                <TableHead numeric>Total</TableHead>
                                <TableHead numeric>Kembalian</TableHead>
                                <TableHead>Aksi</TableHead>
                            </tr>
                        </TableHeader>
                        <TableBody>
                            {sales.map((row) => (
                                <TableRow key={row.id}>
                                    <TableCell className="font-mono text-xs">{row.document_number}</TableCell>
                                    <TableCell className="tabular-nums">{row.transaction_date}</TableCell>
                                    <TableCell numeric>
                                        {formatDecimal(row.total_amount, 4)}
                                    </TableCell>
                                    <TableCell numeric>
                                        {formatDecimal(row.change_amount, 4)}
                                    </TableCell>
                                    <TableCell>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => router.get(`/pos/sales/${row.id}`)}
                                        >
                                            Struk
                                        </Button>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </main>
        </>
    );
}
