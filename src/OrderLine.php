<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * One line of an order, with its description and amount.
 */
final class OrderLine
{
    /**
     * Builds an order line.
     *
     * @param numeric-string $amount
     */
    public function __construct(
        public readonly string $description,
        public readonly string $amount,
    ) {}
}
