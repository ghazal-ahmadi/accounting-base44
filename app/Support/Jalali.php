<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Jalali (Solar Hijri) calendar conversion.
 *
 * Dates are always stored in MySQL as Gregorian `Y-m-d`; this class converts
 * only at the edges (input parsing and display) so filters stay indexable.
 */
final class Jalali
{
    private const MONTHS = [
        1 => 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
        'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند',
    ];

    private const WEEKDAYS = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];

    /**
     * @return array{0:int,1:int,2:int}
     */
    public static function toJalali(int $gy, int $gm, int $gd): array
    {
        $gDaysInMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100)
            + intdiv($gy2 + 399, 400) + $gd + $gDaysInMonth[$gm - 1];

        $jy = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        if ($days < 186) {
            $jm = 1 + intdiv($days, 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + intdiv($days - 186, 30);
            $jd = 1 + (($days - 186) % 30);
        }

        return [$jy, $jm, $jd];
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    public static function toGregorian(int $jy, int $jm, int $jd): array
    {
        $jy += 1595;
        $days = -355668 + (365 * $jy) + (intdiv($jy, 33) * 8) + intdiv(($jy % 33) + 3, 4) + $jd
            + ($jm < 7 ? ($jm - 1) * 31 : (($jm - 7) * 30) + 186);

        $gy = 400 * intdiv($days, 146097);
        $days %= 146097;

        if ($days > 36524) {
            $gy += 100 * intdiv(--$days, 36524);
            $days %= 36524;

            if ($days >= 365) {
                $days++;
            }
        }

        $gy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $gy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        $gd = $days + 1;
        $leap = ($gy % 4 === 0 && $gy % 100 !== 0) || $gy % 400 === 0;
        $monthDays = [0, 31, $leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        $gm = 1;

        while ($gm < 12 && $gd > $monthDays[$gm]) {
            $gd -= $monthDays[$gm];
            $gm++;
        }

        return [$gy, $gm, $gd];
    }

    /**
     * Converts any accepted date input (Jalali `1403/05/12`, ISO `2024-08-02`,
     * or empty for today) to the ISO date stored in the database.
     */
    public static function toIso(?string $input, ?string $timezone = null): string
    {
        $value = PersianText::toLatin((string) $input);
        $value = str_replace(['-', '.'], '/', $value);

        if ($value === '' || !preg_match('#^(\d{4})/(\d{1,2})/(\d{1,2})$#', $value, $parts)) {
            return self::today($timezone);
        }

        [$year, $month, $day] = [(int) $parts[1], (int) $parts[2], (int) $parts[3]];

        if ($year < 1900) {
            [$year, $month, $day] = self::toGregorian($year, $month, $day);
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    public static function format(?string $iso, bool $withWeekday = false, ?string $timezone = null): string
    {
        if ($iso === null || $iso === '' || str_starts_with($iso, '0000')) {
            return '—';
        }

        $date = substr($iso, 0, 10);

        if (!preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $date, $parts)) {
            return PersianText::digits($date);
        }

        [$jy, $jm, $jd] = self::toJalali((int) $parts[1], (int) $parts[2], (int) $parts[3]);
        $label = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);

        if ($withWeekday) {
            $gregorianWeekday = (int) (new DateTimeImmutable($date, new DateTimeZone('UTC')))->format('w');
            $label = self::WEEKDAYS[($gregorianWeekday + 1) % 7] . ' ' . $label;
        }

        return PersianText::digits($label);
    }

    public static function formatLong(?string $iso): string
    {
        if ($iso === null || $iso === '' || str_starts_with($iso, '0000')) {
            return '—';
        }

        $date = substr($iso, 0, 10);

        if (!preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $date, $parts)) {
            return '—';
        }

        [$jy, $jm, $jd] = self::toJalali((int) $parts[1], (int) $parts[2], (int) $parts[3]);

        return PersianText::digits((string) $jd) . ' ' . self::MONTHS[$jm] . ' ' . PersianText::digits((string) $jy);
    }

    public static function today(?string $timezone = null): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($timezone ?? 'Asia/Tehran')))->format('Y-m-d');
    }

    public static function monthName(int $month): string
    {
        return self::MONTHS[$month] ?? '';
    }

    /**
     * Resolves a dashboard period into an inclusive ISO date range.
     *
     * @return array{from:string,to:string,label:string}
     */
    public static function period(string $period, ?string $timezone = null): array
    {
        $now = new DateTimeImmutable('now', new DateTimeZone($timezone ?? 'Asia/Tehran'));
        [$jy, $jm] = self::toJalali((int) $now->format('Y'), (int) $now->format('n'), (int) $now->format('j'));
        $today = $now->format('Y-m-d');

        if ($period === 'year') {
            $from = self::toIso(sprintf('%d/01/01', $jy));

            return ['from' => $from, 'to' => $today, 'label' => 'سال جاری'];
        }

        if ($period === 'month') {
            $from = self::toIso(sprintf('%d/%02d/01', $jy, $jm));

            return ['from' => $from, 'to' => $today, 'label' => 'ماه جاری'];
        }

        if ($period === 'week') {
            $from = $now->modify('-6 days')->format('Y-m-d');

            return ['from' => $from, 'to' => $today, 'label' => 'هفت روز اخیر'];
        }

        return ['from' => $today, 'to' => $today, 'label' => 'امروز'];
    }
}
