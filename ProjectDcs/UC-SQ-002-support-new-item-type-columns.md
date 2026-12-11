# UC-SQ-002 — Support Square CSV item-type columns

@BABOK Related: UC-SQ-002, BR-SQ-002

Status: Draft — design only
Module: ksf_FA_Square

## Summary
When Square changes its CSV format (adding item-type columns), the exporter is
kept in step so the file still imports.

## Actors
- Store administrator / developer

## Preconditions
- Square has published a changed CSV format.

## Main flow
1. Identify the new/changed columns.
2. Add or map them in the export.
3. Re-export and verify Square accepts the file.

## Alternate flows
- **1a. Unknown column:** it is passed through or defaulted rather than dropped silently.

## Postconditions
- The CSV remains compatible with Square's current format.

## Acceptance
- New item-type columns are handled per UAT-SQ-002.

## Relationships

**Parent:** `ksf_FA_Square/ProjectDcs/BR-SQ-002-new-columns-in-csv-item-type.md`
**Children:** _none_
**Requirements covered:** BR-SQ-002
**Tests:** UAT-SQ-002
