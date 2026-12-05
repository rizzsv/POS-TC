import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';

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
                    <section className="space-y-3 rounded-md border p-4">
                        <h2 className="text-lg font-medium">Tambah pemasok</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-3" noValidate>
                            <div className="space-y-1.5">
                                <label htmlFor="sup-code" className="text-sm font-medium">
                                    Kode
                                </label>
                                <input
                                    id="sup-code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    aria-invalid={errors.code ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.code ? <p className="text-sm text-destructive">{errors.code}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="sup-name" className="text-sm font-medium">
                                    Nama
                                </label>
                                <input
                                    id="sup-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.name ? <p className="text-sm text-destructive">{errors.name}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="sup-phone" className="text-sm font-medium">
                                    Telepon
                                </label>
                                <input
                                    id="sup-phone"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="sup-email" className="text-sm font-medium">
                                    Email
                                </label>
                                <input
                                    id="sup-email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    aria-invalid={errors.email ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.email ? <p className="text-sm text-destructive">{errors.email}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="sup-due" className="text-sm font-medium">
                                    Termin (hari)
                                </label>
                                <input
                                    id="sup-due"
                                    inputMode="numeric"
                                    value={data.default_due_days}
                                    onChange={(e) => setData('default_due_days', e.target.value)}
                                    aria-invalid={errors.default_due_days ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.default_due_days ? (
                                    <p className="text-sm text-destructive">{errors.default_due_days}</p>
                                ) : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="sup-address" className="text-sm font-medium">
                                    Alamat
                                </label>
                                <input
                                    id="sup-address"
                                    value={data.address}
                                    onChange={(e) => setData('address', e.target.value)}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                />
                            </div>

                            <div className="space-y-1.5 sm:col-span-2">
                                <label htmlFor="sup-notes" className="text-sm font-medium">
                                    Catatan
                                </label>
                                <input
                                    id="sup-notes"
                                    value={data.notes}
                                    onChange={(e) => setData('notes', e.target.value)}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                />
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
                    <h2 className="text-lg font-medium">Daftar pemasok</h2>

                    {suppliers.length === 0 ? (
                        <p className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                            Belum ada pemasok.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Kode</th>
                                        <th className="px-3 py-2 font-medium">Nama</th>
                                        <th className="px-3 py-2 font-medium">Kontak</th>
                                        <th className="px-3 py-2 font-medium">Status</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {suppliers.map((supplier) => (
                                        <tr key={supplier.id} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{supplier.code}</td>
                                            <td className="px-3 py-2">{supplier.name}</td>
                                            <td className="px-3 py-2 text-muted-foreground">
                                                {supplier.phone || supplier.email || '—'}
                                            </td>
                                            <td className="px-3 py-2">
                                                {supplier.is_active ? 'Aktif' : 'Nonaktif'}
                                            </td>
                                            <td className="px-3 py-2">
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
