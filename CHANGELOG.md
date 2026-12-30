# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Added WooCommerce order export with CSV, JSON Lines, and journal formats, filters, spreadsheet-safe cells, and paginated order sources.
- Initial project structure from the factory utility template.

### Fixed

- Refunds without billing data no longer stop the export, and each refund of an order has its own reference.
- Shipping and fees count as lines, and lines are rounded only after they are added.
- The date range covers whole days in the time zone of the filter, and dates are written in that zone.
- CSV and JSON Lines write refunds as negative amounts with their reference.
- An invalid date or amount stops the export instead of being replaced.
