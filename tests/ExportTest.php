<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport\Tests;

use PHPUnit\Framework\TestCase;
use Trysac\WoocommerceOrderExport\CsvFormat;
use Trysac\WoocommerceOrderExport\Exporter;
use Trysac\WoocommerceOrderExport\JournalFormat;
use Trysac\WoocommerceOrderExport\JsonLinesFormat;
use Trysac\WoocommerceOrderExport\Order;
use Trysac\WoocommerceOrderExport\OrderFilter;
use Trysac\WoocommerceOrderExport\OrderLine;
use Trysac\WoocommerceOrderExport\OrderSource;

final class ExportTest extends TestCase
{
    /**
     * @param numeric-string $total
     * @param numeric-string $tax
     * @param array<string, numeric-string> $lines
     */
    private function createOrder(
        int $id,
        string $total,
        string $tax,
        array $lines,
        string $status = 'completed',
        string $date = '2026-01-15',
        string $currency = 'PEN',
        ?int $parentId = null,
        string $customerName = '',
        string $customerEmail = '',
        ?string $reference = null,
    ): Order {
        $orderLines = [];
        foreach ($lines as $description => $amount) {
            $orderLines[] = new OrderLine($description, $amount);
        }

        return new Order(
            $id,
            $parentId,
            $status,
            new \DateTimeImmutable($date, new \DateTimeZone('UTC')),
            $currency,
            $total,
            $tax,
            $orderLines,
            $customerName,
            $customerEmail,
            $reference,
        );
    }

    /**
     * @param list<Order> $orders
     */
    private function createSource(array $orders): OrderSource
    {
        return new class ($orders) implements OrderSource {
            /**
             * Orders of the source.
             *
             * @var list<Order>
             */
            private array $orders;

            /**
             * @param list<Order> $orders
             */
            public function __construct(array $orders)
            {
                $this->orders = $orders;
            }

            /**
             * Yields the orders that pass the filter.
             *
             * @return \Generator<int, Order>
             */
            public function getOrders(OrderFilter $filter, int $pageSize = 100): \Generator
            {
                foreach ($this->orders as $order) {
                    if ($filter->accept($order)) {
                        yield $order;
                    }
                }
            }
        };
    }

