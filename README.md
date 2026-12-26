# SWYNEX Recruiter Dashboard

My submission for **Task 3: Integrate recruiter dashboard** in the SWYNEX Full Stack Development Internship.

It builds on the Task 1 workflow (`SWYNEX-Design-candidate-workflow`) and Task 2 API (`SWYNEX-Build-application-API`) to give recruiters a clean dashboard with **status filters**, **review queues**, **filtered CSV/JSON exports**, and a **dedicated review screen**.

All sample records in this repository are **synthetic** practice data. No real candidate details, passwords, or API keys are included.

## What It Includes

- **Recruiter Dashboard (`public/index.php`)**
  - Summary cards (`All Applications`, `Needs Review`, `Open`, `Closed`).
  - Clickable filter chips (`All`, `Pending`, `Open`, `Closed`, `Needs Review`, `Read-Only`).
  - Search by `application_id`, dropdown filters (`status`, `stage`, `role`, `reviewer_role`), and sorting.
  - Export buttons that download only the currently filtered rows as CSV or JSON.
  - Recent review activity table showing both `ALLOWED` and `DENIED` actions.
- **Recruiter Review Screen (`public/review.php`)**
  - Split-pane view with all 5 source fields, progress stepper, and full review history on the left.
  - Decision panel on the right with role selector, review note box, one-click allowed next steps, and a collapsible panel to test blocked moves (`viewer`, skipped stage, closed record).
  - Previous / Next buttons to move through the queue.
- **API Integration (`src/ApiClient.php`)**
  - Sends status updates to the Task 2 REST API (`TASK2_API_URL`) when it is running.
  - Falls back to direct MySQL (`src/WorkflowEngine.php`) when running standalone.

## Folder Structure

- `config/` — database and optional Task 2 API settings.
- `database/` — shared `schema.sql` and `seed.sql` (6 tables, 3 views, 24 synthetic rows).
- `data/input/` — supplied `practice-data.csv`, `mock-input.json`, `data-dictionary.csv`, and `validation-template.csv`.
- `data/synthetic/` — `filter-test-cases.json` for testing filters and review rules.
- `data/output/` — generated `dashboard-summary.json` and `filtered-export.csv`.
- `src/` — `DashboardService.php`, `ApiClient.php`, `WorkflowEngine.php`, `Database.php`, and `Helpers.php`.
- `public/` — `index.php`, `review.php`, `api.php`, `includes/`, and `assets/`.
- `scripts/` — `setup_db.php` and `run_validation.php`.
- `docs/` — [WORKFLOW.md](docs/WORKFLOW.md) and [VALIDATION.md](docs/VALIDATION.md).
- `validation/` — saved `validation-results.csv` and `validation-evidence.json`.

## Setup

Requirements: **PHP 8.6** (`pdo_mysql`, `json`, `mbstring`, `session`) and **MySQL 8.0+** or **MariaDB 10.4+**.

1. *(Optional)* Copy `.env.example` to `.env` if your MySQL credentials or `TASK2_API_URL` differ from defaults.
2. Start MySQL/MariaDB.
3. Set up the database (if not already seeded by Task 1 or Task 2):

```bash
php scripts/setup_db.php
```

4. Run the validation script:

```bash
php scripts/run_validation.php
```

5. Open the dashboard:
   - Via Apache: `http://localhost:8080/SWYNEX-Integrate-recruiter-dashboard/`
   - Or built-in server: `php -S 127.0.0.1:8002 -t public` → `http://127.0.0.1:8002`

## Data Dictionary Note

`data/input/data-dictionary.csv` lists `submitted_date` as `ISO date/time`, while `practice-data.csv` contains placeholder labels (`"Submitted Date 1"` .. `"Submitted Date 5"`). I kept the original strings verbatim in `submitted_date_label`, stored the trailing number in `submitted_day_seq` for sorting, and left `submitted_at` as `NULL` instead of making up fake calendar dates.

## Assumptions & Limitations

- No login/authentication yet — the review screen lets you pick a role (`recruiter`, `viewer`, etc.) so reviewers can test both allowed and blocked actions directly.
- Sample records are synthetic placeholders with no resumes, emails, or real timestamps.
- Uses PHP 8.6 (`clamp()` and partial function application `trim(?, ...)`).

## Checklist

- [x] Dashboard with status filters, queue tabs, search, sorting, and exports.
- [x] Dedicated recruiter review screen with prev/next navigation and audit history.
- [x] Original inputs, dictionary, synthetic test cases, and output snapshots under `data/`.
- [x] Validation tests (`T01`–`T06`) run live with saved evidence (`6/6 PASS`).
- [x] No passwords, API keys, or real personal data included.
