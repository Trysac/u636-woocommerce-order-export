<?php

declare(strict_types=1);

namespace Trysac\WoocommerceOrderExport\Tests;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use Trysac\WoocommerceOrderExport\CsvFormat;
use Trysac\WoocommerceOrderExport\Exporter;
use Trysac\WoocommerceOrderExport\ExportResult;
use Trysac\WoocommerceOrderExport\JournalFormat;
use Trysac\WoocommerceOrderExport\Order;
use Trysac\WoocommerceOrderExport\OrderFilter;
use Trysac\WoocommerceOrderExport\OrderLine;
use Trysac\WoocommerceOrderExport\WooCommerceOrder;
use Trysac\WoocommerceOrderExport\WooCommerceOrderItem;
use Trysac\WoocommerceOrderExport\WooOrderSource;

final class WooOrderSourceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void
    {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Arguments expected for one page.
     *
     * @param list<string> $statuses
     * @return array<string, mixed>
     */
    private function pageArguments(int $paged, array $statuses = []): array
    {
        $arguments = [
            'limit' => 100,
            'paged' => $paged,
            'type' => ['shop_order', 'shop_order_refund'],
            'orderby' => 'ID',
            'order' => 'ASC',
            'paginate' => true,
        ];

        return $statuses === [] ? $arguments : [...$arguments, 'status' => $statuses];
    }

    /**
     * The object wc_get_orders() returns when it is asked to paginate.
     *
     * @param list<object> $orders
     */
    private function page(array $orders, int $pages = 1): \stdClass
    {
        $page = new \stdClass();
        $page->orders = $orders;
        $page->total = count($orders);
        $page->max_num_pages = $pages;

        return $page;
    }

    /**
     * Creates a double shaped like WC_Order_Refund: it has no billing getters, and get_items()
     * returns only products unless other types are asked for.
     *
     * @param list<array{string, string}> $items type and total of each item
     */
    private function createBareWcOrder(int $id, int $parentId, string $total, string $tax, array $items, ?string $date = '2026-01-16'): object
    {
        return new class ($id, $parentId, $total, $tax, $items, $date) {
            /**
             * @param list<array{string, string}> $items
             */
            public function __construct(
                private int $id,
                private int $parentId,
                private string $total,
                private string $tax,
                private array $items,
                private ?string $date,
            ) {}

            public function get_id(): int
            {
                return $this->id;
            }

            public function get_parent_id(): int
            {
                return $this->parentId;
            }

            public function get_status(): string
            {
                return 'completed';
            }

            public function get_date_created(): ?\DateTimeInterface
            {
                return $this->date === null ? null : new \DateTimeImmutable($this->date, new \DateTimeZone('UTC'));
            }

            public function get_total(): string
            {
                return $this->total;
            }

            public function get_total_tax(): string
            {
                return $this->tax;
            }

            public function get_currency(): string
            {
                return 'PEN';
            }

            /**
             * @param list<string> $types
             * @return list<object>
             */
            public function get_items(array $types = ['line_item']): array
            {
                $found = [];
                foreach ($this->items as [$type, $total]) {
                    if (in_array($type, $types, true)) {
                        $found[] = new class ($type, $total) {
                            public function __construct(
                                private string $name,
                                private string $total,
                            ) {}

                            public function get_name(): string
                            {
                                return $this->name;
                            }

                            public function get_total(): string
                            {
                                return $this->total;
                            }
                        };
                    }
                }

                return $found;
            }
        };
    }

    /**
     * Exports the given WooCommerce orders as CSV.
     *
     * @param list<object> $wcOrders
     * @return array{ExportResult, string}
     */
    private function exportCsv(array $wcOrders, OrderFilter $filter): array
    {
        Monkey\Functions\expect('wc_get_orders')->once()->andReturn($this->page($wcOrders));
        $stream = $this->openStream();
        $result = new Exporter()->export(new WooOrderSource(), $filter, new CsvFormat(), $stream);
        $csv = $this->streamToString($stream);
        fclose($stream);

        return [$result, $csv];
    }

    private function createWcOrder(
        int $id,
        int $parentId,
        string $status,
        string $date,
        string $total,
        string $tax,
        string $firstName,
        string $lastName,
        string $email,
        string $itemName,
        string $itemTotal,
    ): WooCommerceOrder {
        return new class ($id, $parentId, $status, $date, $total, $tax, $firstName, $lastName, $email, $itemName, $itemTotal) implements WooCommerceOrder {
            public function __construct(
                private int $id,
                private int $parentId,
                private string $status,
                private string $date,
                private string $total,
                private string $tax,
                private string $firstName,
                private string $lastName,
                private string $email,
                private string $itemName,
                private string $itemTotal,
            ) {}

            public function get_id(): int
            {
                return $this->id;
            }

            public function get_parent_id(): int
            {
                return $this->parentId;
            }

            public function get_status(): string
            {
                return $this->status;
            }

            public function get_date_created(): \DateTimeInterface
            {
                return new \DateTimeImmutable($this->date, new \DateTimeZone('UTC'));
            }

            public function get_total(): string
            {
                return $this->total;
            }

            public function get_total_tax(): string
            {
                return $this->tax;
            }

            public function get_currency(): string
            {
                return 'PEN';
            }

            public function get_billing_first_name(): string
            {
                return $this->firstName;
            }

            public function get_billing_last_name(): string
            {
                return $this->lastName;
            }

            public function get_billing_email(): string
            {
                return $this->email;
            }

            /**
             * @return list<WooCommerceOrderItem>
             */
            public function get_items(): array
            {
                return [new class ($this->itemName, $this->itemTotal) implements WooCommerceOrderItem {
                    public function __construct(
                        private string $name,
                        private string $total,
                    ) {}

                    public function get_name(): string
                    {
                        return $this->name;
                    }

                    public function get_total(): string
                    {
                        return $this->total;
                    }
                }];
            }
        };
    }

    /**
     * Creates an order double shaped like WC_Order, without implementing a package interface.
     */
    private function createPlainWcOrder(
        int $id,
        int $parentId,
        string $status,
        string $date,
        string $total,
        string $tax,
        string $firstName,
        string $lastName,
        string $email,
        string $itemName,
        string $itemTotal,
    ): object {
        return new class ($id, $parentId, $status, $date, $total, $tax, $firstName, $lastName, $email, $itemName, $itemTotal) {
            public function __construct(
                private int $id,
                private int $parentId,
                private string $status,
                private string $date,
                private string $total,
                private string $tax,
                private string $firstName,
                private string $lastName,
                private string $email,
                private string $itemName,
                private string $itemTotal,
            ) {}

            public function get_id(): int
            {
                return $this->id;
            }

            public function get_parent_id(): int
            {
                return $this->parentId;
            }

            public function get_status(): string
            {
                return $this->status;
            }

            public function get_date_created(): \DateTimeInterface
            {
                return new \DateTimeImmutable($this->date, new \DateTimeZone('UTC'));
            }

            public function get_total(): string
            {
                return $this->total;
            }

            public function get_total_tax(): string
            {
                return $this->tax;
            }

            public function get_currency(): string
            {
                return 'PEN';
            }

            public function get_billing_first_name(): string
            {
                return $this->firstName;
            }

            public function get_billing_last_name(): string
            {
                return $this->lastName;
            }

            public function get_billing_email(): string
            {
                return $this->email;
            }

            /**
             * @return list<object>
             */
            public function get_items(): array
            {
                return [new class ($this->itemName, $this->itemTotal) {
                    public function __construct(
                        private string $name,
                        private string $total,
                    ) {}

                    public function get_name(): string
                    {
                        return $this->name;
                    }

                    public function get_total(): string
                    {
                        return $this->total;
                    }
                }];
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

    public function testUsesWcGetOrdersWithArgumentsAndMapsOrders(): void
    {
        $wcOrder1 = $this->createWcOrder(1001, 0, 'completed', '2026-01-15', '118.00', '18.00', 'Ana', 'Example', 'ana@example.com', 'Product', '100.00');
        $wcOrder2 = $this->createWcOrder(1002, 1001, 'refunded', '2026-01-16', '59.00', '9.00', '', '', '', 'Refund', '50.00');

        Monkey\Functions\expect('wc_get_orders')
            ->once()
            ->with($this->pageArguments(1))
            ->andReturn($this->page([$wcOrder1, $wcOrder2]));

        $source = new WooOrderSource();
        $orders = iterator_to_array($source->getOrders(new OrderFilter()));

        self::assertCount(2, $orders);
        $first = $orders[0] ?? null;
        self::assertInstanceOf(Order::class, $first);
        self::assertSame(1001, $first->id);
        self::assertSame('PEN', $first->currency);
        self::assertSame('Ana Example', $first->customerName);
        $second = $orders[1] ?? null;
        self::assertInstanceOf(Order::class, $second);
        self::assertSame(1002, $second->id);
        self::assertSame(1001, $second->parentId);
        self::assertSame('1001-R1', $second->getReference());
    }

    public function testNoOrdersYieldNothing(): void
    {
        Monkey\Functions\expect('wc_get_orders')
            ->once()
            ->with($this->pageArguments(1))
            ->andReturn($this->page([]));

        $source = new WooOrderSource();
        $result = $source->getOrders(new OrderFilter());
        self::assertSame([], iterator_to_array($result));
    }

    public function testStatusesAreSentOnlyWhenTheFilterHasStatuses(): void
    {
        $wcOrder = $this->createWcOrder(1001, 0, 'completed', '2026-01-15', '118.00', '18.00', 'Ana', 'Example', 'ana@example.com', 'Product', '100.00');

        Monkey\Functions\expect('wc_get_orders')
            ->once()
            ->with($this->pageArguments(1, ['completed']))
            ->andReturn($this->page([$wcOrder]));

        $source = new WooOrderSource();
        $orders = iterator_to_array($source->getOrders(new OrderFilter(statuses: ['completed'])));

        self::assertCount(1, $orders);
    }

    public function testMapsOrderObjectThatDoesNotImplementTheInterface(): void
    {
        $plain = $this->createPlainWcOrder(1001, 0, 'completed', '2026-01-15', '118.00', '18.00', 'Ana', 'Example', 'ana@example.com', 'Product', '100.00');

        Monkey\Functions\expect('wc_get_orders')
            ->once()
            ->with($this->pageArguments(1))
            ->andReturn($this->page([$plain]));

        $source = new WooOrderSource();
        $orders = iterator_to_array($source->getOrders(new OrderFilter()));

        self::assertCount(1, $orders);
        $order = $orders[0] ?? null;
        self::assertInstanceOf(Order::class, $order);
        self::assertSame(1001, $order->id);
        self::assertNull($order->parentId);
        self::assertSame('completed', $order->status);
        self::assertSame('2026-01-15', $order->dateCreated->format('Y-m-d'));
        self::assertSame('PEN', $order->currency);
        self::assertSame('118.00', $order->total);
        self::assertSame('18.00', $order->tax);
        self::assertSame('Ana Example', $order->customerName);
        self::assertSame('ana@example.com', $order->customerEmail);
        $line = $order->lines[0] ?? null;
        self::assertInstanceOf(OrderLine::class, $line);
        self::assertSame('Product', $line->description);
        self::assertSame('100.00', $line->amount);
    }

    public function testRefundWithNegativeWooCommerceAmountsIsMappedAsPositive(): void
    {
        $refund = $this->createWcOrder(2000, 1001, 'refunded', '2026-01-16', '-59.00', '-9.00', '', '', '', 'Refund', '-50.00');

        Monkey\Functions\expect('wc_get_orders')
            ->once()
            ->with($this->pageArguments(1))
            ->andReturn($this->page([$refund]));

        $source = new WooOrderSource();
        $orders = iterator_to_array($source->getOrders(new OrderFilter()));

        self::assertCount(1, $orders);
        $order = $orders[0] ?? null;
        self::assertInstanceOf(Order::class, $order);
        self::assertSame(1001, $order->parentId);
        self::assertSame('59.00', $order->total);
        self::assertSame('9.00', $order->tax);
        self::assertSame('1001-R1', $order->getReference());
        $line = $order->lines[0] ?? null;
        self::assertInstanceOf(OrderLine::class, $line);
        self::assertSame('50.00', $line->amount);

        $stream = $this->openStream();
        new JournalFormat()->write($orders, $stream);
        $journal = $this->streamToString($stream);
        fclose($stream);
        self::assertStringContainsString("1001-R1\t2026-01-16\tRefund for order 1001\tsales\t50.00\t0.00", $journal);
        self::assertStringContainsString("1001-R1\t2026-01-16\tRefund for order 1001\ttax\t9.00\t0.00", $journal);
        self::assertStringContainsString("1001-R1\t2026-01-16\tRefund for order 1001\treceivables\t0.00\t59.00", $journal);
    }

    public function testRefundsWithoutBillingGettersAreNumberedPerOrder(): void
    {
        [$result, $csv] = $this->exportCsv([
            $this->createWcOrder(1001, 0, 'completed', '2026-01-15', '118.00', '18.00', 'Ana', 'Example', 'ana@example.com', 'Product', '100.00'),
            $this->createBareWcOrder(1002, 1001, '-59.00', '-9.00', [['line_item', '-50.00']], '2026-01-16'),
            $this->createBareWcOrder(1003, 1001, '-11.80', '-1.80', [['line_item', '-10.00']], '2026-01-17'),
        ], new OrderFilter(from: new \DateTimeImmutable('2026-01-17')));

        self::assertSame([], $result->rejections);
        self::assertSame(1, $result->exportedCount);
        self::assertStringContainsString("\n1001-R2,2026-01-17,completed,-10.00,-1.80,-11.80,PEN\n", $csv);
    }

    public function testShippingAndFeesArePartOfTheLines(): void
    {
        [$result, $csv] = $this->exportCsv([
            $this->createWcOrder(1000, 0, 'completed', '2026-01-15', '1.00', '0.00', '', '', '', 'Product', '1.00'),
            $this->createBareWcOrder(1002, 1001, '-141.60', '-21.60', [
                ['line_item', '-100.00'],
                ['shipping', '-15.00'],
                ['fee', '-5.00'],
            ]),
        ], new OrderFilter());

        self::assertSame([], $result->rejections);
        self::assertStringContainsString('1001-R1,2026-01-16,completed,-120.00,-21.60,-141.60,PEN', $csv);
    }

    public function testRefundEnteredOnlyAsAnAmountIsExported(): void
    {
        [$result, $csv] = $this->exportCsv([$this->createBareWcOrder(1002, 1001, '-20.00', '0.00', [])], new OrderFilter());

        self::assertSame([], $result->rejections);
        self::assertStringContainsString('1001-R1,2026-01-16,completed,-20.00,0.00,-20.00,PEN', $csv);
    }

    public function testLinesAreRoundedOnlyAfterTheyAreAdded(): void
    {
        [$result] = $this->exportCsv([
            $this->createBareWcOrder(1002, 1001, '-100.00', '0', [
                ['line_item', '-33.333333'],
                ['line_item', '-33.333333'],
                ['line_item', '-33.333333'],
            ]),
        ], new OrderFilter());

        self::assertSame([], $result->rejections);
        self::assertSame(1, $result->exportedCount);
    }

    public function testAmountThatIsNotDecimalStopsTheExport(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Order 1002 has an amount that is not a decimal: "1e3".');
        $this->exportCsv([$this->createBareWcOrder(1002, 1001, '1e3', '0.00', [])], new OrderFilter());
    }

    public function testMissingDateStopsTheExport(): void
    {
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('Order 1002 has no valid creation date.');
        $this->exportCsv([$this->createBareWcOrder(1002, 1001, '-1.00', '0.00', [], null)], new OrderFilter());
    }

    public function testUnexpectedResultOfWcGetOrdersStopsTheExport(): void
    {
        Monkey\Functions\expect('wc_get_orders')->once()->andReturn([]);
        $this->expectException(\UnexpectedValueException::class);
        iterator_to_array(new WooOrderSource()->getOrders(new OrderFilter()));
    }

    public function testPageSizeMustBePositive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        iterator_to_array(new WooOrderSource()->getOrders(new OrderFilter(), 0));
    }

    public function test10000OrdersAskFor100PagesOf100(): void
    {
        $asked = [];
        Monkey\Functions\expect('wc_get_orders')
            ->times(100)
            ->andReturnUsing(function (array $arguments) use (&$asked): \stdClass {
                $asked[] = $arguments;
                $first = (count($asked) - 1) * 100;
                $orders = [];
                for ($i = 1; $i <= 100; $i++) {
                    $orders[] = $this->createWcOrder($first + $i, 0, 'completed', '2026-01-15', '1.00', '0.00', '', '', '', 'Product', '1.00');
                }

                return $this->page($orders, 100);
            });

        $stream = $this->openStream();
        $result = new Exporter()->export(new WooOrderSource(), new OrderFilter(), new CsvFormat(), $stream);
        $csv = $this->streamToString($stream);
        fclose($stream);

        self::assertSame(10000, $result->exportedCount);
        self::assertSame(10001, substr_count($csv, "\n"));
        self::assertSame(array_map(fn(int $page): array => $this->pageArguments($page), range(1, 100)), $asked);
    }

    public function testReadmeExampleRunsAsWritten(): void
    {
        $readme = file_get_contents(__DIR__ . '/../README.md');
        self::assertIsString($readme);
        self::assertSame(1, preg_match('/^```php\n(.*?)^```$/ms', $readme, $match));
        Monkey\Functions\expect('wc_get_orders')
            ->once()
            ->with($this->pageArguments(1, ['completed']))
            ->andReturn($this->page([
                $this->createWcOrder(1001, 0, 'completed', '2026-01-15', '118.00', '18.00', 'Ana', 'Example', 'ana@example.com', 'Product', '100.00'),
            ]));

        $file = tempnam(sys_get_temp_dir(), 'readme');
        self::assertIsString($file);
        file_put_contents($file, "<?php\n" . $match[1]);
        ob_start();
        try {
            require $file;
        } finally {
            $output = ob_get_clean();
            unlink($file);
        }

        self::assertSame(
            "order_id,date,status,net_amount,tax_amount,total_amount,currency\n"
            . "1001,2026-01-15,completed,100.00,18.00,118.00,PEN\n"
            . "1 orders exported\n",
            $output,
        );
    }
}
