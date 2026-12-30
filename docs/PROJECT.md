# Project record

## Objective

Export WooCommerce orders to CSV, JSON Lines and a balanced accounting journal, with date/status/minimum-amount filters and spreadsheet-safe text cells. Orders whose line amounts do not match `total - tax` are skipped and reported.

## Scope

- Read WooCommerce orders and refunds through `WooOrderSource` (`wc_get_orders()` pages) or any `OrderSource`.
- Filter by inclusive date range in a given timezone, status list and minimum total; conditions are ANDed.
- Write `Order` and `OrderLine` values to `CsvFormat`, `JsonLinesFormat` or `JournalFormat`.
- Exclude customer name and email by default; include them only through `withPersonalData()` for CSV and JSON Lines.
- Balance each journal entry: debits equal credits; refunds reverse the debit/credit sides.
- Report exported count and rejection strings through `ExportResult`.

Out of scope:

- Invoices.
- Sending data to accounting services.
- A screen in the WordPress admin area.
- Stock management.

## Timeline

| Date | Event               |
| ---- | ------------------- |
| 2026 | Repository created. |

## Effort metrics

Measured values only; a value that has not been measured stays "pending measurement".

| Metric                  | Value               |
| ----------------------- | ------------------- |
| Tokens (input / output) | 3976998 / 178085    |
| Hours (human)           | pending measurement |
| Cost (USD)              | 0.2478              |
