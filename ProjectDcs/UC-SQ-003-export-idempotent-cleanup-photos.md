# UC-SQ-003 — Export catalog idempotently with cleanup and photo checks

**Traces to:** BR-SQ-003, FR-SQ-003-001..003

## Actors
Operator (FA user with SA_SQUARE_MANAGE)

## Main Flow
1. Operator opens Export to Square.
2. Operator selects filters and runs preflight/export.
3. System resolves existing mappings (token table), warns on duplicate variations/missing photos.
4. Operator optionally enables cleanup-extra-variations / force-image-reupload.
5. System upserts item+variation, pushes inventory, handles images per rules, records mapping.
6. System shows summary including missing-photo count/list.

## Extensions
- Duplicate variations found: warn; delete extras only when cleanup selected.
- Existing images found: skip upload unless force selected.
- Missing local photo: reported, export continues.
