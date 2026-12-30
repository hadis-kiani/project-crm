<?php
namespace App\Core;

/**
 * Gregorian <-> Jalali conversion.
 * Port of the well-known FarsiWeb jalali.c algorithm (also used by
 * python-jdatetime / jalali_core, LGPL) — see docs/01-database.md for why
 * storage stays Gregorian and this is only an input/output layer.
 */
class Jalali
{
    public static array $monthNames = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];

    private static array $gDaysInMonth = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    private static array $jDaysInMonth = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30, 29];

    private static function fdiv(int $a, int $b): int
    {
        $q = intdiv($a, $b);
        if (($a % $b !== 0) && (($a < 0) !== ($b < 0))) $q--;
        return $q;
    }

    /** @return array{0:int,1:int,2:int} [jy,jm,jd] */
    public static function fromGregorian(int $gy, int $gm, int $gd): array
    {
        $y = $gy - 1600;
        $m = $gm - 1;

        $jDayNo = 365 * $y + self::fdiv($y + 3, 4) - self::fdiv($y + 99, 100)
            + self::fdiv($y + 399, 400) + $gd - 1 - 79;

        for ($i = 0; $i < $m; $i++) $jDayNo += self::$gDaysInMonth[$i];
        if ($m > 1 && ((($y % 4 === 0) && ($y % 100 !== 0)) || ($y % 400 === 0))) {
            $jDayNo++; // leap year, after February
        }

        $jNp = self::fdiv($jDayNo, 12053);
        $jDayNo %= 12053;
        $jy = 979 + 33 * $jNp + 4 * self::fdiv($jDayNo, 1461);

        $jDayNo %= 1461;
        if ($jDayNo >= 366) {
            $jDayNo -= 1;
            $jy += self::fdiv($jDayNo, 365);
            $jDayNo %= 365;
        }

        $jm = 12;
        for ($i = 0; $i < 11; $i++) {
            if ($jDayNo < self::$jDaysInMonth[$i]) {
                $jm = $i + 1;
                break;
            }
            $jDayNo -= self::$jDaysInMonth[$i];
            $jm = $i + 2;
        }

        return [$jy, $jm, $jDayNo + 1];
    }

    /** @return array{0:int,1:int,2:int} [gy,gm,gd] */
    public static function toGregorian(int $jy, int $jm, int $jd): array
    {
        $y = $jy - 979;
        $gDayNo = 365 * $y + self::fdiv($y, 33) * 8 + self::fdiv(($y % 33) + 3, 4) + $jd - 1 + 79;
        for ($i = 0; $i < $jm - 1; $i++) $gDayNo += self::$jDaysInMonth[$i];

        $gy = 1600 + 400 * self::fdiv($gDayNo, 146097);
        $gDayNo %= 146097;
        if ($gDayNo < 0) { $gDayNo += 146097; $gy -= 400; }

        $leap = 1;
        if ($gDayNo >= 36525) {
            $gDayNo -= 1;
            $gy += 100 * self::fdiv($gDayNo, 36524);
            $gDayNo %= 36524;
            if ($gDayNo >= 365) {
                $gDayNo += 1;
            } else {
                $leap = 0;
            }
        }

        $gy += 4 * self::fdiv($gDayNo, 1461);
        $gDayNo %= 1461;

        if ($gDayNo >= 366) {
            $leap = 0;
            $gDayNo -= 1;
            $gy += self::fdiv($gDayNo, 365);
            $gDayNo %= 365;
        }

        $gm = 1;
        for ($i = 0; $i < 12; $i++) {
            $dim = self::$gDaysInMonth[$i] + (($i === 1 && $leap === 1) ? 1 : 0);
            if ($gDayNo < $dim) { $gm = $i + 1; break; }
            $gDayNo -= $dim;
            $gm = $i + 1;
        }

        return [$gy, $gm, $gDayNo + 1];
    }

    public static function isLeap(int $jy): bool
    {
        // Days between this Nowruz and next Nowruz.
        $a = self::toGregorian($jy, 1, 1);
        $b = self::toGregorian($jy + 1, 1, 1);
        $daysA = self::gregorianDayNumber($a[0], $a[1], $a[2]);
        $daysB = self::gregorianDayNumber($b[0], $b[1], $b[2]);
        return ($daysB - $daysA) === 366;
    }

    private static function gregorianDayNumber(int $gy, int $gm, int $gd): int
    {
        $y = $gy - 1600;
        $n = 365 * $y + self::fdiv($y + 3, 4) - self::fdiv($y + 99, 100) + self::fdiv($y + 399, 400) + $gd - 1;
        for ($i = 0; $i < $gm - 1; $i++) $n += self::$gDaysInMonth[$i];
        if ($gm > 2 && ((($y % 4 === 0) && ($y % 100 !== 0)) || ($y % 400 === 0))) $n++;
        return $n;
    }

    public static function daysInMonth(int $jy, int $jm): int
    {
        if ($jm <= 6) return 31;
        if ($jm <= 11) return 30;
        return self::isLeap($jy) ? 30 : 29;
    }

    public static function isValid(int $jy, int $jm, int $jd): bool
    {
        return $jm >= 1 && $jm <= 12 && $jd >= 1 && $jd <= self::daysInMonth($jy, $jm);
    }

    /** Format a Gregorian 'Y-m-d…' string as Jalali '1405-10-09' (latin digits). */
    public static function formatDate(?string $gregorian): string
    {
        if (!$gregorian) return '';
        $datePart = substr($gregorian, 0, 10);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $datePart, $m)) return $gregorian;
        [$jy, $jm, $jd] = self::fromGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
        return sprintf('%04d-%02d-%02d', $jy, $jm, $jd);
    }

    /** Human Jalali date: '۹ دی ۱۴۰۵' (Persian digits). */
    public static function formatFa(?string $gregorian, bool $withWeekday = false): string
    {
        if (!$gregorian) return '—';
        $datePart = substr($gregorian, 0, 10);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $datePart, $m)) return $gregorian;
        [$jy, $jm, $jd] = self::fromGregorian((int)$m[1], (int)$m[2], (int)$m[3]);
        $s = $jd . ' ' . (self::$monthNames[$jm - 1] ?? '') . ' ' . $jy;
        if ($withWeekday) {
            $w = (int)date('w', strtotime($datePart)); // 0=Sunday
            $names = ['یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه','شنبه'];
            $s = $names[$w] . ' ' . $s;
        }
        return fa_num($s);
    }

    /** Validate Jalali y/m/d from form selects and return Gregorian 'Y-m-d'. Throws DomainException. */
    public static function parseInput($jy, $jm, $jd): string
    {
        $jy = (int)$jy; $jm = (int)$jm; $jd = (int)$jd;
        if (!self::isValid($jy, $jm, $jd)) {
            throw new DomainException('تاریخ شمسی واردشده معتبر نیست.');
        }
        [$gy, $gm, $gd] = self::toGregorian($jy, $jm, $jd);
        return sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
    }

    /** Today in Jalali [jy,jm,jd] (uses the timezone set by the caller). */
    public static function todayJalali(): array
    {
        return self::fromGregorian((int)date('Y'), (int)date('n'), (int)date('j'));
    }
}
