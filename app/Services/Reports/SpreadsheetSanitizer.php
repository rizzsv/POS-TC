<?php

namespace App\Services\Reports;

/**
 * Sanitasi teks sebelum ditulis ke spreadsheet (FR-RPT-010).
 *
 * Spreadsheet memperlakukan teks yang diawali `=`, `+`, `-`, atau `@` sebagai
 * formula. Karakter kontrol di depan (tab, CR, LF, spasi) tidak menghalangi
 * Excel/LibreOffice menafsirkan formula, jadi karakter itu juga harus
 * diperhitungkan.
 *
 * Aturan aman: awali dengan kutip tunggal (`'`). Excel dan LibreOffice
 * menampilkannya sebagai penanda teks — isi tetap sama saat dibaca, tetapi
 * tidak dieksekusi. Ini satu-satunya mitigasi yang umum dipakai dan tidak
 * mengubah isi data.
 *
 * **Nilai numerik tidak disentuh.** Nominal dan kuantitas berasal dari kolom
 * decimal basis data, bukan dari masukan pengguna, dan ditulis sebagai cell
 * numerik oleh penulis XLSX. Hanya teks bebas (nama barang, keterangan,
 * pemasok) yang disanitasi.
 */
final class SpreadsheetSanitizer
{
    /**
     * Karakter yang memicu interpretasi formula.
     *
     * @var array<int, string>
     */
    private const TRIGGERS = ['=', '+', '-', '@'];

    /**
     * Sanitasi satu nilai teks.
     *
     * Bila nilai ternyata diawali karakter kontrol/spasi lalu karakter pemicu,
     * kutip tunggal ditaruh **sebelum karakter pertama**, bukan setelah spasi:
     * Excel memangkas spasi di depan saat memutuskan apakah cell adalah
     * formula, sehingga `' '=1+1` tetap berbahaya sedangkan `'  =1+1` diamankan.
     */
    public static function text(string $value): string
    {
        if ($value === '') {
            return $value;
        }

        // Nilai yang sudah diamankan tidak disanitasi dua kali.
        if (str_starts_with($value, "'")) {
            return $value;
        }

        $probe = ltrim($value, " \t\r\n\x0B\f\x00");

        if ($probe === '') {
            return $value;
        }

        $first = $probe[0];

        if (! in_array($first, self::TRIGGERS, true)) {
            return $value;
        }

        return "'".$value;
    }

    /**
     * Sanitasi seluruh baris teks pada satu baris laporan.
     *
     * Kunci yang isinya numerik tidak disentuh agar tetap menjadi cell angka.
     *
     * @param  array<string, string>  $row
     * @param  array<int, string>  $numericKeys
     * @return array<string, string>
     */
    public static function row(array $row, array $numericKeys): array
    {
        foreach ($row as $key => $value) {
            if (in_array($key, $numericKeys, true)) {
                continue;
            }

            if (is_string($value)) {
                $row[$key] = self::text($value);
            }
        }

        return $row;
    }
}
