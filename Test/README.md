# Sales preview verification

The acceptance matrix is in [the core sales story](../stories/core-sales-grids.md). Tests that inspect metadata or templates do not prove a rendered browser workflow.

## Safety gate

Never run sales mutations against a shared development, staging or production installation. A path named `/tmp/magento` and an opt-in flag are **not proof of database isolation**.

Before any destructive setup, the runner must verify the dedicated installation's container project, network and database container. Resolve the configured database host from the PHP container and compare it with that database container. Check the actual connection's server hostname and database name against those verified values. Reject missing or mismatched identities before fixture writes or cleanup.

The browser target must match that same disposable installation. Do not copy connection settings from a shared installation. Keep evidence free of passwords and other credentials.

Fixture teardown must use exact owned record identifiers and the dedicated administrator. Never delete bookmarks for an entire namespace across all users. Cleanup must also cover partial setup failures. Do not disable foreign-key checks or truncate sales tables.

## Local helper checks

```sh
node --test Test/UnitJs/*.test.mjs
```

These are helper/dependency regression tests only. Passing them does not establish database isolation, permissions, browser accessibility or sales workflow parity.

## Evidence required before removing preview status

- Nonempty real fixtures for all four sales grids.
- Exact expected IDs for filtering, sort and pagination; persisted entity states for actions.
- Independent administrator contexts for saved views and permission denials.
- Parsed CSV/XML and PDF/shipping contents, including explicit exclusions.
- Rendered keyboard, accessible names, disclosure state, focus and status updates.
- Minimum and latest supported dependency combinations, with Magento/PHP versions recorded.
- Integration, Eris, mutation and final module checks, with commands and counts.

Missing environments, skipped scenarios, unexecuted tests and static-only compatibility checks remain **not proven**, never passes.
