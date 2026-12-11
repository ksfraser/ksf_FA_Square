# UC-SQ-001 — Export the product library as a Square-importable CSV

@BABOK Related: UC-SQ-001, BR-SQ-001, FR-SQ-001-001, FR-SQ-001-002, FR-SQ-001-003, FR-SQ-001-004, FR-SQ-001-005

Status: Draft — design only
Module: ksf_FA_Square

## Summary
An administrator exports FA's product library as a CSV that Square can import,
including the columns Square requires: online item visibility, token, item name,
store locations and the current (202312) field set.

## Actors
- Store administrator

## Preconditions
- Products exist; Square's current CSV format is known.

## Main flow
1. Admin selects the export.
2. System produces a CSV with Square's required columns.
3. Square imports the file without column errors.

## Alternate flows
- **2a. Missing optional data:** the column is emitted with Square's default value.

## Postconditions
- A Square-importable CSV is produced.

## Acceptance
- All required columns are present per UAT-SQ-001 and UT-SQ-001-001-001.

## Relationships

**Parent:** `ksf_FA_Square/ProjectDcs/BR-SQ-001-square-import-items-csv.md`
**Children:** _none_
**Requirements covered:** BR-SQ-001, FR-SQ-001-001, FR-SQ-001-002, FR-SQ-001-003, FR-SQ-001-004, FR-SQ-001-005
**Tests:** UAT-SQ-001, UT-SQ-001-001-001
