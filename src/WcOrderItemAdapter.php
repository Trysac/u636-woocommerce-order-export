<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Adapts a WooCommerce order item object to the getters this library reads.
 */
final class WcOrderItemAdapter implements WooCommerceOrderItem
{
    /**
     * Wraps a WooCommerce order item object.
     */
    public function __construct(private readonly object $item) {}

    /**
     * Item name.
     */
    public function get_name(): string
    {
        return $this->stringValue('get_name');
    }

    /**
     * Item total as a decimal string.
     */
    public function get_total(): string
    {
        return $this->stringValue('get_total');
    }

    /**
     * Calls a getter on the wrapped WooCommerce order item object.
     */
    private function call(string $method): mixed
    {
        if (!method_exists($this->item, $method)) {
            throw new \BadMethodCallException('WooCommerce order item object has no method ' . $method . '().');
        }

        return new \ReflectionMethod($this->item, $method)->invoke($this->item);
    }

    /**
     * Reads the value of a getter as a string.
     */
    private function stringValue(string $method): string
    {
        $value = $this->call($method);
        if (is_string($value)) {
            return $value;
        }
        if (is_float($value)) {
            return number_format($value, 6, '.', '');
        }

        return is_int($value) ? (string) $value : '';
    }
}
