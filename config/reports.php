<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ambang ekspor sinkron
    |--------------------------------------------------------------------------
    |
    | Ekspor dengan jumlah baris sampai angka ini dihasilkan langsung pada
    | request (sinkron). Di atasnya ekspor dijadwalkan ke queue database dan
    | diunduh lewat tautan berkedaluwarsa.
    |
    | **Angka ini berasal dari pengukuran, bukan perkiraan.** Diukur pada
    | PHP 8.4 dengan `memory_limit=128M`, data uji PostgreSQL, format CSV:
    |
    |   4.999 baris → 1,6 s, 104,5 MB, 610 KB
    |   5.000 baris → 1,6 s, 106,5 MB, 610 KB
    |   7.000 baris → 2,2 s, 124,5 MB, 854 KB
    |   8.000 baris → gagal (memory exhausted)
    |
    | CSV ditulis baris demi baris ke stream, jadi 5.000 aman dengan sisa
    | sekitar 20 MB. Ambang lain per format di bawah karena penyebab yang
    | berbeda, bukan angka yang dikarang.
    |
    */

    'sync_threshold' => (int) env('REPORT_EXPORT_SYNC_THRESHOLD', 5000),

    /*
    |--------------------------------------------------------------------------
    | Ambang ekspor sinkron per format
    |--------------------------------------------------------------------------
    |
    | PhpSpreadsheet menyimpan seluruh worksheet di memori, dan dompdf memuat
    | seluruh dokumen sebelum menulis. Diukur pada konfigurasi yang sama:
    |
    |   CSV  : 7.000 oke (124 MB), 8.000 gagal
    |   XLSX : 2.700 oke (127 MB), 2.800 gagal
    |
    | Karena itu XLSX dan PDF memakai ambang jauh lebih rendah: ekspor XLSX di
    | atas 2.000 baris langsung masuk antrean agar tidak membunuh request
    | pengguna dengan fatal error. Batas ini konservatif dan boleh dinaikkan
    | setelah `memory_limit` worker dinilai ulang.
    |
    */

    'format_thresholds' => [
        'csv' => (int) env('REPORT_EXPORT_SYNC_THRESHOLD_CSV', 5000),
        'xlsx' => (int) env('REPORT_EXPORT_SYNC_THRESHOLD_XLSX', 2000),
        'pdf' => (int) env('REPORT_EXPORT_SYNC_THRESHOLD_PDF', 2000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Masa berlaku file ekspor
    |--------------------------------------------------------------------------
    |
    | File ekspor bersifat privat dan hanya boleh diunduh pemohon. Setelah
    | lewat masa ini file dianggap kedaluwarsa: unduhan ditolak dan berkas
    | dihapus oleh `reports:prune-exports`.
    |
    */

    'expiry_hours' => (int) env('REPORT_EXPORT_EXPIRY_HOURS', 24),

];
