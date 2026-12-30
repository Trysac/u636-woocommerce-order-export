<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * One order read from a source, with its amounts as decimal strings.
 *
 * A refund has a parent order and carries the refunded amounts as positive numbers.
 */
final class Order
{
    /**
     * Builds an order from its values.
     *
     * @param numeric-string $total
     * @param numeric-string $tax
     * @param list<OrderLine> $lines
     */
    public function __construct(
        public readonly int $id,
        public readonly ?int $parentId,
        public readonly string $status,
        public readonly \DateTimeImmutable $dateCreated,
        public readonly string $currency,
        public readonly string $total,
        public readonly string $tax,
        public readonly array $lines,
        public readonly string $customerName = '',
        public readonly string $customerEmail = '',
        public readonly ?string $reference = null,
    ) {}

    /**
     * Reference used in the journal: the given reference or the order id.
     */
    public function getReference(): string
    {
        return $this->reference ?? (string) $this->id;
    }

    /**
     * The same order with its creation date expressed in another time zone.
     */
    public function inTimezone(\DateTimeZone $timezone): self
    {
        return new self(
            $this->id,
            $this->parentId,
            $this->status,
            $this->dateCreated->setTimezone($timezone),
            $this->currency,
            $this->total,
            $this->tax,
            $this->lines,
            $this->customerName,
            $this->customerEmail,
            $this->reference,
        );
    }

    /**
     * Net, tax and total with two decimals, negative for a refund.
     *
     * @return array{numeric-string, numeric-string, numeric-string}
     */
    public function signedAmounts(): array
    {
        $total = Amount::round($this->isRefund() ? Amount::negate($this->total) : $this->total);
        $tax = Amount::round($this->isRefund() ? Amount::negate($this->tax) : $this->tax);

        return [bcsub($total, $tax, 2), $tax, $total];
    }

    /**
     * Whether this order is a refund of another order.
     */
    public function isRefund(): bool
    {
        return $this->parentId !== null;
    }
}
