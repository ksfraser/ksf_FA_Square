# FR-SQ-003-001 — Idempotent Catalog upsert (no duplicate price variations)

**Traces to:** BR-SQ-003-001, BR-SQ-003-003, BR-SQ-003-006

## Requirement
The exporter shall:
- resolve existing item by `0_square_tokens` (stock_id, environment) then SKU fallback;
- upsert ITEM with existing item ID/version and ITEM_VARIATION with existing variation ID/version;
- set variation price money from FA price (cents) on every upsert;
- always include exactly one variation for the simple-item export path.

## Implementation
- `src/Push/CatalogExporter.php` `upsertProduct()` / `buildCatalogObject()` (version retry on `VERSION_MISMATCH`).
- `pages/export.php` resolves mapping via `SquareTokenDAO::getTokenByStockId()` and passes existing object.

## Test
- `tests/Unit/CatalogExporterTest.php::testUpsertProduct` / variation assertions.
