<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Writes the valid orders of a source to a format and lists the rejected ones.
 */
final class Exporter
{
    /**
     * Exports the orders that match the filter and reports the rejected ones.
     *
     * An order is rejected when its lines plus its tax differ from its total. Dates are
     * written in the time zone of the filter.
     *
     * @param resource $output
     */
    public function export(OrderSource $source, OrderFilter $filter, Format $format, $output): ExportResult
    {
        $exported = 0;
        $rejections = [];
        $valid = function () use ($source, $filter, &$exported, &$rejections): \Generator {
            foreach ($source->getOrders($filter) as $order) {
                $lines = bcadd(Amount::sumOfLines($order->lines), Amount::round($order->tax), 2);
                $total = Amount::round($order->total);
                if (bccomp($lines, $total, 2) !== 0) {
                    $rejections[] = sprintf('%d: lines %s, total %s', $order->id, $lines, $total);
                    continue;
                }
                $exported++;
                yield $order->inTimezone($filter->timezone);
            }
        };
        $format->write($valid(), $output);

        return new ExportResult($exported, $rejections);
    }
}
