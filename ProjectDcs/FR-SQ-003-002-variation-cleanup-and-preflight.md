# FR-SQ-003-002 — Preflight duplicate-variation detection and cleanup

**Traces to:** BR-SQ-003-002

## Requirement
Before/while exporting, the system shall detect Square items with >1 variation, warn, and when operator selects cleanup delete extra variation object IDs (keeping mapped variation ID, else first).

## Implementation
- `pages/export.php` preflight + `cleanup_extra_variations` option.
- `src/Push/CatalogExporter.php::batchDeleteCatalogObjects()`.

## Test
- `tests/Unit/CatalogExporterTest.php::testBatchDeleteCatalogObjects`.
