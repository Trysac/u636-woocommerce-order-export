# Testing

## Running

```sh
composer install
php vendor/bin/phpunit
```

## Policy

- The suite uses PHPUnit. `tests/WooOrderSourceTest.php` uses Brain Monkey to replace `wc_get_orders()`; no WordPress or WooCommerce code is loaded.
- Tests use in-memory order doubles and `php://temp` streams. They make no network calls and do not depend on the wall clock or test order.
- Each test asserts observable output or return values; `ExportTest` checks CSV rows, journal lines and balance, JSON Lines fields, rejection messages, filters, formula escaping, personal-data opt-in, decimal sums and pagination.

## Tiers

There is one tier: the PHPUnit tests in `tests/`. No external tools, downloads or conformance groups are used.

## Layout

Tests live in `tests/` under the namespace `Trysac\WoocommerceOrderExport\Tests`.

- `tests/ExportTest.php` — `CsvFormat`, `JsonLinesFormat`, `JournalFormat`, `Exporter`, `OrderFilter`, `OrderSource` pagination, formula escaping, personal data, decimal accuracy and combined filters (including `America/Lima` and `UTC`).
- `tests/WooOrderSourceTest.php` — `WooOrderSource` calls to `wc_get_orders()` (`limit`, `paged`, `type`, optional `status`), mapping of orders and refunds, plain objects wrapped by `WcOrderAdapter`, negative refund amounts and journal refund lines.
