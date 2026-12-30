<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Reads WooCommerce orders with wc_get_orders(), page by page.
 */
final class WooOrderSource implements OrderSource
{
    /**
     * Yields the WooCommerce orders that match the filter, page by page.
     *
     * Orders are read by ascending id, so the refunds of an order are numbered R1, R2 and so on
     * in the order they were created, whether or not the filter keeps them.
     *
     * @return \Generator<int, Order>
     */
    public function getOrders(OrderFilter $filter, int $pageSize = 100): \Generator
    {
        if ($pageSize < 1) {
            throw new \InvalidArgumentException('The page size must be at least 1.');
        }
        $refundCounts = [];
        $paged = 1;
        while (true) {
            $args = [
                'limit' => $pageSize,
                'paged' => $paged,
                'type' => ['shop_order', 'shop_order_refund'],
                'orderby' => 'ID',
                'order' => 'ASC',
                'paginate' => true,
            ];
            if ($filter->statuses !== []) {
                $args['status'] = $filter->statuses;
            }
            [$wcOrders, $pages] = $this->fetchPage($args);
            foreach ($wcOrders as $wcOrder) {
                if (!is_object($wcOrder) || !method_exists($wcOrder, 'get_id')) {
                    continue;
                }
                $wcOrder = $wcOrder instanceof WooCommerceOrder ? $wcOrder : new WcOrderAdapter($wcOrder);
                $parentId = $wcOrder->get_parent_id();
                $refundCounts[$parentId] = ($refundCounts[$parentId] ?? 0) + 1;
                $order = $parentId === 0
                    ? $this->mapOrder($wcOrder)
                    : $this->mapRefund($wcOrder, $parentId, $parentId . '-R' . $refundCounts[$parentId]);
                if ($filter->accept($order)) {
                    yield $order;
                }
            }
            if ($paged >= $pages) {
                break;
            }
            $paged++;
        }
    }

    /**
     * Asks WooCommerce for one page of orders and refunds, and for the number of pages.
     *
     * @param array{limit: int, paged: int, type: list<string>, orderby: string, order: string, paginate: bool, status?: list<string>} $args
     * @return array{list<mixed>, int}
     */
    private function fetchPage(array $args): array
    {
        if (!function_exists('wc_get_orders')) {
            throw new \RuntimeException('WooCommerce is not loaded: wc_get_orders() is not defined.');
        }
        $page = wc_get_orders($args);
        $orders = is_object($page) ? ($page->orders ?? null) : null;
        $pages = is_object($page) ? ($page->max_num_pages ?? null) : null;
        if (!is_array($orders) || !is_numeric($pages)) {
            throw new \UnexpectedValueException('wc_get_orders() did not return a page of orders.');
        }

        return [array_values($orders), (int) $pages];
    }

    /**
     * Maps a WooCommerce order to an export order.
     */
    private function mapOrder(WooCommerceOrder $wcOrder): Order
    {
        $id = $wcOrder->get_id();

        return new Order(
            $id,
            null,
            $wcOrder->get_status(),
            \DateTimeImmutable::createFromInterface($wcOrder->get_date_created()),
            $wcOrder->get_currency(),
            Amount::round($this->decimal($id, $wcOrder->get_total())),
            Amount::round($this->decimal($id, $wcOrder->get_total_tax())),
            $this->mapLines($wcOrder, false),
            trim($wcOrder->get_billing_first_name() . ' ' . $wcOrder->get_billing_last_name()),
            $wcOrder->get_billing_email(),
        );
    }

    /**
     * Maps a WooCommerce refund, which has no billing data and carries negative amounts.
     */
    private function mapRefund(WooCommerceOrder $wcOrder, int $parentId, string $reference): Order
    {
        $id = $wcOrder->get_id();
        $total = $this->decimal($id, $wcOrder->get_total());
        $tax = $this->decimal($id, $wcOrder->get_total_tax());
        $isNegative = bccomp($total, '0', 6) < 0;
        if ($isNegative) {
            $total = Amount::negate($total);
            $tax = Amount::negate($tax);
        }
        $lines = $this->mapLines($wcOrder, $isNegative);
        if ($lines === []) {
            // A refund entered only as an amount has no items.
            $lines = [new OrderLine('Refund', bcsub($total, $tax, 6))];
        }

        return new Order(
            $id,
            $parentId,
            $wcOrder->get_status(),
            \DateTimeImmutable::createFromInterface($wcOrder->get_date_created()),
            $wcOrder->get_currency(),
            Amount::round($total),
            Amount::round($tax),
            $lines,
            reference: $reference,
        );
    }

    /**
     * Maps the items of an order, with their full precision.
     *
     * @return list<OrderLine>
     */
    private function mapLines(WooCommerceOrder $wcOrder, bool $negate): array
    {
        $lines = [];
        foreach ($wcOrder->get_items() as $item) {
            $amount = $this->decimal($wcOrder->get_id(), $item->get_total());
            $lines[] = new OrderLine($item->get_name(), $negate ? Amount::negate($amount) : $amount);
        }

        return $lines;
    }

    /**
     * Reads an amount as a decimal string and refuses anything else.
     *
     * @return numeric-string
     */
    private function decimal(int $orderId, string $value): string
    {
        if (!is_numeric($value) || preg_match('/^-?\d+(\.\d+)?$/D', $value) !== 1) {
            throw new \UnexpectedValueException(sprintf('Order %d has an amount that is not a decimal: "%s".', $orderId, $value));
        }

        return $value;
    }
}
