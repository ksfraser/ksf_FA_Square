# UAT-SQ-002 — Square CSV item-type columns

@BABOK Related: UAT-SQ-002, UC-SQ-002, BR-SQ-002

| | |
|---|---|
| ID | UAT-SQ-002 |
| Status | Draft — not executed |
| Module | ksf_FA_Square |
| Environment | FA 2.4.19 + ksf_FA_Square, MySQL |

## Use Cases

- `ksf_FA_Square/ProjectDcs/UC-SQ-002-support-new-item-type-columns.md`

## Test Cases

### UAT-SQ-002-001-new-columns

**Given** Square's changed format,
**When** the CSV is re-exported,
**Then** the new item-type columns are handled.

### UAT-SQ-002-002-unknown-column

**Given** an unrecognised column,
**When** exporting,
**Then** it is passed through or defaulted, not silently dropped.

## Relationships

**Use Cases:** `ksf_FA_Square/ProjectDcs/UC-SQ-002-support-new-item-type-columns.md`

**Parent:** `ksf_FA_Square/ProjectDcs/UC-SQ-002-support-new-item-type-columns.md`
**Requirements covered:** BR-SQ-002
**Tests:** _none_
