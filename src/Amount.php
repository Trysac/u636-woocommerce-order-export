<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Decimal string helpers shared by the exporter, the sources and the formats.
 */
final class Amount
{
    /**
     * Decimals kept while lines are added, before the sum is rounded.
     */
    private const int SUM_SCALE = 10;

    /**
     * Rounds an amount to two decimals, half away from zero.
     *
     * @param numeric-string $value
     * @return numeric-string
     */
    public static function round(string $value): string
    {
        return bcadd(bcround($value, 2), '0', 2);
    }

    /**
     * Changes the sign of an amount, keeping its decimals.
     *
     * @param numeric-string $value
     * @return numeric-string
     */
    public static function negate(string $value): string
    {
        $point = strpos($value, '.');

        return bcmul($value, '-1', $point === false ? 0 : strlen($value) - $point - 1);
    }

    /**
     * Adds the amounts of the lines and rounds only the final sum.
     *
     * @param list<OrderLine> $lines
     * @return numeric-string
     */
    public static function sumOfLines(array $lines): string
    {
        $sum = '0';
        foreach ($lines as $line) {
            $sum = bcadd($sum, $line->amount, self::SUM_SCALE);
        }

        return self::round($sum);
    }
}
