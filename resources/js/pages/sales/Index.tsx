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

export default function SalesIndex({ locations, catalog, paymentMethods, accounts, recent }: Props) {
    const [search, setSearch] = useState('');
    const [cart, setCart] = useState<CartLine[]>([]);
    const initialKey = useMemo(() => newIdempotencyKey(), []);

    const cashMethod = paymentMethods.find((m) => m.is_cash);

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

    // Pembayaran tunggal tunai: cukup isi diterima dan kembalian otomatis.
    const [cashAccountId, setCashAccountId] = useState(accounts[0]?.id ?? '');
    const [cashReceived, setCashReceived] = useState('');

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

    const received = Number(cashReceived.replace(',', '.'));
    const change = Number.isFinite(received) ? received - total : 0;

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

        const payments =
            cashMethod && cashAccountId
                ? [
                      {
                          payment_method_id: cashMethod.id,
                          account_id: cashAccountId,
                          amount: total.toFixed(4),
                          cash_received: (Number.isFinite(received) ? received : total).toFixed(4),
                      },
                  ]
                : [];

        router.post(
            '/pos',
            { ...data, lines, payments, idempotency_key: data.idempotency_key },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setCart([]);
                    setCashReceived('');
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

                    <section className="grid gap-4 rounded-md border p-4 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <label htmlFor="pos-location" className="text-sm font-medium">
                                Lokasi
                            </label>
                            <select
                                id="pos-location"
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
                            <label htmlFor="pos-account" className="text-sm font-medium">
                                Akun penerimaan
                            </label>
                            <select
                                id="pos-account"
                                value={cashAccountId}
                                onChange={(e) => setCashAccountId(e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            >
                                {accounts.map((a) => (
                                    <option key={a.id} value={a.id}>
                                        {a.code} — {a.name}
                                    </option>
                                ))}
                            </select>
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="pos-cash" className="text-sm font-medium">
                                Uang diterima
                            </label>
                            <input
                                id="pos-cash"
                                value={cashReceived}
                                onChange={(e) => setCashReceived(e.target.value)}
                                inputMode="decimal"
                                placeholder={total.toFixed(0)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            />
                            {errorFor('payments') ? (
                                <p className="text-sm text-destructive">{errorFor('payments')}</p>
                            ) : null}
                            {!cashMethod ? (
                                <p id="pos-no-cash-method" className="text-sm text-destructive">
                                    Belum ada metode pembayaran tunai aktif. Tambahkan dulu di master metode pembayaran.
                                </p>
                            ) : null}
                        </div>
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
