# Requirements Traceability Matrix (RTM) — ksf_FA_Square

## Matrix Legend
- **FR**: Functional Requirement
- **NFR**: Non-Functional Requirement
- **UC**: Use Case
- **TC**: Test Case

---

## RTM: Requirement -> Use Case -> Code File -> Test

| Req ID | Requirement Summary | Use Case | Code File(s) | Test |
|--------|--------------------|----------|--------------|------|
| **FR-01.01** | Export items to Square Catalog | UC-01: Export Inventory | `src/Push/CatalogExporter.php` | TC-01 |
| **FR-01.02** | Map stock_id to SKU | UC-01 | `src/Push/CatalogExporter.php` | TC-01.02 |
| **FR-01.03** | Map description to name/description | UC-01 | `src/Push/CatalogExporter.php` | TC-01.03 |
| **FR-01.04** | Map category to CatalogCategory | UC-01 | `src/Push/CatalogExporter::resolveCategory()` | TC-01.04 |
| **FR-01.05** | Map price to price_money | UC-01 | `src/Push/CatalogExporter.php` | TC-01.05 |
| **FR-01.06** | Push stock-on-hand to Square | UC-01 | `src/Push/CatalogExporter::pushInventory()` | TC-01.06 |
| **FR-01.07** | Upload item images | UC-01 | `pages/export.php` (to refactor into service) | TC-01.07 |
| **FR-01.08** | Map FA tax types to CatalogTax | UC-01 | `src/Push/CatalogExporter::resolveTax()` | TC-01.08 |
| **FR-01.09** | Batch upsert catalog objects | UC-01 | `src/Push/CatalogExporter::batchUpsertProducts()` | TC-01.09 |
| **FR-01.10** | Delete deactivated items from Square | UC-01 | `src/Push/CatalogExporter::deleteProduct()` | TC-01.10 |
| **FR-01.11** | Sanitize FA data (latin1→UTF-8) | UC-01 | `src/Push/CatalogExporter::sanitizeUtf8()` | TC-01.11 |
| **FR-01.12** | Configurable item limit for export | UC-01 | `pages/export.php` (`max_items` field) | Manual |
| **FR-01.13** | Per-item progress logging | UC-01 | `pages/export.php` (detailed notifications) | Manual |
| **FR-01.14** | Track export status + tokens | UC-01 | `FA_SquareUpTokens` integration (future) | TC-01.14 |
| **FR-02.01** | Create Square order from FA invoice | UC-02: Terminal Payment | `src/Push/TerminalPayment::createOrderFromInvoice()` | TC-02.01 |
| **FR-02.02** | Initiate Terminal checkout | UC-02 | `src/Push/TerminalPayment::createTerminalCheckout()` | TC-02.02 |
| **FR-02.03** | Support device selection | UC-02 | `src/Push/TerminalPayment.php` | TC-02.03 |
| **FR-02.04** | Poll checkout status | UC-02 | `src/Push/TerminalPayment::getCheckoutStatus()` | TC-02.04 |
| **FR-02.05** | Handle cancellation/timeout | UC-02 | `src/Push/TerminalPayment::cancelCheckout()` | TC-02.05 |
| **FR-02.06** | Record Square payment ref on invoice | UC-02 | `src/Staging/InvoiceCreator::recordPayment()` | TC-02.06 |
| **FR-03.01** | Retrieve completed payments by date | UC-03: Import Sales | `src/Pull/OrderImporter::listPayments()` | TC-03.01 |
| **FR-03.02** | Retrieve full order details | UC-03 | `src/Pull/OrderImporter::getPaymentWithOrder()` | TC-03.02 |
| **FR-03.03** | Map location to cust_branch | UC-03 | `src/Staging/CustomerMatcher::findOrCreateBranch()` | TC-03.03 |
| **FR-03.04** | Resolve SKU to stock_id | UC-03 | `pages/import.php` (SKU resolution inline) | TC-03.04 |
| **FR-03.05** | Create FA sales invoices | UC-03 | `src/Staging/InvoiceCreator::createSalesInvoice()` | TC-03.05 |
| **FR-03.06** | Map Square taxes to FA tax types | UC-03 | `pages/import.php` (tax mapping inline) | TC-03.06 |
| **FR-03.07** | Map discounts to adjustment items | UC-03 | `pages/import.php` (adjustment inline) | TC-03.07 |
| **FR-03.08** | Record payment against FA invoice | UC-03 | `src/Staging/InvoiceCreator::recordPayment()` | TC-03.08 |
| **FR-03.09** | Handle tips | UC-03 | `pages/import.php` (tip inline) | TC-03.09 |
| **FR-03.10** | Deduplicate imports | UC-03 | `pages/import.php` (check against sales_orders) | TC-03.10 |
| **FR-03.11** | Log import results | UC-03 | `src/Staging/StagingTableManager.php` / `square_import_log` | TC-03.11 |
| **FR-04.01** | Search Square customers by ref ID | UC-04: Customer Sync | `src/Staging/CustomerMatcher.php` | TC-04.01 |
| **FR-04.02** | Create Square customers from FA | UC-04 | `src/Staging/CustomerMatcher.php` | TC-04.02 |
| **FR-04.03** | Store Square customer_id in FA | UC-04 | `src/Staging/CustomerMatcher::linkSquareCustomer()` | TC-04.03 |
| **FR-04.04** | Create FA debtors from Square customers | UC-04 | `src/Staging/CustomerMatcher::findOrCreateDebtor()` | TC-04.04 |
| **FR-04.05** | Match customers by email/name/reference | UC-04 | `src/Staging/CustomerMatcher.php` | TC-04.05 |
| **FR-05.01** | Accept CSV uploads | UC-05: CSV Import | `FA_ImportSquareUp` (existing module) | TC-05.01 |
| **FR-05.02** | Stage CSV data | UC-05 | Unified staging tables (future) | TC-05.02 |
| **FR-05.03** | Validate CSV structure | UC-05 | CSV parser in `FA_ImportSquareUp` | TC-05.03 |
| **FR-05.04** | Match CSV to FA transactions | UC-05 | `FA_ImportSquareUp` matching logic | TC-05.04 |
| **FR-05.05** | Flag unmatched records | UC-05 | `FA_ImportSquareUp` review UI | TC-05.05 |
| **FR-05.06** | Merge matched transactions | UC-05 | `FA_ImportSquareUp` processing | TC-05.06 |
| **FR-05.07** | Review UI before finalizing | UC-05 | `FA_ImportSquareUp` review UI | TC-05.07 |
| **FR-06.01** | Source-agnostic staging tables | UC-03/05/07: Unified Import | `ksf_ImportStaging` (planned package) | TC-06.01 |
| **FR-06.02** | Common order schema | UC-07 | `ksf_ImportStaging` schema | TC-06.02 |
| **FR-06.03** | Per-record import status | UC-07 | `ksf_ImportStaging` status column | TC-06.03 |
| **FR-06.04** | Shared staging library | UC-07 | `ksf_ImportStaging` Composer package | TC-06.04 |
| **FR-06.05** | DRY across Square + WooCommerce | UC-07 | composer.json dependencies | TC-06.05 |
| **FR-07.01** | Store access token | UC-06: Configuration | `src/Config/Settings.php` | TC-07.01 |
| **FR-07.02** | Sandbox/production switch | UC-06 | `src/Config/Settings::getEnvironment()` | TC-07.02 |
| **FR-07.03** | Last import date tracking | UC-06 | `src/Config/Settings::getLastImportDate()` | TC-07.03 |
| **FR-07.04** | Customer/branch mapping | UC-06 | `src/Config/Settings::getDestinationCustomer()` | TC-07.04 |
| **FR-07.05** | Activity log | UC-06 | `square_import_log` table | TC-07.05 |
| **FR-07.06** | Error message display | UC-06 | `src/Exceptions/SquareException.php` | TC-07.06 |
| **FR-08.01** | UI to map FA locations to Square locations | UC-08: Location Mapping | Location mapping page (new) | TC-08.01 |
| **FR-08.02** | Store location mappings in DB | UC-08 | `sql/` (new table `square_location_mappings`) | TC-08.02 |
| **FR-08.03** | N FA → 1 Square (SUM aggregation) | UC-08 | Location mapper service (new) | TC-08.03 |
| **FR-08.04** | 1 FA → 1 Square (DIRECT aggregation) | UC-08 | Location mapper service (new) | TC-08.04 |
| **FR-08.05** | Retrieve Square locations via API | UC-08 | `LocationsApi::listLocations()` | TC-08.05 |
| **FR-08.06** | Aggregate QOH by SUM across mapped FA locations | UC-01/08 | `CatalogExporter::pushInventory()` enhanced | TC-08.06 |
| **FR-08.07** | Pass individual QOH for DIRECT mapping | UC-01/08 | `CatalogExporter::pushInventory()` enhanced | TC-08.07 |
| **FR-08.08** | Replace manual Square Location dropdown with mapping-based selection | UC-01/08 | `pages/export.php` updated | TC-08.08 |
| **FR-09.01** | Detect square_invoice* payment terms in db_prewrite | UC-09: Send to Square | `hooks.php::db_prewrite()` | UAT-SQ-001 |
| **FR-09.02** | Suppress FA auto-payment (cash_sale=0) | UC-09 | `hooks.php::db_prewrite()` | UAT-SQ-001 |
| **FR-09.03** | Create Square Order from FA cart line items | UC-09 | `src/Services/SquareInvoiceService::createSquareOrder()` | UAT-SQ-001 |
| **FR-09.04** | Auto-create Square Customer from FA debtor | UC-09 | `src/Services/SquareInvoiceService::createSquareCustomer()` | UAT-SQ-004 |
| **FR-09.05** | Create Square Invoice (DRAFT) with accepted payment methods | UC-09 | `src/Services/SquareInvoiceService::createInvoiceFromFA()` | UAT-SQ-001 |
| **FR-09.06** | Publish Square Invoice (UNPAID) with public payment URL | UC-09 | `src/Services/SquareInvoiceService::publishInvoiceInternal()` | UAT-SQ-001 |
| **FR-09.07** | Store FA↔Square Invoice mapping | UC-09 | `src/DAO/SquareInvoiceMapDAO::insert()` | UAT-SQ-003 |
| **FR-09.08** | Store FA↔Square Customer mapping | UC-09 | `src/Services/SquareInvoiceService::createSquareCustomer()` | UAT-SQ-004 |
| **FR-09.09** | Support SHARE_MANUALLY, EMAIL, SMS delivery | UC-09 | `SquareInvoiceService` + hooks | UAT-SQ-002 |
| **FR-09.10** | Support automatic payment source (card-on-file) | UC-09 | `SquareInvoiceService::createInvoiceFromFA()` | UAT-SQ-002 |
| **FR-09.11** | Idempotent: return existing mapping | UC-09 | `SquareInvoiceService::createInvoiceFromFA()` | UAT-SQ-003 |
| **FR-09.12** | Display notification with payment URL | UC-09 | `hooks.php::db_postwrite()` | UAT-SQ-001 |
| **FR-09.13** | resolvePaymentDestination checks both tables | UC-09 | `hooks.php::resolvePaymentDestination()` | UAT-SQ-005 |
| **FR-09.14** | Payment term mapping via FA_PaymentDestinations | UC-11 | FA_PaymentDestinations module | UAT-SQ-006 |
| **FR-09.15** | CRM note creation with customer/invoice/contact links | UC-09 | `src/Services/SquareNoteService::createSquareInvoiceNote()` | UAT-SQ-007 |
| **FR-09.16** | Native FA contact resolution via get_crm_persons() | UC-09 | `SquareNoteService::getBranchInvoiceContacts()` | UAT-SQ-007 |
| **FR-09.17** | FA redirect after Square Invoice (no display_notification) | UC-09 | `hooks.php::db_postwrite()` returns $result | UAT-SQ-007 |
| **FR-09.18** | Short Square Invoice ID extraction (multi-dash) | UC-09 | `SquareNoteService::extractShortSquareId()` | UAT-SQ-007 |
| **FR-09.19** | Branch Invoice contacts via native get_crm_persons() | UC-09 | `SquareNoteService::getBranchInvoiceContacts()` | UAT-SQ-007 |
| **NFR-01** | PHP 7.3/7.4 compatibility | All | composer.json | PHP unit |
| **NFR-02** | FA 2.4.x integration | All | hooks.php | Manual |
| **NFR-03** | Square SDK ^40.0.0 | All | composer.json | CI |
| **NFR-04** | TB_PREF convention | All | All SQL queries | Code review |
| **NFR-05** | Token security | All | `src/Config/Settings.php` | Code review |
| **NFR-06** | Idempotency keys | UC-01/02/03 | API writes use `uniqid()` | Code review |
| **NFR-07** | Error handling | All | `try/catch` + `SquareException` | TC-07 |
| **NFR-08** | Batch operations | UC-01 | `CatalogExporter::batchUpsertProducts()` | Perf test |

