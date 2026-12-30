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

| Scenario | Test surface | Status |
|---|---|---|
| SAFE-01 | `Test/Fixture/`, integration fixture tests, browser safety helper | Implementation in progress; runtime not yet proven |
| GRID-01 | `Test/Playwright/sales-grids-parity.spec.ts`, `OrderGridParityTest` | Existing suite is insufficient: synthetic order grid rows, no real document fixtures; replacement pending |
| GRID-02 | Browser pagination with more than one page | Not proven |
| VIEW-01 | Browser named views, reload and separate administrator contexts | Not proven |
| NAV-01 | Browser real order/document detail and creation navigation | Not proven |
| MASS-01 | Browser confirmations plus persisted state assertions | Not proven |
| EXPORT-01 | Browser downloads parsed into exact records | Not proven |
| DOCUMENT-01 | Browser PDFs/shipping output plus document parsing | Not proven |
| ACL-01 | Integration authorization and restricted browser/direct requests | Existing page checks are partial; endpoint matrix not proven |
| A11Y-01 | Rendered keyboard, names, focus and live status assertions | Not proven; static template assertions are not browser evidence |
| Dependency floor | `Test/UnitJs/dependency-floor.test.mjs` | Node regression verified; full supported-platform matrix pending |

Skipped or pending scenarios are not passes. Update proof status only after recording the command, platform, test count and result. The full compatibility matrix, Eris, mutation testing and final module checks remain independent acceptance gates.
