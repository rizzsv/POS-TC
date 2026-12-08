import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

type SupplierRow = {
    id: string;
    code: string;
    name: string;
    phone: string | null;
    email: string | null;
    is_active: boolean;
};

type Props = {
    suppliers: SupplierRow[];
    can: { manage: boolean };
};

export default function SuppliersIndex({ suppliers, can }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        name: '',
        phone: '',
        email: '',
        address: '',
        default_due_days: '0',
        notes: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/suppliers', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <>
            <Head title="Pemasok" />

            <main className="mx-auto flex min-h-screen w-full max-w-6xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Pemasok</h1>
                        <p className="text-sm text-muted-foreground">
                            Data pemasok dipakai pada transaksi pembelian.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/products')}>
                            Produk
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.get('/accounts')}>
                            Kas &amp; Bank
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
                        <h2 className="text-lg font-semibold">Tambah pemasok</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" noValidate>
                            <div className="space-y-1.5">
                                <Label htmlFor="sup-code">Kode</Label>
                                <Input
                                    id="sup-code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    aria-invalid={errors.code ? true : undefined}
                                    aria-describedby={errors.code ? 'sup-code-error' : undefined}
                                    className="font-mono"
                                />
                                <FieldError id="sup-code-error" message={errors.code} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="sup-name">Nama</Label>
                                <Input
                                    id="sup-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    aria-describedby={errors.name ? 'sup-name-error' : undefined}
                                />
                                <FieldError id="sup-name-error" message={errors.name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="sup-phone">Telepon</Label>
                                <Input
                                    id="sup-phone"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="sup-email">Email</Label>
                                <Input
                                    id="sup-email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    aria-invalid={errors.email ? true : undefined}
                                    aria-describedby={errors.email ? 'sup-email-error' : undefined}
                                />
                                <FieldError id="sup-email-error" message={errors.email} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="sup-due">Termin (hari)</Label>
                                <Input
                                    id="sup-due"
                                    inputMode="numeric"
                                    value={data.default_due_days}
                                    onChange={(e) => setData('default_due_days', e.target.value)}
                                    aria-invalid={errors.default_due_days ? true : undefined}
                                    aria-describedby={errors.default_due_days ? 'sup-due-error' : undefined}
                                    className="tabular-nums"
                                />
                                <FieldError id="sup-due-error" message={errors.default_due_days} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="sup-address">Alamat</Label>
                                <Input
                                    id="sup-address"
                                    value={data.address}
                                    onChange={(e) => setData('address', e.target.value)}
                                />
                            </div>

                            <div className="space-y-1.5 sm:col-span-2">
                                <Label htmlFor="sup-notes">Catatan</Label>
                                <Input
                                    id="sup-notes"
                                    value={data.notes}
                                    onChange={(e) => setData('notes', e.target.value)}
                                />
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
                    <h2 className="text-lg font-semibold">Daftar pemasok</h2>

                    {suppliers.length === 0 ? (
                        <EmptyState title="Belum ada pemasok." />
                    ) : (
                        <Table>
                            <TableHeader>
                                <tr>
                                    <TableHead>Kode</TableHead>
                                    <TableHead>Nama</TableHead>
                                    <TableHead>Kontak</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Aksi</TableHead>
                                </tr>
                            </TableHeader>
                            <TableBody>
                                {suppliers.map((supplier) => (
                                    <TableRow key={supplier.id}>
                                        <TableCell className="font-mono text-xs">{supplier.code}</TableCell>
                                        <TableCell className="font-medium">{supplier.name}</TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {supplier.phone || supplier.email || '—'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={supplier.is_active ? 'success' : 'neutral'}>
                                                {supplier.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
                                            {can.manage ? (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => {
                                                        if (confirm(`Hapus pemasok ${supplier.name}?`)) {
                                                            router.delete(`/suppliers/${supplier.id}`, {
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