---

## Use Case Index

| UC ID | Name | Trigger | Primary Actor |
|-------|------|---------|---------------|
| UC-01 | Export Inventory to Square | User clicks "Export to Square" | FA Administrator |
| UC-02 | Process Terminal Payment | User creates invoice + clicks "Charge Card" | Sales Operator |
| UC-03 | Import Sales from Square (API) | Scheduled / User clicks "Import Orders" | FA Administrator |
| UC-04 | Sync Customers | During export/import processes | System (automatic) |
| UC-05 | Import CSV from Square Dashboard | User uploads CSV file | FA Administrator |
| UC-06 | Configure Integration | User opens Configuration page | FA Administrator |
| UC-07 | Unified Import Staging | Any import flow (Square API/CSV/WooCommerce) | System (automatic) |
| UC-08 | Map Locations | User opens Location Mapping page | FA Administrator |
| UC-09 | Send Invoice to Square | User creates invoice with square_invoice term | Sales Operator |
| UC-10 | Track Invoice Payment Status | Customer pays via Square link | System (automatic) |
| UC-11 | Configure Payment Term Destination | Admin maps payment term to Square | FA Administrator |

---

## Version History

| Version | Date | Author | Changes |
|---------|------|--------|---------|
| 0.1 | 2026-05-20 | KSFraser | Initial draft from Square SDK v40 API analysis |
| 0.2 | 2026-05-21 | KSFraser | Updated to reflect refactored class-based architecture, added unified staging vision |
| 0.3 | 2026-05-21 | KSFraser | Added FR-01.11–14 (UTF-8 sanitization, item limit, logging, token tracking), FR-08 (Location Mapping with N:1/1:1 aggregation), UC-08 |
| 0.4 | 2026-08-23 | KSFraser | Added ISU Repository Adapters traceability matrix (FR-SQUARE-ISU-001 through 005), test coverage summary |

