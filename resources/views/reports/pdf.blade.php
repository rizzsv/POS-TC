<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $metadata->title }}</title>
    <style>
        @page { margin: 12mm 10mm; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8pt; color: #183044; }
        h1 { font-size: 13pt; margin: 0 0 2mm; }
        .meta { font-size: 7.5pt; color: #4b5f6d; margin-bottom: 3mm; }
        .meta span { display: inline-block; margin-right: 6mm; }
        .note { border-left: 2px solid #15978d; background: #eaf6f3; padding: 2mm 3mm; margin-bottom: 3mm; font-size: 7.5pt; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #12384c; color: #fff; text-align: left; padding: 1.5mm; font-size: 7.5pt; }
        td { padding: 1.3mm; border-bottom: 0.3pt solid #dce5e9; }
        tr:nth-child(even) td { background: #f3f7f8; }
        .right { text-align: right; }
        .totals { margin-top: 4mm; font-size: 8pt; }
        .totals td { border: none; padding: 1mm 2mm; }
        .totals td:first-child { font-weight: bold; }
        .footer { margin-top: 5mm; border-top: 0.3pt solid #dce5e9; padding-top: 2mm; color: #69808d; font-size: 6.5pt; }
    </style>
</head>
<body>
    <h1>{{ $metadata->title }}</h1>

    <div class="meta">
        <span><strong>Periode:</strong> {{ $metadata->period() }}</span>
        <span><strong>Zona waktu:</strong> {{ $metadata->timezone }}</span>
        <span><strong>Dibuat:</strong> {{ $metadata->generatedAt }}</span>
    </div>

    <div class="meta">
        <span><strong>Pemohon:</strong> {{ $metadata->requesterName }} ({{ $metadata->requesterEmail }})</span>
        @foreach ($metadata->filters as [$label, $value])
            <span><strong>{{ $label }}:</strong> {{ $value }}</span>
        @endforeach
    </div>

    @if ($note)
        <div class="note">{{ $note }}</div>
    @endif

    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th class="{{ $column['align'] === 'right' ? 'right' : '' }}">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td class="{{ $column['align'] === 'right' ? 'right' : '' }}">{{ $row[$column['key']] ?? '' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}">Tidak ada data pada periode dan filter ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    @if (! empty($totals))
        <table class="totals">
            @foreach ($totals as $total)
                <tr>
                    <td>{{ $total['label'] }}</td>
                    <td class="right">{{ $total['value'] }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <div class="footer">
        Basis tanggal: tanggal awal inklusif, tanggal akhir eksklusif. Dihasilkan sistem POS(TC).
    </div>
</body>
</html>
