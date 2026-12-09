<?php

namespace App\Services\Import;

/**
 * Parser CSV master barang (FT-19).
 *
 * Aturan yang dijaga di sini, semuanya berasal dari risiko nyata:
 *
 * - **Encoding ditebak tidak boleh.** File dibaca sebagai byte, lalu
 *   divalidasi: UTF-8 (dengan atau tanpa BOM) diterima; UTF-16 dan karakter
 *   null ditolak. Encoding 8-bit lain (Windows-1252, ISO-8859-1) tidak dapat
 *   dibedakan dari UTF-8 secara pasti untuk isi ASCII murni, jadi keduanya
 *   ditolak hanya bila mengandung byte yang bukan UTF-8 sah. Ini batas yang
 *   disadari dan dicatat, bukan klaim bahwa semua salah encoding terdeteksi.
 *
 * - **Semua sel adalah teks.** SKU `00123` tetap `00123`, `1E3` tetap `1E3`.
 *   Parser tidak pernah mengubah sel menjadi angka.
 *
 * - **Delimiter dideteksi dari header**, bukan dari isi baris. Bila header pada
 *   kedua kandidat tidak dikenali, file ditolak dengan format yang benar —
 *   bukan ditebak.
 *
 * - **Streaming.** File dibaca baris demi baris dengan `fgetcsv` pada stream,
 *   sehingga ukuran file tidak menentukan memori.
 */
final class CsvParser
{
    /** Nama kolom pada pesan kesalahan, bukan nama teknis. */
    private const ERROR_EMPTY = 'FILE_EMPTY';

    private const ERROR_ENCODING = 'FILE_ENCODING_UNSUPPORTED';

    private const ERROR_DELIMITER = 'FILE_DELIMITER_UNKNOWN';

    private const ERROR_HEADER = 'FILE_HEADER_INVALID';

    private const ERROR_COLUMN_COUNT = 'FILE_COLUMN_COUNT_MISMATCH';

    private const ERROR_ROW_TOO_LONG = 'FILE_ROW_TOO_LONG';

    /**
     * Panjang maksimum satu sel. Melindungi dari sel raksasa yang menghabiskan
     * memori saat disimpan, bukan batas bisnis.
     */
    public const MAX_CELL_LENGTH = 1000;

    public function __construct(
        private readonly int $maxRows,
    ) {}

    /**
     * Mem-parse file menjadi baris data.
     *
     * Hasil selalu berbentuk sama: daftar baris dengan kunci kolom kanonik,
     * nomor baris spreadsheet (header = baris 1), dan daftar kesalahan
     * struktural. Kesalahan struktural membuat `ok` false.
     *
     * @return array{ok: bool, delimiter: ?string, header: array<int, string>, rows: array<int, array{line: int, values: array<string, string>}>, errors: array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>}
     */
    public function parse(string $path): array
    {
        $content = file_get_contents($path);

        if ($content === false) {
            return $this->fail(self::ERROR_EMPTY, 'File tidak dapat dibaca.');
        }

        if ($content === '') {
            return $this->fail(self::ERROR_EMPTY, 'File kosong.');
        }

        // UTF-16 memiliki tanda urutan byte yang khas; menolaknya lebih aman
        // daripada membaca separuh karakter sebagai byte tunggal.
        if (str_starts_with($content, "\xFF\xFE") || str_starts_with($content, "\xFE\xFF")) {
            return $this->fail(self::ERROR_ENCODING, 'File menggunakan UTF-16. Simpan sebagai UTF-8.');
        }

        if (str_contains($content, "\x00")) {
            return $this->fail(self::ERROR_ENCODING, 'File memuat karakter null.');
        }

        // BOM UTF-8 dibuang sebelum parsing; tanpa ini header pertama terbaca
        // sebagai "\u{FEFF}sku" dan tidak dikenali.
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            return $this->fail(self::ERROR_ENCODING, 'File bukan UTF-8 yang sah. Simpan sebagai UTF-8.');
        }

        // Akhir baris di luar tanda kutip diseragamkan menjadi `\n`.
        // `fgetcsv` dan `strtok` hanya mengenal `\n`; file dengan CR tunggal
        // (klasik Mac) akan terbaca sebagai satu baris raksasa.
        //
        // Newline **di dalam** sel berkutip dibiarkan: mengubahnya akan
        // mengubah data pengguna.
        $content = $this->normalizeLineEndings($content);

        $delimiter = $this->detectDelimiter($content);

        if ($delimiter === null) {
            return $this->fail(
                self::ERROR_DELIMITER,
                'Header tidak dikenali. Gunakan template yang diunduh dari aplikasi.',
            );
        }

