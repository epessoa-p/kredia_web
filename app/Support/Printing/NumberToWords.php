<?php

namespace App\Support\Printing;

/** Montos en letras (español): 1250.5 → "MIL DOSCIENTOS CINCUENTA 50/100 BOLIVIANOS". */
final class NumberToWords
{
    private const UNITS = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE',
        'DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE', 'VEINTE'];

    private const TWENTIES = ['', 'VEINTIUNO', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO',
        'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];

    private const TENS = ['', '', '', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];

    private const HUNDREDS = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS',
        'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

    public static function money(float $amount, string $currencyWords = 'BOLIVIANOS'): string
    {
        $amount = round(abs($amount), 2);
        $integer = (int) floor($amount);
        $cents = (int) round(($amount - $integer) * 100);
        if ($cents === 100) {
            $integer++;
            $cents = 0;
        }

        return trim(self::words($integer) . ' ' . str_pad((string) $cents, 2, '0', STR_PAD_LEFT) . '/100 ' . mb_strtoupper(trim($currencyWords)));
    }

    public static function words(int $n): string
    {
        if ($n === 0) {
            return 'CERO';
        }
        if ($n < 0) {
            return 'MENOS ' . self::words(-$n);
        }

        $parts = [];
        if ($n >= 1000000) {
            $m = intdiv($n, 1000000);
            $parts[] = $m === 1 ? 'UN MILLÓN' : self::words($m) . ' MILLONES';
            $n %= 1000000;
        }
        if ($n >= 1000) {
            $t = intdiv($n, 1000);
            $parts[] = $t === 1 ? 'MIL' : self::apocope(self::words($t)) . ' MIL';
            $n %= 1000;
        }
        if ($n > 0) {
            $parts[] = self::belowThousand($n);
        }

        return implode(' ', $parts);
    }

    private static function belowThousand(int $n): string
    {
        if ($n === 100) {
            return 'CIEN';
        }
        $parts = [];
        if ($n >= 100) {
            $parts[] = self::HUNDREDS[intdiv($n, 100)];
            $n %= 100;
        }
        if ($n > 0) {
            if ($n <= 20) {
                $parts[] = self::UNITS[$n];
            } elseif ($n < 30) {
                $parts[] = self::TWENTIES[$n - 20];
            } else {
                $parts[] = self::TENS[intdiv($n, 10)] . ($n % 10 ? ' Y ' . self::UNITS[$n % 10] : '');
            }
        }

        return implode(' ', $parts);
    }

    /** "VEINTIUNO MIL" → "VEINTIÚN MIL", "UNO MIL" → "UN MIL". */
    private static function apocope(string $words): string
    {
        return preg_replace(['/VEINTIUNO$/u', '/UNO$/u'], ['VEINTIÚN', 'UN'], $words);
    }
}
