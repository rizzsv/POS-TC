import { Head, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, Upload } from 'lucide-react';
import { useRef, useState, type FormEvent } from 'react';
import { Alert } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { FieldError } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { AppShell } from '@/layouts/app-shell';

type Column = { key: string; header: string; required: boolean; note: string };

type BatchSummary = {
    id: string;
    original_name: string;
    status: string;
    total_rows: number;
    valid_rows: number;
    invalid_rows: number;
    created_at: string | null;
};

type Props = {
    columns: Column[];
    max_rows: number;
    max_bytes: number;
    precision: { price: number; quantity: number };
    references: {
        categories: { id: string; code: string; name: string }[];
        units: { id: string; code: string; name: string }[];
    };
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
    } | null;
    batches: BatchSummary[];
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

export default function ProductsImport({
    columns,
    max_rows,
    max_bytes,
    precision,
    references,
    batch,
    batches,
}: Props) {
    const { data, setData, post, processing, errors, reset } = useForm<{ file: File | null }>({ file: null });
    const [uploadError, setUploadError] = useState<string | null>(null);
    const activeUploadRef = useRef(false);

    const runUpload = () => {
        if (processing || activeUploadRef.current || data.file === null) {
            return;
        }
        activeUploadRef.current = true;
        setUploadError(null);

        post('/products/import', {
            forceFormData: true,
            onSuccess: () => {
                activeUploadRef.current = false;
                reset('file');
            },
            onError: () => {
                activeUploadRef.current = false;
            },
            onNetworkError: () => {
                activeUploadRef.current = false;
                setUploadError('Gangguan jaringan saat mengunggah berkas CSV. Tidak ada data master yang berubah. Coba lagi.');
                return false;
            },
            onHttpException: () => {
                activeUploadRef.current = false;
                setUploadError('Server gagal memproses unggahan berkas CSV. Coba lagi.');
                return false;
            },
            onFinish: () => {
                activeUploadRef.current = false;
            },
        });
    };

    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        runUpload();
    };

    const maxMb = Math.round(max_bytes / 1024 / 1024);

    return (
        <>
            <Head title="Impor Barang" />

            <AppShell
                title="Impor Barang"
                subtitle={`Impor master barang dari CSV. Maksimal ${max_rows} baris dan ${maxMb} MB per berkas.`}
                actions={
                    <Button type="button" size="sm" variant="outline" onClick={() => router.get('/products')}>
                        <ArrowLeft className="size-4" aria-hidden="true" />
                        Daftar barang
                    </Button>
                }
            >
                <div className="space-y-6">
                    {uploadError ? (
                        <Alert id="import-upload-error" variant="destructive">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <span>{uploadError}</span>
                                <Button
                                    id="import-upload-retry"
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    disabled={processing || data.file === null}
                                    onClick={runUpload}
                                >
                                    Coba lagi
                                </Button>
                            </div>
                        </Alert>
                    ) : null}

                    <section id="import-upload" className="space-y-4 rounded-lg border border-border bg-card p-4">
                        <div className="space-y-1">
                            <h2 className="text-sm font-semibold tracking-tight text-foreground">Unggah berkas CSV</h2>
                            <p className="text-xs text-muted-foreground">
                                Unggahan hanya memvalidasi dan menampilkan pratinjau. Data master barang belum berubah
                                sampai Anda mengonfirmasi posting pada halaman pratinjau.
                            </p>
                        </div>

                        <form onSubmit={submit} className="space-y-3">
                            <div className="space-y-1.5">
                                <Label htmlFor="import-file">Berkas CSV</Label>
                                <input
                                    id="import-file"
                                    type="file"
                                    accept=".csv,text/csv"
                                    disabled={processing}
                                    onChange={(e) => {
                                        setData('file', e.target.files?.[0] ?? null);
                                        setUploadError(null);
                                    }}
                                    aria-invalid={errors.file ? true : undefined}
                                    aria-describedby={errors.file ? 'import-file-error' : undefined}
                                    className="block w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground file:mr-3 file:rounded-md file:border-0 file:bg-surface-subtle file:px-3 file:py-1 file:text-xs file:font-medium file:text-foreground disabled:opacity-60"
                                />
                                <FieldError id="import-file-error" message={errors.file} />
                            </div>

                            <div className="flex flex-wrap items-center gap-2">
                                <Button
                                    id="import-submit"
                                    type="submit"
                                    loading={processing}
                                    disabled={processing || data.file === null}
                                >
                                    <Upload className="size-4" aria-hidden="true" />
                                    {processing ? 'Memvalidasi…' : 'Unggah dan pratinjau'}
                                </Button>
                                <a
                                    id="import-template-download"
                                    className="inline-flex h-9 items-center gap-1.5 rounded-md border border-border bg-card px-3 text-sm font-medium text-foreground transition-colors hover:bg-surface-subtle"
                                    href="/products/import/template"
                                >
                                    <Download className="size-4" aria-hidden="true" />
                                    Unduh template CSV
                                </a>
                            </div>
                        </form>
                    </section>

                    {batch ? (
                        <section id="import-latest" className="space-y-3 rounded-lg border border-border bg-card p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-sm font-semibold tracking-tight text-foreground">Batch terakhir</h2>
                                <Badge variant={STATUS_VARIANT[batch.status] ?? 'neutral'}>
                                    {STATUS_LABEL[batch.status] ?? batch.status}
                                </Badge>
                            </div>
                            <p className="text-sm font-medium text-foreground">{batch.original_name}</p>
                            <p className="text-xs text-muted-foreground tabular-nums">
                                {batch.total_rows} baris · {batch.valid_rows} valid · {batch.invalid_rows} tidak valid
                            </p>
                            {batch.failure_reason ? (
                                <Alert variant="destructive">{batch.failure_reason}</Alert>
                            ) : null}
                            <div>
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="outline"
                                    onClick={() => router.get(`/products/import/${batch.id}`)}
                                >
                                    Buka pratinjau
                                </Button>
                            </div>
                        </section>
                    ) : null}

                    <section id="import-columns" className="space-y-3">
                        <div className="space-y-1">
                            <h2 className="text-sm font-semibold tracking-tight text-foreground">
                                Panduan kolom template
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Pemisah kolom: titik koma (;) atau koma (,). Encoding UTF-8 (BOM didukung). Harga
                                maksimal {precision.price} desimal, stok minimum maksimal {precision.quantity} desimal,
                                tanpa pemisah ribuan.
                            </p>
                        </div>

                        <Table>
                            <TableHeader>
                                <tr>
                                    <TableHead>Kolom</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Petunjuk</TableHead>
                                </tr>
                            </TableHeader>
                            <TableBody>
                                {columns.map((column) => (
                                    <TableRow key={column.key}>
                                        <TableCell className="font-mono text-xs">{column.header}</TableCell>
                                        <TableCell>
                                            <Badge variant={column.required ? 'primary' : 'neutral'}>
                                                {column.required ? 'Wajib' : 'Opsional'}
                                            </Badge>
                                        </TableCell>
                                        <TableCell className="text-xs text-muted-foreground">{column.note}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </section>

                    <section id="import-references" className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-1.5 rounded-lg border border-border bg-card p-4">
                            <h3 className="text-sm font-semibold text-foreground">Kategori tersedia</h3>
                            <p className="text-xs text-muted-foreground">Impor tidak membuat kategori baru.</p>
                            <p className="pt-1 font-mono text-xs text-foreground">
                                {references.categories.length === 0
                                    ? 'Belum ada kategori'
                                    : references.categories.map((c) => c.code).join(', ')}
                            </p>
                        </div>
                        <div className="space-y-1.5 rounded-lg border border-border bg-card p-4">
                            <h3 className="text-sm font-semibold text-foreground">Satuan tersedia</h3>
                            <p className="text-xs text-muted-foreground">Impor tidak membuat satuan baru.</p>
                            <p className="pt-1 font-mono text-xs text-foreground">
                                {references.units.length === 0
                                    ? 'Belum ada satuan'
                                    : references.units.map((u) => u.code).join(', ')}
                            </p>
                        </div>
                    </section>

                    <section id="import-history" className="space-y-3">
                        <h2 className="text-sm font-semibold tracking-tight text-foreground">Riwayat impor</h2>

                        {batches.length === 0 ? (
                            <EmptyState id="import-empty" title="Belum ada impor." />
                        ) : (
                            <Table>
                                <TableHeader>
                                    <tr>
                                        <TableHead>Berkas</TableHead>
                                        <TableHead>Status</TableHead>
                                        <TableHead numeric>Baris</TableHead>
                                        <TableHead numeric>Valid</TableHead>
                                        <TableHead numeric>Tidak valid</TableHead>
                                        <TableHead>Waktu</TableHead>
                                    </tr>
                                </TableHeader>
                                <TableBody>
                                    {batches.map((row) => (
                                        <TableRow key={row.id}>
                                            <TableCell>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="ghost"
                                                    className="h-auto p-0 text-primary-text hover:underline"
                                                    onClick={() => router.get(`/products/import/${row.id}`)}
                                                >
                                                    {row.original_name}
                                                </Button>
                                            </TableCell>
                                            <TableCell>
                                                <Badge variant={STATUS_VARIANT[row.status] ?? 'neutral'}>
                                                    {STATUS_LABEL[row.status] ?? row.status}
                                                </Badge>
                                            </TableCell>
                                            <TableCell numeric>{row.total_rows}</TableCell>
                                            <TableCell numeric>{row.valid_rows}</TableCell>
                                            <TableCell numeric>{row.invalid_rows}</TableCell>
                                            <TableCell className="text-xs text-muted-foreground tabular-nums">
                                                {row.created_at ?? '—'}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        )}
                    </section>
                </div>
            </AppShell>
        </>
    );
}
