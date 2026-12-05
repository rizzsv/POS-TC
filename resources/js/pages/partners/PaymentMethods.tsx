import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';

type MethodType = 'cash' | 'bank_transfer' | 'qris_manual' | 'other';

type PaymentMethodRow = {
    id: string;
    code: string;
    name: string;
    method_type: MethodType;
    is_active: boolean;
};

type Props = {
    paymentMethods: PaymentMethodRow[];
    can: { manage: boolean };
};

const TYPE_LABEL: Record<MethodType, string> = {
    cash: 'Tunai',
    bank_transfer: 'Transfer bank',
    qris_manual: 'QRIS manual',
    other: 'Lainnya',
};

export default function PaymentMethodsIndex({ paymentMethods, can }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        name: '',
        method_type: 'cash' as MethodType,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/payment-methods', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <>
            <Head title="Metode Pembayaran" />

            <main className="mx-auto flex min-h-screen w-full max-w-5xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Metode Pembayaran</h1>
                        <p className="text-sm text-muted-foreground">
                            Metode yang tersedia saat mencatat pembayaran penjualan dan pembelian.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/accounts')}>
                            Kas &amp; Bank
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.get('/expense-categories')}>
                            Kategori Biaya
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

                {can.manage ? (
                    <section className="space-y-3 rounded-md border p-4">
                        <h2 className="text-lg font-medium">Tambah metode</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-4" noValidate>
                            <div className="space-y-1.5">
                                <label htmlFor="pm-code" className="text-sm font-medium">
                                    Kode
                                </label>
                                <input
                                    id="pm-code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    aria-invalid={errors.code ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.code ? <p className="text-sm text-destructive">{errors.code}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="pm-name" className="text-sm font-medium">
                                    Nama
                                </label>
                                <input
                                    id="pm-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.name ? <p className="text-sm text-destructive">{errors.name}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="pm-type" className="text-sm font-medium">
                                    Tipe
                                </label>
                                <select
                                    id="pm-type"
                                    value={data.method_type}
                                    onChange={(e) => setData('method_type', e.target.value as MethodType)}
                                    aria-invalid={errors.method_type ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                >
                                    <option value="cash">Tunai</option>
                                    <option value="bank_transfer">Transfer bank</option>
                                    <option value="qris_manual">QRIS manual</option>
                                    <option value="other">Lainnya</option>
                                </select>
                                {errors.method_type ? (
                                    <p className="text-sm text-destructive">{errors.method_type}</p>
                                ) : null}
                            </div>

                            <div className="flex items-end">
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </div>
                        </form>
                    </section>
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Daftar metode pembayaran</h2>

                    {paymentMethods.length === 0 ? (
                        <p className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                            Belum ada metode pembayaran.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Kode</th>
                                        <th className="px-3 py-2 font-medium">Nama</th>
                                        <th className="px-3 py-2 font-medium">Tipe</th>
                                        <th className="px-3 py-2 font-medium">Status</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {paymentMethods.map((row) => (
                                        <tr key={row.id} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{row.code}</td>
                                            <td className="px-3 py-2">{row.name}</td>
                                            <td className="px-3 py-2 text-muted-foreground">
                                                {TYPE_LABEL[row.method_type]}
                                            </td>
                                            <td className="px-3 py-2">{row.is_active ? 'Aktif' : 'Nonaktif'}</td>
                                            <td className="px-3 py-2">
                                                {can.manage ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            if (confirm(`Hapus metode ${row.name}?`)) {
                                                                router.delete(`/payment-methods/${row.id}`, {
                                                                    preserveScroll: true,
                                                                });
                                                            }
                                                        }}
                                                    >
                                                        Hapus
                                                    </Button>
                                                ) : (
                                                    <span className="text-xs text-muted-foreground">—</span>
                                                )}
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
