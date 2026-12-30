%title: Core sales grids — preview acceptance
%status: pending
---

**As a** sales administrator,  
**I want** the alternative grids to preserve core Magento sales workflows,  
**So that** filtering, actions and documents do not change the meaning of my work.

Scope: core orders, invoices, shipments and credit memos only. Third-party columns, actions and providers are deferred. Preview status remains until the complete matrix is proven. A visible button, matching zero totals, substring in a download, or an HTTP 200 alone is not workflow evidence.

## Acceptance criteria

### when-fixtures-are-created

Trace: SAFE-01.

**Given** an explicitly opted-in disposable installation and a unique fixture identifier  
**When** a test creates and later removes its sales data  
**Then** orders contain real items, addresses and offline payment, documents reference those orders, grid rows are populated from the sales entities, and cleanup removes only owned identifiers and administrator bookmarks  
**And** shared installations, missing opt-in and ambiguous cleanup identifiers are rejected before writes.

### when-filtering-each-grid

Trace: GRID-01.

**Given** known records with differing statuses, UTC dates, totals and store views, plus unrelated control records  
**When** I search and apply status, date, amount and store filters individually and in combination  
**Then** the exact expected identifiers and count appear in both core and alternative grids  
**When** I remove one filter or clear all filters  
**Then** only the intended predicates are removed, and unrelated records remain outside an active fixture search.

### when-sorting-and-paging

Trace: GRID-02.

**Given** more matching records than the selected page size  
**When** I sort both directions and move between pages  
**Then** identifiers are ordered correctly with no duplicates or omissions, totals remain correct, and filtering resets an invalid page.

### when-saving-a-view

Trace: VIEW-01.

**Given** two separate administrators with independent bookmarks  
**When** the first changes visible columns and order, filters and sorting, saves a named view, and reloads or returns from the core grid  
**Then** the first administrator's state persists  
**And** the second administrator's state is unchanged  
**When** the first deletes that view or returns to the default view  
**Then** only that administrator's saved view is affected.

### when-opening-details-or-creating-orders

Trace: NAV-01.

**Given** real sales documents and an administrator allowed to view them  
**When** I open each row's details  
**Then** the matching core detail page shows its identifier, parent order and financial data  
**When** I return to the grid  
**Then** my saved grid state remains usable  
**And** Create New Order opens the core order-creation workflow only when I have create permission.

### when-applying-order-mass-actions

Trace: MASS-01.

**Given** eligible, held and completed fixture orders, and unrelated control orders  
**When** I cancel, hold or unhold explicit rows, or all filtered rows with exclusions  
**Then** only eligible selected orders change state in persisted sales entities and refreshed grids  
**And** exclusions, unrelated controls and ineligible rows remain unchanged  
**And** the core success/error counts match the affected records  
**And**, as in the core grid, these order mass actions ask for no confirmation  
**When** I start a mass action without a selection  
**Then** I am told to select items and no order changes.

### when-exporting-sales-data

Trace: EXPORT-01.

**Given** a nonempty filtered selection and known field values including punctuation  
**When** I export CSV and Excel XML from each grid  
**Then** parsed headers, record counts, identifiers and field values match the expected selection exactly  
**And** excluded and unrelated records are absent  
**And** the file is a valid export, not an HTML login or error page.

### when-printing-documents

Trace: DOCUMENT-01.

**Given** real invoice, shipment and credit memo fixtures  
**When** I print individual and combined documents or shipping output  
**Then** parsed document text identifies exactly the selected documents, their order, items and totals, with the expected page/document counts  
**And** exclusions and unrelated documents are absent  
**And** unavailable shipping labels produce the expected core error rather than a false successful download.

### when-access-is-restricted

Trace: ACL-01.


**Given** administrators with view-only, action-only where supported, and no sales permissions  
**When** they access page routes, component AJAX, exports or mass-action endpoints directly  
**Then** server-side ACL denies unauthorized operations and discloses no sales data  
**And** denied operations leave entities and bookmarks unchanged  
**And** missing or invalid form keys cannot perform mutations.

### when-operating-the-grid-with-a-keyboard

Trace: A11Y-01.

**Given** a keyboard user on a populated sales grid  
**When** they open and dismiss filters, sort a column and select rows or a mass action  
**Then** native controls have meaningful accessible names and disclosure state, sort direction is exposed, and focus remains on a visible usable control after refresh  
**And** range inputs identify both the field and endpoint  
**And** result and selection changes are exposed through a polite status region.

## Traceability and proof status

Verified on 2026-12-30 with Magento 2.4.9 and PHP 8.4, against AdminComponents 1.4.0 (the dependency floor) and the newer unreleased sources: 20 browser tests and 31 integration tests (224 assertions, 4 skipped) pass on the floor.

| Scenario | Test surface | Proven | Not proven |
|---|---|---|---|
| SAFE-01 | Fixture integration tests, `Test/UnitJs`, `Test/Eris` | Real entities, owned cleanup, opt-in and database identity guards | — |
| GRID-01 | Workflows and parity specs, parity integration tests | Order status, store, amount and date filters and their removal; search on all four grids | Combined filters; status, date, amount and store filters on document grids |
| GRID-02 | Workflows spec, `SalesDocumentParityTest` | Order sorting and paging; filtered, sorted second page on all four grids | Invalid page reset after filtering |
| VIEW-01 | Workflows spec | Hidden column survives a saved view and reload; second administrator unaffected | Column reordering; deleting a view; returning to the default view |
| NAV-01 | Workflows spec | Order and document detail pages; Create New Order reachable | Return to saved state; create permission denial |
| MASS-01 | Workflows spec | Cancel, Hold, Unhold on explicit rows; filtered select-all with exclusion; empty selection | Cancel on mixed eligibility |
| EXPORT-01 | Workflows spec | Order CSV rows and Excel XML identifiers for a selection | Full field values; document grid exports |
| DOCUMENT-01 | Workflows spec | Invoice printing returns a PDF | PDF contents; packing slips, credit memos, shipping labels |
| ACL-01 | Workflows spec, grid integration tests | Order page, CSV export and mass cancel denied for a role without sales permissions | Component AJAX; other grids; form key rejection; action-only roles |
| A11Y-01 | AdminComponents `Test/UnitJs` | Native controls, names, disclosure state and focus logic by unit test | Rendered keyboard and screen reader audit |

Unproven scenarios keep the module in preview. Skipped or pending scenarios are not passes.
