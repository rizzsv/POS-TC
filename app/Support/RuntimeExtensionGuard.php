<?php

namespace App\Support;

use RuntimeException;

/**
 * Guard pemeriksaan ekstensi PHP wajib pada runtime (P0).
 *
 * Memberikan pesan kegagalan yang jelas apabila ekstensi wajib (mis. `gd`
 * untuk PhpSpreadsheet/DomPDF) tidak tersedia pada environment target.
 */
final class RuntimeExtensionGuard
{
    /**
     * @param  callable(string): bool|null  $checker
     */
    public static function requireExtension(string $extension, string $purpose, ?callable $checker = null): void
    {
        $isLoaded = $checker !== null ? $checker($extension) : extension_loaded($extension);

        if (! $isLoaded) {
            throw new RuntimeException(sprintf(
                "Ekstensi PHP wajib '%s' tidak aktif (diperlukan untuk %s).",
                $extension,
                $purpose,
            ));
        }
    }
}
