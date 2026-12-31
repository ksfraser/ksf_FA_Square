# BR-SQ-003 — API Export must not create duplicate price variations; support photo/report/cleanup

**Source:** Production issue (2026-12-31) — CSV uploads created price variations; operators cannot clean up 5000 products.
**Status:** Implemented (API path hardened); UAT pending on sandbox 8090.

## Business Need
- Export FA products to Square via Catalog API safely and repeatedly.
- Price changes must update the intended variation, not create extra purchasable variations.
- Operators need pre-export visibility and cleanup for legacy duplicate variations/images.
- Operators need a report of products missing photos before/after export.

## Business Rules
- BR-SQ-003-001: API export shall upsert by stable Square object IDs (item+variation) and version; never create a new variation for a price-only change when a mapped variation exists.
- BR-SQ-003-002: Export shall detect items with multiple variations and report them; optional cleanup deletes extra variations while keeping the mapped (or first) variation.
- BR-SQ-003-003: Export shall prefer `0_square_tokens` mapping (stock_id+environment) over SKU-name guessing when resolving existing Square objects.
- BR-SQ-003-004: Image upload shall not accumulate duplicate images by default; reupload requires explicit force and removes existing image IDs first.
- BR-SQ-003-005: Export shall report FA items missing local primary photo (`company/images/{stock_id}.jpg`).
- BR-SQ-003-006: Export shall always send a valid ITEM_VARIATION (Square requires variations).

## Acceptance
- Re-running export after a price change updates price on same variation/object mapping.
- Items with duplicate variations are flagged; cleanup removes extras only when selected.
- Missing-photo list is shown; no duplicate image uploads on normal rerun.
