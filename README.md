# WooCommerce Order Export

Exports WooCommerce orders to CSV, JSON Lines and a balanced accounting journal. Filters combine date range (inclusive, timezone-aware), statuses and minimum total with AND. CSV text cells that a spreadsheet would execute as a formula are prefixed with a single quote. Customer name and email are omitted unless a format's `withPersonalData()` is called. Orders whose lines plus tax do not add up to their total are skipped and reported.

## Installation

Install from the repository (the package is not published to a registry):

```bash
composer config repositories.woocommerce-order-export vcs https://github.com/Trysac/u636-woocommerce-order-export
composer require trysac/u636-woocommerce-order-export:dev-main
```

Requires PHP >= 8.4 with `bcmath`.

## Usage

```php
use Trysac\WoocommerceOrderExport\{CsvFormat, Exporter, OrderFilter, WooOrderSource};
$source = new WooOrderSource();
$filter = new OrderFilter(statuses: ['completed'], minAmount: '10.00');
$output = fopen('php://output', 'w');
$result = (new Exporter())->export($source, $filter, new CsvFormat(), $output);
fclose($output);
echo $result->exportedCount . " orders exported\n";
```

`$result->rejections` lists skipped orders, e.g. `1002: lines 90.00, total 100.00`. `$result->getRejections()` returns the same list. To include `customer_name` and `customer_email`, call `(new CsvFormat())->withPersonalData()` (or `JsonLinesFormat`). `JournalFormat::withPersonalData()` is a no-op; journal output has no personal fields.

Security notes: [docs/SECURITY.md](docs/SECURITY.md).

## Public API

- `Exporter::export(OrderSource $source, OrderFilter $filter, Format $format, $output): ExportResult` — writes valid orders to `$output` (a PHP stream resource) and returns `ExportResult`. Output is written as a stream; the exporter does not load all orders into memory.
- `ExportResult` — `public readonly int $exportedCount`, `public readonly array $rejections`, `getRejections(): array`. Rejection strings have the form `<order id>: lines <sum>, total <total>`.
- `OrderFilter` — constructor: `?\DateTimeImmutable $from = null`, `?\DateTimeImmutable $to = null`, `array $statuses = []`, `?string $minAmount = null`, `\DateTimeZone $timezone = new \DateTimeZone('UTC')`. Conditions are ANDed. Only the calendar day of `$from` and `$to` is used, as written; both days are included whole, and the day of an order is taken in `$timezone`. The exported dates use the same zone. Statuses may carry the `wc-` prefix. `minAmount` is compared with `bccomp(..., 2)` against the order total; a refund is compared by its refunded amount.
- `OrderSource::getOrders(OrderFilter $filter, int $pageSize = 100): \Generator` — yields `Order` objects page by page. `WooOrderSource` calls `wc_get_orders()` with `limit`, `paged`, `type => ['shop_order', 'shop_order_refund']`, `orderby => 'ID'`, `order => 'ASC'` and `paginate => true`; `status` is added only when `$filter->statuses` is not empty. It reads as many pages as WooCommerce reports in `max_num_pages`.
- `Order` — `id`, `parentId`, `status`, `dateCreated`, `currency`, `total`, `tax`, `lines` (list of `OrderLine`), `customerName`, `customerEmail`, `reference`. `isRefund()` is true when `parentId !== null`. `getReference()` returns `reference` or the order id. A refund carries its amounts as positive numbers. `OrderLine` has `description` and `amount`.
- `CsvFormat` — header `order_id,date,status,net_amount,tax_amount,total_amount,currency`; with personal data adds `customer_name,customer_email`. `net_amount` is `total - tax`. A refund has its reference (`1001-R1`) in `order_id` and negative amounts. Text cells starting with `=`, `+`, `-`, `@`, tab or carriage return are prefixed with `'`; amount columns are not changed.
- `JsonLinesFormat` — one JSON object per line with fields `order_id`, `reference`, `date`, `status`, `net_amount`, `tax_amount`, `total_amount`, `currency`; optional `customer_name`, `customer_email`. Amounts are decimal strings, negative for a refund. Invalid UTF-8 is replaced with U+FFFD.
- `JournalFormat` — tab-separated header `reference date description account debit credit`. Each order writes three lines: `receivables` debit total, `sales` credit net, `tax` credit tax. Refunds reverse the signs (`sales` and `tax` debit, `receivables` credit) and use the description `Refund for order <parentId>`. Reference is `getReference()`. The account names are examples; map them to your chart of accounts.
- `WooCommerceOrder`, `WooCommerceOrderItem`, `WcOrderAdapter`, `WcOrderItemAdapter` — interfaces and adapters over WooCommerce getters. `WooOrderSource` accepts objects implementing `WooCommerceOrder` or wraps plain objects with `WcOrderAdapter`. Missing getter methods throw `\BadMethodCallException`. Missing `wc_get_orders()` throws `\RuntimeException`. An order without a valid date, or with an amount that is not a decimal, throws `\UnexpectedValueException` and stops the export. Lines are the products, fees and shipping of the order, added at full precision and rounded once. A refund with no items gets one line for its net amount. Refund references are numbered per order by ascending id: `1001-R1`, `1001-R2`.

Limits: amounts are written with two decimals, also for currencies that use none or three. An order whose rounded lines differ from its total by one cent is reported, not written. `WooOrderSource` reads pages of `$pageSize` (default 100). No input size or string length limits are enforced beyond PHP's own limits.

## How to verify

```bash
composer install
php vendor/bin/phpunit
php scripts/check.php
```

`phpunit` runs the tests; `scripts/check.php` runs every gate and also needs semgrep, gitleaks and osv-scanner.

The WordPress and WooCommerce functions are replaced with test doubles: WooCommerce is not loaded in the tests, and the library was not run inside a WordPress site. An external conformance suite was not run. The usage example above is executed by a test, with `wc_get_orders()` replaced.

## License

MIT
