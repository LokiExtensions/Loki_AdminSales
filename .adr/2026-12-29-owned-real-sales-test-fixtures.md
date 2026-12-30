# Use owned real sales fixtures for preview verification

- Date: 2026-12-29
- Status: Accepted

## Context

Inserting only order-grid rows cannot verify sales detail pages, eligibility rules, invoices, shipments, refunds or document exports. Namespace-wide bookmark deletion also alters other administrators' state.

## Decision

Introduce test-only `SalesDataset`, `BrowserDataset`, `FixtureSafety` and `DatabaseGuard` under `Test/Fixture/`. Build real order items, addresses and offline payments, create documents through Magento services, and refresh the corresponding sales grids.

Browser setup creates a dedicated administrator and role and stores an exact ownership manifest. Cleanup validates owned identities before deleting those records. Read-only inspection returns persisted entity state and owned bookmarks for test assertions.

Require an explicit disposable-installation opt-in and verify the actual database connection against independently established server/database identities before fixture mutations. A filesystem path or opt-in alone is insufficient.

## Consequences

- Fixture data is deterministic within a unique run identifier; unrelated sales records and administrators are not cleanup targets.
- Setup and cleanup are transactional and fail closed on ownership mismatches.
- Test execution requires a positively verified disposable database. Shared installations are unsupported.
- No production routes, schema or sales workflow behavior changes.
- Full browser parity and restricted-role coverage remain separate verification requirements; the fixture design does not establish that they pass.
