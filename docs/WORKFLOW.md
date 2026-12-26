# Workflow (Task 1 → Task 2 → Task 3)

```text
Task 1 (Design candidate workflow)
  practice-data.csv / mock-input.json / data-dictionary.csv
  schema.sql + seed.sql (6 tables, 3 views, 24 synthetic rows)
                │
                ▼
Task 2 (Build application API)
  PATCH /api/applications/{id}/status
  GET   /api/applications
                │
                ▼
Task 3 (Integrate recruiter dashboard)
  public/index.php   -> Status chips, search, role/reviewer filters, sort, CSV/JSON export
  public/review.php  -> Split-pane review screen, prev/next queue, history, role tester
  src/ApiClient.php  -> Calls Task 2 API when online; falls back to MySQL WorkflowEngine
                │
                ▼
Outputs & Evidence
  data/output/dashboard-summary.json
  data/output/filtered-export.csv
  validation/validation-results.csv & validation-evidence.json
```

## Input Fields Preserved

| Field | Example | Handling |
|---|---|---|
| `application_id` | `APPLICATION-0001` | Preserved as text (PK) |
| `role` | `owner` | Applicant role (`owner`, `agent`, `requester`) |
| `status` | `pending` | Raw bucket (`pending` → `submitted`, `open` → `under_review`, `closed` → `archived`) |
| `submitted_date` | `Submitted Date 1` | Placeholder kept as text; `submitted_day_seq` holds `1–5`; `submitted_at` stays `NULL` |
| `reviewer_role` | `recruiter` | Reviewer role (`recruiter` can review, `viewer` is read-only) |
