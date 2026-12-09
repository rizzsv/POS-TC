import { Head, router, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useMemo, useRef, useState } from 'react';
import { useFocusFirstInvalid } from '@/components/master-data/edit-dialog';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { AppShell } from '@/layouts/app-shell';
import {
    caretPositionAfterMoneyFormat,
    DECIMAL_SCALES,
    formatDecimalString,
    formatMoneyInput,
    formatMoneyPlain,
    formatMoneyScaled,
    formatQtyScaled,
    multiplyDecimals,
    parseDecimalToScaled,
    parseMoney,
    parseMoneyInput,
    parseQty,
} from '@/lib/decimal';

type CatalogRow = {
    product_unit_id: string;
    product_id?: string;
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
    stockByLocation?: Record<string, Record<string, string>>;
    paymentMethods: MethodRow[];
    accounts: AccountRow[];
    recent: RecentRow[];
};

type CartLine = { product_unit_id: string; quantity: string };

type PaymentLine = {
    payment_method_id: string;
    account_id: string;
    amount: string;
    cash_received: string;
    manualAmount?: boolean;
};

type IdempotencyLookupResponse =
    | { found: false; status: 'not_found' }
    | {
          found: true;
          status: 'completed';
          sale: {
              id: string;
              document_number: string;
              transaction_date: string;
              total_amount: string;
              change_amount: string;
              receipt_url: string;
          };
      };

