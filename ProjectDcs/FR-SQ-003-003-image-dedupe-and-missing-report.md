# FR-SQ-003-003 — Image dedupe/force reupload and missing-photo report

**Traces to:** BR-SQ-003-004, BR-SQ-003-005

## Requirement
- Default export shall not reupload images when Square item already has image IDs; force reupload deletes existing image IDs then uploads local images.
- Local images: `company/images/{stock_id}.jpg` plus `{stock_id}-N.jpg` for all N found (safety cap).
- Export shall report items missing primary local photo.

## Implementation
- `pages/export.php` image handling + `force_image_reupload` option + missing-photo report.
- `src/Push/CatalogExporter.php::uploadImage()` / `batchDeleteCatalogObjects()`.

## Test
- Existing image upload unit tests; manual UAT for Square-side image IDs.
