<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * A format that writes orders to a stream.
 */
interface Format
{
    /**
     * Writes the orders to the output stream.
     *
     * @param iterable<Order> $orders
     * @param resource $output
     */
    public function write(iterable $orders, $output): void;

    /**
     * Includes personal fields such as customer name and email.
     */
    public function withPersonalData(): static;
}
