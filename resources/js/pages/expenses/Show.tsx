import { Head, router } from '@inertiajs/react';
import { AppShell } from '@/layouts/app-shell';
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

            <AppShell
                title="Detail Biaya"
                subtitle={expense.document_number}
                actions={
                    <Button type="button" size="sm" variant="outline" onClick={() => router.get('/expenses')}>
                        Kembali
                    </Button>
                }
            >
                <div className="mx-auto flex w-full max-w-3xl flex-col gap-6">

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
                </div>
            </AppShell>
        </>
    );
}
