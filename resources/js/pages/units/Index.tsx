import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';

type UnitRow = {
    id: string;
    code: string;
    name: string;
    allows_decimal: boolean;
    product_units_count: number;
};

type Props = {
    units: UnitRow[];
    can: { manage: boolean };
};

export default function UnitsIndex({ units, can }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        name: '',
        allows_decimal: false,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/units', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <>
            <Head title="Satuan" />

            <main className="mx-auto flex min-h-screen w-full max-w-5xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Satuan</h1>
                        <p className="text-sm text-muted-foreground">
                            Master satuan per business. Satuan dasar memiliki faktor konversi 1.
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
                        <h2 className="text-lg font-medium">Tambah satuan</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-4" noValidate>
                            <div className="space-y-1.5">
                                <label htmlFor="unit-code" className="text-sm font-medium">
                                    Kode
                                </label>
                                <input
                                    id="unit-code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    aria-invalid={errors.code ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 font-mono text-sm aria-invalid:border-destructive"
                                />
                                {errors.code ? <p className="text-sm text-destructive">{errors.code}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="unit-name" className="text-sm font-medium">
                                    Nama
                                </label>
                                <input
                                    id="unit-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.name ? <p className="text-sm text-destructive">{errors.name}</p> : null}
                            </div>

                            <label className="flex items-end gap-2 pb-2 text-sm">
                                <input
                                    type="checkbox"
                                    checked={data.allows_decimal}
                                    onChange={(e) => setData('allows_decimal', e.target.checked)}
                                />
                                Boleh pecahan
                            </label>

                            <div className="flex items-end">
                                <Button type="submit" disabled={processing}>
                                    {processing ? 'Menyimpan…' : 'Simpan'}
                                </Button>
                            </div>
                        </form>
                    </section>
                ) : null}

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Daftar satuan</h2>

                    {units.length === 0 ? (
                        <p className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                            Belum ada satuan.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Kode</th>
                                        <th className="px-3 py-2 font-medium">Nama</th>
                                        <th className="px-3 py-2 font-medium">Pecahan</th>
                                        <th className="px-3 py-2 font-medium">Dipakai</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {units.map((unit) => (
                                        <tr key={unit.id} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{unit.code}</td>
                                            <td className="px-3 py-2">{unit.name}</td>
                                            <td className="px-3 py-2">
                                                {unit.allows_decimal ? 'Ya' : 'Tidak'}
                                            </td>
                                            <td className="px-3 py-2">
                                                {unit.product_units_count} produk
                                            </td>
                                            <td className="px-3 py-2">
                                                {can.manage ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            if (confirm(`Hapus satuan ${unit.code}?`)) {
                                                                router.delete(`/units/${unit.id}`, {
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
