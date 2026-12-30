<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * The WooCommerce order getters this library reads from wc_get_orders().
 */
interface WooCommerceOrder
{
    /**
     * Order identifier.
     */
    public function get_id(): int;

    /**
     * Parent order identifier, or zero for a normal order.
     */
    public function get_parent_id(): int;

    /**
     * Order status without the wc- prefix.
     */
    public function get_status(): string;

    /**
     * Creation date of the order.
     *
     * @throws \UnexpectedValueException when the order has no usable date
     */
    public function get_date_created(): \DateTimeInterface;

    /**
     * Order total as a decimal string.
     */
    public function get_total(): string;

    /**
     * Order tax total as a decimal string.
     */
    public function get_total_tax(): string;

    /**
     * Order currency code.
     */
    public function get_currency(): string;

    /**
     * Billing first name of the customer; never read for a refund.
     */
    public function get_billing_first_name(): string;

    /**
     * Billing last name of the customer; never read for a refund.
     */
    public function get_billing_last_name(): string;

    /**
     * Billing email of the customer; never read for a refund.
     */
    public function get_billing_email(): string;

    /**
     * Items that make up the net amount: products, fees and shipping.
     *
     * @return list<WooCommerceOrderItem>
     */
    public function get_items(): array;
}
