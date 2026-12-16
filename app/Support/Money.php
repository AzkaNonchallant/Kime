<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Aritmetika uang tanpa floating point.
 *
 * Saldo dan nominal disimpan sebagai DECIMAL(15,2). Nilai dari database sudah
 * berupa string desimal, jadi semua operasi memakai bcmath dengan skala 2 dan
 * tidak pernah melewati float.
 */
final class Money
{
    public const SCALE = 2;

    public static function add(string|int $left, string|int $right): string
    {
        return bcadd(self::normalize($left), self::normalize($right), self::SCALE);
    }

    public static function sub(string|int $left, string|int $right): string
    {
        return bcsub(self::normalize($left), self::normalize($right), self::SCALE);
    }

    public static function negate(string|int $value): string
    {
        return bcmul(self::normalize($value), '-1', self::SCALE);
    }

    public static function format(string|int $value): string
    {
        return self::normalize($value);
    }

    private static function normalize(string|int $value): string
    {
        $string = trim((string) $value);

        if (! preg_match('/^[+-]?\d+(\.\d+)?$/', $string)) {
            throw new InvalidArgumentException("Nilai uang tidak valid: {$string}");
        }

        return bcadd($string, '0', self::SCALE);
    }
}