    /**
     * Opens a temporary stream for the output.
     *
     * @return resource
     */
    private function openStream()
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Unable to open a temporary stream.');
        }

        return $stream;
    }

    /**
     * Reads everything written to a stream.
     *
     * @param resource $stream
     */
    private function streamToString($stream): string
    {
        rewind($stream);
        $contents = stream_get_contents($stream);
        if ($contents === false) {
            throw new \RuntimeException('Unable to read the output stream.');
        }

        return $contents;
    }

    public function testCsvRowForOrder(): void
    {
        $order = $this->createOrder(1001, '118.00', '18.00', ['Product' => '100.00']);
        $format = new CsvFormat();
        $stream = $this->openStream();
        $format->write([$order], $stream);
        $csv = $this->streamToString($stream);
        fclose($stream);
        self::assertStringContainsString('1001,2026-01-15,completed,100.00,18.00,118.00,PEN', $csv);
    }

    public function testCsvWritesOneHeaderForSeveralOrders(): void
    {
        $orders = [
            $this->createOrder(1001, '118.00', '18.00', ['Product' => '100.00']),
            $this->createOrder(1002, '236.00', '36.00', ['Product' => '200.00']),
        ];
        $exporter = new Exporter();
        $stream = $this->openStream();
        $result = $exporter->export($this->createSource($orders), new OrderFilter(), new CsvFormat(), $stream);
        $csv = $this->streamToString($stream);
        fclose($stream);
        self::assertSame(2, $result->exportedCount);
        self::assertSame(1, substr_count($csv, 'order_id'));
    }

    public function testJournalBalancedEntries(): void
    {
        $order = $this->createOrder(1001, '118.00', '18.00', ['Product' => '100.00']);
        $format = new JournalFormat();
        $stream = $this->openStream();
        $format->write([$order], $stream);
        $journal = $this->streamToString($stream);
        fclose($stream);
        self::assertStringContainsString("1001\t2026-01-15\tOrder 1001\treceivables\t118.00\t0.00", $journal);
        self::assertStringContainsString("1001\t2026-01-15\tOrder 1001\tsales\t0.00\t100.00", $journal);
        self::assertStringContainsString("1001\t2026-01-15\tOrder 1001\ttax\t0.00\t18.00", $journal);
        $lines = array_values(array_filter(
            explode("\n", $journal),
            static fn(string $line): bool => $line !== '',
        ));
        array_shift($lines);
        self::assertNotSame([], $lines);
        $totalDebit = '0.00';
        $totalCredit = '0.00';
        foreach ($lines as $line) {
            $parts = explode("\t", $line);
            $debit = $parts[4] ?? '';
            $credit = $parts[5] ?? '';
            if (!is_numeric($debit) || !is_numeric($credit)) {
                self::fail('Malformed journal line: ' . $line);
            }
            $totalDebit = bcadd($totalDebit, $debit, 2);
            $totalCredit = bcadd($totalCredit, $credit, 2);
        }
        self::assertSame(0, bccomp($totalDebit, $totalCredit, 2));
    }

    public function testRefundEntryReversesSigns(): void
    {
        $order = $this->createOrder(1001, '118.00', '18.00', ['Product' => '100.00']);
        $refund = $this->createOrder(
            2000,
            '59.00',
            '9.00',
            ['Refund' => '50.00'],
            status: 'refunded',
            parentId: 1001,
            reference: '1001-R1',
        );
        $format = new JournalFormat()->withPersonalData();
        $stream = $this->openStream();
        $format->write([$order, $refund], $stream);
        $journal = $this->streamToString($stream);
        fclose($stream);
        self::assertStringContainsString("1001\t2026-01-15\tOrder 1001\treceivables\t118.00\t0.00", $journal);
        self::assertStringContainsString("1001\t2026-01-15\tOrder 1001\tsales\t0.00\t100.00", $journal);
        self::assertStringContainsString("1001\t2026-01-15\tOrder 1001\ttax\t0.00\t18.00", $journal);
        self::assertStringContainsString("1001-R1\t2026-01-15\tRefund for order 1001\tsales\t50.00\t0.00", $journal);
        self::assertStringContainsString("1001-R1\t2026-01-15\tRefund for order 1001\ttax\t9.00\t0.00", $journal);
        self::assertStringContainsString("1001-R1\t2026-01-15\tRefund for order 1001\treceivables\t0.00\t59.00", $journal);
    }

    public function testInvalidOrderRejected(): void
    {
        $order = $this->createOrder(1002, '100.00', '0.00', ['A' => '90.00']);
        $exporter = new Exporter();
        $stream = $this->openStream();
        $result = $exporter->export($this->createSource([$order]), new OrderFilter(), new CsvFormat(), $stream);
        $csv = $this->streamToString($stream);
        fclose($stream);
        self::assertSame(0, $result->exportedCount);
        self::assertContains('1002: lines 90.00, total 100.00', $result->rejections);
        self::assertStringNotContainsString('1002,', $csv);
    }

    public function testFiltersCombinedWithAndInclusiveDates(): void
    {
        $orders = [
            $this->createOrder(1, '100.00', '0.00', ['A' => '100.00'], status: 'completed', date: '2026-01-15T05:00:00'),
            $this->createOrder(2, '200.00', '0.00', ['A' => '200.00'], status: 'completed', date: '2026-01-16T04:59:59'),
            $this->createOrder(3, '100.00', '0.00', ['A' => '100.00'], status: 'completed', date: '2026-01-16T05:00:00'),
            $this->createOrder(4, '100.00', '0.00', ['A' => '100.00'], status: 'pending', date: '2026-01-15T12:00:00'),
            $this->createOrder(5, '40.00', '0.00', ['A' => '40.00'], status: 'completed', date: '2026-01-15T12:00:00'),
        ];
        $source = $this->createSource($orders);
        $exporter = new Exporter();

        $limaFilter = new OrderFilter(
            from: new \DateTimeImmutable('2026-01-15T00:00:00', new \DateTimeZone('America/Lima')),
            to: new \DateTimeImmutable('2026-01-15T23:59:59', new \DateTimeZone('America/Lima')),
            statuses: ['completed'],
            minAmount: '50.00',
            timezone: new \DateTimeZone('America/Lima'),
        );
        $stream = $this->openStream();
        $limaResult = $exporter->export($source, $limaFilter, new CsvFormat(), $stream);
        fclose($stream);
        self::assertSame(2, $limaResult->exportedCount);

        $utcFilter = new OrderFilter(
            from: new \DateTimeImmutable('2026-01-15T00:00:00', new \DateTimeZone('UTC')),
            to: new \DateTimeImmutable('2026-01-15T23:59:59', new \DateTimeZone('UTC')),
            statuses: ['completed'],
            minAmount: '50.00',
            timezone: new \DateTimeZone('UTC'),
        );
        $stream2 = $this->openStream();
        $utcResult = $exporter->export($source, $utcFilter, new CsvFormat(), $stream2);
        fclose($stream2);
        self::assertSame(1, $utcResult->exportedCount);
    }

    public function testFormulaCellsAreWrittenWithALeadingQuote(): void
    {
        $cases = [
            ['=HYPERLINK("x")', '\'=HYPERLINK("x")'],
            ['=1+1', "'=1+1"],
            ['+1', "'+1"],
            ['-1', "'-1"],
            ['@SUM(A1)', "'@SUM(A1)"],
            ["\ttab", "'\ttab"],
            ["\rcr", "'\rcr"],
            ['Ana', 'Ana'],
            ['a\\"b,c', 'a\\"b,c'],
        ];
        $orders = [];
        foreach ($cases as $i => $case) {
            $orders[] = $this->createOrder(
                1001 + $i,
                '10.00',
                '0.00',
                ['Item' => '10.00'],
                customerName: $case[0],
            );
        }
        $format = new CsvFormat()->withPersonalData();
        $stream = $this->openStream();
        $format->write($orders, $stream);
        rewind($stream);
        $header = fgetcsv($stream, null, ',', '"', '');
        self::assertIsArray($header);
        $nameColumn = array_search('customer_name', $header, true);
        self::assertIsInt($nameColumn);
        $rows = [];
        while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);
        self::assertCount(count($cases), $rows);
        foreach ($cases as $i => $case) {
            $row = $rows[$i];
            self::assertSame($case[1], $row[$nameColumn] ?? null, 'formula cells are written with a leading quote');
        }
        $firstRow = $rows[0];
        self::assertSame('1001', $firstRow[0] ?? null);
    }

    public function testPersonalDataExcludedByDefault(): void
    {
        $order = $this->createOrder(
            1004,
            '20.00',
            '0.00',
            ['Item' => '20.00'],
            customerName: 'Ana',
            customerEmail: 'ana@example.com',
        );
        $format = new CsvFormat();
        $stream = $this->openStream();
        $format->write([$order], $stream);
        $csv = $this->streamToString($stream);
        fclose($stream);
        self::assertStringNotContainsString('ana@example.com', $csv);

        $formatWithPersonal = new CsvFormat()->withPersonalData();
        $stream2 = $this->openStream();
        $formatWithPersonal->write([$order], $stream2);
        $csv2 = $this->streamToString($stream2);
        fclose($stream2);
        self::assertStringContainsString('ana@example.com', $csv2);
    }

    public function testJsonLinesKeepsAmountsAsStrings(): void
    {
        $order = $this->createOrder(
            1006,
            '118.00',
            '18.00',
            ['Product' => '100.00'],
            customerEmail: 'ana@example.com',
        );
        $format = new JsonLinesFormat();
        $stream = $this->openStream();
        $format->write([$order], $stream);
        $output = $this->streamToString($stream);
        fclose($stream);
        self::assertStringNotContainsString('ana@example.com', $output);
        $lines = array_values(array_filter(
            explode("\n", $output),
            static fn(string $line): bool => $line !== '',
        ));
        self::assertCount(1, $lines);
        $data = json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame('100.00', $data['net_amount'] ?? null);
        self::assertSame('18.00', $data['tax_amount'] ?? null);
        self::assertSame('118.00', $data['total_amount'] ?? null);
        self::assertSame('PEN', $data['currency'] ?? null);

        $withPersonal = new JsonLinesFormat()->withPersonalData();
        $stream2 = $this->openStream();
        $withPersonal->write([$order], $stream2);
        $output2 = $this->streamToString($stream2);
        fclose($stream2);
        self::assertStringContainsString('ana@example.com', $output2);
    }

    public function testDecimalSumAccuracy(): void
    {
        $order = $this->createOrder(
            1005,
            '0.30',
            '0.00',
            [
                'Line 1' => '0.10',
                'Line 2' => '0.10',
                'Line 3' => '0.10',
            ],
        );
        $source = $this->createSource([$order]);
        $exporter = new Exporter();
        $stream = $this->openStream();
        $result = $exporter->export($source, new OrderFilter(), new CsvFormat(), $stream);
        fclose($stream);
        self::assertSame(1, $result->exportedCount);
        self::assertSame([], $result->rejections);
    }

    public function testLastDayOfTheRangeIsIncludedWhole(): void
    {
        $filter = new OrderFilter(
            from: new \DateTimeImmutable('2026-01-01'),
            to: new \DateTimeImmutable('2026-01-31'),
            timezone: new \DateTimeZone('America/Lima'),
        );
        $inLima = fn(string $utc): bool => $filter->accept($this->createOrder(1, '1.00', '0.00', ['A' => '1.00'], date: $utc));

        self::assertFalse($inLima('2026-01-01T04:59:59'));
        self::assertTrue($inLima('2026-01-01T05:00:00'));
        self::assertTrue($inLima('2026-02-01T04:59:59'));
        self::assertFalse($inLima('2026-02-01T05:00:00'));
    }

    public function testDatesAreWrittenInTheTimeZoneOfTheFilter(): void
    {
        $order = $this->createOrder(1, '1.00', '0.00', ['A' => '1.00'], date: '2026-02-01T04:59:59');
        $stream = $this->openStream();
        new Exporter()->export(
            $this->createSource([$order]),
            new OrderFilter(timezone: new \DateTimeZone('America/Lima')),
            new CsvFormat(),
            $stream,
        );
        $csv = $this->streamToString($stream);
        fclose($stream);

        self::assertStringContainsString('1,2026-01-31,completed', $csv);
    }

    public function testStatusFilterAcceptsTheWooCommercePrefix(): void
    {
        $filter = new OrderFilter(statuses: ['wc-completed']);

        self::assertSame(['completed'], $filter->statuses);
        self::assertTrue($filter->accept($this->createOrder(1, '1.00', '0.00', ['A' => '1.00'])));
    }

    public function testJsonLinesWritesRefundsAsNegativeAmountsWithTheirReference(): void
    {
        $refund = $this->createOrder(2000, '59', '9', ['Refund' => '50'], parentId: 1001, reference: '1001-R1');
        $stream = $this->openStream();
        new JsonLinesFormat()->write([$refund], $stream);
        $data = json_decode($this->streamToString($stream), true, 512, JSON_THROW_ON_ERROR);
        fclose($stream);

        self::assertIsArray($data);
        self::assertSame(2000, $data['order_id'] ?? null);
        self::assertSame('1001-R1', $data['reference'] ?? null);
        self::assertSame('-50.00', $data['net_amount'] ?? null);
        self::assertSame('-9.00', $data['tax_amount'] ?? null);
        self::assertSame('-59.00', $data['total_amount'] ?? null);
    }

    public function testRejectionComparesLinesWithTaxAgainstTheTotal(): void
    {
        $order = $this->createOrder(1002, '118.00', '18.00', ['A' => '90.00']);
        $stream = $this->openStream();
        $result = new Exporter()->export($this->createSource([$order]), new OrderFilter(), new JournalFormat(), $stream);
        fclose($stream);

        self::assertSame(['1002: lines 108.00, total 118.00'], $result->rejections);
    }
}
