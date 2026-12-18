<?php

namespace App\Support;

/** Hours are stored as whole minutes. People type 7.5, 7,5 or 7:30. */
class Hours
{
    /** Minutes from typed text, null when it can't be read. Blank is 0. */
    public static function parse(?string $input): ?int
    {
        $text = trim((string) $input);
        if ($text === '') {
            return 0;
        }
        if (preg_match('/^(\d{1,2}):([0-5]\d)$/', $text, $m)) {
            return (int) $m[1] * 60 + (int) $m[2];
        }
        $text = str_replace(',', '.', $text);
        if (preg_match('/^\d{1,2}(\.\d{1,2})?$|^\.\d{1,2}$/', $text)) {
            return (int) round(((float) $text) * 60);
        }

        return null;
    }

    /** 450 minutes reads 7.5, 20 minutes reads 0.33. */
    public static function format(int|float|string|null $minutes, bool $blankZero = false): string
    {
        // MySQL returns SUM() as a string and a new timesheet has no total yet.
        $minutes = (int) round((float) $minutes);

        if ($minutes === 0 && $blankZero) {
            return '';
        }
        $text = number_format($minutes / 60, 2, '.', ',');

        return rtrim(rtrim($text, '0'), '.');
    }

    /** Hours to three decimals for an invoice quantity. */
    public static function quantity(int $minutes): string
    {
        return number_format($minutes / 60, 3, '.', '');
    }

    /** Fils earned or spent for minutes at a rate in fils per hour, rounded half away from zero. */
    public static function value(int $minutes, int $ratePerHour): int
    {
        return intdiv($minutes * $ratePerHour + 30, 60);
    }
}
