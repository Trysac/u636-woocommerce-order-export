<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * The WooCommerce order item getters this library reads.
 */
interface WooCommerceOrderItem
{
    /**
     * Item name.
     */
    public function get_name(): string;

    /**
     * Item total as a decimal string.
     */
    public function get_total(): string;
}
