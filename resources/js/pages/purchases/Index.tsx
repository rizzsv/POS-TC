import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';

type LineRow = { product_unit_id: string; quantity: string; unit_price: string };

type PurchaseSummary = {
    document_number: string;
    gross_amount: string;
    shipping_cost: string;
    total_amount: string;
    item_count: number;
};

type Props = {
    locations: { id: string; code: string; name: string }[];
    suppliers: { id: string; code: string; name: string }[];
    accounts: { id: string; code: string; name: string; account_type: string }[];
    productUnits: { id: string; label: string; conversion_factor: string }[];
    recent: {
        id: string;
        document_number: string;
        transaction_date: string;
        gross_amount: string;
        shipping_cost: string;
        total_amount: string;
    }[];
    accountBalances: Record<string, { account_id: string; balance: string }>;
    flash?: { status?: string | null; purchase?: PurchaseSummary | null };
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

function today(): string {
    const now = new Date();
    const month = `${now.getMonth() + 1}`.padStart(2, '0');
    const day = `${now.getDate()}`.padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

/**
 * Kunci idempotency untuk satu percobaan pengisian form.
 *
 * Dibuat sekali per mount, bukan dihitung di badan render: nilai yang
 * berubah pada setiap render akan mengirim kunci berbeda untuk pembelian
 * yang sama dan menggagalkan maksud idempotency. Setelah simpan berhasil,
 * kunci diganti agar pembelian berikutnya tercatat sebagai transaksi baru.
 */
function newIdempotencyKey(): string {
    return `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

export default function PurchasesIndex({ locations, suppliers, accounts, productUnits, recent, accountBalances, flash }: Props) {
    // Ringkasan diambil dari flash Inertia yang dibagikan middleware, bukan
    // dari props lokal: flash hidup tepat satu request setelah simpan, sehingga
    // tampil sekali lalu hilang saat halaman dimuat ulang.
    const [summary, setSummary] = useState<PurchaseSummary | null>(flash?.purchase ?? null);
    const initialKey = useMemo(() => newIdempotencyKey(), []);

    const { data, setData, post, processing, errors, reset } = useForm({
        location_id: locations[0]?.id ?? '',
        supplier_id: '',
        account_id: '',
        transaction_date: today(),
        shipping_cost: '0',
        notes: '',
        idempotency_key: initialKey,
        lines: [{ product_unit_id: '', quantity: '1', unit_price: '0' }] as LineRow[],
    });

    const updateLine = (index: number, patch: Partial<LineRow>) => {
        const next = data.lines.map((line, i) => (i === index ? { ...line, ...patch } : line));
        setData('lines', next);
    };

    const addLine = () => {
        setData('lines', [...data.lines, { product_unit_id: '', quantity: '1', unit_price: '0' }]);
    };

    const removeLine = (index: number) => {
        if (data.lines.length === 1) {
            return;
        }

        setData('lines', data.lines.filter((_, i) => i !== index));
    };

    // Preview saja: backend menghitung ulang dan hasilnyalah yang disimpan.
    const previewGross = data.lines.reduce((total, line) => {
        const quantity = Number(line.quantity.replace(',', '.'));
        const price = Number(line.unit_price.replace(',', '.'));

        if (!Number.isFinite(quantity) || !Number.isFinite(price)) {
            return total;
        }

        return total + quantity * price;
    }, 0);

    const previewShipping = Number(data.shipping_cost.replace(',', '.'));
    const previewTotal = previewGross + (Number.isFinite(previewShipping) ? previewShipping : 0);

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/purchases', {
            preserveScroll: true,
            onSuccess: (page) => {
                const incoming = (page.props as { flash?: Props['flash'] }).flash;
                setSummary(incoming?.purchase ?? null);
                reset('lines', 'notes', 'shipping_cost', 'supplier_id', 'account_id');
                setData('idempotency_key', newIdempotencyKey());
            },
        });
    };

    const errorFor = (key: string): string | undefined => (errors as Record<string, string>)[key];

    return (
        <>
            <Head title="Pembelian" />

            <main className="mx-auto flex min-h-screen w-full max-w-6xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Pembelian</h1>
                        <p className="text-sm text-muted-foreground">
                            Satu simpan mencatat barang masuk, HPP baru, dan kas keluar.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/products')}>
                            Produk
                        </Button>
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

                {summary ? (
                    <section id="purchase-summary" className="space-y-2 rounded-md border border-primary/40 bg-muted p-4">
                        <h2 className="text-lg font-medium">Pembelian berhasil — {summary.document_number}</h2>
                        <p className="text-sm">
                            {summary.item_count} baris · subtotal {formatDecimal(summary.gross_amount, 4)} · ongkir{' '}
                            {formatDecimal(summary.shipping_cost, 4)} · total{' '}
                            <strong className="tabular-nums">{formatDecimal(summary.total_amount, 4)}</strong>
                        </p>
                    </section>
                ) : null}

                <form onSubmit={submit} className="space-y-6" noValidate>
                    <section className="grid gap-4 rounded-md border p-4 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="buy-location" className="text-sm font-medium">
                                Lokasi
                            </label>
                            <select
                                id="buy-location"
                                value={data.location_id}
                                onChange={(e) => setData('location_id', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            >
                                {locations.map((l) => (
                                    <option key={l.id} value={l.id}>
                                        {l.code} — {l.name}
                                    </option>
                                ))}
                            </select>
                            {errorFor('location_id') ? (
                                <p className="text-sm text-destructive">{errorFor('location_id')}</p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="buy-supplier" className="text-sm font-medium">
                                Pemasok
                            </label>
                            <select
                                id="buy-supplier"
                                value={data.supplier_id}
                                onChange={(e) => setData('supplier_id', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="">Pilih pemasok</option>
                                {suppliers.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.code} — {s.name}
                                    </option>
                                ))}
                            </select>
                            {errorFor('supplier_id') ? (
                                <p className="text-sm text-destructive">{errorFor('supplier_id')}</p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="buy-account" className="text-sm font-medium">
                                Akun kas/bank
                            </label>
                            <select
                                id="buy-account"
                                value={data.account_id}
                                onChange={(e) => setData('account_id', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            >
                                <option value="">Pilih akun</option>
                                {accounts.map((a) => {
                                    const balance = accountBalances[a.id];

                                    return (
                                        <option key={a.id} value={a.id}>
                                            {a.code} — {a.name}
                                            {balance ? ` (saldo ${formatDecimal(balance.balance, 4)})` : ''}
                                        </option>
                                    );
                                })}
                            </select>
                            {errorFor('account_id') ? (
                                <p className="text-sm text-destructive">{errorFor('account_id')}</p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="buy-date" className="text-sm font-medium">
                                Tanggal transaksi
                            </label>
                            <input
                                id="buy-date"
                                type="date"
                                value={data.transaction_date}
                                onChange={(e) => setData('transaction_date', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            />
                            {errorFor('transaction_date') ? (
                                <p className="text-sm text-destructive">{errorFor('transaction_date')}</p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="buy-shipping" className="text-sm font-medium">
                                Ongkir (opsional)
                            </label>
                            <input
                                id="buy-shipping"
                                inputMode="decimal"
                                value={data.shipping_cost}
                                onChange={(e) => setData('shipping_cost', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            />
                            {errorFor('shipping_cost') ? (
                                <p className="text-sm text-destructive">{errorFor('shipping_cost')}</p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="buy-notes" className="text-sm font-medium">
                                Catatan
                            </label>
                            <input
                                id="buy-notes"
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            />
                        </div>
                    </section>

                    <section className="space-y-3 rounded-md border p-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-lg font-medium">Baris barang</h2>
                            <Button type="button" variant="outline" size="sm" onClick={addLine}>
                                Tambah baris
                            </Button>
                        </div>

                        {data.lines.map((line, index) => (
                            <div key={index} className="grid gap-3 sm:grid-cols-4">
                                <div className="space-y-1.5 sm:col-span-2">
                                    <label htmlFor={`line-unit-${index}`} className="text-sm font-medium">
                                        Produk — satuan
                                    </label>
                                    <select
                                        id={`line-unit-${index}`}
                                        value={line.product_unit_id}
                                        onChange={(e) => updateLine(index, { product_unit_id: e.target.value })}
                                        className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                    >
                                        <option value="">Pilih produk</option>
                                        {productUnits.map((pu) => (
                                            <option key={pu.id} value={pu.id}>
                                                {pu.label}
                                            </option>
                                        ))}
                                    </select>
                                    {errorFor(`lines.${index}.product_unit_id`) ? (
                                        <p className="text-sm text-destructive">
                                            {errorFor(`lines.${index}.product_unit_id`)}
                                        </p>
                                    ) : null}
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor={`line-qty-${index}`} className="text-sm font-medium">
                                        Kuantitas
                                    </label>
                                    <input
                                        id={`line-qty-${index}`}
                                        inputMode="decimal"
                                        value={line.quantity}
                                        onChange={(e) => updateLine(index, { quantity: e.target.value })}
                                        className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                    />
                                    {errorFor(`lines.${index}.quantity`) ? (
                                        <p className="text-sm text-destructive">{errorFor(`lines.${index}.quantity`)}</p>
                                    ) : null}
                                </div>

                                <div className="space-y-1.5">
                                    <label htmlFor={`line-price-${index}`} className="text-sm font-medium">
                                        Harga beli / satuan
                                    </label>
                                    <input
                                        id={`line-price-${index}`}
                                        inputMode="decimal"
                                        value={line.unit_price}
                                        onChange={(e) => updateLine(index, { unit_price: e.target.value })}
                                        className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                    />
                                    {errorFor(`lines.${index}.unit_price`) ? (
                                        <p className="text-sm text-destructive">{errorFor(`lines.${index}.unit_price`)}</p>
                                    ) : null}
                                </div>

                                <div className="sm:col-span-4">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => removeLine(index)}
                                        disabled={data.lines.length === 1}
                                    >
                                        Hapus baris
                                    </Button>
                                </div>
                            </div>
                        ))}

                        {errorFor('lines') ? <p className="text-sm text-destructive">{errorFor('lines')}</p> : null}
                    </section>

                    <section id="purchase-totals" className="flex flex-wrap items-end justify-between gap-4 rounded-md border p-4">
                        <dl className="grid gap-1 text-sm">
                            <div className="flex gap-2">
                                <dt className="text-muted-foreground">Subtotal (preview)</dt>
                                <dd className="tabular-nums">{formatDecimal(previewGross.toFixed(4), 4)}</dd>
                            </div>
                            <div className="flex gap-2">
                                <dt className="text-muted-foreground">Ongkir</dt>
                                <dd className="tabular-nums">{formatDecimal(previewShipping.toFixed(4), 4)}</dd>
                            </div>
                            <div className="flex gap-2 font-medium">
                                <dt>Total (preview)</dt>
                                <dd className="tabular-nums">{formatDecimal(previewTotal.toFixed(4), 4)}</dd>
                            </div>
                        </dl>

                        <Button id="purchase-submit" type="submit" disabled={processing}>
                            {processing ? 'Menyimpan…' : 'Simpan pembelian'}
                        </Button>
                    </section>
                </form>

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Pembelian terakhir</h2>

                    {recent.length === 0 ? (
                        <p
                            id="purchase-empty"
                            className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
                        >
                            Belum ada pembelian.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table id="purchase-table" className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Nomor</th>
                                        <th className="px-3 py-2 font-medium">Tanggal</th>
                                        <th className="px-3 py-2 text-right font-medium">Subtotal</th>
                                        <th className="px-3 py-2 text-right font-medium">Ongkir</th>
                                        <th className="px-3 py-2 text-right font-medium">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {recent.map((row) => (
                                        <tr key={row.id} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{row.document_number}</td>
                                            <td className="px-3 py-2">{row.transaction_date}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(row.gross_amount, 4)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(row.shipping_cost, 4)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(row.total_amount, 4)}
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
