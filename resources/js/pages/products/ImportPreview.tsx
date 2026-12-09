import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import { Alert } from '@/components/ui/alert';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { AppShell } from '@/layouts/app-shell';

type RowError = { line: number; column: string | null; value: string | null; code: string; message: string };
type Sample = { id: string; line: number; valid: boolean; values: Record<string, string> };

type Props = {
    batch: {
        id: string;
        original_name: string;
        status: string;
        total_rows: number;
        valid_rows: number;
        invalid_rows: number;
        failure_reason: string | null;
        created_at: string | null;
        posted_at: string | null;
        postable: boolean;
    };
    errors: { id: string; line: number; errors: RowError[] }[];
    error_total: number;
    error_page: number;
    error_per_page: number;
    samples: Sample[];
};

const STATUS_LABEL: Record<string, string> = {
    uploaded: 'Diunggah',
    validated: 'Tervalidasi',
    posting: 'Sedang diposting',
    posted: 'Diposting',
    failed: 'Gagal',
    rejected: 'Ditolak',
};

const STATUS_VARIANT: Record<string, 'neutral' | 'info' | 'warning' | 'success' | 'destructive'> = {
    uploaded: 'neutral',
    validated: 'info',
    posting: 'warning',
    posted: 'success',
    failed: 'destructive',
    rejected: 'destructive',
};