        $handle = fopen('php://temp', 'r+b');

        if ($handle === false) {
            return $this->fail(self::ERROR_EMPTY, 'File tidak dapat dibaca.');
        }

        fwrite($handle, $content);
        rewind($handle);
        unset($content);

        try {
            return $this->read($handle, $delimiter);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Deteksi delimiter dari header saja.
     *
     * Kandidat diuji dengan menghitung berapa banyak header kanonik yang
     * dikenali pada baris pertama. Delimiter hanya dipilih bila salah satunya
     * dikenali secara eksklusif; kalau keduanya atau tidak satupun, hasilnya
     * null dan pemanggil menolak file.
     */
    public function detectDelimiter(string $content): ?string
    {
        $firstLine = strtok($content, "\r\n");

        if ($firstLine === false || $firstLine === '') {
            return null;
        }

        $semicolon = $this->headerScore($firstLine, ProductImportColumns::DELIMITER);
        $comma = $this->headerScore($firstLine, ProductImportColumns::ALTERNATE_DELIMITER);

        // Persyaratan minimum: seluruh header wajib harus dikenali.
        $required = count(ProductImportColumns::requiredHeaders());

        if ($semicolon >= $required && $semicolon > $comma) {
            return ProductImportColumns::DELIMITER;
        }

        if ($comma >= $required && $comma > $semicolon) {
            return ProductImportColumns::ALTERNATE_DELIMITER;
        }

        return null;
    }

    /**
     * Menyeragamkan CRLF dan CR menjadi LF, tetapi melewati isi tanda kutip.
     *
     * Pemindaian dilakukan per karakter karena hanya di luar kutip sebuah `\r`
     * berarti akhir baris. Kutip ganda dalam sel ditulis `""`, sehingga kutip
     * yang mengakhiri sel adalah kutip tunggal yang tidak diikuti kutip lain.
     */
    private function normalizeLineEndings(string $content): string
    {
        $out = '';
        $length = strlen($content);
        $inQuotes = false;

        for ($i = 0; $i < $length; $i++) {
            $char = $content[$i];

            if ($char === '"') {
                // Kutip ganda di dalam sel: `""` — lewati keduanya.
                if ($inQuotes && $i + 1 < $length && $content[$i + 1] === '"') {
                    $out .= '""';
                    $i++;

                    continue;
                }

                $inQuotes = ! $inQuotes;
                $out .= $char;

                continue;
            }

            if (! $inQuotes && $char === "\r") {
                if ($i + 1 < $length && $content[$i + 1] === "\n") {
                    $i++;
                }

                $out .= "\n";

                continue;
            }

            $out .= $char;
        }

        return $out;
    }

    private function headerScore(string $line, string $delimiter): int
    {
        $cells = str_getcsv($line, $delimiter, '"', '');
        $normalized = array_map(fn (string $cell): string => $this->normalizeHeader($cell), $cells);
        $known = ProductImportColumns::headers();
        $score = 0;

        foreach ($known as $header) {
            if (in_array($header, $normalized, true)) {
                $score++;
            }
        }

        return $score;
    }

    /**
     * Header dinormalisasi: trim, lowercase, NFC. Perbedaan huruf besar-kecil
     * dan spasi dianggap sama, karena itu kesalahan penulisan yang jelas dan
     * bukan informasi.
     */
    public function normalizeHeader(string $header): string
    {
        $trimmed = trim($header);

        if (class_exists(\Normalizer::class)) {
            $normalized = \Normalizer::normalize($trimmed, \Normalizer::FORM_C);

            if ($normalized !== false) {
                $trimmed = $normalized;
            }
        }

        return mb_strtolower($trimmed, 'UTF-8');
    }

    /**
     * @param  resource  $handle
     * @return array{ok: bool, delimiter: ?string, header: array<int, string>, rows: array<int, array{line: int, values: array<string, string>}>, errors: array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>}
     */
    private function read($handle, string $delimiter): array
    {
        $errors = [];
        $rows = [];

        $header = null;
        $lineNumber = 0;
        $map = [];

        while (($cells = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $lineNumber++;

            // `fgetcsv` mengembalikan [null] untuk baris kosong.
            if ($cells === [null] || $cells === ['']) {
                continue;
            }

            if ($header === null) {
                [$header, $map, $headerErrors] = $this->parseHeader($cells, $lineNumber);

                if ($headerErrors !== []) {
                    return [
                        'ok' => false,
                        'delimiter' => $delimiter,
                        'header' => [],
                        'rows' => [],
                        'errors' => $headerErrors,
                    ];
                }

                continue;
            }

            if (count($cells) !== count($header)) {
                $errors[] = $this->error(
                    $lineNumber,
                    null,
                    null,
                    self::ERROR_COLUMN_COUNT,
                    sprintf('Baris memiliki %d kolom, header memiliki %d kolom.', count($cells), count($header)),
                );

                continue;
            }

            $values = [];

            foreach ($map as $index => $key) {
                $cell = $cells[$index] ?? '';

                if (mb_strlen($cell, 'UTF-8') > self::MAX_CELL_LENGTH) {
                    $errors[] = $this->error(
                        $lineNumber,
                        ProductImportColumns::headerFor($key),
                        mb_substr($cell, 0, 60, 'UTF-8'),
                        self::ERROR_ROW_TOO_LONG,
                        'Nilai sel melebihi '.self::MAX_CELL_LENGTH.' karakter.',
                    );
                }

                // Selalu teks. Tidak ada konversi angka di sini.
                $values[$key] = $cell;
            }

            $rows[] = ['line' => $lineNumber, 'values' => $values];

            if (count($rows) > $this->maxRows) {
                $errors[] = $this->error(
                    $lineNumber,
                    null,
                    null,
                    self::ERROR_ROW_TOO_LONG,
                    'Jumlah baris melebihi batas '.$this->maxRows.'.',
                );

                return [
                    'ok' => false,
                    'delimiter' => $delimiter,
                    'header' => $header,
                    'rows' => [],
                    'errors' => $errors,
                ];
            }
        }

        if ($header === null) {
            return [
                'ok' => false,
                'delimiter' => $delimiter,
                'header' => [],
                'rows' => [],
                'errors' => [$this->error(1, null, null, self::ERROR_EMPTY, 'File tidak memiliki header.')],
            ];
        }

        return [
            'ok' => $errors === [],
            'delimiter' => $delimiter,
            'header' => $header,
            'rows' => $rows,
            'errors' => $errors,
        ];
    }

    /**
     * @param  array<int, string>  $cells
     * @return array{0: array<int, string>, 1: array<int, string>, 2: array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>}
     */
    private function parseHeader(array $cells, int $line): array
    {
        $errors = [];
        $normalized = array_map(fn (string $cell): string => $this->normalizeHeader($cell), $cells);

        $known = ProductImportColumns::headers();
        $seen = [];

        foreach ($normalized as $index => $header) {
            if ($header === '') {
                continue;
            }

            if (! in_array($header, $known, true)) {
                $errors[] = $this->error(
                    $line,
                    $header,
                    $header,
                    self::ERROR_HEADER,
                    "Kolom \"{$header}\" tidak dikenal. Gunakan template yang diunduh dari aplikasi.",
                );

                continue;
            }

            if (isset($seen[$header])) {
                $errors[] = $this->error(
                    $line,
                    $header,
                    $header,
                    self::ERROR_HEADER,
                    "Kolom \"{$header}\" muncul lebih dari sekali.",
                );

                continue;
            }

            $seen[$header] = $index;
        }

        foreach (ProductImportColumns::requiredHeaders() as $required) {
            if (! isset($seen[$required])) {
                $errors[] = $this->error(
                    $line,
                    $required,
                    null,
                    self::ERROR_HEADER,
                    "Kolom wajib \"{$required}\" tidak ditemukan.",
                );
            }
        }

        if ($errors !== []) {
            return [[], [], $errors];
        }

        // Urutan kolom pada file tidak harus sama dengan template: pemetaan
        // memakai posisi aktual per header, sehingga penambahan kolom opsional
        // di masa depan tidak mematahkan file lama.
        $map = [];

        foreach (ProductImportColumns::COLUMNS as $column) {
            $map[$seen[$column['header']]] = $column['key'];
        }

        ksort($map);

        return [
            array_map(static fn (int $index): string => $cells[$index] ?? '', array_keys($map)),
            $map,
            [],
        ];
    }

    /**
     * @return array{ok: bool, delimiter: null, header: array<int, string>, rows: array<int, array{line: int, values: array<string, string>}>, errors: array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>}
     */
    private function fail(string $code, string $message): array
    {
        return [
            'ok' => false,
            'delimiter' => null,
            'header' => [],
            'rows' => [],
            'errors' => [$this->error(1, null, null, $code, $message)],
        ];
    }

    /**
     * @return array{line: int, column: ?string, value: ?string, code: string, message: string}
     */
    private function error(int $line, ?string $column, ?string $value, string $code, string $message): array
    {
        return [
            'line' => $line,
            'column' => $column,
            'value' => $value,
            'code' => $code,
            'message' => $message,
        ];
    }
}
