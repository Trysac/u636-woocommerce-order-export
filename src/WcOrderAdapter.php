<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Adapts a WooCommerce order object, such as WC_Order or WC_Order_Refund,
 * to the getters this library reads.
 */
final class WcOrderAdapter implements WooCommerceOrder
{
    /**
     * Wraps a WooCommerce order object.
     */
    public function __construct(private readonly object $order) {}

    /**
     * Order identifier.
     */
    public function get_id(): int
    {
        return $this->intValue('get_id');
    }

    /**
     * Parent order identifier, or zero for a normal order.
     */
    public function get_parent_id(): int
    {
        return $this->intValue('get_parent_id');
    }

    /**
     * Order status without the wc- prefix.
     */
    public function get_status(): string
    {
        return $this->stringValue('get_status');
    }

    /**
     * Creation date of the order.
     *
     * @throws \UnexpectedValueException when the order has no usable date
     */
    public function get_date_created(): \DateTimeInterface
    {
        $value = $this->call('get_date_created');
        if ($value instanceof \DateTimeInterface) {
            return $value;
        }
        if (is_string($value) && $value !== '') {
            try {
                return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
            } catch (\Exception) {
                // Falls through to the exception below.
            }
        }

        throw new \UnexpectedValueException('Order ' . $this->get_id() . ' has no valid creation date.');
    }

    /**
     * Order total as a decimal string.
     */
    public function get_total(): string
    {
        return $this->stringValue('get_total');
    }

    /**
     * Order tax total as a decimal string.
     */
    public function get_total_tax(): string
    {
        return $this->stringValue('get_total_tax');
    }

    /**
     * Order currency code.
     */
    public function get_currency(): string
    {
        return $this->stringValue('get_currency');
    }

    /**
     * Billing first name of the customer.
     */
    public function get_billing_first_name(): string
    {
        return $this->stringValue('get_billing_first_name');
    }

    /**
     * Billing last name of the customer.
     */
    public function get_billing_last_name(): string
    {
        return $this->stringValue('get_billing_last_name');
    }

    /**
     * Billing email of the customer.
     */
    public function get_billing_email(): string
    {
        return $this->stringValue('get_billing_email');
    }

    /**
     * Items that make up the net amount: products, fees and shipping.
     *
     * @return list<WooCommerceOrderItem>
     */
    public function get_items(): array
    {
        $items = $this->call('get_items', ['line_item', 'fee', 'shipping']);
        if (!is_iterable($items)) {
            return [];
        }
        $result = [];
        foreach ($items as $item) {
            if (!is_object($item)) {
                continue;
            }
            $result[] = $item instanceof WooCommerceOrderItem ? $item : new WcOrderItemAdapter($item);
        }

        return $result;
    }

    /**
     * Calls a getter on the wrapped WooCommerce order object.
     *
     * @param list<string> ...$arguments
     */
    private function call(string $method, array ...$arguments): mixed
    {
        if (!method_exists($this->order, $method)) {
            throw new \BadMethodCallException('WooCommerce order object has no method ' . $method . '().');
        }

        return new \ReflectionMethod($this->order, $method)->invoke($this->order, ...$arguments);
    }

    /**
     * Reads the value of a getter as an integer.
     */
    private function intValue(string $method): int
    {
        $value = $this->call($method);
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && is_numeric($value)) {
            return (int) $value;
        }
        if (is_float($value)) {
            return (int) $value;
        }

        return 0;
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
