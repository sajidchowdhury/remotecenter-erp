# Session 1.1 — Repository and Application Discovery

| | |
|---|---|
| **Session ID** | 1.1 (Phase 1 — Existing System Discovery and Architecture Audit) |
| **Date** | 2027-01-02 |
| **Repository / commit examined** | `sajidchowdhury/remotecenter-erp` · `main` @ `d92b5cf` |
| **Status** | **Complete** — owner approved and instructed push on 2027-01-02 |
| **Primary deliverable** | `ARCHITECTURE/EXISTING_ERP_ARCHITECTURE.md` |

---

## 1. Session objective

Understand the existing Remote Center ERP application from its repository: identify branch, commit history and working tree; Laravel version; directory structure; business modules; models, controllers, services and reporting modules; locate the sales and inventory components; identify existing documentation — all without modifying the application, installing dependencies, or touching production.

Explicitly out of scope: implementing any AI component, database inspection (Session 1.2), business-rule verification (Sessions 1.3–1.5).

---

## 2. What was investigated

1. Git state and history.
2. Composer/package manifests and lock file.
3. `laravel/app/` structure (file and line counts per directory).
4. Full inventories of models, services, controllers, middleware, policies, console commands.
5. Route map (`routes/web.php`, `routes/api.php`, `routes/console.php`).
6. Core sales and inventory models read in full.
7. Reporting layer: `ReportsCatalog`, report controllers/services, dashboard metric services, materialized views, CSV export.
8. Access-control mechanisms: roles config, middleware, Eloquent scopes, RLS baseline SQL, system policy.
9. Scheduled work: Laravel scheduler, Supervisor, pg_cron.
10. Existing documentation: READMEs, deployment guide, in-app help pages, API docs controller.
11. Database directory layout (migrations, baseline SQL, ETL) — structure only, no schema analysis.

---

## 3. Commands and tools used

All commands were read-only (`git`, `find`, `grep`, `wc`, `ls`, `sed -n`, file reads). No `composer install`, no `artisan` command, no database connection, no package installation. Full command list: `EXISTING_ERP_ARCHITECTURE.md` §14. The only write operation was `mkdir -p docs/ai-bi` and a removed zero-byte probe file to confirm the directory is not git-ignored.

---

## 4. Actual findings (summary)

Full detail with evidence: `ARCHITECTURE/EXISTING_ERP_ARCHITECTURE.md`.

| Area | Finding | Level |
|---|---|---|
| Git | Clean `main` @ `d92b5cf`, 24 commits since 2026-08-19, no tags, single branch, no `.env` tracked | Verified |
| Stack | Laravel **12.67.0**, PHP ^8.2, PostgreSQL 16, Redis (predis), Blade + Bootstrap 5 + Tailwind 4 CLI, PHPUnit 11 | Verified |
| Size | `app/` 472 files / ~119.5k lines; 98 models; 93 services; 87 controllers; 222 migrations; 14 baseline SQL files (10,211 lines); 343 Blade templates; 134 test files / 2,057 test methods | Verified |
| Modules | 12 module groups mapped to route prefixes, models and services (master data, sales, inventory, purchasing, branch demand, accounting, approvals, budgeting, consolidation, compliance, reports/dashboard, help/realtime) | Verified |
| Business logic location | `app/Services/*` (50k lines) — not controllers | Verified |
| Access control | 10 roles / 3 tiers; 4 enforcement layers incl. **PostgreSQL RLS on 41 tables (FORCE), 196 policies**, driven by GUCs `app.branch_id` / `app.is_admin`; deny-by-default for direct sessions | Verified (baseline SQL) |
| System policy | `NORMAL` / `INVESTIGATION` (clamps reads to current fiscal year via Eloquent scope) / 3 future modes | Verified |
| Reporting assets | 32 reports in `ReportsCatalog`; 6 dashboard metric services; 9 materialized views (refresh every 5 min); 4 CTE reports; CSV export with audit log | Verified |
| Sales | `sales_invoices` partitioned by `invoice_date`; lifecycle draft → confirmed → challan → paid → reversed/cancelled; dual reversal signal; **status filtering inconsistent across reports** | Verified (inconsistency) / Hypothesis (lifecycle) |
| Inventory | `stock_transactions` = append-only ledger SSOT (14 reference types, reversal rows); `warehouse_stock` = rebuildable snapshot with moving-average cost; physical / available / pipeline quantities distinguished | Verified (structure) / Hypothesis (rules) |
| Scheduling | Laravel scheduler + Supervisor (2 queue workers, 1 LISTEN/NOTIFY worker) + pg_cron (2 jobs) | Verified |
| Documentation | 4 Markdown files; 220 in-app help pages; interactive API docs; design docs referenced in comments are **not in this repo** | Verified |

