# Validation Results (T01–T06)

Run via `php scripts/run_validation.php` on **PHP 8.6.0** with **10.4.32-MariaDB**.

- **Last run (UTC):** `2026-12-26T15:18:38Z`
- **Passed:** 6 / 6 (0 failed)
- **Saved files:** [validation-results.csv](../validation/validation-results.csv) and [validation-evidence.json](../validation/validation-evidence.json)

| ID | Test Case | Expected | Observed | Status | Evidence |
|---|---|---|---|---|---|
| T01 | Normal input | Dashboard loads 24 records with `pending=10`, `open=9`, `closed=5`, and `needs_review=12`. | `total=24; pending=10; open=9; closed=5; needs_review=12` | PASS | `DashboardService::getSummaryCounts()` + `getApplications()` filters |
| T02 | Missing or empty input | Unknown search returns 0 rows, unknown ID returns null, blank review fields return `MISSING_INPUT`, blank reject reason returns `REASON_REQUIRED`. | `empty_search=0; missing_id=null; blank_move=MISSING_INPUT; blank_reject=REASON_REQUIRED` | PASS | Empty states and missing-reason guards handled cleanly |
| T03 | Constraint violation | Read-only `viewer` denied (`UNAUTHORIZED_ROLE`), closed record rejects move (`TERMINAL_STATE`), stage skip rejected (`INVALID_TRANSITION`). | `viewer=UNAUTHORIZED_ROLE; terminal=TERMINAL_STATE; skip=INVALID_TRANSITION` | PASS | Checked `APPLICATION-0002`, `APPLICATION-0004`, and `APPLICATION-0001` |
| T04 | Combined filters and read-only queue | `status=open` + `reviewer_role=recruiter` returns 6 rows; `read_only` queue returns 9 rows. | `open_recruiter=6; read_only=9` | PASS | Matches `practice-data.csv` row counts |
| T05 | Sorting and prev/next navigation | `id_desc` starts with `APPLICATION-0024`; neighbors of `APPLICATION-0002` are `0001` and `0003`. | `first_desc=APPLICATION-0024; prev=APPLICATION-0001; next=APPLICATION-0003; pos=2/24` | PASS | `getApplications(sort=id_desc)` + `getNeighbors()` |
| T06 | Recruiter review action and audit log | Recruiter moves `APPLICATION-0001` `submitted->under_review` and writes 1 audit row. | `ok=true; state:submitted->under_review; audit:24->25 (restored)` | PASS | `WorkflowEngine::transition()` verified then restored |

## Re-running

```bash
php scripts/setup_db.php
php scripts/run_validation.php
```
