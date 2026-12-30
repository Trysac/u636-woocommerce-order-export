<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport;

/**
 * Result of an export run: how many orders were written and why others were rejected.
 */
final class ExportResult
{
    /**
     * Builds the result of an export run.
     *
     * @param list<string> $rejections
     */
    public function __construct(
        public readonly int $exportedCount,
        public readonly array $rejections = [],
    ) {}

    /**
     * Orders that were not written, with the reason.
     *
     * @return list<string>
     */
    public function getRejections(): array
    {
        return $this->rejections;
    }
}