---

## 5. Files and modules inspected

**Read in full:** `README.md`; `laravel/composer.json`; `laravel/package.json`; `app/Models/SalesInvoice.php`; `app/Models/SalesInvoiceItem.php`; `app/Models/StockTransaction.php`; `app/Models/WarehouseStock.php`; `app/Models/Product.php`; `app/Models/Customer.php`; `app/Models/Warehouse.php`; `app/Helpers/ReportsCatalog.php`; `app/Http/Middleware/SetAppBranchId.php`; `config/roles.php`; `config/reports.php`.

**Read in part:** `routes/web.php` (120–146, 420–634 + prefix/route greps); `app/Http/Controllers/Admin/ReportController.php` (990–1114 + method list); `database/sql/07_views_triggers_constraints.sql` (470–580 + RLS grep); `app/Http/Middleware/EnsureRole.php`; `app/Http/Middleware/ApiAuth.php`; `app/Models/SystemPolicy.php`; `app/Traits/ApplySystemPolicyScope.php`; `app/Http/Controllers/Api/ApiDocController.php`; `deployment/DEPLOYMENT.md` (headings); `supervisor/*.conf`; `deployment/cron`; `routes/console.php` (schedule lines); `.env.example` (**keys only; values redacted before display**).

**Inventoried (lists, counts):** `app/Models/**`, `app/Services/**`, `app/Http/Controllers/**`, `app/Http/Middleware/`, `app/Policies/`, `app/Console/Commands/`, `app/Http/Requests/**`, `database/**`, `resources/help/**`, `resources/views/**`, `tests/**`, `config/`.

---

## 6. Important business rules discovered

None are asserted as verified in this session. The following were **read from model docblocks and route comments** and are recorded as hypotheses to be verified in Sessions 1.3–1.5:

- Sales invoice workflow: `draft → confirmed → challan_issued → paid → reversed/cancelled`; stock leaves at **challan issue**; `due_amount` is a generated column (`total_amount − paid_amount`). *(source: `SalesInvoice.php:14-27, 117-123`)*
- Stock: every movement is an append-only `stock_transactions` row with signed qty; reversals are new rows; `warehouse_stock` is derivable by replay; avg cost is a perpetual moving average. *(source: `StockTransaction.php:9-22`, `WarehouseStock.php:7-18`)*
- `sales_returns.total_amount` (revenue reversal) and `cogs_amount` (COGS reversal) are tracked separately; per-item COGS for margin is derived via `stock_transactions`, not `sales_challans.issue_cost`. *(source: `SalesReturn.php:36-37`, `ReportController.php:1023-1031`)*
- Stock adjustment is a bookkeeping-correction tool restricted to accountant/admin with maker-checker approval. *(source: `routes/web.php:491-521`)*
- Observed inconsistency: "sales" status filters differ between `revenueOverview` (no filter), `customerPerformance` (excludes draft/cancelled), and the `Customer::salesInvoices()` recommendation. *(source: `ReportController.php:998-1010, 1058-1061`; `Customer.php:143-146`)*

---

## 7. Decisions made

- **D1** — Documentation lives at repository root `docs/ai-bi/` (sibling of `laravel/`), not inside the Laravel app, to keep the application tree untouched and because the AI service will be a separate component. Confirmed not git-ignored.
- **D2** — Every statement in AI BI documentation carries an evidence tag (`[Verified]` / `[Hypothesis]` / `[Unknown]` / `[Decision]`) with `path:line` references.
- **D3** — No KPI definition is adopted from code in Phase 1 Session 1.1; the inconsistent status filters are logged for Session 1.3 rather than resolved by assumption.
- **D4** — Only the documents required by Session 1.1 are created; no placeholder files for later phases.

Decisions requiring the owner are listed in §10.

---

## 8. Unknown information

Carried forward as U1–U12 in `EXISTING_ERP_ARCHITECTURE.md` §13. The ones that affect how Session 1.2 is executed:

