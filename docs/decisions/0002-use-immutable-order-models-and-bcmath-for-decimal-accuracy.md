# Use immutable order models and bcmath for decimal accuracy

Status: accepted (generated, pending human review)

## Context

WooCommerce order amounts involve currency values that must be exact. Floating-point arithmetic can introduce rounding errors, and order data should not change during export.

## Decision

Represent amounts as decimal strings and use bcmath for all arithmetic. Define Order and OrderLine as readonly immutable classes.

## Consequences

Positive: exact decimal arithmetic, thread-safe immutable data, simpler validation. Negative: slight performance overhead for string-based math, but acceptable for export volumes.