export default function ProductsImportPreview({
    batch,
    errors,
    error_total,
    error_page,
    error_per_page,
    samples,
}: Props) {
    const pageErrors = usePage<{ errors?: Record<string, string> }>().props.errors;
    const { post, processing } = useForm({});
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [networkError, setNetworkError] = useState<string | null>(null);
    const activePostRef = useRef(false);

    const totalPages = Math.max(1, Math.ceil(error_total / error_per_page));

    const executePost = () => {
        if (processing || activePostRef.current || !batch.postable) {
            return;
        }
        activePostRef.current = true;
        setNetworkError(null);

        post(`/products/import/${batch.id}/post`, {
            preserveScroll: true,
            onSuccess: () => {
                activePostRef.current = false;
                setConfirmOpen(false);
            },
            onError: () => {
                activePostRef.current = false;
                setConfirmOpen(false);
            },
            onNetworkError: () => {
                activePostRef.current = false;
                setConfirmOpen(false);
                setNetworkError(
                    'Gangguan jaringan saat memposting batch. Periksa status batch atau coba ulang — posting bersifat idempoten sehingga tidak menggandakan barang.',
                );
                return false;
            },
            onHttpException: () => {
                activePostRef.current = false;
                setConfirmOpen(false);
                setNetworkError('Server gagal memproses posting batch. Muat ulang halaman atau coba lagi.');
                return false;
            },
            onFinish: () => {
                activePostRef.current = false;
            },
        });
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        if (processing || !batch.postable) {
            return;
        }
        setConfirmOpen(true);
    };

    return (
        <>
            <Head title="Pratinjau Impor" />

            <AppShell
                title="Pratinjau Impor"
                subtitle={batch.original_name}
                actions={
                    <Button type="button" size="sm" variant="outline" onClick={() => router.get('/products/import')}>
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Kembali ke impor
                    </Button>
                }
            >
                <div className="space-y-6">
                    <section
                        id="import-summary"
                        aria-busy={processing}
                        className="grid gap-4 rounded-lg border border-border bg-card p-4 sm:grid-cols-2 lg:grid-cols-4"
                    >
                        <div className="space-y-1">
                            <p className="text-xs text-muted-foreground">Status batch</p>
                            <div>
                                <Badge variant={STATUS_VARIANT[batch.status] ?? 'neutral'}>
                                    {STATUS_LABEL[batch.status] ?? batch.status}
                                </Badge>
                            </div>
                        </div>
                        <div className="space-y-1">
                            <p className="text-xs text-muted-foreground">Total baris</p>
                            <p className="text-lg font-semibold text-foreground tabular-nums">{batch.total_rows}</p>
                        </div>
                        <div className="space-y-1">
                            <p className="text-xs text-muted-foreground">Baris valid</p>
                            <p className="text-lg font-semibold text-success-text tabular-nums">{batch.valid_rows}</p>
                        </div>
                        <div className="space-y-1">
                            <p className="text-xs text-muted-foreground">Baris tidak valid</p>
                            <p className="text-lg font-semibold text-destructive tabular-nums">{batch.invalid_rows}</p>
                        </div>
                    </section>

                    {batch.failure_reason ? (
                        <Alert id="import-failure" variant="destructive">
                            {batch.failure_reason}
                        </Alert>
                    ) : null}

                    {pageErrors?.batch ? (
                        <Alert id="import-batch-error" variant="destructive">
                            {pageErrors.batch}
                        </Alert>
                    ) : null}

                    {networkError ? (
                        <Alert id="import-post-network-error" variant="warning">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span>{networkError}</span>
                                <Button
                                    id="import-post-retry"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => router.reload()}
                                >
                                    Muat ulang status
                                </Button>
                            </div>
                        </Alert>
                    ) : null}

                    {batch.status === 'posted' ? (
                        <Alert id="import-posted" variant="success">
                            Batch berhasil diposting pada {batch.posted_at ?? '—'} ({batch.valid_rows} barang dibuat).
                            Mengirim ulang tidak akan menggandakan data.
                        </Alert>
                    ) : null}

                    {errors.length > 0 ? (
                        <section id="import-errors" className="space-y-3">
                            <h2 className="text-sm font-semibold tracking-tight text-foreground">
                                Kesalahan ({error_total} baris · halaman {error_page} dari {totalPages})
                            </h2>

                            <Table>
                                <TableHeader>
                                    <tr>
                                        <TableHead numeric>Baris</TableHead>
                                        <TableHead>Kolom</TableHead>
                                        <TableHead>Nilai</TableHead>
                                        <TableHead>Keterangan</TableHead>
                                    </tr>
                                </TableHeader>
                                <TableBody>
                                    {errors.flatMap((row) =>
                                        row.errors.map((error, index) => (
                                            <TableRow key={`${row.id}-${index}`}>
                                                <TableCell numeric>{error.line}</TableCell>
                                                <TableCell className="font-mono text-xs">{error.column ?? '—'}</TableCell>
                                                <TableCell className="font-mono text-xs">{error.value ?? '—'}</TableCell>
                                                <TableCell>
                                                    <span>{error.message}</span>{' '}
                                                    <span className="text-xs text-muted-foreground">({error.code})</span>
                                                </TableCell>
                                            </TableRow>
                                        )),
                                    )}
                                </TableBody>
                            </Table>

                            {totalPages > 1 ? (
                                <div className="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={processing || error_page <= 1}
                                        onClick={() =>
                                            router.get(`/products/import/${batch.id}`, { page: error_page - 1 })
                                        }
                                    >
                                        Sebelumnya
                                    </Button>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={processing || error_page >= totalPages}
                                        onClick={() =>
                                            router.get(`/products/import/${batch.id}`, { page: error_page + 1 })
                                        }
                                    >
                                        Berikutnya
                                    </Button>
                                </div>
                            ) : null}
                        </section>
                    ) : (
                        <Alert id="import-no-errors" variant="info">
                            Tidak ada kesalahan. Seluruh {batch.valid_rows} baris siap diposting secara atomik.
                        </Alert>
                    )}

                    <section id="import-samples" className="space-y-3">
                        <h2 className="text-sm font-semibold tracking-tight text-foreground">
                            Pratinjau baris (20 baris pertama)
                        </h2>

                        {samples.length === 0 ? (
                            <EmptyState title="Tidak ada baris pada berkas ini." />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <tr>
                                        <TableHead numeric>Baris</TableHead>
                                        <TableHead>SKU</TableHead>
                                        <TableHead>Nama</TableHead>
                                        <TableHead>Status</TableHead>
                                    </tr>
                                </TableHeader>
                                <TableBody>
                                    {samples.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell numeric>{row.line}</TableCell>
                                            <TableCell className="font-mono text-xs">{row.values.sku ?? ''}</TableCell>
                                            <TableCell>{row.values.nama ?? ''}</TableCell>
                                            <TableCell>
                                                <Badge variant={row.valid ? 'success' : 'destructive'}>
                                                    {row.valid ? 'Valid' : 'Tidak valid'}
                                                </Badge>
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </section>

                    <form onSubmit={submit} className="flex flex-wrap items-center gap-3">
                        <Button
                            id="import-post"
                            type="submit"
                            loading={processing}
                            disabled={processing || !batch.postable}
                        >
                            {processing ? 'Memposting…' : `Posting ${batch.valid_rows} barang`}
                        </Button>
                        <span className="text-xs text-muted-foreground">
                            Posting hanya aktif bila seluruh baris valid. Satu baris invalid membatalkan seluruh batch.
                        </span>
                    </form>
                </div>

                <AlertDialog
                    open={confirmOpen}
                    onOpenChange={(nextOpen) => {
                        if (!processing) {
                            setConfirmOpen(nextOpen);
                        }
                    }}
                >
                    <AlertDialogContent id="import-confirm-dialog">
                        <AlertDialogHeader>
                            <AlertDialogTitle>Konfirmasi posting impor barang</AlertDialogTitle>
                            <AlertDialogDescription>
                                Sebanyak {batch.valid_rows} barang akan dibuat secara atomik dalam satu transaksi
                                database. Saldo stok dan HPP tidak berubah.
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel disabled={processing}>Batal</AlertDialogCancel>
                            <AlertDialogAction
                                id="import-confirm-submit"
                                disabled={processing}
                                onClick={(e) => {
                                    e.preventDefault();
                                    executePost();
                                }}
                            >
                                {processing ? 'Memposting…' : 'Konfirmasi & posting'}
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </AppShell>
        </>
    );
}