---

## ISU Repository Adapters — DEPRECATED

> **⚠️ DEPRECATED**: The repository adapter pattern is deprecated as of v2.5.0.
> Square now uses hooks+DTO pattern. See **Hooks+DTO Integration** below.

| Req ID | Requirement Summary | Code File | Status |
|--------|--------------------|-----------|--------|
| **FR-SQUARE-ISU-001** | ~~TransactionRepositoryAdapter implements TransactionRepositoryInterface~~ | `src/Staging/TransactionRepositoryAdapter.php` | ⚠️ Deprecated |
| **FR-SQUARE-ISU-002** | ~~CustomerRepositoryAdapter implements CustomerRepositoryInterface~~ | `src/Staging/CustomerRepositoryAdapter.php` | ⚠️ Deprecated |
| **FR-SQUARE-ISU-003** | ~~PaymentRepositoryAdapter implements PaymentRepositoryInterface~~ | `src/Staging/PaymentRepositoryAdapter.php` | ⚠️ Deprecated |
| **FR-SQUARE-ISU-004** | ~~LineItemRepositoryAdapter implements LineItemRepositoryInterface~~ | `src/Staging/LineItemRepositoryAdapter.php` | ⚠️ Deprecated |
| **FR-SQUARE-ISU-005** | ~~AuditLogRepositoryAdapter implements AuditLogRepositoryInterface~~ | `src/Staging/AuditLogRepositoryAdapter.php` | ⚠️ Deprecated |

