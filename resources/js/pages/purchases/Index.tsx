import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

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
                    <Alert id="purchase-summary" variant="success" className="space-y-1 p-4">
                        <AlertTitle className="text-base font-semibold">
                            Pembelian berhasil — {summary.document_number}
                        </AlertTitle>
                        <AlertDescription>
                            {summary.item_count} baris · subtotal {formatDecimal(summary.gross_amount, 4)} · ongkir{' '}
                            {formatDecimal(summary.shipping_cost, 4)} · total{' '}
                            <strong className="tabular-nums">{formatDecimal(summary.total_amount, 4)}</strong>
                        </AlertDescription>
                    </Alert>
                ) : null}

                <form onSubmit={submit} className="space-y-6" noValidate>
                    <section className="grid gap-4 rounded-lg border border-border bg-card p-4 sm:grid-cols-3">
                        <div className="space-y-1.5">
                            <Label htmlFor="buy-location">Lokasi</Label>
                            <NativeSelect
                                id="buy-location"
                                value={data.location_id}
                                onChange={(e) => setData('location_id', e.target.value)}
                                aria-invalid={errorFor('location_id') ? true : undefined}
                                aria-describedby={errorFor('location_id') ? 'buy-location-error' : undefined}
                            >
                                {locations.map((l) => (
                                    <option key={l.id} value={l.id}>
                                        {l.code} — {l.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <FieldError id="buy-location-error" message={errorFor('location_id')} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="buy-supplier">Pemasok</Label>
                            <NativeSelect
                                id="buy-supplier"
                                value={data.supplier_id}
                                onChange={(e) => setData('supplier_id', e.target.value)}
                                aria-invalid={errorFor('supplier_id') ? true : undefined}
                                aria-describedby={errorFor('supplier_id') ? 'buy-supplier-error' : undefined}
                            >
                                <option value="">Pilih pemasok</option>
                                {suppliers.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.code} — {s.name}
                                    </option>
                                ))}
                            </NativeSelect>
                            <FieldError id="buy-supplier-error" message={errorFor('supplier_id')} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="buy-account">Akun kas/bank</Label>
                            <NativeSelect
                                id="buy-account"
                                value={data.account_id}
                                onChange={(e) => setData('account_id', e.target.value)}
                                aria-invalid={errorFor('account_id') ? true : undefined}
                                aria-describedby={errorFor('account_id') ? 'buy-account-error' : undefined}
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
                            </NativeSelect>
                            <FieldError id="buy-account-error" message={errorFor('account_id')} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="buy-date">Tanggal transaksi</Label>
                            <Input
                                id="buy-date"
                                type="date"
                                value={data.transaction_date}
                                onChange={(e) => setData('transaction_date', e.target.value)}
                                aria-invalid={errorFor('transaction_date') ? true : undefined}
                                aria-describedby={errorFor('transaction_date') ? 'buy-date-error' : undefined}
                            />
                            <FieldError id="buy-date-error" message={errorFor('transaction_date')} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="buy-shipping">Ongkir (opsional)</Label>
                            <Input
                                id="buy-shipping"
                                inputMode="decimal"
                                value={data.shipping_cost}
                                onChange={(e) => setData('shipping_cost', e.target.value)}
                                aria-invalid={errorFor('shipping_cost') ? true : undefined}
                                aria-describedby={errorFor('shipping_cost') ? 'buy-shipping-error' : undefined}
                                className="tabular-nums"
                            />
                            <FieldError id="buy-shipping-error" message={errorFor('shipping_cost')} />
                        </div>

                        <div className="space-y-1.5">
                            <Label htmlFor="buy-notes">Catatan</Label>
                            <Input
                                id="buy-notes"
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                            />
                        </div>
                    </section>

                    <section className="space-y-3 rounded-lg border border-border bg-card p-4">
                        <div className="flex items-center justify-between">
                            <h2 className="text-lg font-semibold">Baris barang</h2>
                            <Button type="button" variant="outline" size="sm" onClick={addLine}>
                                Tambah baris
                            </Button>
                        </div>

                        {data.lines.map((line, index) => {
                            const unitErr = errorFor(`lines.${index}.product_unit_id`);
                            const qtyErr = errorFor(`lines.${index}.quantity`);
                            const priceErr = errorFor(`lines.${index}.unit_price`);

                            return (
                                <div key={index} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                    <div className="space-y-1.5 sm:col-span-2">
                                        <Label htmlFor={`line-unit-${index}`}>Produk — satuan</Label>
                                        <NativeSelect
                                            id={`line-unit-${index}`}
                                            value={line.product_unit_id}
                                            onChange={(e) => updateLine(index, { product_unit_id: e.target.value })}
                                            aria-invalid={unitErr ? true : undefined}
                                            aria-describedby={unitErr ? `line-unit-${index}-error` : undefined}
                                        >
                                            <option value="">Pilih produk</option>
                                            {productUnits.map((pu) => (
                                                <option key={pu.id} value={pu.id}>
                                                    {pu.label}
                                                </option>
                                            ))}
                                        </NativeSelect>
                                        <FieldError id={`line-unit-${index}-error`} message={unitErr} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor={`line-qty-${index}`}>Kuantitas</Label>
                                        <Input
                                            id={`line-qty-${index}`}
                                            inputMode="decimal"
                                            value={line.quantity}
                                            onChange={(e) => updateLine(index, { quantity: e.target.value })}
                                            aria-invalid={qtyErr ? true : undefined}
                                            aria-describedby={qtyErr ? `line-qty-${index}-error` : undefined}
                                            className="tabular-nums"
                                        />
                                        <FieldError id={`line-qty-${index}-error`} message={qtyErr} />
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor={`line-price-${index}`}>Harga beli / satuan</Label>
                                        <Input
                                            id={`line-price-${index}`}
                                            inputMode="decimal"
                                            value={line.unit_price}
                                            onChange={(e) => updateLine(index, { unit_price: e.target.value })}
                                            aria-invalid={priceErr ? true : undefined}
                                            aria-describedby={priceErr ? `line-price-${index}-error` : undefined}
                                            className="tabular-nums"
                                        />
                                        <FieldError id={`line-price-${index}-error`} message={priceErr} />
                                    </div>

                                    <div className="sm:col-span-2 lg:col-span-4">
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
                            );
                        })}

                        <FieldError id="purchase-lines-error" message={errorFor('lines')} />
                    </section>

                    <section id="purchase-totals" className="flex flex-wrap items-end justify-between gap-4 rounded-lg border border-border bg-card p-4">
                        <dl className="grid gap-1 text-sm">
                            <div className="flex gap-2">
                                <dt className="text-muted-foreground">Subtotal (preview)</dt>
                                <dd className="tabular-nums">{formatDecimal(previewGross.toFixed(4), 4)}</dd>
                            </div>
                            <div className="flex gap-2">
                                <dt className="text-muted-foreground">Ongkir</dt>
                                <dd className="tabular-nums">{formatDecimal(previewShipping.toFixed(4), 4)}</dd>
                            </div>
                            <div className="flex gap-2 font-semibold">
                                <dt>Total (preview)</dt>
                                <dd className="tabular-nums">{formatDecimal(previewTotal.toFixed(4), 4)}</dd>
                            </div>
                        </dl>

                        <Button id="purchase-submit" type="submit" loading={processing}>
                            {processing ? 'Menyimpan…' : 'Simpan pembelian'}
                        </Button>
                    </section>
                </form>

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Pembelian terakhir</h2>

                    {recent.length === 0 ? (
                        <EmptyState id="purchase-empty" title="Belum ada pembelian." />
                    ) : (
                        <Table id="purchase-table">
                            <TableHeader>
                                <tr>
                                    <TableHead>Nomor</TableHead>
                                    <TableHead>Tanggal</TableHead>
                                    <TableHead numeric>Subtotal</TableHead>
                                    <TableHead numeric>Ongkir</TableHead>
                                    <TableHead numeric>Total</TableHead>
                                </tr>
                            </TableHeader>
                            <TableBody>
                                {recent.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-mono text-xs">{row.document_number}</TableCell>
                                        <TableCell className="tabular-nums">{row.transaction_date}</TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(row.gross_amount, 4)}
                                        </TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(row.shipping_cost, 4)}
                                        </TableCell>
                                        <TableCell numeric>
                                            {formatDecimal(row.total_amount, 4)}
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
