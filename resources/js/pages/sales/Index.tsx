import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';

type CatalogRow = {
    product_unit_id: string;
    sku: string;
    name: string;
    unit: string;
    conversion_factor: string;
    sale_price: string;
};

type MethodRow = { id: string; code: string; name: string; method_type: string; is_cash: boolean };
type AccountRow = { id: string; code: string; name: string; account_type: string };
type RecentRow = {
    id: string;
    document_number: string;
    transaction_date: string;
    total_amount: string;
    change_amount: string;
};

type Props = {
    locations: { id: string; code: string; name: string }[];
    catalog: CatalogRow[];
    paymentMethods: MethodRow[];
    accounts: AccountRow[];
    recent: RecentRow[];
};

/** Satu baris keranjang: produk + kuantitas pada satuan tersebut. */
type CartLine = { product_unit_id: string; quantity: string };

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
 * Kunci idempotency satu percobaan checkout. Dibuat sekali per mount dengan
 * useMemo agar nilainya tidak berubah pada setiap render, dan diganti setelah
 * checkout berhasil supaya transaksi berikutnya tercatat sebagai baru.
 */
function newIdempotencyKey(): string {
    return `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

/**
 * Satu baris alokasi pembayaran. `cash_received` hanya dipakai untuk tunai:
 * itulah satu-satunya sumber kembalian. Uang tunai diterima selalu dibatasi
 * minimal sebesar alokasi tunai, bukan total belanja.
 */
type PaymentLine = {
    payment_method_id: string;
    account_id: string;
    amount: string;
    cash_received: string;
};

function emptyPaymentRow(): PaymentLine {
    return { payment_method_id: '', account_id: '', amount: '', cash_received: '' };
}

/** Angka dari input teks; nilai tidak valid dianggap nol untuk preview. */
function rowNumber(value: string): number {
    const n = Number(value.replace(',', '.'));

    return Number.isFinite(n) ? n : 0;
}

export default function SalesIndex({ locations, catalog, paymentMethods, accounts, recent }: Props) {
    const [search, setSearch] = useState('');
    const [cart, setCart] = useState<CartLine[]>([]);
    const initialKey = useMemo(() => newIdempotencyKey(), []);

    const { data, setData, processing, errors, reset } = useForm({
        location_id: locations[0]?.id ?? '',
        transaction_date: today(),
        idempotency_key: initialKey,
        lines: [] as { product_unit_id: string; quantity: string; unit_price: string }[],
        payments: [] as {
            payment_method_id: string;
            account_id: string;
            amount: string;
            cash_received: string;
        }[],
    });

    // Baris pembayaran. Satu transaksi boleh memakai beberapa metode; alokasi
    // harus berjumlah tepat sama dengan total penjualan.
    const [paymentRows, setPaymentRows] = useState<PaymentLine[]>([emptyPaymentRow()]);

    const byId = useMemo(() => {
        const map = new Map<string, CatalogRow>();

        for (const row of catalog) {
            map.set(row.product_unit_id, row);
        }

        return map;
    }, [catalog]);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();

        if (q === '') {
            return catalog.slice(0, 50);
        }

        return catalog
            .filter((row) => row.sku.toLowerCase().includes(q) || row.name.toLowerCase().includes(q))
            .slice(0, 50);
    }, [catalog, search]);

    const total = cart.reduce((sum, line) => {
        const row = byId.get(line.product_unit_id);
        const qty = Number(line.quantity.replace(',', '.'));

        if (!row || !Number.isFinite(qty)) {
            return sum;
        }

        return sum + qty * Number(row.sale_price);
    }, 0);

    const methodById = useMemo(() => {
        const map = new Map<string, MethodRow>();

        for (const m of paymentMethods) {
            map.set(m.id, m);
        }

        return map;
    }, [paymentMethods]);

    // Alokasi total dan kembalian dihitung dari baris pembayaran: kembalian
    // hanya berasal dari tunai, dan hanya sebesar kelebihan uang diterima
    // atas alokasi tunai itu sendiri.
    const allocated = paymentRows.reduce((sum, row) => sum + rowNumber(row.amount), 0);
    const change = paymentRows.reduce((sum, row) => {
        const method = methodById.get(row.payment_method_id);

        if (!method?.is_cash) {
            return sum;
        }

        return sum + Math.max(rowNumber(row.cash_received) - rowNumber(row.amount), 0);
    }, 0);
    const remaining = total - allocated;

    const updatePayment = (index: number, patch: Partial<PaymentLine>) => {
        setPaymentRows((prev) => prev.map((row, i) => (i === index ? { ...row, ...patch } : row)));
    };

    const addPaymentRow = () => {
        setPaymentRows((prev) => [...prev, emptyPaymentRow()]);
    };

    const removePaymentRow = (index: number) => {
        setPaymentRows((prev) => (prev.length === 1 ? [emptyPaymentRow()] : prev.filter((_, i) => i !== index)));
    };

    const addToCart = (row: CatalogRow) => {
        setCart((prev) => {
            const existing = prev.find((l) => l.product_unit_id === row.product_unit_id);

            if (existing) {
                return prev.map((l) =>
                    l.product_unit_id === row.product_unit_id
                        ? { ...l, quantity: String(Number(l.quantity || '0') + 1) }
                        : l,
                );
            }

            return [...prev, { product_unit_id: row.product_unit_id, quantity: '1' }];
        });
    };

    const updateQty = (productUnitId: string, quantity: string) => {
        setCart((prev) => prev.map((l) => (l.product_unit_id === productUnitId ? { ...l, quantity } : l)));
    };

    const removeLine = (productUnitId: string) => {
        setCart((prev) => prev.filter((l) => l.product_unit_id !== productUnitId));
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing || cart.length === 0) {
            return;
        }

        const lines = cart.map((line) => ({
            product_unit_id: line.product_unit_id,
            quantity: line.quantity,
            // Harga dikirim untuk konfirmasi; backend menolak bila berbeda.
            unit_price: byId.get(line.product_unit_id)?.sale_price ?? '0',
        }));

        // Hanya baris yang terisi yang dikirim. Backend menghitung ulang
        // alokasi, memvalidasi total, dan menolak bila tidak cocok.
        const payments = paymentRows
            .filter((row) => row.payment_method_id !== '' && row.account_id !== '' && row.amount !== '')
            .map((row) => {
                const method = methodById.get(row.payment_method_id);
                const payload: {
                    payment_method_id: string;
                    account_id: string;
                    amount: string;
                    cash_received?: string;
                } = {
                    payment_method_id: row.payment_method_id,
                    account_id: row.account_id,
                    amount: rowNumber(row.amount).toFixed(4),
                };

                if (method?.is_cash) {
                    // Tunai selalu mengirim uang diterima; bila kosong, anggap
                    // uang pas sebesar alokasi.
                    const receivedValue = row.cash_received === '' ? rowNumber(row.amount) : rowNumber(row.cash_received);

                    payload.cash_received = receivedValue.toFixed(4);
                }

                return payload;
            });

        router.post(
            '/pos',
            { ...data, lines, payments, idempotency_key: data.idempotency_key },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCart([]);
                    setPaymentRows([emptyPaymentRow()]);
                    reset('lines', 'payments');
                    setData('idempotency_key', newIdempotencyKey());
                },
            },
        );
    };

    const errorFor = (key: string): string | undefined => (errors as Record<string, string>)[key];

    return (
        <>
            <Head title="Kasir" />

            <main className="mx-auto flex min-h-screen w-full max-w-6xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Kasir</h1>
                        <p className="text-sm text-muted-foreground">
                            Pilih barang, masukkan keranjang, lalu selesaikan pembayaran.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/pos/sales')}>
                            Histori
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

                <section className="space-y-3">
                    <label htmlFor="pos-search" className="text-sm font-medium">
                        Cari nama atau SKU
                    </label>
                    <input
                        id="pos-search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Ketik untuk mencari barang"
                        className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                    />

                    {filtered.length === 0 ? (
                        <p
                            id="pos-catalog-empty"
                            className="rounded-md border border-dashed px-4 py-6 text-center text-sm text-muted-foreground"
                        >
                            Tidak ada barang yang cocok.
                        </p>
                    ) : (
                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {filtered.map((row) => (
                                <button
                                    key={row.product_unit_id}
                                    type="button"
                                    onClick={() => addToCart(row)}
                                    className="rounded-md border p-3 text-left text-sm hover:bg-muted"
                                    data-testid={`catalog-${row.sku}`}
                                >
                                    <span className="block font-mono text-xs text-muted-foreground">{row.sku}</span>
                                    <span className="block font-medium">{row.name}</span>
                                    <span className="block text-muted-foreground">
                                        {row.unit} · {formatDecimal(row.sale_price, 4)}
                                    </span>
                                </button>
                            ))}
                        </div>
                    )}
                </section>

                <form onSubmit={submit} className="space-y-4">
                    <section className="space-y-3 rounded-md border p-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-lg font-medium">Keranjang</h2>
                            <span className="text-xs text-muted-foreground">
                                {cart.length} baris
                            </span>
                        </div>

                        {cart.length === 0 ? (
                            <p
                                id="pos-cart-empty"
                                className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
                            >
                                Keranjang kosong. Pilih barang di atas.
                            </p>
                        ) : (
                            <div className="overflow-x-auto rounded-md border">
                                <table id="pos-cart" className="w-full text-left text-sm">
                                    <thead className="bg-muted text-muted-foreground">
                                        <tr>
                                            <th className="px-3 py-2 font-medium">Barang</th>
                                            <th className="px-3 py-2 font-medium">Satuan</th>
                                            <th className="px-3 py-2 font-medium">Jumlah</th>
                                            <th className="px-3 py-2 text-right font-medium">Harga</th>
                                            <th className="px-3 py-2 text-right font-medium">Subtotal</th>
                                            <th className="px-3 py-2 font-medium">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {cart.map((line) => {
                                            const row = byId.get(line.product_unit_id);
                                            const qty = Number(line.quantity.replace(',', '.'));
                                            const subtotal =
                                                row && Number.isFinite(qty) ? qty * Number(row.sale_price) : 0;

                                            return (
                                                <tr key={line.product_unit_id} className="border-t">
                                                    <td className="px-3 py-2">
                                                        <span className="block font-mono text-xs text-muted-foreground">
                                                            {row?.sku}
                                                        </span>
                                                        {row?.name}
                                                    </td>
                                                    <td className="px-3 py-2">{row?.unit}</td>
                                                    <td className="px-3 py-2">
                                                        <input
                                                            aria-label={`jumlah ${row?.sku}`}
                                                            value={line.quantity}
                                                            onChange={(e) => updateQty(line.product_unit_id, e.target.value)}
                                                            inputMode="decimal"
                                                            className="h-8 w-20 rounded-md border bg-background px-2 text-sm"
                                                        />
                                                    </td>
                                                    <td className="px-3 py-2 text-right tabular-nums">
                                                        {formatDecimal(row?.sale_price ?? '0', 4)}
                                                    </td>
                                                    <td className="px-3 py-2 text-right tabular-nums">
                                                        {formatDecimal(subtotal.toFixed(4), 4)}
                                                    </td>
                                                    <td className="px-3 py-2">
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="ghost"
                                                            onClick={() => removeLine(line.product_unit_id)}
                                                        >
                                                            Hapus
                                                        </Button>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {errorFor('lines') ? <p className="text-sm text-destructive">{errorFor('lines')}</p> : null}
                    </section>

                    <section className="space-y-3 rounded-md border p-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-lg font-medium">Pembayaran</h2>
                            <Button type="button" variant="outline" size="sm" onClick={addPaymentRow}>
                                Tambah pembayaran
                            </Button>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="pos-location" className="text-sm font-medium">
                                Lokasi
                            </label>
                            <select
                                id="pos-location"
                                value={data.location_id}
                                onChange={(e) => setData('location_id', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm sm:w-72"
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

                        {paymentRows.map((row, index) => {
                            const method = methodById.get(row.payment_method_id);

                            return (
                                <div key={index} className="grid gap-3 rounded-md border border-dashed p-3 sm:grid-cols-5">
                                    <div className="space-y-1.5 sm:col-span-2">
                                        <label htmlFor={`pay-method-${index}`} className="text-sm font-medium">
                                            Metode
                                        </label>
                                        <select
                                            id={`pay-method-${index}`}
                                            value={row.payment_method_id}
                                            onChange={(e) => updatePayment(index, { payment_method_id: e.target.value })}
                                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                        >
                                            <option value="">Pilih metode</option>
                                            {paymentMethods.map((m) => (
                                                <option key={m.id} value={m.id}>
                                                    {m.name}
                                                </option>
                                            ))}
                                        </select>
                                        {errorFor(`payments.${index}.payment_method_id`) ? (
                                            <p className="text-sm text-destructive">
                                                {errorFor(`payments.${index}.payment_method_id`)}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label htmlFor={`pay-account-${index}`} className="text-sm font-medium">
                                            Akun
                                        </label>
                                        <select
                                            id={`pay-account-${index}`}
                                            value={row.account_id}
                                            onChange={(e) => updatePayment(index, { account_id: e.target.value })}
                                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                        >
                                            <option value="">Pilih akun</option>
                                            {accounts.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {a.code} — {a.name}
                                                </option>
                                            ))}
                                        </select>
                                        {errorFor(`payments.${index}.account_id`) ? (
                                            <p className="text-sm text-destructive">
                                                {errorFor(`payments.${index}.account_id`)}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label htmlFor={`pay-amount-${index}`} className="text-sm font-medium">
                                            Nominal
                                        </label>
                                        <input
                                            id={`pay-amount-${index}`}
                                            inputMode="decimal"
                                            value={row.amount}
                                            onChange={(e) => updatePayment(index, { amount: e.target.value })}
                                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                        />
                                        {errorFor(`payments.${index}.amount`) ? (
                                            <p className="text-sm text-destructive">
                                                {errorFor(`payments.${index}.amount`)}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-1.5">
                                        <label htmlFor={`pay-cash-${index}`} className="text-sm font-medium">
                                            Uang diterima
                                        </label>
                                        <input
                                            id={`pay-cash-${index}`}
                                            inputMode="decimal"
                                            value={row.cash_received}
                                            disabled={!method?.is_cash}
                                            onChange={(e) => updatePayment(index, { cash_received: e.target.value })}
                                            placeholder={method?.is_cash ? row.amount : '—'}
                                            className="h-9 w-full rounded-md border bg-background px-3 text-sm disabled:bg-muted disabled:text-muted-foreground"
                                        />
                                        {errorFor(`payments.${index}.cash_received`) ? (
                                            <p className="text-sm text-destructive">
                                                {errorFor(`payments.${index}.cash_received`)}
                                            </p>
                                        ) : null}
                                    </div>

                                    <div className="sm:col-span-5">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => removePaymentRow(index)}
                                        >
                                            Hapus pembayaran
                                        </Button>
                                    </div>
                                </div>
                            );
                        })}

                        {errorFor('payments') ? (
                            <p className="text-sm text-destructive">{errorFor('payments')}</p>
                        ) : null}
                        {paymentMethods.length === 0 ? (
                            <p id="pos-no-method" className="text-sm text-destructive">
                                Belum ada metode pembayaran aktif. Tambahkan dulu di master metode pembayaran.
                            </p>
                        ) : null}
                        {remaining !== 0 && allocated > 0 ? (
                            <p id="pos-payment-remaining" className="text-sm text-muted-foreground">
                                Selisih alokasi terhadap total: {formatDecimal(remaining.toFixed(4), 4)}
                            </p>
                        ) : null}
                    </section>

                    <section
                        id="pos-totals"
                        className="flex flex-wrap items-end justify-between gap-4 rounded-md border p-4"
                    >
                        <dl className="grid gap-1 text-sm">
                            <div className="flex gap-2 font-medium">
                                <dt>Total</dt>
                                <dd id="pos-total" className="tabular-nums">
                                    {formatDecimal(total.toFixed(4), 4)}
                                </dd>
                            </div>
                            <div className="flex gap-2">
                                <dt className="text-muted-foreground">Kembalian</dt>
                                <dd id="pos-change" className="tabular-nums">
                                    {formatDecimal((Number.isFinite(change) ? change : 0).toFixed(4), 4)}
                                </dd>
                            </div>
                        </dl>

                        <Button id="pos-submit" type="submit" disabled={processing || cart.length === 0}>
                            {processing ? 'Menyimpan…' : 'Selesaikan pembayaran'}
                        </Button>
                    </section>
                </form>

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Penjualan terakhir</h2>

                    {recent.length === 0 ? (
                        <p className="rounded-md border border-dashed px-4 py-6 text-center text-sm text-muted-foreground">
                            Belum ada penjualan.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Nomor</th>
                                        <th className="px-3 py-2 font-medium">Tanggal</th>
                                        <th className="px-3 py-2 text-right font-medium">Total</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {recent.map((row) => (
                                        <tr key={row.id} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{row.document_number}</td>
                                            <td className="px-3 py-2">{row.transaction_date}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(row.total_amount, 4)}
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
                </section>
            </main>
        </>
    );
}