- **U1** — whether production runs `d92b5cf` and whether all migrations are applied (the VPS may be updated by file upload).
- **U2** — the real deployment path (three different paths appear in repo configs vs the owner's statement).
- **U3 / U5 / U6 / U7 / U8** — live RLS state, `branch_id` presence, trigger-enforced FKs, database functions, and the actual privileges of `rcerp_app`.
- **U4** — which monthly partitions are attached vs archived.
- **U10** — availability of the original design docs (`AI_CONTEXT/`, `docs/`) from `debugRC`.

---

## 9. Security considerations

- **No credentials recorded.** `.env.example` was inspected with values redacted at the command level (`sed 's/^KEY=.*/KEY=<redacted>/'`); only key names were viewed. No token, password, or customer data appears in any document.
- **No production contact.** No database, SSH, or HTTP request to the production system was made. The sandbox has no route to production.
- **No application change.** Only new files under `docs/ai-bi/` were created; `laravel/` is untouched (`git status` shows only `docs/`).
- **Findings with security relevance (for the owner's awareness, not for the BI project):**
  - RLS relies on session GUCs (`app.branch_id`, `app.is_admin`) that any role can `SET`; the design is defence-in-depth against application bugs, not a defence against the DB role itself. This is acceptable for the shared app user but means **the BI read-only role must not be given write grants**, and the BI service must set the GUCs from a trusted identity context, never from user input.
  - `sales:pen-test` (`app/Console/Commands/SalesPenTest.php`) is a shipped **defensive** self-check that verifies RBAC and branch-isolation controls at code level. Useful as a regression gate when the BI integration (Phase 6) adds routes or roles.
- Committed deployment configs contain example paths and a `user=rcerp` line but no secrets.

---

## 10. Validation performed

| Check | Result |
|---|---|
| `git status` before any change | clean |
| `git check-ignore docs/ai-bi/` | not ignored |
| Laravel version cross-check | `composer.json` `^12.0` ↔ `composer.lock` `v12.67.0` ↔ `README.md` "Laravel 12" ✔ |
| Route prefix ↔ controller class existence | all prefixes listed map to existing controller files ✔ |
| RLS table count | 41 tables (one grep comment line excluded) ✔ |
| Counts re-derived | app lines, model/service/controller counts, test counts ✔ |
| `.env` in git | none ✔ |
| `git diff --check` | clean (no trailing whitespace) ✔ |
| Credential / IP scan of new documents | clean ✔ |
| Internal documentation links | resolve ✔ |

Not validated (by design): anything about the live database or server.

---

## 11. Git commit reference

| Commit | Content |
|---|---|
| `6ae4829` | Session 1.1 documentation package (6 files under `docs/ai-bi/`) |
| *(follow-up)* | Records the hash above in this file and `PROJECT_STATUS.md` (a commit cannot contain its own hash) |

Branch: `main` (owner instruction: "push all updates"). Pushed to `origin/main` on 2027-01-02.

---

## 12. Next session objectives — Session 1.2 (Database Architecture Discovery)

**Proposed execution mode (safe by construction):** the AI sandbox cannot and should not connect to production. Session 1.2 will be executed through **read-only catalog-inspection SQL scripts** that the owner runs on the server with `psql` and shares back as output files. The scripts will:

- begin with `SET default_transaction_read_only = on; SET statement_timeout = '10s';` and query **only PostgreSQL system catalogs** (`pg_class`, `pg_attribute`, `pg_constraint`, `pg_indexes`, `pg_policies`, `pg_proc`, `pg_trigger`, `pg_partitioned_table`, `pg_inherits`, `pg_matviews`, `pg_settings`, `information_schema.columns`, `pg_roles`/`has_table_privilege`) — no business table is scanned; row counts come from planner estimates (`reltuples`);
- cover: connectivity & version; roles & privileges (U8); schemas; tables/columns/PKs; declarative FKs (U6); **trigger-enforced FKs** (U6); indexes; RLS policies live (U3/U5); partition tree (U4); views/MVs/functions (U7); GUC defaults (U3); `pg_extension` (pg_cron, etc.); migration status vs repo (U1); deployed commit (U2).

**Separate approval item (production change, not part of read-only inspection):** creating the dedicated read-only role for AI BI (e.g. `rcerp_bi_ro`: `CREATE ROLE … LOGIN; GRANT CONNECT ON DATABASE rcerp; GRANT USAGE ON SCHEMA public; GRANT SELECT ON ALL TABLES…; ALTER DEFAULT PRIVILEGES …` — no write, no `BYPASSRLS`). Exact SQL will be presented for approval only after Session 1.2 output is reviewed.

---

## 13. Items requiring owner approval / input

| # | Item | Resolution (2027-01-02) |
|---|---|---|
| 1 | Approve Session 1.1 documentation | **Approved** — owner instructed "push all updates" |
| 2 | Commit target | **`main` directly** (owner's instruction; matches the repository's existing single-branch practice) |
| 3 | Session 1.2 execution mode (owner runs read-only catalog scripts) | Not yet answered — carried to 1.2 |
| 4 | Access to `debugRC` design docs | Not yet answered — carried forward |
| 5 | Production deployment path | Not yet answered — carried forward (U2) |
