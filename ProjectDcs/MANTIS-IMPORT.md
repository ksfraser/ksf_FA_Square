# MANTIS-IMPORT — Imported Mantis items for ksf_FA_Square

**Repo:** `ksf_FA_Square`  
**Source:** Mantis — https://fhsws002.ksfraser.com/infra/software-devel/mantis/  
**Source project(s):** FA-Square Integration, Frontaccounting  
**Imported:** 2026-12-08 by opencode  
**Items:** 8 total (8 active, 0 resolved historical) — Business Requirement 2, Functional Requirement 5, Unit Test 1

> **Import log, not a spec.** Each entry preserves the original Mantis id for traceability (source of truth). Items may be stale and/or superseded by newer requirements or code — verify before implementing, then mint a formal `BR-/FR-/UT-` doc (see AGENTS_ARCH.md) and link it back here.

**Legend:** BR=Business Requirement · FR=Functional Requirement · IDEA=idea/proposal · BUG=defect · HOWTO=developer note · UT/FT/AT=tests · MOD=module/architecture.  
**Disposition:** *Active* = needs assessment · *Historical* = resolved in Mantis · *Already documented* = existing ProjectDcs file(s) cover it.

## Business Requirements

### Mantis #0002443 — Square Import Items - CSV
- **Type:** Business Requirement (BR)
- **Mantis status:** new / resolution: open
- **Source:** mantis #0002443 — https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2443
- **Source project:** FA-Square Integration
- **Disposition:** Active — verify against current code (may be superseded)

> Square can import the product library through xlsx, Google Spreadsheets and csv. Generate a CSV with the required data.


### Mantis #0002813 — [BReq] New Columns in CSV - Item Type
- **Type:** Business Requirement (BR)
- **Mantis status:** open / resolution: open
- **Source:** mantis #0002813 — https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2813
- **Source project:** Frontaccounting
- **Note:** Square CSV format change.
- **Disposition:** Active — verify against current code (may be superseded)

> Square has changed their file format again. They have added
> 
> *Item Type
> 
> **Physical
> 
> **???



## Functional Requirements

### Mantis #0002448 — Square Import Items - CSV - Square Online Item Visibility
- **Type:** Functional Requirement (FR)
- **Mantis status:** new / resolution: open
- **Source:** mantis #0002448 — https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2448
- **Source project:** FA-Square Integration
- **Disposition:** Active — verify against current code (may be superseded)

> Valid values are:
> 
> Visible, 
> 
> Invisible, 
> 
> Hidden


### Mantis #0002453 — Square Import Items - CSV - Token
- **Type:** Functional Requirement (FR)
- **Mantis status:** new / resolution: open
- **Source:** mantis #0002453 — https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2453
- **Source project:** FA-Square Integration
- **Disposition:** Active — verify against current code (may be superseded)

> Valid values are:
> 
> FROM SQUARE EXPORT
> 
> New variations of a product have this field BLANK.


### Mantis #0002458 — Square Import Items - CSV - Item Name
- **Type:** Functional Requirement (FR)
- **Mantis status:** new / resolution: open
- **Source:** mantis #0002458 — https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2458
- **Source project:** FA-Square Integration
- **Disposition:** Active — verify against current code (may be superseded)

> Valid values are:
> 
> CAN'T BE BLANK


### Mantis #0002468 — Square Import Items - CSV - Store Locations
- **Type:** Functional Requirement (FR)
- **Mantis status:** new / resolution: open
- **Source:** mantis #0002468 — https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2468
- **Source project:** FA-Square Integration
- **Disposition:** Active — verify against current code (may be superseded)

> Square can import the product library through xlsx, Google Spreadsheets and csv. Generate a CSV with the required data.
> 
> Current Location Names in Square (20230818)
> 
> Fraser Highland Shoppe
> 
> KSF


### Mantis #0002548 — Square Import Items - CSV - New fields 202312
- **Type:** Functional Requirement (FR)
- **Mantis status:** new / resolution: open
- **Source:** mantis #0002548 — https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2548
- **Source project:** FA-Square Integration
- **Disposition:** Active — verify against current code (may be superseded)

> //20231215 Options available in Square Import
> 
> //Skip Detail Screen in POS
> 
> //Delivery Enabled
> 
> //Shipping Enabled
> 
> //Self-serve Ordering Enabled
> 
> //Pickup Enabled
> 
> //SEO Title
> 
> //SEO Description
> 
> //Permalink
> 
> //Unit and Precision



## Unit Tests

### Mantis #0002463 — Square Import Items - CSV
- **Type:** Unit Test (UT)
- **Mantis status:** new / resolution: open
- **Source:** mantis #0002463 — https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2463
- **Source project:** FA-Square Integration
- **Disposition:** Active — verify against current code (may be superseded)

> Square can import the product library through xlsx, Google Spreadsheets and csv. Generate a CSV with the required data.

## Promoted requirement docs (individual files)

Minted per AGENTS.md (one requirement per file). Each doc carries the
Mantis source link and points back to this import log.

| Mantis | Type | Doc |
|---|---|---|
| [#0002443](https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2443) | BR | [`BR-SQ-001-square-import-items-csv.md`](BR-SQ-001-square-import-items-csv.md) |
| [#0002448](https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2448) | FR | [`FR-SQ-001-001-square-import-items-csv-square-online-item-visibility.md`](FR-SQ-001-001-square-import-items-csv-square-online-item-visibility.md) |
| [#0002453](https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2453) | FR | [`FR-SQ-001-002-square-import-items-csv-token.md`](FR-SQ-001-002-square-import-items-csv-token.md) |
| [#0002458](https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2458) | FR | [`FR-SQ-001-003-square-import-items-csv-item-name.md`](FR-SQ-001-003-square-import-items-csv-item-name.md) |
| [#0002463](https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2463) | UT | [`UT-SQ-001-001-001-square-import-items-csv.md`](UT-SQ-001-001-001-square-import-items-csv.md) |
| [#0002468](https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2468) | FR | [`FR-SQ-001-004-square-import-items-csv-store-locations.md`](FR-SQ-001-004-square-import-items-csv-store-locations.md) |
| [#0002548](https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2548) | FR | [`FR-SQ-001-005-square-import-items-csv-new-fields-202312.md`](FR-SQ-001-005-square-import-items-csv-new-fields-202312.md) |
| [#0002813](https://fhsws002.ksfraser.com/infra/software-devel/mantis/view.php?id=2813) | BR | [`BR-SQ-002-new-columns-in-csv-item-type.md`](BR-SQ-002-new-columns-in-csv-item-type.md) |
