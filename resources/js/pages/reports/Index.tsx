import { Head, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/empty-state';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { AppShell } from '@/layouts/app-shell';

type ReportEntry = { key: string; title: string; note: string };

type ExportRow = {
    id: string;
    report: string;
    report_title: string;
    format: string;
    status: string;
    row_count: number | null;
    size: number | null;
    file_name: string | null;
    expires_at: string | null;
    created_at: string | null;
    downloadable: boolean;
};

type Props = {
    reports: ReportEntry[];
    can_export: boolean;
    exports: ExportRow[];
    timezone: string;
};

const STATUS_LABEL: Record<string, string> = {
    queued: 'Dalam antrean',
    processing: 'Diproses',
    completed: 'Selesai',
    failed: 'Gagal',
};

const STATUS_VARIANT: Record<string, 'neutral' | 'success' | 'warning' | 'destructive'> = {
    queued: 'neutral',
    processing: 'warning',
    completed: 'success',
    failed: 'destructive',
};

function formatSize(bytes: number | null): string {
    if (bytes === null) {
        return '—';
    }
    if (bytes < 1024) {
        return `${bytes} B`;
    }
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

export default function ReportsIndex({ reports, can_export, exports, timezone }: Props) {
    return (
        <>
            <Head title="Laporan" />

            <AppShell
                title="Laporan"
                subtitle={`Laporan usaha. Zona waktu ${timezone}. Tanggal awal inklusif, tanggal akhir eksklusif.`}
            >
                <div className="space-y-6">
                    <section id="report-list" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {reports.map((report) => (
                            <div
                                key={report.key}
                                id={`report-${report.key}`}
                                className="flex flex-col justify-between gap-3 rounded-lg border border-border bg-card p-4"
                            >
                                <div className="space-y-1">
                                    <h2 className="text-sm font-semibold tracking-tight text-foreground">
                                        {report.title}
                                    </h2>
                                    <p className="text-xs leading-relaxed text-muted-foreground">{report.note}</p>
                                </div>
                                <div>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => router.get(`/reports/${report.key}`)}
                                    >
                                        Buka laporan
                                    </Button>
                                </div>
                            </div>
                        ))}
                    </section>

                    {can_export ? (
                        <section className="space-y-3">
                            <h2 className="text-sm font-semibold tracking-tight text-foreground">Ekspor terakhir</h2>

                            {exports.length === 0 ? (
                                <EmptyState
                                    id="exports-empty"
                                    title="Belum ada ekspor."
                                    description="Ekspor melebihi ambang baris diproses di latar belakang dan muncul di sini saat berkas siap diunduh."
                                />
                            ) : (
                                <Table id="exports-table">
                                    <TableHeader>
                                        <tr>
                                            <TableHead>Laporan</TableHead>
                                            <TableHead>Format</TableHead>
                                            <TableHead>Status</TableHead>
                                            <TableHead numeric>Baris</TableHead>
                                            <TableHead numeric>Ukuran</TableHead>
                                            <TableHead>Kedaluwarsa</TableHead>
                                            <TableHead>Unduh</TableHead>
                                        </tr>
                                    </TableHeader>
                                    <TableBody>
                                        {exports.map((row) => (
                                            <TableRow key={row.id}>
                                                <TableCell className="font-medium text-foreground">
                                                    {row.report_title}
                                                </TableCell>
                                                <TableCell className="font-mono text-xs uppercase">
                                                    {row.format}
                                                </TableCell>
                                                <TableCell>
                                                    <Badge variant={STATUS_VARIANT[row.status] ?? 'neutral'}>
                                                        {STATUS_LABEL[row.status] ?? row.status}
                                                    </Badge>
                                                </TableCell>
                                                <TableCell numeric>{row.row_count ?? '—'}</TableCell>
                                                <TableCell numeric>{formatSize(row.size)}</TableCell>
                                                <TableCell className="text-xs text-muted-foreground tabular-nums">
                                                    {row.expires_at ?? '—'}
                                                </TableCell>
                                                <TableCell>
                                                    {row.downloadable ? (
                                                        <a
                                                            className="inline-flex items-center gap-1 text-xs font-medium text-primary-text hover:underline"
                                                            href={`/reports/downloads/${row.id}`}
                                                        >
                                                            <Download className="size-3.5" aria-hidden="true" />
                                                            Unduh
                                                        </a>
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
                    ) : null}
                </div>
            </AppShell>
        </>
    );
}
