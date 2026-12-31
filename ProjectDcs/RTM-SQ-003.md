# RTM-SQ-003 — API Export Idempotency / Cleanup / Photos

| Business Rule | Functional Req | Use Case | Code | Test | Status |
|---|---|---|---|---|---|
| BR-SQ-003-001 no duplicate price variation | FR-SQ-003-001 | UC-SQ-003 | `src/Push/CatalogExporter.php` build/upsert; `pages/export.php` mapping resolve | `CatalogExporterTest::testUpsertProduct`, `testUpsertProductVariationsWhenProductAttributesActive` | Unit pass; sandbox UAT pending |
| BR-SQ-003-002 detect/cleanup extra variations | FR-SQ-003-002 | UC-SQ-003 | `pages/export.php` cleanup_extra_variations; `CatalogExporter::batchDeleteCatalogObjects()` | `CatalogExporterTest::testBatchDeleteCatalogObjects` | Unit pass; sandbox UAT pending |
| BR-SQ-003-003 prefer token mapping | FR-SQ-003-001 | UC-SQ-003 | `pages/export.php` + `DAO/SquareTokenDAO.php` | code review + existing DAO tests | Implemented |
| BR-SQ-003-004 image dedupe/force reupload | FR-SQ-003-003 | UC-SQ-003 | `pages/export.php` image block; `CatalogExporter::uploadImage/batchDelete` | `CatalogExporterTest::testUploadImage*` | Unit pass; sandbox UAT pending |
| BR-SQ-003-005 missing photo report | FR-SQ-003-003 | UC-SQ-003 | `pages/export.php` missing-photo report | manual/UAT | Implemented |
| BR-SQ-003-006 always send variation | FR-SQ-003-001 | UC-SQ-003 | `CatalogExporter::buildCatalogObject()` | `CatalogExporterTest::testUpsertProductNoVariationsWhenProductAttributesInactive` (now asserts 1 variation) | Unit pass |

## Notes
- Square "version" = optimistic concurrency; not price-version deactivation. Duplicate-price symptom comes from extra variation objects.
- Sandbox target: 8090.
