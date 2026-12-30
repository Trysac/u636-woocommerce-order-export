# Security

## Defended

- CSV formula injection for text cells: `CsvFormat::safeCell()` prefixes a single quote when the first character is `=`, `+`, `-`, `@`, tab (`\t`) or carriage return (`\r`). Amount columns `net_amount`, `tax_amount` and `total_amount` are passed through unchanged.
- Personal data minimization: `customer_name` and `customer_email` are omitted by default. `CsvFormat::withPersonalData()` and `JsonLinesFormat::withPersonalData()` add them. `JournalFormat::withPersonalData()` returns the same instance and does not add personal fields.
- Amounts are handled as decimal strings with `bcmath`; no floating-point comparison is used for line-sum validation or `minAmount`.
- No secrets are logged or stored by the library.
- `WooOrderSource` throws `\RuntimeException` when `wc_get_orders()` is not defined, rather than emitting an empty export.
- An order without a valid date or with an amount that is not a decimal stops the export with `\UnexpectedValueException` instead of being written with a made-up value.
- Adapters use `method_exists()` before invoking a getter and throw `\BadMethodCallException` when a required getter is missing.

## Not defended

- `CsvFormat` does not escape amount columns; they only hold decimal numbers, and a refund starts with `-`.
- `JsonLinesFormat` has no spreadsheet-formula escaping; it writes JSON.
- The library has no authentication, authorization or encryption; the caller chooses the output stream.
- No string length or input size limits are enforced beyond PHP's own limits.
- No redaction of personal data occurs after `withPersonalData()` is enabled; the caller must protect the output stream.
- No protection against malicious `Order` or `OrderSource` implementations beyond type and getter checks; they can throw or return arbitrary strings.
- No timezone validation beyond the `\DateTimeZone` object supplied to `OrderFilter`.
- No network, database or external service is contacted by the library itself.
