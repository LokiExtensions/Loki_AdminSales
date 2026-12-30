# Loki_AdminSales

**Preview alternatives for the core sales grids in the Magento 2 Admin Panel: Sales > Orders (Loki), Invoices (Loki), Shipments (Loki) and Credit Memos (Loki).** Built with [Loki Admin Components](https://github.com/LokiExtensions/Loki_AdminComponents).

This is not a stable release or a claim of complete functional parity. Third-party sales-grid extensions are deferred. See [acceptance scenarios and evidence requirements](stories/core-sales-grids.md) for the scope and outstanding verification.

The grids are driven by the core UI components `sales_order_grid`, `sales_order_invoice_grid`, `sales_order_shipment_grid` and `sales_order_creditmemo_grid`: columns, filters, keyword search, sorting, paging, mass actions (Cancel, Hold, Unhold, Print PDFs, ...), CSV/XML export, row actions and toolbar buttons come from those listings. The Loki grids share their bookmarks with the core grids, and post mass actions and exports to the original core controllers. Viewing an order, invoice, shipment or credit memo opens the core view page, because those pages are not UI components.

## Installation
Requires AdminComponents `^1.4`; older versions do not provide the required bridge and bookmark/export fixes.

```bash
composer require loki/magento2-admin-sales
bin/magento module:enable Loki_AdminSales
```

## Permissions
Each grid requires the ACL resource of the core grid: `Magento_Sales::sales_order`, `Magento_Sales::sales_invoice`, `Magento_Sales::shipment` and `Magento_Sales::sales_creditmemo`. The **Create New Order** button requires `Magento_Sales::create`.
