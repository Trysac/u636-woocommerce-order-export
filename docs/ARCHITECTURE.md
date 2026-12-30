# Architecture

## Overview

The library exports WooCommerce orders into three formats: CSV, JSON Lines, and an accounting journal. Orders are retrieved through an `OrderSource` interface, filtered by an `OrderFilter`, validated, and written by a `Format` implementation.

## Components

- `Order` and `OrderLine`: immutable value objects holding order data. Amounts are decimal strings to avoid floating-point errors.
- `OrderSource`: interface for retrieving orders, supporting pagination via `pageSize`. The `WooOrderSource` implementation uses WordPress's `wc_get_orders`.
- `OrderFilter`: immutable filter combining date range (inclusive, timezone-aware), status list, and minimum amount.
- `Exporter`: orchestrates retrieval, validation (lines plus tax equal the total), and writing. It returns an `ExportResult` with exported count and rejection messages.
- `Amount`: internal helpers that round, negate and add decimal strings.
- `Format` interface with three implementations:
  - `CsvFormat`: writes CSV with spreadsheet-safe escaping for text fields; amount columns are untouched.
  - `JsonLinesFormat`: writes one JSON object per line.
  - `JournalFormat`: writes balanced debit/credit lines for orders and refunds.

## Design decisions

- Decimal arithmetic uses `bcmath`. WooCommerce stores line amounts with more than two decimals, so lines are added first and only the sum is rounded.
- The date range compares calendar days, not instants, so the last day is always included whole.
- Orders are read by ascending id, which keeps pages stable and numbers the refunds of an order in the order they were created.
- Personal data (customer name, email) is excluded by default; formats expose `withPersonalData()` to include it.
- Refunds are represented as orders with a `parentId` and a reference like `1001-R1`; the journal swaps debit and credit, and CSV and JSON Lines write negative amounts.
- Invalid orders (lines plus tax not matching the total) are skipped and reported in `ExportResult::rejections`.

## Testing

Tests use PHPUnit with deterministic data and no network. `WooOrderSource` tests mock WordPress functions with Brain Monkey.
