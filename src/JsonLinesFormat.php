<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Writes one JSON object per line, with the amounts as decimal strings.
 */
final class JsonLinesFormat implements Format
{
    /**
     * Whether personal fields are written.
     */
    private bool $includePersonalData = false;

    /**
     * Includes personal fields such as customer name and email.
     */
    public function withPersonalData(): static
    {
        $this->includePersonalData = true;

        return $this;
    }

    /**
     * Writes one JSON line per order; refunds have negative amounts.
     *
     * @param iterable<Order> $orders
     * @param resource $output
     */
    public function write(iterable $orders, $output): void
    {
        foreach ($orders as $order) {
            [$net, $tax, $total] = $order->signedAmounts();
            $data = [
                'order_id' => $order->id,
                'reference' => $order->getReference(),
                'date' => $order->dateCreated->format('Y-m-d'),
                'status' => $order->status,
                'net_amount' => $net,
                'tax_amount' => $tax,
                'total_amount' => $total,
                'currency' => $order->currency,
            ];
            if ($this->includePersonalData) {
                $data['customer_name'] = $order->customerName;
                $data['customer_email'] = $order->customerEmail;
            }
            fwrite($output, json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
        }
    }
}
