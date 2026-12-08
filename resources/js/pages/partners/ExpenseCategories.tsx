import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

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
                    <section className="space-y-3 rounded-lg border border-border bg-card p-4">
                        <h2 className="text-lg font-semibold">Tambah kategori biaya</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" noValidate>
                            <div className="space-y-1.5">
                                <Label htmlFor="exp-code">Kode</Label>
                                <Input
                                    id="exp-code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    aria-invalid={errors.code ? true : undefined}
                                    aria-describedby={errors.code ? 'exp-code-error' : undefined}
                                    className="font-mono"
                                />
                                <FieldError id="exp-code-error" message={errors.code} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="exp-name">Nama</Label>
                                <Input
                                    id="exp-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    aria-describedby={errors.name ? 'exp-name-error' : undefined}
                                />
                                <FieldError id="exp-name-error" message={errors.name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="exp-desc">Deskripsi</Label>
                                <Input
                                    id="exp-desc"
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
                                />
                            </div>

                            <div className="flex items-end pb-2">
                                <label htmlFor="exp-operating" className="flex items-center gap-2 text-sm font-medium text-foreground">
                                    <Checkbox
                                        id="exp-operating"
                                        checked={data.is_operating_expense}
                                        onChange={(e) => setData('is_operating_expense', e.target.checked)}
                                    />
                                    Biaya operasional
                                </label>
                            </div>

                            <div className="flex items-end sm:col-span-2 lg:col-span-4">
                                <Button type="submit" loading={processing}>
                                    {processing ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </div>
                        </form>
                    </section>
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-semibold">Daftar kategori biaya</h2>

                    {expenseCategories.length === 0 ? (
                        <EmptyState title="Belum ada kategori biaya." />
                    ) : (
                        <Table>
                            <TableHeader>
                                <tr>
                                    <TableHead>Kode</TableHead>
                                    <TableHead>Nama</TableHead>
                                    <TableHead>Deskripsi</TableHead>
                                    <TableHead>Jenis</TableHead>
                                    <TableHead>Aksi</TableHead>
                                </tr>
                            </TableHeader>
                            <TableBody>
                                {expenseCategories.map((row) => (
                                    <TableRow key={row.id}>
                                        <TableCell className="font-mono text-xs">{row.code}</TableCell>
                                        <TableCell className="font-medium">{row.name}</TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {row.description || '—'}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={row.is_operating_expense ? 'info' : 'neutral'}>
                                                {row.is_operating_expense ? 'Operasional' : 'Nonoperasional'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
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
