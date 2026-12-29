<?php

namespace App\Support;

/**
 * Helper pemformatan & parsing nominal Rupiah/akuntansi presisi 2 desimal (Opsi A — Smart Decimal).
 *
 * - format(10000000.20)  => "10.000.000,20"
 * - format(10000000.00)  => "10.000.000"
 * - parse("10.000.000,20") => 10000000.20
 * - parse("10000000.20")   => 10000000.20
 */
class MoneyFormat
{
    /**
     * Format nominal angka untuk tampilan layar/PDF (Opsi A):
     * - Jika ada angka di belakang koma (sen != 00): tampil 2 desimal (contoh: 10.000.000,20).
     * - Jika bulat pas (sen == 00): tampil bersih tanpa ,00 (contoh: 10.000.000).
     */
    public static function format(mixed $value, bool $alwaysDecimals = false): string
    {
        $num = is_numeric($value) ? round((float) $value, 2) : self::parse($value);

        // Hindari "-0" akibat pembulatan floating point
        if (abs($num) < 0.005) {
            $num = 0.0;
        }

        if ($alwaysDecimals) {
            return number_format($num, 2, ',', '.');
        }

        $hasDecimals = abs($num - round($num)) >= 0.005;

        return number_format($num, $hasDecimals ? 2 : 0, ',', '.');
    }

    /**
     * Format nominal untuk nilai awal kotak input teks (agar nyaman diedit dengan format Indonesia).
     */
    public static function formatInput(mixed $value): string
    {
        $num = is_numeric($value) ? round((float) $value, 2) : self::parse($value);
        if (abs($num) < 0.005) {
            return '0';
        }
        return self::format($num, false);
    }

    /**
     * Parse input nominal dari user/browser menjadi float presisi 2 desimal.
     * Mendukung:
     * - Format Indonesia: "10.000.000,20", "10000000,20", "10.000.000", "Rp 10.000.000,20"
     * - Format Internasional/DB: "10000000.20", "10,000,000.20", 10000000.2
     */
    public static function parse(mixed $input): float
    {
        if ($input === null || $input === '') {
            return 0.0;
        }
        if (is_int($input) || is_float($input)) {
            return round((float) $input, 2);
        }

        $raw = trim((string) $input);
        if ($raw === '') {
            return 0.0;
        }

        // Hapus prefix "Rp", spasi, dan karakter non-angka selain tanda minus, titik, dan koma
        $clean = preg_replace('/[^0-9,.\-]/', '', $raw);
        if ($clean === '' || $clean === '-' || $clean === '.' || $clean === ',') {
            return 0.0;
        }

        $hasComma = str_contains($clean, ',');
        $hasDot   = str_contains($clean, '.');

        if ($hasComma && $hasDot) {
            // Pemisah yang muncul paling kanan adalah pemisah desimal
            $lastComma = strrpos($clean, ',');
            $lastDot   = strrpos($clean, '.');
            if ($lastComma > $lastDot) {
                // Format Indonesia: 10.000.000,20
                $normalized = str_replace('.', '', $clean);
                $normalized = str_replace(',', '.', $normalized);
            } else {
                // Format US: 10,000,000.20
                $normalized = str_replace(',', '', $clean);
            }
        } elseif ($hasComma) {
            // Hanya ada koma: cek apakah pemisah desimal (1–2 digit di kanan) atau pemisah ribuan (3 digit)
            $parts = explode(',', $clean);
            if (count($parts) === 2 && strlen($parts[1]) <= 2) {
                $normalized = $parts[0] . '.' . $parts[1];
            } else {
                $normalized = str_replace(',', '', $clean);
            }
        } elseif ($hasDot) {
            // Hanya ada titik: jika >1 titik (10.000.000) atau tepat 3 digit di kanan (10.000) -> ribuan Indonesia
            $parts = explode('.', $clean);
            if (count($parts) > 2) {
                $normalized = str_replace('.', '', $clean);
            } elseif (count($parts) === 2 && strlen($parts[1]) === 3 && strlen(ltrim($parts[0], '-')) >= 1) {
                // Contoh: "10.000" atau "1.500" di Indonesia berarti 10000 / 1500
                $normalized = str_replace('.', '', $clean);
            } else {
                // Contoh: "10000000.20" atau "10000000.2" (standar DB/float)
                $normalized = $clean;
            }
        } else {
            $normalized = $clean;
        }

        return is_numeric($normalized) ? round((float) $normalized, 2) : 0.0;
    }
}