function today(): string {
    const now = new Date();
    const month = `${now.getMonth() + 1}`.padStart(2, '0');
    const day = `${now.getDate()}`.padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

function newIdempotencyKey(): string {
    return `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

const EMPTY_ERRORS: Record<string, string> = {};

function emptyPaymentRow(amount = '', manualAmount = false, paymentMethodId = ''): PaymentLine {
    return {
        payment_method_id: paymentMethodId,
        account_id: '',
        amount,
        cash_received: '',
        manualAmount,
    };
}

function formatRupiahScaled(scaled: bigint): string {
    return `Rp${formatMoneyScaled(scaled)}`;
}

function normalizeNumericInput(raw: string): string {
    return raw.trim().replace(',', '.');
}

export default function SalesIndex({
    locations,
    catalog,
    stockByLocation,
    paymentMethods,
    accounts,
    recent,
}: Props) {
    const errors = usePage<{ errors?: Record<string, string> }>().props.errors ?? EMPTY_ERRORS;
    const defaultCashMethodId = useMemo(
        () => paymentMethods.find((m) => m.is_cash)?.id ?? '',
        [paymentMethods],
    );

    const [locationId, setLocationId] = useState(locations[0]?.id ?? '');
    const [transactionDate] = useState(() => today());
    const [idempotencyKey, setIdempotencyKey] = useState(() => newIdempotencyKey());
    const [search, setSearch] = useState('');
    const [cart, setCart] = useState<CartLine[]>([]);
    const [paymentRows, setPaymentRows] = useState<PaymentLine[]>(() => [
        emptyPaymentRow('', false, paymentMethods.find((m) => m.is_cash)?.id ?? ''),
    ]);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [uncertainMessage, setUncertainMessage] = useState<string | null>(null);
    const [checkingStatus, setCheckingStatus] = useState(false);

    const activeSubmitRef = useRef(false);
    const formRef = useFocusFirstInvalid(errors, submitting);

    const markCheckoutUncertain = () => {
        activeSubmitRef.current = false;
        setSubmitting(false);
        setConfirmOpen(false);
        setUncertainMessage(
            'Hasil checkout belum pasti karena gangguan jaringan atau timeout. Keranjang dipertahankan. Periksa status transaksi terlebih dahulu sebelum mencoba ulang.',
        );
    };

    const byId = useMemo(() => {
        const map = new Map<string, CatalogRow>();
        for (const row of catalog) {
            map.set(row.product_unit_id, row);
        }
        return map;
    }, [catalog]);

    const methodById = useMemo(() => {
        const map = new Map<string, MethodRow>();
        for (const method of paymentMethods) {
            map.set(method.id, method);
        }
        return map;
    }, [paymentMethods]);

    const locationStock = useMemo(() => stockByLocation?.[locationId] ?? null, [stockByLocation, locationId]);

    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (q === '') {
            return catalog;
        }
        return catalog.filter(
            (row) =>
                row.name.toLowerCase().includes(q) ||
                row.sku.toLowerCase().includes(q) ||
                row.unit.toLowerCase().includes(q),
        );
    }, [catalog, search]);

    const comboboxOptions = useMemo(
        () =>
            catalog.map((row) => {
                const stockStr = row.product_id && locationStock ? (locationStock[row.product_id] ?? '0') : null;
                const stockLabel =
                    stockStr !== null ? ` · Stok ${formatDecimalString(stockStr, 6)}` : '';

                return {
                    value: row.product_unit_id,
                    label: `${row.sku} — ${row.name} (${row.unit} · ${formatDecimalString(row.sale_price, 4)}${stockLabel})`,
                    keywords: `${row.sku} ${row.name} ${row.unit}`,
                };
            }),
        [catalog, locationStock],
    );

    // Kebutuhan kuantitas dasar per produk di seluruh baris keranjang (BigInt, tanpa float).
    const neededBaseByProduct = useMemo(() => {
        const totals = new Map<string, bigint>();
        for (const line of cart) {
            const row = byId.get(line.product_unit_id);
            if (!row?.product_id) continue;
            const baseNeeded = multiplyDecimals(line.quantity, row.conversion_factor, DECIMAL_SCALES.QTY);
            totals.set(row.product_id, (totals.get(row.product_id) ?? 0n) + baseNeeded);
        }
        return totals;
    }, [cart, byId]);

    // Preview subtotal, total, alokasi, selisih, dan kembalian berbasis BigInt (tanpa float).
    const totalScaled = useMemo(() => {
        let sum = 0n;
        for (const line of cart) {
            const row = byId.get(line.product_unit_id);
            if (!row) continue;
            sum += multiplyDecimals(line.quantity, row.sale_price, DECIMAL_SCALES.MONEY);
        }
        return sum;
    }, [cart, byId]);

    const allocatedScaled = useMemo(() => {
        let sum = 0n;
        for (const row of paymentRows) {
            sum += parseMoney(row.amount);
        }
        return sum;
    }, [paymentRows]);

    const remainingScaled = totalScaled - allocatedScaled;

    const cashSummary = useMemo(() => {
        let hasCashRow = false;
        let hasExplicitCashInput = false;
        let cashAllocated = 0n;
        let cashReceived = 0n;
        let cashShortage = 0n;
        let change = 0n;
        const rowShortages: bigint[] = [];

        for (const row of paymentRows) {
            const method = methodById.get(row.payment_method_id);
            if (!method?.is_cash) {
                rowShortages.push(0n);
                continue;
            }
            hasCashRow = true;
            const amount = parseMoney(row.amount);
            const hasInput = row.cash_received.trim() !== '';
            if (hasInput) {
                hasExplicitCashInput = true;
            }
            const received = hasInput ? parseMoney(row.cash_received) : amount;
            const shortage = hasInput && received < amount ? amount - received : 0n;
            const rowChange = received > amount ? received - amount : 0n;

            cashAllocated += amount;
            cashReceived += received;
            cashShortage += shortage;
            change += rowChange;
            rowShortages.push(shortage);
        }

        return {
            hasCashRow,
            hasExplicitCashInput,
            cashAllocated,
            cashReceived,
            cashShortage,
            change,
            rowShortages,
        };
    }, [paymentRows, methodById]);

    const changeScaled = cashSummary.change;
    const isCashInsufficient = cashSummary.cashShortage > 0n;

    const computeCartTotal = (lines: CartLine[]): bigint => {
        let sum = 0n;
        for (const line of lines) {
            const row = byId.get(line.product_unit_id);
            if (!row) continue;
            sum += multiplyDecimals(line.quantity, row.sale_price, DECIMAL_SCALES.MONEY);
        }
        return sum;
    };

    const syncPaymentsToTotal = (nextTotal: bigint) => {
        setPaymentRows((prev) => {
            if (prev.length === 0) {
                return [
                    emptyPaymentRow(nextTotal > 0n ? formatMoneyPlain(nextTotal) : '', false, defaultCashMethodId),
                ];
            }

            // Satu metode pembayaran: nominal otomatis mengikuti total keranjang.
            // Input cash_received yang sudah diketik kasir dipertahankan (tidak ditimpa).
            if (prev.length === 1) {
                const first = prev[0];
                if (!first) {
                    return [
                        emptyPaymentRow(
                            nextTotal > 0n ? formatMoneyPlain(nextTotal) : '',
                            false,
                            defaultCashMethodId,
                        ),
                    ];
                }
                return [
                    {
                        ...first,
                        amount: nextTotal > 0n ? formatMoneyPlain(nextTotal) : '',
                        manualAmount: false,
                    },
                ];
            }

            // Split payment: jangan menimpa nominal yang sudah diinput pengguna;
            // hanya perbarui baris otomatis / kosong mengikuti sisa tagihan.
            let manualSum = 0n;
            for (const row of prev) {
                if (row.manualAmount && row.amount !== '') {
                    manualSum += parseMoney(row.amount);
                }
            }

            const targetIndex = prev.findIndex((row) => !row.manualAmount || row.amount === '');
            if (targetIndex === -1) {
                return prev;
            }

            const remaining = nextTotal - manualSum;
            return prev.map((row, idx) =>
                idx === targetIndex
                    ? {
                          ...row,
                          amount: remaining > 0n ? formatMoneyPlain(remaining) : '',
                          manualAmount: false,
                      }
                    : row,
            );
        });
    };

    const addToCart = (row: CatalogRow) => {
        if (submitting) return;
        setUncertainMessage(null);
        const existing = cart.find((line) => line.product_unit_id === row.product_unit_id);
        const nextCart = existing
            ? cart.map((line) => {
                  if (line.product_unit_id !== row.product_unit_id) return line;
                  const currentQty = parseDecimalToScaled(line.quantity, DECIMAL_SCALES.QTY) ?? 0n;
                  const nextQty = currentQty + 1_000_000n;
                  return { ...line, quantity: formatQtyScaled(nextQty).replace(/\./g, '').replace(',', '.') };
              })
            : [...cart, { product_unit_id: row.product_unit_id, quantity: '1' }];

        setCart(nextCart);
        syncPaymentsToTotal(computeCartTotal(nextCart));
    };

    const updateQty = (productUnitId: string, quantity: string) => {
        if (submitting) return;
        setUncertainMessage(null);
        const nextCart = cart.map((line) => (line.product_unit_id === productUnitId ? { ...line, quantity } : line));
        setCart(nextCart);
        syncPaymentsToTotal(computeCartTotal(nextCart));
    };

    const removeLine = (productUnitId: string) => {
        if (submitting) return;
        setUncertainMessage(null);
        const nextCart = cart.filter((line) => line.product_unit_id !== productUnitId);
        setCart(nextCart);
        syncPaymentsToTotal(computeCartTotal(nextCart));
    };

    const updatePayment = (index: number, patch: Partial<PaymentLine>) => {
        if (submitting) return;
        setUncertainMessage(null);
        setPaymentRows((prev) => prev.map((row, i) => (i === index ? { ...row, ...patch } : row)));
    };

    const handleMoneyFieldChange = (
        index: number,
        field: 'amount' | 'cash_received',
        inputEl: HTMLInputElement,
    ) => {
        const typedValue = inputEl.value;
        const typedCaret = inputEl.selectionStart ?? typedValue.length;
        const raw = parseMoneyInput(typedValue);
        const formatted = formatMoneyInput(raw);
        const nextCaret = caretPositionAfterMoneyFormat(typedValue, typedCaret, formatted);

        if (field === 'amount') {
            updatePayment(index, { amount: raw, manualAmount: raw !== '' });
        } else {
            updatePayment(index, { cash_received: raw });
        }

        requestAnimationFrame(() => {
            if (document.activeElement === inputEl) {
                inputEl.setSelectionRange(nextCaret, nextCaret);
            }
        });
    };

    const addPaymentRow = () => {
        if (submitting) return;
        const nextAmount = remainingScaled > 0n ? formatMoneyPlain(remainingScaled) : '';
        setPaymentRows((prev) => [
            ...prev.map((row) => (row.amount !== '' ? { ...row, manualAmount: true } : row)),
            emptyPaymentRow(nextAmount, false),
        ]);
    };

    const removePaymentRow = (index: number) => {
        if (submitting) return;
        setPaymentRows((prev) => {
            const next =
                prev.length === 1
                    ? [emptyPaymentRow('', false, defaultCashMethodId)]
                    : prev.filter((_, i) => i !== index);
            if (next.length === 1) {
                const only = next[0];
                if (!only) {
                    return [
                        emptyPaymentRow(
                            totalScaled > 0n ? formatMoneyPlain(totalScaled) : '',
                            false,
                            defaultCashMethodId,
                        ),
                    ];
                }
                return [
                    {
                        ...only,
                        amount: totalScaled > 0n ? formatMoneyPlain(totalScaled) : '',
                        manualAmount: false,
                    },
                ];
            }
            return next;
        });
    };

    const fillRemaining = (index: number) => {
        if (submitting || remainingScaled <= 0n) return;
        const current = parseMoney(paymentRows[index]?.amount ?? '');
        const nextAmount = current + remainingScaled;
        updatePayment(index, { amount: formatMoneyPlain(nextAmount), manualAmount: true });
    };

    const buildPayload = () => {
        const lines = cart.map((line) => {
            const row = byId.get(line.product_unit_id);
            return {
                product_unit_id: line.product_unit_id,
                quantity: normalizeNumericInput(line.quantity),
                unit_price: row?.sale_price ?? '0',
            };
        });

        const payments = paymentRows
            .filter((row) => row.payment_method_id !== '' || row.account_id !== '' || row.amount !== '')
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
                    amount: normalizeNumericInput(row.amount),
                };

                if (method?.is_cash && row.cash_received.trim() !== '') {
                    payload.cash_received = normalizeNumericInput(row.cash_received);
                }

                return payload;
            });

        return {
            location_id: locationId,
            transaction_date: transactionDate,
            idempotency_key: idempotencyKey,
            lines,
            payments,
        };
    };

    const executeCheckout = () => {
        if (cart.length === 0 || submitting || activeSubmitRef.current || isCashInsufficient) {
            return;
        }

        activeSubmitRef.current = true;
        setSubmitting(true);
        setUncertainMessage(null);

        router.post('/pos', buildPayload(), {
            preserveScroll: true,
            onSuccess: () => {
                activeSubmitRef.current = false;
                setSubmitting(false);
                setConfirmOpen(false);
                setCart([]);
                setPaymentRows([emptyPaymentRow('', false, defaultCashMethodId)]);
                setIdempotencyKey(newIdempotencyKey());
            },
            onError: () => {
                activeSubmitRef.current = false;
                setSubmitting(false);
                setConfirmOpen(false);
            },
            onNetworkError: () => {
                markCheckoutUncertain();
                return false;
            },
            onHttpException: () => {
                markCheckoutUncertain();
                return false;
            },
            onFinish: () => {
                if (activeSubmitRef.current) {
                    activeSubmitRef.current = false;
                    setSubmitting(false);
                }
            },
        });
    };

    const handleFormSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (submitting || cart.length === 0 || isCashInsufficient) {
            return;
        }
        setConfirmOpen(true);
    };

    const handleCheckIdempotencyStatus = async () => {
        if (checkingStatus) return;
        setCheckingStatus(true);
        try {
            const response = await fetch(`/pos/idempotency/${encodeURIComponent(idempotencyKey)}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) {
                setUncertainMessage(
                    'Belum dapat memastikan status transaksi dari server. Periksa Riwayat Penjualan sebelum mencoba ulang.',
                );
                return;
            }

            const result = (await response.json()) as IdempotencyLookupResponse;
            if (result.found) {
                setCart([]);
                setPaymentRows([emptyPaymentRow()]);
                setIdempotencyKey(newIdempotencyKey());
                setUncertainMessage(null);
                router.get(result.sale.receipt_url);
                return;
            }

            setUncertainMessage(
                'Transaksi dengan kunci ini belum ditemukan tercatat di server. Keranjang tetap aman — Anda dapat mengirim ulang dengan kunci idempotency yang sama atau memeriksa Riwayat Penjualan.',
            );
        } catch {
            setUncertainMessage(
                'Koneksi masih bermasalah saat memeriksa status transaksi. Keranjang tetap aman — coba periksa lagi atau buka Riwayat Penjualan.',
            );
        } finally {
            setCheckingStatus(false);
        }
    };

    const errorFor = (key: string): string | undefined => errors[key];

    return (
        <>
            <Head title="Kasir" />

            <AppShell
                title="Kasir"
                subtitle="Pilih barang, atur keranjang, lalu selesaikan pembayaran tunai atau campuran."
            >
                <div className="flex flex-col gap-6">
                    {uncertainMessage ? (
                        <Alert id="pos-uncertain-alert" variant="warning" role="alert" className="space-y-3 p-4">
                            <AlertTitle>Hasil checkout belum pasti</AlertTitle>
                            <AlertDescription className="space-y-3">
                                <p>{uncertainMessage}</p>
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        id="pos-check-status"
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        loading={checkingStatus}
                                        onClick={handleCheckIdempotencyStatus}
                                    >
                                        {checkingStatus ? 'Memeriksa…' : 'Periksa status transaksi'}
                                    </Button>
                                    <Button
                                        id="pos-retry-same-key"
                                        type="button"
                                        size="sm"
                                        loading={submitting}
                                        onClick={executeCheckout}
                                    >
                                        Kirim ulang (kunci sama)
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => router.get('/pos/sales')}
                                    >
                                        Buka Riwayat Penjualan
                                    </Button>
                                </div>
                            </AlertDescription>
                        </Alert>
                    ) : null}

                    {/* Split-view operasional (OD-02): Katalog di kiri, Keranjang + Pembayaran di kanan */}
                    <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_28rem]">
                        {/* Kolom Kiri: Lokasi, Quick-Add Combobox, dan Katalog Produk */}
                        <section className="min-w-0 space-y-4">
                            <div className="grid gap-3 rounded-lg border border-border bg-card p-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="pos-location">Lokasi</Label>
                                    <NativeSelect
                                        id="pos-location"
                                        value={locationId}
                                        disabled={submitting}
                                        onChange={(e) => setLocationId(e.target.value)}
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

                                <div className="space-y-1.5">
                                    <Label htmlFor="pos-quick-add">Tambah cepat (keyboard)</Label>
                                    <Combobox
                                        id="pos-quick-add"
                                        options={comboboxOptions}
                                        value=""
                                        disabled={submitting || catalog.length === 0}
                                        placeholder="Pilih SKU atau nama barang…"
                                        searchPlaceholder="Ketik SKU atau nama lalu Enter…"
                                        emptyText="Barang tidak ditemukan."
                                        ariaLabel="Tambah cepat barang ke keranjang"
                                        onValueChange={(unitId) => {
                                            const row = byId.get(unitId);
                                            if (row) {
                                                addToCart(row);
                                            }
                                        }}
                                    />
                                </div>
                            </div>

                            <div className="space-y-3">
                                <div className="space-y-1.5">
                                    <Label htmlFor="pos-search">Filter katalog (nama atau SKU)</Label>
                                    <Input
                                        id="pos-search"
                                        value={search}
                                        disabled={submitting}
                                        onChange={(e) => setSearch(e.target.value)}
                                        placeholder="Ketik untuk menyaring katalog barang"
                                    />
                                </div>

                                {filtered.length === 0 ? (
                                    <EmptyState
                                        id="pos-catalog-empty"
                                        title="Tidak ada barang aktif dengan harga jual yang cocok."
                                        className="py-6"
                                    />
                                ) : (
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {filtered.map((row) => {
                                            const stockStr =
                                                row.product_id && locationStock
                                                    ? (locationStock[row.product_id] ?? '0')
                                                    : null;
                                            const stockQty = stockStr !== null ? parseQty(stockStr) : null;
                                            const outOfStock = stockQty !== null && stockQty <= 0n;

                                            return (
                                                <button
                                                    key={row.product_unit_id}
                                                    type="button"
                                                    disabled={submitting}
                                                    onClick={() => addToCart(row)}
                                                    className="flex flex-col gap-1 rounded-lg border border-border bg-card p-3 text-left text-sm transition-colors duration-150 ease-out outline-none hover:border-border-strong hover:bg-surface-taupe-subtle/50 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:opacity-50"
                                                    data-testid={`catalog-${row.sku}`}
                                                >
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span className="font-mono text-xs text-muted-foreground">
                                                            {row.sku}
                                                        </span>
                                                        {stockStr !== null ? (
                                                            <Badge variant={outOfStock ? 'destructive' : 'neutral'}>
                                                                {outOfStock
                                                                    ? 'Habis'
                                                                    : `Stok ${formatDecimalString(stockStr, 6)}`}
                                                            </Badge>
                                                        ) : null}
                                                    </div>
                                                    <span className="font-medium text-foreground">{row.name}</span>
                                                    <span className="tabular-nums text-text-secondary">
                                                        {row.unit} · {formatDecimalString(row.sale_price, 4)}
                                                    </span>
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                        </section>

                        {/* Kolom Kanan: Form Keranjang, Pembayaran & Ringkasan Totals */}
                        <form ref={formRef} onSubmit={handleFormSubmit} className="min-w-0 space-y-4" noValidate>
                            <section className="space-y-3 rounded-lg border border-border bg-card p-4">
                                <div className="flex items-center justify-between">
                                    <h2 className="text-sm font-semibold tracking-tight text-foreground">Keranjang</h2>
                                    <span className="text-xs tabular-nums text-muted-foreground">
                                        {cart.length} baris
                                    </span>
                                </div>

                                {cart.length === 0 ? (
                                    <EmptyState
                                        id="pos-cart-empty"
                                        title="Keranjang kosong. Pilih barang dari katalog."
                                        className="py-6"
                                    />
                                ) : (
                                    <Table id="pos-cart">
                                        <TableHeader>
                                            <tr>
                                                <TableHead>Barang</TableHead>
                                                <TableHead>Jumlah</TableHead>
                                                <TableHead numeric>Subtotal</TableHead>
                                                <TableHead>Aksi</TableHead>
                                            </tr>
                                        </TableHeader>
                                        <TableBody>
                                            {cart.map((line, index) => {
                                                const row = byId.get(line.product_unit_id);
                                                const subtotalScaled = row
                                                    ? multiplyDecimals(
                                                          line.quantity,
                                                          row.sale_price,
                                                          DECIMAL_SCALES.MONEY,
                                                      )
                                                    : 0n;
                                                const lineQtyErr = errorFor(`lines.${index}.quantity`);
                                                const availStr =
                                                    row?.product_id && locationStock
                                                        ? (locationStock[row.product_id] ?? '0')
                                                        : null;
                                                const neededBase = row?.product_id
                                                    ? (neededBaseByProduct.get(row.product_id) ?? 0n)
                                                    : 0n;
                                                const insufficient =
                                                    availStr !== null && neededBase > parseQty(availStr);

                                                return (
                                                    <TableRow key={line.product_unit_id}>
                                                        <TableCell>
                                                            <span className="block font-mono text-xs text-muted-foreground">
                                                                {row?.sku}
                                                            </span>
                                                            <span className="block font-medium">{row?.name}</span>
                                                            <span className="block text-xs tabular-nums text-muted-foreground">
                                                                {row?.unit} ·{' '}
                                                                {formatDecimalString(row?.sale_price ?? '0', 4)}
                                                            </span>
                                                            {insufficient && availStr !== null ? (
                                                                <span
                                                                    className="mt-1 inline-block text-xs font-medium text-warning-text"
                                                                    data-testid={`stock-warning-${row?.sku}`}
                                                                >
                                                                    Stok tidak cukup (tersedia{' '}
                                                                    {formatDecimalString(availStr, 6)}, perlu{' '}
                                                                    {formatQtyScaled(neededBase)})
                                                                </span>
                                                            ) : null}
                                                        </TableCell>
                                                        <TableCell>
                                                            <Input
                                                                id={`cart-qty-${index}`}
                                                                inputSize="sm"
                                                                disabled={submitting}
                                                                aria-label={`jumlah ${row?.sku}`}
                                                                value={line.quantity}
                                                                onChange={(e) =>
                                                                    updateQty(line.product_unit_id, e.target.value)
                                                                }
                                                                aria-invalid={lineQtyErr ? true : undefined}
                                                                aria-describedby={
                                                                    lineQtyErr ? `cart-qty-${index}-error` : undefined
                                                                }
                                                                inputMode="decimal"
                                                                className="w-20 text-right tabular-nums"
                                                            />
                                                            <FieldError
                                                                id={`cart-qty-${index}-error`}
                                                                message={lineQtyErr}
                                                            />
                                                        </TableCell>
                                                        <TableCell numeric className="font-medium">
                                                            {formatMoneyScaled(subtotalScaled)}
                                                        </TableCell>
                                                        <TableCell>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                disabled={submitting}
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
                                <FieldError id="pos-idempotency-error" message={errorFor('idempotency_key')} />
                            </section>

                            <section className="space-y-3 rounded-lg border border-border bg-card p-4">
                                <div className="flex items-center justify-between gap-2">
                                    <h2 className="text-sm font-semibold tracking-tight text-foreground">Pembayaran</h2>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        disabled={submitting}
                                        onClick={addPaymentRow}
                                    >
                                        Tambah pembayaran
                                    </Button>
                                </div>

                                {paymentRows.map((row, index) => {
                                    const method = methodById.get(row.payment_method_id);
                                    const methodErr = errorFor(`payments.${index}.payment_method_id`);
                                    const accountErr = errorFor(`payments.${index}.account_id`);
                                    const amountErr = errorFor(`payments.${index}.amount`);
                                    const serverCashErr = errorFor(`payments.${index}.cash_received`);
                                    const rowShortage = cashSummary.rowShortages[index] ?? 0n;
                                    const cashErr =
                                        serverCashErr ??
                                        (rowShortage > 0n
                                            ? `Uang kurang ${formatRupiahScaled(rowShortage)} dari nominal tunai.`
                                            : undefined);

                                    return (
                                        <div
                                            key={index}
                                            className="grid gap-3 rounded-lg border border-dashed border-border bg-surface-subtle/60 p-3 sm:grid-cols-2"
                                        >
                                            <div className="space-y-1.5">
                                                <Label htmlFor={`pay-method-${index}`}>Metode</Label>
                                                <NativeSelect
                                                    id={`pay-method-${index}`}
                                                    value={row.payment_method_id}
                                                    disabled={submitting}
                                                    onChange={(e) => {
                                                        const nextMethodId = e.target.value;
                                                        const nextMethod = methodById.get(nextMethodId);
                                                        updatePayment(index, {
                                                            payment_method_id: nextMethodId,
                                                            ...(nextMethod?.is_cash ? {} : { cash_received: '' }),
                                                        });
                                                    }}
                                                    aria-invalid={methodErr ? true : undefined}
                                                    aria-describedby={
                                                        methodErr ? `pay-method-${index}-error` : undefined
                                                    }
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
                                                    disabled={submitting}
                                                    onChange={(e) =>
                                                        updatePayment(index, { account_id: e.target.value })
                                                    }
                                                    aria-invalid={accountErr ? true : undefined}
                                                    aria-describedby={
                                                        accountErr ? `pay-account-${index}-error` : undefined
                                                    }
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
                                                <div className="flex items-center justify-between gap-1">
                                                    <Label htmlFor={`pay-amount-${index}`}>Nominal</Label>
                                                    {remainingScaled > 0n ? (
                                                        <button
                                                            type="button"
                                                            disabled={submitting}
                                                            onClick={() => fillRemaining(index)}
                                                            className="text-xs font-medium text-primary-text hover:underline disabled:opacity-50"
                                                        >
                                                            Isi sisa
                                                        </button>
                                                    ) : null}
                                                </div>
                                                <Input
                                                    id={`pay-amount-${index}`}
                                                    inputMode="decimal"
                                                    disabled={submitting}
                                                    value={formatMoneyInput(row.amount)}
                                                    onChange={(e) => handleMoneyFieldChange(index, 'amount', e.target)}
                                                    aria-invalid={amountErr ? true : undefined}
                                                    aria-describedby={
                                                        amountErr ? `pay-amount-${index}-error` : undefined
                                                    }
                                                    className="text-right tabular-nums"
                                                />
                                                <FieldError id={`pay-amount-${index}-error`} message={amountErr} />
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor={`pay-cash-${index}`}>Uang diterima</Label>
                                                <Input
                                                    id={`pay-cash-${index}`}
                                                    inputMode="decimal"
                                                    value={formatMoneyInput(row.cash_received)}
                                                    disabled={submitting || !method?.is_cash}
                                                    onChange={(e) =>
                                                        handleMoneyFieldChange(index, 'cash_received', e.target)
                                                    }
                                                    placeholder={method?.is_cash ? 'Masukkan uang diterima' : '—'}
                                                    aria-invalid={cashErr ? true : undefined}
                                                    aria-describedby={cashErr ? `pay-cash-${index}-error` : undefined}
                                                    className="text-right tabular-nums"
                                                />
                                                {!method?.is_cash ? (
                                                    <p className="text-xs text-muted-foreground">
                                                        {row.payment_method_id === ''
                                                            ? 'Pilih metode Tunai untuk mengisi uang diterima.'
                                                            : 'Hanya berlaku untuk metode tunai.'}
                                                    </p>
                                                ) : null}
                                                <FieldError id={`pay-cash-${index}-error`} message={cashErr} />
                                            </div>

                                            <div className="sm:col-span-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    disabled={submitting}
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
                                {remainingScaled !== 0n && allocatedScaled > 0n ? (
                                    <Alert id="pos-payment-remaining" variant="warning">
                                        Selisih alokasi terhadap total:{' '}
                                        <span className="font-medium tabular-nums">
                                            {formatMoneyScaled(remainingScaled)}
                                        </span>
                                    </Alert>
                                ) : null}
                            </section>

                            <section
                                id="pos-totals"
                                className="space-y-3 rounded-lg border border-border bg-card p-4"
                            >
                                <dl className="space-y-2 text-sm">
                                    <div className="flex items-baseline justify-between gap-3">
                                        <dt className="font-medium text-text-secondary">Total belanja</dt>
                                        <dd
                                            id="pos-total"
                                            className="text-2xl font-bold tracking-tight tabular-nums text-foreground"
                                        >
                                            {formatMoneyScaled(totalScaled)}
                                        </dd>
                                    </div>
                                    <div className="flex items-baseline justify-between gap-3 border-t border-border/60 pt-2">
                                        <dt className="text-muted-foreground">Nominal pembayaran</dt>
                                        <dd id="pos-allocated" className="font-medium tabular-nums text-foreground">
                                            {formatRupiahScaled(allocatedScaled)}
                                        </dd>
                                    </div>
                                    {cashSummary.hasCashRow && paymentRows.length > 1 ? (
                                        <div className="flex items-baseline justify-between gap-3">
                                            <dt className="text-muted-foreground">Nominal tunai</dt>
                                            <dd
                                                id="pos-cash-allocated"
                                                className="font-medium tabular-nums text-foreground"
                                            >
                                                {formatRupiahScaled(cashSummary.cashAllocated)}
                                            </dd>
                                        </div>
                                    ) : null}
                                    {cashSummary.hasCashRow ? (
                                        <div className="flex items-baseline justify-between gap-3">
                                            <dt className="text-muted-foreground">Uang diterima</dt>
                                            <dd
                                                id="pos-cash-received"
                                                className="font-medium tabular-nums text-foreground"
                                            >
                                                {formatRupiahScaled(cashSummary.cashReceived)}
                                                {!cashSummary.hasExplicitCashInput && cashSummary.cashAllocated > 0n ? (
                                                    <span className="ml-1.5 text-xs font-normal text-muted-foreground">
                                                        (uang pas)
                                                    </span>
                                                ) : null}
                                            </dd>
                                        </div>
                                    ) : null}
                                    {isCashInsufficient ? (
                                        <div className="flex items-baseline justify-between gap-3 rounded-md border border-destructive/30 bg-destructive/5 px-3 py-2">
                                            <dt className="font-semibold text-destructive">Uang kurang</dt>
                                            <dd
                                                id="pos-cash-shortage"
                                                className="text-base font-bold tabular-nums text-destructive"
                                            >
                                                Kurang {formatRupiahScaled(cashSummary.cashShortage)}
                                            </dd>
                                        </div>
                                    ) : (
                                        <div
                                            className={
                                                changeScaled > 0n
                                                    ? 'flex items-baseline justify-between gap-3 rounded-md border border-success-text/25 bg-success-bg/40 px-3 py-2'
                                                    : 'flex items-baseline justify-between gap-3'
                                            }
                                        >
                                            <dt
                                                className={
                                                    changeScaled > 0n
                                                        ? 'font-semibold text-success-text'
                                                        : 'text-muted-foreground'
                                                }
                                            >
                                                Kembalian
                                            </dt>
                                            <dd
                                                id="pos-change"
                                                className={
                                                    changeScaled > 0n
                                                        ? 'text-lg font-bold tabular-nums text-success-text'
                                                        : 'text-base font-semibold tabular-nums text-foreground'
                                                }
                                            >
                                                {formatRupiahScaled(changeScaled)}
                                            </dd>
                                        </div>
                                    )}
                                </dl>

                                {isCashInsufficient ? (
                                    <Alert id="pos-cash-insufficient-alert" variant="destructive">
                                        Uang tunai diterima masih kurang {formatRupiahScaled(cashSummary.cashShortage)}.
                                        Lengkapi uang diterima sebelum menyelesaikan pembayaran.
                                    </Alert>
                                ) : null}

                                <p className="text-xs text-muted-foreground">
                                    Angka di atas adalah perkiraan. Total, stok, dan kembalian resmi dihitung backend.
                                </p>

                                <Button
                                    id="pos-submit"
                                    type="submit"
                                    size="lg"
                                    className="w-full"
                                    loading={submitting}
                                    disabled={cart.length === 0 || submitting || isCashInsufficient}
                                >
                                    {submitting ? 'Memproses checkout…' : 'Selesaikan pembayaran'}
                                </Button>
                            </section>
                        </form>
                    </div>

                    <section className="space-y-3">
                        <h2 className="text-sm font-semibold tracking-tight text-foreground">Penjualan terakhir</h2>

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
                                                {formatDecimalString(row.total_amount, 4)}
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
                </div>

                <AlertDialog
                    open={confirmOpen}
                    onOpenChange={(nextOpen) => {
                        if (!submitting) {
                            setConfirmOpen(nextOpen);
                        }
                    }}
                >
                    <AlertDialogContent id="pos-confirm-dialog">
                        <AlertDialogHeader>
                            <AlertDialogTitle>Konfirmasi penyelesaian pembayaran</AlertDialogTitle>
                            <AlertDialogDescription>
                                Transaksi akan diposting secara atomik ke stok dan kas/bank. Pastikan nominal sudah
                                sesuai.
                            </AlertDialogDescription>
                        </AlertDialogHeader>

                        <dl className="space-y-1.5 rounded-md border border-border bg-surface-subtle p-3 text-sm">
                            <div className="flex justify-between gap-2">
                                <dt className="text-muted-foreground">Jumlah item</dt>
                                <dd className="font-medium tabular-nums">{cart.length} baris</dd>
                            </div>
                            <div className="flex justify-between gap-2">
                                <dt className="text-muted-foreground">Total belanja</dt>
                                <dd className="font-semibold tabular-nums">{formatRupiahScaled(totalScaled)}</dd>
                            </div>
                            <div className="flex justify-between gap-2">
                                <dt className="text-muted-foreground">Nominal pembayaran</dt>
                                <dd className="font-medium tabular-nums">{formatRupiahScaled(allocatedScaled)}</dd>
                            </div>
                            {cashSummary.hasCashRow ? (
                                <div className="flex justify-between gap-2">
                                    <dt className="text-muted-foreground">Uang diterima</dt>
                                    <dd className="font-medium tabular-nums">
                                        {formatRupiahScaled(cashSummary.cashReceived)}
                                    </dd>
                                </div>
                            ) : null}
                            <div className="flex justify-between gap-2">
                                <dt className="text-muted-foreground">Kembalian</dt>
                                <dd className="font-semibold tabular-nums text-success-text">
                                    {formatRupiahScaled(changeScaled)}
                                </dd>
                            </div>
                        </dl>

                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={submitting}>Batal</AlertDialogCancel>
                            <AlertDialogAction
                                id="pos-confirm-submit"
                                disabled={submitting}
                                onClick={(e) => {
                                    e.preventDefault();
                                    executeCheckout();
                                }}
                            >
                                {submitting ? 'Memproses…' : 'Konfirmasi & simpan'}
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </AppShell>
        </>
    );
}