---

## Hooks+DTO Integration (Current)

| Req ID | Requirement Summary | Code File | Status |
|--------|--------------------|-----------|--------|
| **FR-SQ-020-001** | Square creates StagingOrder DTO for POS transactions | `src/Staging/SquareToDtoMapper.php` | 🔄 Planned |
| **FR-SQ-020-002** | Square creates StagingInvoice DTO for remote invoices | `src/Staging/SquareToDtoMapper.php` | 🔄 Planned |
| **FR-SQ-020-003** | Square creates StagingPayment DTO for payment records | `src/Staging/SquareToDtoMapper.php` | 🔄 Planned |
| **FR-SQ-020-004** | Square creates StagingCustomer DTO for customer profiles | `src/Staging/SquareToDtoMapper.php` | 🔄 Planned |
| **FR-SQ-020-005** | Square creates StagingLineItem DTO for line items | `src/Staging/SquareToDtoMapper.php` | 🔄 Planned |
| **FR-SQ-020-006** | Square calls ISU `stageEntity` hook with DTOs | `src/Staging/SquareImportService.php` | 🔄 Planned |
| **FR-SQ-020-007** | Square calls ISU `stagingExists` hook to check duplicates | `src/Staging/SquareImportService.php` | 🔄 Planned |
| **FR-SQ-020-008** | Square depends on `ksfraser/staging-dto` package | `composer.json` | 🔄 Planned |
| **FR-SQ-020-009** | Square does NOT do DB operations directly | Architecture | 🔄 Planned |

