import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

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
            return catalog;
        }

        return catalog.filter(
            (row) => row.name.toLowerCase().includes(q) || row.sku.toLowerCase().includes(q),
        );
    }, [catalog, search]);

    const methodById = useMemo(() => {
        const map = new Map<string, MethodRow>();

        for (const method of paymentMethods) {
            map.set(method.id, method);
        }

        return map;
    }, [paymentMethods]);

    // Preview saja: nilai resmi dihitung ulang di backend saat posting.
    const total = cart.reduce((sum, line) => {
        const row = byId.get(line.product_unit_id);
        const qty = Number(line.quantity.replace(',', '.'));
        const price = row ? Number(row.sale_price) : 0;

        if (!Number.isFinite(qty) || !Number.isFinite(price)) {
            return sum;
        }

        return sum + qty * price;
    }, 0);

    const allocated = paymentRows.reduce((sum, row) => sum + rowNumber(row.amount), 0);
    const remaining = total - allocated;

    const change = paymentRows.reduce((sum, row) => {
        const method = methodById.get(row.payment_method_id);

        if (!method?.is_cash) {
            return sum;
        }

        const amount = rowNumber(row.amount);
        const received = row.cash_received === '' ? amount : rowNumber(row.cash_received);

        return sum + Math.max(0, received - amount);
    }, 0);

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
                    <div className="space-y-1.5">
                        <Label htmlFor="pos-search">Cari nama atau SKU</Label>
                        <Input
                            id="pos-search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Ketik untuk mencari barang"
                        />
                    </div>

                    {filtered.length === 0 ? (
                        <EmptyState
                            id="pos-catalog-empty"
                            title="Tidak ada barang yang cocok."
                            className="py-6"
                        />
                    ) : (
                        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            {filtered.map((row) => (
                                <button
                                    key={row.product_unit_id}
                                    type="button"
                                    onClick={() => addToCart(row)}
                                    className="rounded-lg border border-border bg-card p-3 text-left text-sm transition-colors duration-150 ease-out outline-none hover:border-strong hover:bg-muted/70 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                    data-testid={`catalog-${row.sku}`}
                                >
                                    <span className="block font-mono text-xs text-muted-foreground">{row.sku}</span>
                                    <span className="block font-medium text-foreground">{row.name}</span>
                                    <span className="block tabular-nums text-text-secondary">
                                        {row.unit} · {formatDecimal(row.sale_price, 4)}
                                    </span>
                                </button>
                            ))}
                        </div>
                    )}
                </section>

                <form onSubmit={submit} className="space-y-4">
                    <section className="space-y-3 rounded-lg border border-border bg-card p-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-lg font-semibold">Keranjang</h2>
                            <span className="text-xs tabular-nums text-muted-foreground">
                                {cart.length} baris
                            </span>
                        </div>

                        {cart.length === 0 ? (
                            <EmptyState
                                id="pos-cart-empty"
                                title="Keranjang kosong. Pilih barang di atas."
                            />
                        ) : (
                            <Table id="pos-cart">
                                <TableHeader>
                                    <tr>
                                        <TableHead>Barang</TableHead>
                                        <TableHead>Satuan</TableHead>
                                        <TableHead>Jumlah</TableHead>
                                        <TableHead numeric>Harga</TableHead>
                                        <TableHead numeric>Subtotal</TableHead>
                                        <TableHead>Aksi</TableHead>
                                    </tr>
                                </TableHeader>
                                <TableBody>
                                    {cart.map((line) => {
                                        const row = byId.get(line.product_unit_id);
                                        const qty = Number(line.quantity.replace(',', '.'));
                                        const subtotal =
                                            row && Number.isFinite(qty) ? qty * Number(row.sale_price) : 0;

                                        return (
                                            <TableRow key={line.product_unit_id}>
                                                <TableCell>
                                                    <span className="block font-mono text-xs text-muted-foreground">
                                                        {row?.sku}
                                                    </span>
                                                    {row?.name}
                                                </TableCell>
                                                <TableCell>{row?.unit}</TableCell>
                                                <TableCell>
                                                    <Input
                                                        inputSize="sm"
                                                        aria-label={`jumlah ${row?.sku}`}
                                                        value={line.quantity}
                                                        onChange={(e) => updateQty(line.product_unit_id, e.target.value)}
                                                        inputMode="decimal"
                                                        className="w-20 text-right tabular-nums"
                                                    />
                                                </TableCell>
                                                <TableCell numeric>
                                                    {formatDecimal(row?.sale_price ?? '0', 4)}
                                                </TableCell>
                                                <TableCell numeric>
                                                    {formatDecimal(subtotal.toFixed(4), 4)}
                                                </TableCell>
                                                <TableCell>
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => removeLine(line.product_unit_id)}
                                                    >
                                                        Hapus
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        )}

                        <FieldError id="pos-lines-error" message={errorFor('lines')} />
                    </section>

                    <section className="space-y-3 rounded-lg border border-border bg-card p-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-lg font-semibold">Pembayaran</h2>
                            <Button type="button" variant="outline" size="sm" onClick={addPaymentRow}>
                                Tambah pembayaran
                            </Button>
                        </div>

                        <div className="space-y-1.5 sm:max-w-xs">
                            <Label htmlFor="pos-location">Lokasi</Label>
                            <NativeSelect
                                id="pos-location"
                                value={data.location_id}
                                onChange={(e) => setData('location_id', e.target.value)}
                                aria-invalid={errorFor('location_id') ? true : undefined}
                                aria-describedby={errorFor('location_id') ? 'pos-location-error' : undefined}
                            >
                                {locations.map((l) => (
                                    <option key={l.id} value={l.id}>
                                        {l.code} — {l.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <FieldError id="pos-location-error" message={errorFor('location_id')} />
                        </div>

                        {paymentRows.map((row, index) => {
                            const method = methodById.get(row.payment_method_id);
                            const methodErr = errorFor(`payments.${index}.payment_method_id`);
                            const accountErr = errorFor(`payments.${index}.account_id`);
                            const amountErr = errorFor(`payments.${index}.amount`);
                            const cashErr = errorFor(`payments.${index}.cash_received`);

                            return (
                                <div
                                    key={index}
                                    className="grid gap-3 rounded-lg border border-dashed border-border bg-surface-subtle/40 p-3 sm:grid-cols-2 lg:grid-cols-5"
                                >
                                    <div className="space-y-1.5 sm:col-span-2">
                                        <Label htmlFor={`pay-method-${index}`}>Metode</Label>
                                        <NativeSelect
                                            id={`pay-method-${index}`}
                                            value={row.payment_method_id}
                                            onChange={(e) => updatePayment(index, { payment_method_id: e.target.value })}
                                            aria-invalid={methodErr ? true : undefined}
                                            aria-describedby={methodErr ? `pay-method-${index}-error` : undefined}
                                        >
                                            <option value="">Pilih metode</option>
                                            {paymentMethods.map((m) => (
                                                <option key={m.id} value={m.id}>
                                                    {m.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <FieldError id={`pay-method-${index}-error`} message={methodErr} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor={`pay-account-${index}`}>Akun</Label>
                                        <NativeSelect
                                            id={`pay-account-${index}`}
                                            value={row.account_id}
                                            onChange={(e) => updatePayment(index, { account_id: e.target.value })}
                                            aria-invalid={accountErr ? true : undefined}
                                            aria-describedby={accountErr ? `pay-account-${index}-error` : undefined}
                                        >
                                            <option value="">Pilih akun</option>
                                            {accounts.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {a.code} — {a.name}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <FieldError id={`pay-account-${index}-error`} message={accountErr} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor={`pay-amount-${index}`}>Nominal</Label>
                                        <Input
                                            id={`pay-amount-${index}`}
                                            inputMode="decimal"
                                            value={row.amount}
                                            onChange={(e) => updatePayment(index, { amount: e.target.value })}
                                            aria-invalid={amountErr ? true : undefined}
                                            aria-describedby={amountErr ? `pay-amount-${index}-error` : undefined}
                                            className="text-right tabular-nums"
                                        />
                                        <FieldError id={`pay-amount-${index}-error`} message={amountErr} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor={`pay-cash-${index}`}>Uang diterima</Label>
                                        <Input
                                            id={`pay-cash-${index}`}
                                            inputMode="decimal"
                                            value={row.cash_received}
                                            disabled={!method?.is_cash}
                                            onChange={(e) => updatePayment(index, { cash_received: e.target.value })}
                                            placeholder={method?.is_cash ? row.amount : '—'}
                                            aria-invalid={cashErr ? true : undefined}
                                            aria-describedby={cashErr ? `pay-cash-${index}-error` : undefined}
                                            className="text-right tabular-nums"
                                        />
                                        <FieldError id={`pay-cash-${index}-error`} message={cashErr} />
                                    </div>

                                    <div className="sm:col-span-2 lg:col-span-5">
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

                        <FieldError id="pos-payments-error" message={errorFor('payments')} />
                        {paymentMethods.length === 0 ? (
                            <Alert id="pos-no-method" variant="destructive">
                                Belum ada metode pembayaran aktif. Tambahkan dulu di master metode pembayaran.
                            </Alert>
                        ) : null}
                        {remaining !== 0 && allocated > 0 ? (
                            <Alert id="pos-payment-remaining" variant="warning">
                                Selisih alokasi terhadap total: <span className="tabular-nums font-medium">{formatDecimal(remaining.toFixed(4), 4)}</span>
                            </Alert>
                        ) : null}
                    </section>

                    <section
                        id="pos-totals"
                        className="flex flex-wrap items-end justify-between gap-4 rounded-lg border border-border bg-card p-4"
                    >
                        <dl className="grid gap-1 text-sm">
                            <div className="flex items-baseline gap-3">
                                <dt className="font-medium text-text-secondary">Total</dt>
                                <dd id="pos-total" className="text-[1.75rem] leading-8 font-bold tracking-[-0.025em] tabular-nums text-foreground">
                                    {formatDecimal(total.toFixed(4), 4)}
                                </dd>
                            </div>
                            <div className="flex items-baseline gap-3">
                                <dt className="text-muted-foreground">Kembalian</dt>
                                <dd id="pos-change" className="text-base font-semibold tabular-nums text-success-text">
                                    {formatDecimal((Number.isFinite(change) ? change : 0).toFixed(4), 4)}
                                </dd>
                            </div>
                        </dl>

                        <Button
                            id="pos-submit"
                            type="submit"
                            size="lg"
                            loading={processing}
                            disabled={cart.length === 0}
                        >
                            {processing ? 'Menyimpan…' : 'Selesaikan pembayaran'}
                        </Button>
                    </section>
                </form>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Penjualan terakhir</h2>

                    {recent.length === 0 ? (
                        <EmptyState title="Belum ada penjualan." className="py-6" />
                    ) : (
                        <Table>
                            <TableHeader>
                                <tr>
                                    <TableHead>Nomor</TableHead>
                                    <TableHead>Tanggal</TableHead>
                                    <TableHead numeric>Total</TableHead>
                                    <TableHead>Aksi</TableHead>
                                </tr>
                            </TableHeader>
                            <TableBody>
                                {recent.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-mono text-xs">{row.document_number}</TableCell>
                                        <TableCell className="tabular-nums">{row.transaction_date}</TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(row.total_amount, 4)}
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
                </section>
            </main>
        </>
    );
}
