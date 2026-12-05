import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';

type ExpenseCategoryRow = {
    id: string;
    code: string;
    name: string;
    description: string | null;
    is_operating_expense: boolean;
    is_active: boolean;
};

type Props = {
    expenseCategories: ExpenseCategoryRow[];
    can: { manage: boolean };
};

export default function ExpenseCategoriesIndex({ expenseCategories, can }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        name: '',
        description: '',
        is_operating_expense: true,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/expense-categories', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <>
            <Head title="Kategori Biaya" />

            <main className="mx-auto flex min-h-screen w-full max-w-5xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Kategori Biaya</h1>
                        <p className="text-sm text-muted-foreground">
                            Kategori biaya operasional. Pengeluaran nonoperasional memakai kategori terpisah.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/accounts')}>
                            Kas &amp; Bank
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.get('/payment-methods')}>
                            Metode Bayar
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
                        <h2 className="text-lg font-medium">Tambah kategori biaya</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-4" noValidate>
                            <div className="space-y-1.5">
                                <label htmlFor="exp-code" className="text-sm font-medium">
                                    Kode
                                </label>
                                <input
                                    id="exp-code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    aria-invalid={errors.code ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.code ? <p className="text-sm text-destructive">{errors.code}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="exp-name" className="text-sm font-medium">
                                    Nama
                                </label>
                                <input
                                    id="exp-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.name ? <p className="text-sm text-destructive">{errors.name}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="exp-desc" className="text-sm font-medium">
                                    Deskripsi
                                </label>
                                <input
                                    id="exp-desc"
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                                />
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="exp-operating" className="flex items-center gap-2 text-sm font-medium">
                                    <input
                                        id="exp-operating"
                                        type="checkbox"
                                        checked={data.is_operating_expense}
                                        onChange={(e) => setData('is_operating_expense', e.target.checked)}
                                        className="size-4 rounded border"
                                    />
                                    Biaya operasional
                                </label>
                            </div>

                            <div className="flex items-end sm:col-span-4">
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </div>
                        </form>
                    </section>
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Daftar kategori biaya</h2>

                    {expenseCategories.length === 0 ? (
                        <p className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                            Belum ada kategori biaya.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Kode</th>
                                        <th className="px-3 py-2 font-medium">Nama</th>
                                        <th className="px-3 py-2 font-medium">Deskripsi</th>
                                        <th className="px-3 py-2 font-medium">Jenis</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {expenseCategories.map((row) => (
                                        <tr key={row.id} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{row.code}</td>
                                            <td className="px-3 py-2">{row.name}</td>
                                            <td className="px-3 py-2 text-muted-foreground">
                                                {row.description || '—'}
                                            </td>
                                            <td className="px-3 py-2">
                                                {row.is_operating_expense ? 'Operasional' : 'Nonoperasional'}
                                            </td>
                                            <td className="px-3 py-2">
                                                {can.manage ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            if (confirm(`Hapus kategori ${row.name}?`)) {
                                                                router.delete(`/expense-categories/${row.id}`, {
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
