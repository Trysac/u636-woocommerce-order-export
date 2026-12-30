<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * A source of orders, read in pages.
 */
interface OrderSource
{
    /**
     * Yields the orders that match the filter, page by page.
     *
     * @return \Generator<int, Order>
     */
    public function getOrders(OrderFilter $filter, int $pageSize = 100): \Generator;
}
