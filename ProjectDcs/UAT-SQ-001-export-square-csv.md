# UAT-SQ-001 — Square CSV export

@BABOK Related: UAT-SQ-001, UC-SQ-001, BR-SQ-001, FR-SQ-001-001, FR-SQ-001-002, FR-SQ-001-003, FR-SQ-001-004, FR-SQ-001-005

| | |
|---|---|
| ID | UAT-SQ-001 |
| Status | Draft — not executed |
| Module | ksf_FA_Square |
| Environment | FA 2.4.19 + ksf_FA_Square, MySQL |

## Use Cases

- `ksf_FA_Square/ProjectDcs/UC-SQ-001-export-square-csv.md`

## Test Cases

### UAT-SQ-001-001-columns

**Given** a product library,
**When** the CSV is exported,
**Then** online visibility, token, item name, store locations and 202312 fields are present.

### UAT-SQ-001-002-defaults

**Given** a product missing optional data,
**When** exported,
**Then** Square default values are used, not blanks.

## Relationships

**Use Cases:** `ksf_FA_Square/ProjectDcs/UC-SQ-001-export-square-csv.md`

**Parent:** `ksf_FA_Square/ProjectDcs/UC-SQ-001-export-square-csv.md`
**Requirements covered:** BR-SQ-001, FR-SQ-001-001, FR-SQ-001-002, FR-SQ-001-003, FR-SQ-001-004, FR-SQ-001-005
**Tests:** _none_
