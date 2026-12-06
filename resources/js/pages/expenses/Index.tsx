import { Head, router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import { Button } from '@/components/ui/button';

type ExpenseRow = {
    id: string;
    document_number: string;
    paid_at: string;
    amount: string;
    description: string;
};

type AccountRow = {
    id: string;
    code: string;
    name: string;
    account_type: string;
    balance: string;
};

type CategoryRow = { id: string; code: string; name: string; is_operating_expense: boolean };

type Props = {
    expenses: ExpenseRow[];
    accounts: AccountRow[];
    categories: CategoryRow[];
    filters: { search: string; category: string; from: string; to: string };
    today: string;
};

function formatDecimal(value: string, maxFraction: number): string {
    const normalized = value.includes('.') ? value : `${value}.0`;
    const negative = normalized.startsWith('-');
    const [rawInteger = '0', rawFraction = ''] = normalized.replace('-', '').split('.');
    const grouped = rawInteger.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    const trimmed = rawFraction.replace(/0+$/, '').slice(0, maxFraction);
    const body = trimmed.length > 0 ? `${grouped},${trimmed}` : grouped;

    return negative ? `-${body}` : body;
}

function newIdempotencyKey(): string {
    return `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

export default function ExpensesIndex({ expenses, accounts, categories, filters, today }: Props) {
    const initialKey = useMemo(() => newIdempotencyKey(), []);
    const [search, setSearch] = useState(filters.search);

    const { data, setData, post, processing, errors, reset } = useForm({
        expense_category_id: categories[0]?.id ?? '',
        account_id: accounts[0]?.id ?? '',
        paid_at: today,
        amount: '',
        description: '',
        idempotency_key: initialKey,
    });

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();

        if (processing) {
            return;
        }

        post('/expenses', {
            preserveScroll: true,
            onSuccess: () => {
                reset('amount', 'description');
                setData('idempotency_key', newIdempotencyKey());
            },
        });
    };

    const applyFilter = (patch: Partial<Props['filters']>) => {
        router.get('/expenses', { ...filters, ...patch }, { preserveState: true, replace: true });
    };

    const errorFor = (key: string): string | undefined => (errors as Record<string, string>)[key];

    return (
        <>
            <Head title="Biaya" />

            <main className="mx-auto flex min-h-screen w-full max-w-6xl flex-col gap-8 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Biaya</h1>
                        <p className="text-sm text-muted-foreground">
                            Pengeluaran operasional yang sudah dibayar. Setiap biaya mengurangi kas/bank.
                        </p>
                    </div>

                    <div className="flex gap-2">
                        <Button type="button" variant="ghost" onClick={() => router.get('/pos')}>
                            Kasir
                        </Button>
                        <Button type="button" variant="ghost" onClick={() => router.get('/purchases')}>
                            Pembelian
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

                <section id="account-balances" className="space-y-2 rounded-md border p-4">
                    <h2 className="text-sm font-medium">Saldo akun (dari ledger)</h2>
                    {accounts.length === 0 ? (
                        <p className="text-sm text-muted-foreground">Belum ada akun aktif.</p>
                    ) : (
                        <ul className="grid gap-1 text-sm sm:grid-cols-2 lg:grid-cols-3">
                            {accounts.map((a) => (
                                <li key={a.id} className="flex justify-between gap-2">
                                    <span className="text-muted-foreground">
                                        {a.code} — {a.name}
                                    </span>
                                    <span
                                        className={`tabular-nums ${a.balance.startsWith('-') ? 'text-destructive' : ''}`}
                                        data-testid={`balance-${a.code}`}
                                    >
                                        {formatDecimal(a.balance, 4)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <form onSubmit={submit} className="space-y-4 rounded-md border p-4" noValidate>
                    <h2 className="text-lg font-medium">Catat biaya</h2>

                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="space-y-1.5">
                            <label htmlFor="exp-category" className="text-sm font-medium">
                                Kategori
                            </label>
                            <select
                                id="exp-category"
                                value={data.expense_category_id}
                                onChange={(e) => setData('expense_category_id', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            >
                                {categories.length === 0 ? <option value="">Belum ada kategori</option> : null}
                                {categories.map((c) => (
                                    <option key={c.id} value={c.id}>
                                        {c.code} — {c.name}
                                    </option>
                                ))}
                            </select>
                            {errorFor('expense_category_id') ? (
                                <p className="text-sm text-destructive">{errorFor('expense_category_id')}</p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="exp-account" className="text-sm font-medium">
                                Sumber dana
                            </label>
                            <select
                                id="exp-account"
                                value={data.account_id}
                                onChange={(e) => setData('account_id', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            >
                                {accounts.length === 0 ? <option value="">Belum ada akun</option> : null}
                                {accounts.map((a) => (
                                    <option key={a.id} value={a.id}>
                                        {a.code} — {a.name}
                                    </option>
                                ))}
                            </select>
                            {errorFor('account_id') ? (
                                <p className="text-sm text-destructive">{errorFor('account_id')}</p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="exp-date" className="text-sm font-medium">
                                Tanggal bayar
                            </label>
                            <input
                                id="exp-date"
                                type="date"
                                max={today}
                                value={data.paid_at}
                                onChange={(e) => setData('paid_at', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            />
                            {errorFor('paid_at') ? (
                                <p className="text-sm text-destructive">{errorFor('paid_at')}</p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5">
                            <label htmlFor="exp-amount" className="text-sm font-medium">
                                Nominal
                            </label>
                            <input
                                id="exp-amount"
                                inputMode="decimal"
                                value={data.amount}
                                onChange={(e) => setData('amount', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            />
                            {errorFor('amount') ? (
                                <p className="text-sm text-destructive">{errorFor('amount')}</p>
                            ) : null}
                        </div>

                        <div className="space-y-1.5 sm:col-span-2 lg:col-span-3">
                            <label htmlFor="exp-desc" className="text-sm font-medium">
                                Keterangan
                            </label>
                            <input
                                id="exp-desc"
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                            />
                            {errorFor('description') ? (
                                <p className="text-sm text-destructive">{errorFor('description')}</p>
                            ) : null}
                        </div>

                        <div className="flex items-end">
                            <Button id="exp-submit" type="submit" disabled={processing}>
                                {processing ? 'Menyimpan…' : 'Simpan biaya'}
                            </Button>
                        </div>
                    </div>
                </form>

                <section className="flex flex-wrap items-end gap-2">
                    <div className="flex-1 space-y-1.5">
                        <label htmlFor="exp-search" className="text-sm font-medium">
                            Cari nomor atau keterangan
                        </label>
                        <input
                            id="exp-search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    applyFilter({ search });
                                }
                            }}
                            className="h-9 w-full rounded-md border bg-background px-3 text-sm"
                        />
                    </div>
                    <div className="space-y-1.5">
                        <label htmlFor="exp-from" className="text-sm font-medium">
                            Dari
                        </label>
                        <input
                            id="exp-from"
                            type="date"
                            value={filters.from}
                            onChange={(e) => applyFilter({ from: e.target.value })}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        />
                    </div>
                    <div className="space-y-1.5">
                        <label htmlFor="exp-to" className="text-sm font-medium">
                            Sampai
                        </label>
                        <input
                            id="exp-to"
                            type="date"
                            value={filters.to}
                            onChange={(e) => applyFilter({ to: e.target.value })}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        />
                    </div>
                    <div className="space-y-1.5">
                        <label htmlFor="exp-filter-cat" className="text-sm font-medium">
                            Kategori
                        </label>
                        <select
                            id="exp-filter-cat"
                            value={filters.category}
                            onChange={(e) => applyFilter({ category: e.target.value })}
                            className="h-9 rounded-md border bg-background px-3 text-sm"
                        >
                            <option value="">Semua</option>
                            {categories.map((c) => (
                                <option key={c.id} value={c.id}>
                                    {c.name}
                                </option>
                            ))}
                        </select>
                    </div>
                </section>

                <section className="space-y-3">
                    <h2 className="text-lg font-medium">Histori biaya</h2>

                    {expenses.length === 0 ? (
                        <p
                            id="expense-empty"
                            className="rounded-md border border-dashed px-4 py-8 text-center text-sm text-muted-foreground"
                        >
                            Belum ada biaya tercatat.
                        </p>
                    ) : (
                        <div className="overflow-x-auto rounded-md border">
                            <table id="expense-table" className="w-full text-left text-sm">
                                <thead className="bg-muted text-muted-foreground">
                                    <tr>
                                        <th className="px-3 py-2 font-medium">Nomor</th>
                                        <th className="px-3 py-2 font-medium">Tanggal</th>
                                        <th className="px-3 py-2 font-medium">Keterangan</th>
                                        <th className="px-3 py-2 text-right font-medium">Nominal</th>
                                        <th className="px-3 py-2 font-medium">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {expenses.map((row) => (
                                        <tr key={row.id} className="border-t">
                                            <td className="px-3 py-2 font-mono text-xs">{row.document_number}</td>
                                            <td className="px-3 py-2">{row.paid_at}</td>
                                            <td className="px-3 py-2">{row.description}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {formatDecimal(row.amount, 4)}
                                            </td>
                                            <td className="px-3 py-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() => router.get(`/expenses/${row.id}`)}
                                                >
                                                    Detail
                                                </Button>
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
