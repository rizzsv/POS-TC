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
                    <section className="space-y-3 rounded-lg border border-border bg-card p-4">
                        <h2 className="text-lg font-semibold">Tambah akun</h2>

                        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" noValidate>
                            <div className="space-y-1.5">
                                <Label htmlFor="acc-code">Kode</Label>
                                <Input
                                    id="acc-code"
                                    value={data.code}
                                    onChange={(e) => setData('code', e.target.value)}
                                    aria-invalid={errors.code ? true : undefined}
                                    aria-describedby={errors.code ? 'acc-code-error' : undefined}
                                    className="font-mono"
                                />
                                <FieldError id="acc-code-error" message={errors.code} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="acc-name">Nama</Label>
                                <Input
                                    id="acc-name"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={errors.name ? true : undefined}
                                    aria-describedby={errors.name ? 'acc-name-error' : undefined}
                                />
                                <FieldError id="acc-name-error" message={errors.name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="acc-type">Tipe</Label>
                                <NativeSelect
                                    id="acc-type"
                                    value={data.account_type}
                                    onChange={(e) => setData('account_type', e.target.value as AccountRow['account_type'])}
                                    aria-invalid={errors.account_type ? true : undefined}
                                    aria-describedby={errors.account_type ? 'acc-type-error' : undefined}
                                >
                                    <option value="cash">Kas</option>
                                    <option value="bank">Bank</option>
                                </NativeSelect>
                                <FieldError id="acc-type-error" message={errors.account_type} />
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
                    <h2 className="text-lg font-semibold">Daftar akun</h2>

                    {accounts.length === 0 ? (
                        <EmptyState title="Belum ada akun kas atau bank." />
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
                                {accounts.map((account) => (
                                    <TableRow key={account.id}>
                                        <TableCell className="font-mono text-xs">{account.code}</TableCell>
                                        <TableCell className="font-medium">{account.name}</TableCell>
                                        <TableCell className="text-muted-foreground">
                                            {TYPE_LABEL[account.account_type]}
                                        </TableCell>
                                        <TableCell>
                                            <Badge variant={account.is_active ? 'success' : 'neutral'}>
                                                {account.is_active ? 'Aktif' : 'Nonaktif'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell>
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
