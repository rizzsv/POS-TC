import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';

type CategoryRow = {
    id: string;
    name: string;
    description: string | null;
    products_count: number;
};

type Props = {
    categories: CategoryRow[];
    can: { manage: boolean };
};

export default function CategoriesIndex({ categories, can }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
        description: '',
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/categories', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <>
            <Head title="Kategori" />

            <main className="mx-auto flex min-h-screen w-full max-w-5xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Kategori</h1>
                        <p className="text-sm text-muted-foreground">
                            Kategori dipakai untuk tampilan, pencarian, dan filter produk.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/products')}>
                            Produk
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
                        <h2 className="text-lg font-medium">Tambah kategori</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-3" noValidate>
                            <div className="space-y-1.5">
                                <label htmlFor="cat-name" className="text-sm font-medium">
                                    Nama
                                </label>
                                <input
                                    id="cat-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.name ? <p className="text-sm text-destructive">{errors.name}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="cat-desc" className="text-sm font-medium">
                                    Deskripsi
                                </label>
                                <input
                                    id="cat-desc"
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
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
                    <h2 className="text-lg font-medium">Daftar kategori</h2>

                    {categories.length === 0 ? (
                        <p className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                            Belum ada kategori.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Nama</th>
                                        <th className="px-3 py-2 font-medium">Deskripsi</th>
                                        <th className="px-3 py-2 font-medium">Produk</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {categories.map((category) => (
                                        <tr key={category.id} className="border-t">
                                            <td className="px-3 py-2">{category.name}</td>
                                            <td className="px-3 py-2 text-muted-foreground">
                                                {category.description || '—'}
                                            </td>
                                            <td className="px-3 py-2">{category.products_count}</td>
                                            <td className="px-3 py-2">
                                                {can.manage ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            if (
                                                                confirm(`Hapus kategori ${category.name}?`)
                                                            ) {
                                                                router.delete(
                                                                    `/categories/${category.id}`,
                                                                    { preserveScroll: true },
                                                                );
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
