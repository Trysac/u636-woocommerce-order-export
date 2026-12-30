<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Writes orders as CSV rows with spreadsheet-safe cells.
 */
final class CsvFormat implements Format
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
     * Writes a header and one CSV row per order; refunds have negative amounts.
     *
     * @param iterable<Order> $orders
     * @param resource $output
     */
    public function write(iterable $orders, $output): void
    {
        $header = ['order_id', 'date', 'status', 'net_amount', 'tax_amount', 'total_amount', 'currency'];
        if ($this->includePersonalData) {
            $header[] = 'customer_name';
            $header[] = 'customer_email';
        }
        fputcsv($output, $header, ',', '"', '');

        foreach ($orders as $order) {
            [$net, $tax, $total] = $order->signedAmounts();
            $row = [
                $this->safeCell($order->getReference()),
                $this->safeCell($order->dateCreated->format('Y-m-d')),
                $this->safeCell($order->status),
                $this->safeCell($net, true),
                $this->safeCell($tax, true),
                $this->safeCell($total, true),
                $this->safeCell($order->currency),
            ];
            if ($this->includePersonalData) {
                $row[] = $this->safeCell($order->customerName);
                $row[] = $this->safeCell($order->customerEmail);
            }
            fputcsv($output, $row, ',', '"', '');
        }
    }

    /**
     * Prefixes a cell that a spreadsheet would read as a formula with a quote.
     */
    private function safeCell(string $value, bool $isNumeric = false): string
    {
        if ($isNumeric) {
            return $value;
        }
        $first = $value[0] ?? '';
        $dangerous = ['=', '+', '-', '@', "\t", "\r"];
        if (in_array($first, $dangerous, true)) {
            return "'" . $value;
        }

        return $value;
    }
}
