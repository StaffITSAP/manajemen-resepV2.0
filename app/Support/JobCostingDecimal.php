<?php

namespace App\Support;

use InvalidArgumentException;

final class JobCostingDecimal
{
    public static function multiply(string|int $quantity, int $count): string
    {
        self::assertQuantity($quantity);
        $result = bcadd(bcmul((string) $quantity, (string) $count, 4), '0', 2);
        self::assertQuantity($result);

        return $result;
    }

    public static function subtract(string|int $left, string|int $right): string
    {
        self::assertQuantity($left);
        self::assertQuantity($right);

        return bcsub((string) $left, (string) $right, 2);
    }

    public static function formatIndonesian(string|int $value): string
    {
        self::assertQuantity(ltrim((string) $value, '-'));
        $negative = str_starts_with((string) $value, '-');
        $normalized = ltrim((string) $value, '-');
        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '00');
        $fraction = str_pad($fraction, 2, '0');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $whole);

        return ($negative ? '-' : '').$whole.','.$fraction;
    }

    public static function assertQuantity(string|int $value): void
    {
        if (! preg_match('/^\d{1,16}(?:\.\d{1,2})?$/', (string) $value)) {
            throw new InvalidArgumentException('Kuantitas harus nonnegatif dengan maksimal dua angka desimal.');
        }
    }
}
