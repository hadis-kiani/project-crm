<?php
namespace App\Core;

class Validator
{
    public static function required(array $data, array $fields): void
    {
        foreach ($fields as $f) {
            if (!isset($data[$f]) || trim((string)$data[$f]) === '') {
                throw new DomainException('پرکردن فیلد «' . $f . '» الزامی است.');
            }
        }
    }

    public static function mobile($value, string $label = 'شماره موبایل'): string
    {
        $m = normalize_mobile((string)$value);
        if (!is_valid_mobile($m)) throw new DomainException($label . ' معتبر نیست. مثال: 09123456789');
        return $m;
    }

    public static function inList($value, array $allowed, string $label): string
    {
        $v = (string)$value;
        if (!in_array($v, $allowed, true)) throw new DomainException($label . ' انتخاب‌شده معتبر نیست.');
        return $v;
    }

    public static function intRange($value, int $min, int $max, string $label): int
    {
        $v = (int)$value;
        if ($v < $min || $v > $max) throw new DomainException($label . ' باید بین ' . fa_num($min) . ' تا ' . fa_num($max) . ' باشد.');
        return $v;
    }

    public static function nullableFloat($value): ?float
    {
        if ($value === null || trim((string)$value) === '') return null;
        $v = str_replace(',', '.', strtr((string)$value, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']));
        if (!is_numeric($v)) throw new DomainException('عدد واردشده معتبر نیست.');
        return (float)$v;
    }
}
