# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.1] - 31 December 2026
### Fixed
- Source installs no longer add the module's test classes to the Composer classmap.
- The test fixture script now stops immediately when it is requested outside the command line.

## [0.1.0] - 31 December 2026
### Added
- Sales grids for orders, invoices, shipments and credit memos under Sales (Orders (Loki), Invoices (Loki), Shipments (Loki), Credit Memos (Loki)), built with Loki Admin Components. Columns, filters, search, sorting, paging, saved views, mass actions, exports and row actions come from the core sales listings.
- Preview release: core sales grids only; third-party sales-grid extensions are not yet supported.

### Changed
- Requires `loki/magento2-admin-components` ^1.4, because older versions lack the UI component bridge and the bookmark and export fixes.
