<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money is kept as whole fils (integers). These helpers convert to and from what people type and read.
 */
final class Money
{
    /** "1,250.5" -> 125050. Empty -> 0. Throws on anything that isn't a plain amount. */
    public static function parse(?string $input): int
    {
        $value = str_replace([',', ' ', 'AED'], '', trim((string) $input));
        if ($value === '') {
            return 0;
        }
        if (! preg_match('/^(-)?(\d+)(?:\.(\d{0,2}))?$/', $value, $m)) {
            throw new InvalidArgumentException("Not an amount: {$input}");
        }
        $fils = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0');

        return $m[1] === '-' ? -$fils : $fils;
    }

    public static function isValid(?string $input): bool
    {
        try {
            self::parse($input);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** 125050 -> "1,250.50". Negative amounts in brackets when $accounting is true. */
    public static function format(int $fils, bool $accounting = false): string
    {
        $abs = abs($fils);
        $text = number_format(intdiv($abs, 100)).'.'.str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT);
        if ($fils < 0) {
            return $accounting ? "({$text})" : "-{$text}";
        }

        return $text;
    }

    /** Value for an input box: 125050 -> "1250.50", 0 -> "". */
    public static function input(int $fils): string
    {
        return $fils === 0 ? '' : str_replace(',', '', self::format($fils));
    }

    /** VAT on an amount, rounded half away from zero to the nearest fils. */
    public static function percentOf(int $fils, int $basisPoints): int
    {
        $sign = $fils < 0 ? -1 : 1;

        return $sign * intdiv(abs($fils) * $basisPoints + 5000, 10000);
    }
}
