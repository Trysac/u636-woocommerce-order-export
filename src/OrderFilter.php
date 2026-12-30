<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Filter that keeps the orders matching the dates, statuses and minimum amount.
 */
final class OrderFilter
{
    /**
     * Order statuses to keep, without the wc- prefix; an empty list keeps every status.
     *
     * @var list<string>
     */
    public readonly array $statuses;

    /**
     * Builds the filter.
     *
     * Only the calendar day of $from and $to is used, as written in the value given. Both days
     * are included, and the day of an order is taken in $timezone.
     *
     * @param list<string> $statuses
     * @param numeric-string|null $minAmount
     */
    public function __construct(
        public readonly ?\DateTimeImmutable $from = null,
        public readonly ?\DateTimeImmutable $to = null,
        array $statuses = [],
        public readonly ?string $minAmount = null,
        public readonly \DateTimeZone $timezone = new \DateTimeZone('UTC'),
    ) {
        $this->statuses = array_map(
            static fn(string $status): string => str_starts_with($status, 'wc-') ? substr($status, 3) : $status,
            $statuses,
        );
    }

    /**
     * Whether the order passes every condition of the filter.
     */
    public function accept(Order $order): bool
    {
        if ($this->from !== null || $this->to !== null) {
            $orderDay = $order->dateCreated->setTimezone($this->timezone)->format('Y-m-d');
            if ($this->from !== null && strcmp($orderDay, $this->from->format('Y-m-d')) < 0) {
                return false;
            }
            if ($this->to !== null && strcmp($orderDay, $this->to->format('Y-m-d')) > 0) {
                return false;
            }
        }

        if ($this->statuses !== [] && !in_array($order->status, $this->statuses, true)) {
            return false;
        }

        if ($this->minAmount !== null) {
            if (bccomp($order->total, $this->minAmount, 2) < 0) {
                return false;
            }
        }

        return true;
    }
}
