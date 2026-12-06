import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';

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
                    <input
                        id="history-search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter') {
                                applyFilter();
                            }
                        }}
                        placeholder="Nomor transaksi"
                        className="h-9 flex-1 rounded-md border bg-background px-3 text-sm"
                    />
                    <Button type="button" variant="outline" onClick={applyFilter}>
                        Cari
                    </Button>
                </section>

                {sales.length === 0 ? (
                    <p
                        id="history-empty"
                        className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
                    >
                        Tidak ada penjualan yang cocok.
                    </p>
                ) : (
                    <div className="overflow-x-auto rounded-md border">
                        <table id="history-table" className="w-full text-left text-sm">
                            <thead className="bg-muted text-muted-foreground">
                                <tr>
                                    <th className="px-3 py-2 font-medium">Nomor</th>
                                    <th className="px-3 py-2 font-medium">Tanggal</th>
                                    <th className="px-3 py-2 text-right font-medium">Total</th>
                                    <th className="px-3 py-2 text-right font-medium">Kembalian</th>
                                    <th className="px-3 py-2 font-medium">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {sales.map((row) => (
                                    <tr key={row.id} className="border-t">
                                        <td className="px-3 py-2 font-mono text-xs">{row.document_number}</td>
                                        <td className="px-3 py-2">{row.transaction_date}</td>
                                        <td className="px-3 py-2 text-right tabular-nums">
                                            {formatDecimal(row.total_amount, 4)}
                                        </td>
                                        <td className="px-3 py-2 text-right tabular-nums">
                                            {formatDecimal(row.change_amount, 4)}
                                        </td>
                                        <td className="px-3 py-2">
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => router.get(`/pos/sales/${row.id}`)}
                                            >
                                                Struk
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </main>
        </>
    );
}
