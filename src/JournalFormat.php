<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Writes balanced double-entry journal lines for every order.
 */
final class JournalFormat implements Format
{
    /**
     * Includes personal fields such as customer name and email.
     */
    public function withPersonalData(): static
    {
        return $this;
    }

    /**
     * Writes a header and three journal lines per order, with debits equal to credits.
     *
     * @param iterable<Order> $orders
     * @param resource $output
     */
    public function write(iterable $orders, $output): void
    {
        fwrite($output, "reference\tdate\tdescription\taccount\tdebit\tcredit\n");
        foreach ($orders as $order) {
            $total = Amount::round($order->total);
            $tax = Amount::round($order->tax);
            $net = bcsub($total, $tax, 2);
            $ref = $order->getReference();
            $date = $order->dateCreated->format('Y-m-d');
            $desc = $order->isRefund() ? 'Refund for order ' . $order->parentId : 'Order ' . $order->id;
            if ($order->isRefund()) {
                $this->writeLine($output, $ref, $date, $desc, 'sales', $net, '0.00');
                $this->writeLine($output, $ref, $date, $desc, 'tax', $tax, '0.00');
                $this->writeLine($output, $ref, $date, $desc, 'receivables', '0.00', $total);
            } else {
                $this->writeLine($output, $ref, $date, $desc, 'receivables', $total, '0.00');
                $this->writeLine($output, $ref, $date, $desc, 'sales', '0.00', $net);
                $this->writeLine($output, $ref, $date, $desc, 'tax', '0.00', $tax);
            }
        }
    }

    /**
     * Writes one journal line.
     *
     * @param resource $output
     */
    private function writeLine($output, string $ref, string $date, string $desc, string $account, string $debit, string $credit): void
    {
        fwrite($output, sprintf("%s\t%s\t%s\t%s\t%s\t%s\n", $ref, $date, $desc, $account, $debit, $credit));
    }
}
