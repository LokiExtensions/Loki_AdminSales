# Require the supported sales-grid bridge

- Date: 2026-12-29
- Status: Accepted

## Context

The four sales layouts configure `ui_component` listings. AdminComponents 1.2 does not contain `UiComponent/ListingDefinitionReader.php` or `ProviderHandler/UiComponentHandler.php`; these first appear in tag 1.3.0. Tag 1.4.0 additionally includes POST-only bookmark persistence and filtered export corrections needed by the sales grids.

## Decision

Require `loki/magento2-admin-components` `^1.4` in `composer.json`. Keep AdminSales as a preview, limited to core Magento sales listings. Third-party listing extensions are outside the verified scope.

## Consequences

- Installations with AdminComponents 1.2 or 1.3 must upgrade the dependency.
- No schema, routes, layout names or public method signatures change.
- A compatible dependency does not establish full sales workflow parity; test evidence and remaining gaps are tracked separately.
