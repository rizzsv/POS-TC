import { Head, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

type ReceiptItem = {
    sku: string;
    name: string;
    unit: string;
    quantity: string;
    unit_price: string;
    line_total: string;
};

type ReceiptPayment = {
    method: string;
    method_type: string;
    account: string;
    amount: string;
    cash_received: string | null;
    change_amount: string;
};

type Props = {
    sale: {
        id: string;
        document_number: string;
        transaction_date: string;
        total_amount: string;
        paid_amount: string;
        change_amount: string;
        cashier: string;
        items: ReceiptItem[];
        payments: ReceiptPayment[];
    };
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

/**
 * Struk penjualan.
 *
 * Hanya paper-style yang berukuran tetap saat dicetak (`print:` + `@media
 * print`); sisanya memakai komponen dan layout yang sudah ada. Tombol aksi
 * disembunyikan saat cetak agar struk bersih.
 */
export default function SaleReceipt({ sale }: Props) {
    return (
        <>
            <Head title={`Struk ${sale.document_number}`} />

            <main className="mx-auto flex min-h-screen w-full max-w-3xl flex-col gap-6 px-6 py-10 print:max-w-none print:p-0">
                <header className="flex flex-wrap items-center justify-between gap-4 print:hidden">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Struk</h1>
                        <p className="text-sm text-muted-foreground">{sale.document_number}</p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="outline" onClick={() => window.print()}>
                            Cetak
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.get('/pos')}>
                            Kasir
                        </Button>
                    </div>
                </header>

                <article
                    id="receipt"
                    className="space-y-4 rounded-lg border border-border bg-card p-4 text-sm print:rounded-none print:border-0 print:p-0"
                >
                    <section className="space-y-1 border-b pb-3 print:border-b print:border-dashed">
                        <p className="text-base font-semibold">Nota Penjualan</p>
                        <dl className="grid grid-cols-[8rem_1fr] gap-x-2">
                            <dt className="text-muted-foreground">Nomor</dt>
                            <dd className="font-mono text-xs" id="receipt-number">
                                {sale.document_number}
                            </dd>
                            <dt className="text-muted-foreground">Tanggal</dt>
                            <dd className="tabular-nums">{sale.transaction_date}</dd>
                            <dt className="text-muted-foreground">Kasir</dt>
                            <dd>{sale.cashier || '—'}</dd>
                        </dl>
                    </section>

                    <section>
                        <table id="receipt-items" className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b print:border-b print:border-dashed">
                                    <th className="py-1 font-medium">Barang</th>
                                    <th className="py-1 font-medium">Satuan</th>
                                    <th className="py-1 text-right font-medium">Jumlah</th>
                                    <th className="py-1 text-right font-medium">Harga</th>
                                    <th className="py-1 text-right font-medium">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                {sale.items.map((item, index) => (
                                    <tr key={index} className="border-b last:border-0 print:border-b print:border-dashed">
                                        <td className="py-1">
                                            <span className="block font-mono text-xs text-muted-foreground">
                                                {item.sku}
                                            </span>
                                            {item.name}
                                        </td>
                                        <td className="py-1">{item.unit}</td>
                                        <td className="py-1 text-right tabular-nums">
                                            {formatDecimal(item.quantity, 6)}
                                        </td>
                                        <td className="py-1 text-right tabular-nums">
                                            {formatDecimal(item.unit_price, 4)}
                                        </td>
                                        <td className="py-1 text-right tabular-nums">
                                            {formatDecimal(item.line_total, 4)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </section>

                    <section className="space-y-1 border-t pt-3 print:border-t print:border-dashed">
                        <dl className="grid grid-cols-[1fr_auto] gap-x-4">
                            <dt className="font-medium">Total</dt>
                            <dd id="receipt-total" className="text-right text-base font-semibold tabular-nums">
                                {formatDecimal(sale.total_amount, 4)}
                            </dd>

                            {sale.payments.map((payment, index) => (
                                <div key={index} className="col-span-2 grid grid-cols-[1fr_auto] gap-x-4 text-muted-foreground">
                                    <dt>
                                        {payment.method} ({payment.account})
                                    </dt>
                                    <dd className="text-right tabular-nums">{formatDecimal(payment.amount, 4)}</dd>
                                </div>
                            ))}

                            {sale.payments.some((p) => p.cash_received !== null) ? (
                                <>
                                    <dt className="text-muted-foreground">Uang diterima</dt>
                                    <dd id="receipt-cash" className="text-right tabular-nums">
                                        {formatDecimal(
                                            sale.payments.find((p) => p.cash_received !== null)?.cash_received ?? '0',
                                            4,
                                        )}
                                    </dd>
                                    <dt className="text-muted-foreground">Kembalian</dt>
                                    <dd id="receipt-change" className="text-right tabular-nums">
                                        {formatDecimal(sale.change_amount, 4)}
                                    </dd>
                                </>
                            ) : null}
                        </dl>
                    </section>

                    <p className="pt-2 text-center text-xs text-muted-foreground print:pt-4">
                        Terima kasih.
                    </p>
                </article>
            </main>
        </>
    );
}
