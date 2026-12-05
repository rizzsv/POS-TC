import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';

type AccountRow = {
    id: string;
    code: string;
    name: string;
    account_type: 'cash' | 'bank';
    is_active: boolean;
};

type Props = {
    accounts: AccountRow[];
    can: { manage: boolean };
};

const TYPE_LABEL: Record<AccountRow['account_type'], string> = {
    cash: 'Kas',
    bank: 'Bank',
};

export default function AccountsIndex({ accounts, can }: Props) {
    const { data, setData, post, processing, errors, reset } = useForm({
        code: '',
        name: '',
        account_type: 'cash' as AccountRow['account_type'],
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/accounts', { preserveScroll: true, onSuccess: () => reset() });
    };

    return (
        <>
            <Head title="Kas & Bank" />

            <main className="mx-auto flex min-h-screen w-full max-w-5xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Kas &amp; Bank</h1>
                        <p className="text-sm text-muted-foreground">
                            Akun sumber dan tujuan uang pada transaksi. Saldo tidak diisi di sini.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/products')}>
                            Produk
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.get('/suppliers')}>
                            Pemasok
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
                        <h2 className="text-lg font-medium">Tambah akun</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-4" noValidate>
                            <div className="space-y-1.5">
                                <label htmlFor="acc-code" className="text-sm font-medium">
                                    Kode
                                </label>
                                <input
                                    id="acc-code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    aria-invalid={errors.code ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.code ? <p className="text-sm text-destructive">{errors.code}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="acc-name" className="text-sm font-medium">
                                    Nama
                                </label>
                                <input
                                    id="acc-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                />
                                {errors.name ? <p className="text-sm text-destructive">{errors.name}</p> : null}
                            </div>

                            <div className="space-y-1.5">
                                <label htmlFor="acc-type" className="text-sm font-medium">
                                    Tipe
                                </label>
                                <select
                                    id="acc-type"
                                    value={data.account_type}
                                    onChange={(e) => setData('account_type', e.target.value as AccountRow['account_type'])}
                                    aria-invalid={errors.account_type ? true : undefined}
                                    className="h-9 w-full rounded-md border bg-background px-3 text-sm aria-invalid:border-destructive"
                                >
                                    <option value="cash">Kas</option>
                                    <option value="bank">Bank</option>
                                </select>
                                {errors.account_type ? (
                                    <p className="text-sm text-destructive">{errors.account_type}</p>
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
                    <h2 className="text-lg font-medium">Daftar akun</h2>

                    {accounts.length === 0 ? (
                        <p className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                            Belum ada akun kas atau bank.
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
                                    {accounts.map((account) => (
                                        <tr key={account.id} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{account.code}</td>
                                            <td className="px-3 py-2">{account.name}</td>
                                            <td className="px-3 py-2 text-muted-foreground">
                                                {TYPE_LABEL[account.account_type]}
                                            </td>
                                            <td className="px-3 py-2">{account.is_active ? 'Aktif' : 'Nonaktif'}</td>
                                            <td className="px-3 py-2">
                                                {can.manage ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="ghost"
                                                        onClick={() => {
                                                            if (confirm(`Hapus akun ${account.name}?`)) {
                                                                router.delete(`/accounts/${account.id}`, {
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