---

## RTM: New Import Paths (Customers, Orders, Invoices, Catalog, Coupons, Pricebook)

| Req ID | Requirement Summary | Use Case | Code File(s) | Test | Status |
|--------|--------------------|----------|--------------|------|--------|
| **FR-SQ-021-001** | Retrieve customers via `CustomersApi::listCustomers()` | UC-SQ-010 | `src/Pull/CustomerImporter.php` | UT-SQ-021-001 | Planned |
| **FR-SQ-021-002** | Stage customers into ISP `staging_customers` via ISU `stageCustomer` | UC-SQ-010 | `src/Staging/SquareToDtoMapper.php` | UT-SQ-021-002 | Planned |
| **FR-SQ-021-003** | Match Square customer to FA debtor by email/phone/name | UC-SQ-010 | `CustomerService::matchCustomer()` | UT-SQ-021-003 | Planned |
| **FR-SQ-021-004** | UI: debtor DDL `--unmatched--`, Match + Create buttons | UC-SQ-010 | `pages/customer_match.php` | UAT-SQ-021-004 | Planned |
| **FR-SQ-021-005** | UI: default DDL to matched debtor; Unmatch only when matched | UC-SQ-010 | `pages/customer_match.php` | UAT-SQ-021-005 | Planned |
| **FR-SQ-021-006** | Store debtor mapping (`0_square_customer_mappings` + ISU `fa_debtor_no`) | UC-SQ-010 | `0_square_customer_mappings`, `StagingCustomerDAO` | UT-SQ-021-006 | Planned |
| **FR-SQ-021-007** | Log each customer match decision via ksf_FA_Log | UC-SQ-010 | `ksf_log('square', ...)` | UT-SQ-021-007 | Planned |
| **FR-SQ-022-001** | Retrieve orders via `OrdersApi::searchOrders()` | UC-SQ-011 | `src/Pull/OrderImporter::getOrders()` | UT-SQ-022-001 | Planned |
| **FR-SQ-022-002** | Stage orders into ISP `staging_orders` via ISU `stageEntity` | UC-SQ-011 | `src/Staging/SquareToDtoMapper.php` | UT-SQ-022-002 | Planned |
| **FR-SQ-022-003** | Stage order line items into ISP `staging_line_items` | UC-SQ-011 | `src/Staging/SquareToDtoMapper.php` | UT-SQ-022-003 | Planned |
| **FR-SQ-022-004** | Match staged order to existing FA Sales Order | UC-SQ-011 | `MatchingService` | UT-SQ-022-004 | Planned |
| **FR-SQ-022-005** | UI: debtor/branch DDL, Match + Create buttons | UC-SQ-011 | `pages/order_match.php` | UAT-SQ-022-005 | Planned |
| **FR-SQ-022-006** | 100% auto-match for orders sent from FA | UC-SQ-011 | Match on customer/branch/line items/date | UT-SQ-022-006 | Planned |
| **FR-SQ-022-007** | Create FA Sales Order from Square-only order | UC-SQ-011 | FA Sales Order creation | UAT-SQ-022-007 | Planned |
| **FR-SQ-022-008** | Log each order match decision via ksf_FA_Log | UC-SQ-011 | `ksf_log('square', ...)` | UT-SQ-022-008 | Planned |
| **FR-SQ-023-001** | Retrieve invoices via `InvoicesApi::listInvoices()`/`SearchInvoices()` | UC-SQ-012 | `src/Pull/InvoiceImporter.php` | UT-SQ-023-001 | Planned |
| **FR-SQ-023-002** | Stage invoices into ISP `staging_invoices` via ISU `stageEntity` | UC-SQ-012 | `src/Staging/SquareToDtoMapper.php` | UT-SQ-023-002 | Planned |
| **FR-SQ-023-003** | Match staged invoice to existing FA Sales Invoice | UC-SQ-012 | `MatchingService` | UT-SQ-023-003 | Planned |
| **FR-SQ-023-004** | 100% auto-match for invoices sent from FA | UC-SQ-012 | Match on customer/branch/line items/date/amount | UT-SQ-023-004 | Planned |
| **FR-SQ-023-005** | UI: debtor/branch DDL, Match + Create buttons | UC-SQ-012 | `pages/invoice_match.php` | UAT-SQ-023-005 | Planned |
| **FR-SQ-023-006** | Create FA Sales Invoice from Square-only invoice | UC-SQ-012 | FA Sales Invoice creation | UAT-SQ-023-006 | Planned |
| **FR-SQ-023-007** | Log each invoice match decision via ksf_FA_Log | UC-SQ-012 | `ksf_log('square', ...)` | UT-SQ-023-007 | Planned |
| **FR-SQ-024-001** | Retrieve catalog objects via `CatalogApi::listCatalog()`/`SearchCatalogObjects()` | UC-SQ-013 | `src/Pull/CatalogImporter.php` | UT-SQ-024-001 | Planned |
| **FR-SQ-024-002** | Stage products into ISP `staging_products` via ISU `stageEntity` | UC-SQ-013 | `src/Staging/SquareToDtoMapper.php` | UT-SQ-024-002 | Planned |
| **FR-SQ-024-003** | Detect products not in FA `stock_master` (by SKU/catalog_object_id) | UC-SQ-013 | `src/Staging/SquareToDtoMapper.php` | UT-SQ-024-003 | Planned |
| **FR-SQ-024-004** | UI: create product one at a time with category assignment | UC-SQ-013 | `pages/product_match.php` | UAT-SQ-024-004 | Planned |
| **FR-SQ-024-005** | Admin option: default Square pricebook dropdown | UC-SQ-014 | `pages/config.php` + `Settings::getDefaultPricebook()` | UT-SQ-024-005 | Planned |
| **FR-SQ-024-006** | Compare Square prices against configured pricebook; flag mismatches | UC-SQ-014 | `src/Services/PriceBookService.php` | UT-SQ-024-006 | Planned |
| **FR-SQ-024-007** | Log each product match/create decision via ksf_FA_Log | UC-SQ-013/014 | `ksf_log('square', ...)` | UT-SQ-024-007 | Planned |
| **FR-SQ-025-001** | Retrieve discounts via `CatalogApi::searchCatalogObjects(type=DISCOUNT)` | UC-SQ-014 | `src/Pull/CatalogImporter.php` | UT-SQ-025-001 | Planned |
| **FR-SQ-025-002** | Stage discounts into ISP `staging_coupons`/`staging_discounts` via ISU | UC-SQ-014 | `src/Staging/SquareToDtoMapper.php` | UT-SQ-025-002 | Planned |
| **FR-SQ-025-003** | Preserve discount percentage/fixed amount/name in typed columns + raw_json | UC-SQ-014 | `src/Models/StagingDiscount.php` | UT-SQ-025-003 | Planned |
| **FR-SQ-025-004** | UI: review staged discounts; create FA discount when module ready | UC-SQ-014 | `pages/discount_match.php` | UAT-SQ-025-004 | Planned |
| **FR-SQ-025-005** | Log each discount staging decision via ksf_FA_Log | UC-SQ-014 | `ksf_log('square', ...)` | UT-SQ-025-005 | Planned |
| **FR-SQ-026-001** | Admin checkbox set of pricebooks to push to Square | UC-SQ-014 | `pages/config.php` | UAT-SQ-026-001 | Planned |
| **FR-SQ-026-002** | Send products to Square at selected pricebook price | UC-SQ-014 | `CatalogExporter::upsertProduct()` | UT-SQ-026-002 | Planned |
| **FR-SQ-026-003** | Flag Square prices not matching selected pricebooks | UC-SQ-014 | `src/Services/PriceBookService.php` | UT-SQ-026-003 | Planned |
| **FR-SQ-026-004** | Option to delete non-matching Square prices | UC-SQ-014 | `CatalogExporter::deleteProduct()` | UAT-SQ-026-004 | Planned |
| **FR-SQ-026-005** | Log pricebook push/cleanup decisions via ksf_FA_Log | UC-SQ-014 | `ksf_log('square', ...)` | UT-SQ-026-005 | Planned |

