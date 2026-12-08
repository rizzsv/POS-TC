import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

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
                    <section className="space-y-3 rounded-lg border border-border bg-card p-4">
                        <h2 className="text-lg font-semibold">Tambah metode</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" noValidate>
                            <div className="space-y-1.5">
                                <Label htmlFor="pm-code">Kode</Label>
                                <Input
                                    id="pm-code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    aria-invalid={errors.code ? true : undefined}
                                    aria-describedby={errors.code ? 'pm-code-error' : undefined}
                                    className="font-mono"
                                />
                                <FieldError id="pm-code-error" message={errors.code} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pm-name">Nama</Label>
                                <Input
                                    id="pm-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    aria-describedby={errors.name ? 'pm-name-error' : undefined}
                                />
                                <FieldError id="pm-name-error" message={errors.name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="pm-type">Tipe</Label>
                                <NativeSelect
                                    id="pm-type"
                                    value={data.method_type}
                                    onChange={(e) => setData('method_type', e.target.value as MethodType)}
                                    aria-invalid={errors.method_type ? true : undefined}
                                    aria-describedby={errors.method_type ? 'pm-type-error' : undefined}
                                >
                                    <option value="cash">Tunai</option>
                                    <option value="bank_transfer">Transfer bank</option>
                                    <option value="qris_manual">QRIS manual</option>
                                    <option value="other">Lainnya</option>
                                </NativeSelect>
                                <FieldError id="pm-type-error" message={errors.method_type} />
                            </div>

                            <div className="flex items-end">
                                <Button type="submit" loading={processing}>
                                    {processing ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </div>
                        </form>
                    </section>
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Daftar metode pembayaran</h2>

                    {paymentMethods.length === 0 ? (
                        <EmptyState title="Belum ada metode pembayaran." />
                    ) : (
                        <Table>
                            <TableHeader>
                                <tr>
                                    <TableHead>Kode</TableHead>
                                    <TableHead>Nama</TableHead>
                                    <TableHead>Tipe</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Aksi</TableHead>
                                </tr>
                            </TableHeader>
                            <TableBody>
                                {paymentMethods.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-mono text-xs">{row.code}</TableCell>
                                        <TableCell className="font-medium">{row.name}</TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {TYPE_LABEL[row.method_type]}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={row.is_active ? 'success' : 'neutral'}>
                                                {row.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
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
