import { Head, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

type Props = {
    expense: {
        id: string;
        document_number: string;
        paid_at: string;
        amount: string;
        description: string;
        category: string;
        account: string;
        recorded_by: string;
    };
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

export default function ExpenseShow({ expense }: Props) {
    return (
        <>
            <Head title={`Biaya ${expense.document_number}`} />

            <main className="mx-auto flex min-h-screen w-full max-w-3xl flex-col gap-6 px-6 py-10">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">Detail Biaya</h1>
                        <p className="font-mono text-xs text-muted-foreground">{expense.document_number}</p>
                    </div>

                    <Button type="button" variant="ghost" onClick={() => router.get('/expenses')}>
                        Kembali
                    </Button>
                </header>

                <section id="expense-detail" className="space-y-1 rounded-lg border border-border bg-card p-4 text-sm">
                    <dl className="grid grid-cols-[10rem_1fr] gap-x-3 gap-y-1.5">
                        <dt className="text-muted-foreground">Nomor</dt>
                        <dd className="font-mono text-xs" id="expense-number">
                            {expense.document_number}
                        </dd>
                        <dt className="text-muted-foreground">Tanggal bayar</dt>
                        <dd className="tabular-nums">{expense.paid_at}</dd>
                        <dt className="text-muted-foreground">Kategori</dt>
                        <dd>{expense.category || '—'}</dd>
                        <dt className="text-muted-foreground">Sumber dana</dt>
                        <dd>{expense.account || '—'}</dd>
                        <dt className="text-muted-foreground">Keterangan</dt>
                        <dd>{expense.description}</dd>
                        <dt className="text-muted-foreground">Dicatat oleh</dt>
                        <dd>{expense.recorded_by || '—'}</dd>
                        <dt className="font-medium text-text-secondary">Nominal</dt>
                        <dd id="expense-amount" className="text-base font-semibold tabular-nums">
                            {formatDecimal(expense.amount, 4)}
                        </dd>
                    </dl>
                </section>
            </main>
        </>
    );
}
