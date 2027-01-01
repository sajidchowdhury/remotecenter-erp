# Project Status

**Last updated:** 2027-01-02 (Session 1.1 complete and pushed; Session 1.2 part A complete in working tree, part B pending owner)
**Current phase:** 1 — Existing System Discovery and Architecture Audit
**Next session:** finish 1.2 (part B — live inspection), then 1.3 — Sales Module Discovery

## Session tracker

| Session | Title | Status | Commit | Date |
|---|---|---|---|---|
| 1.1 | Repository and Application Discovery | **Complete — approved, pushed to `main`** | `6ae4829` | 2027-01-02 |
| 1.2 | Database Architecture Discovery | **Part A complete** (repository-derived catalog, relationships, inspection scripts — in working tree, uncommitted) · **Part B pending** owner-run read-only inspection on the server | — | — |
| 1.3 | Sales Module Discovery | Not started | — | — |
| 1.4 | Inventory Module Discovery | Not started | — | — |
| 1.5 | Existing Business Logic Documentation | Not started | — | — |

## Completed in Session 1.2 (part A)

- Connectivity configuration verified without exposing credentials; `rcerp_app` confirmed as a full-privilege schema owner (never to be used for BI).
- Baseline schema parsed with reproducible tooling: 102 tables (column-level catalog generated), 7 partitioned parents + 71 children, 338 indexes, 10 MVs, 4 views, 21 functions, 36 triggers, RLS on 41 tables / 196 policies.
- 222 migrations indexed: ~21 more tables partitioned, trigger-enforced FKs, +RLS on ~20 tables, +34 functions, pg_cron/pg_partman, `archive` schema; core-table migration delta documented.
- Relationship model: 192 declarative FK edges (74 tables); **no declarative FK into partitioned `sales_invoices`/`stock_transactions`** (trigger-enforced); 234 Eloquent `belongsTo` edges, 78 without a DB FK; polymorphic `stock_transactions.reference_type/reference_id`.
- Read-only live-inspection scripts prepared and statically verified (not dry-run — no PostgreSQL in the sandbox).

## Key open questions (owner input needed)

| # | Question | Blocks | Status |
|---|---|---|---|
| Q1 | Approve Session 1.1 documentation as drafted? | Commit of 1.1 | **Resolved 2027-01-02 — approved** |
| Q2 | Commit to `main` directly or via branch + PR? | Commit of 1.1 | **Resolved 2027-01-02 — `main` directly** |
| Q3 | Session 1.2 part B: owner runs read-only catalog SQL on the server and shares output — confirmed? Which role? | 1.2 completion | **Open — scripts ready in `DATABASE/scripts/`** |
| Q4 | Can the `debugRC` design docs (`AI_CONTEXT/`, `docs/`) be shared read-only? | Accelerates 1.3–1.5 and Phase 2 | Open |
| Q5 | Actual production deployment path (three candidates in repo vs owner-stated)? | 1.2 completion | Open |
| Q6 | Does production run `d92b5cf` with all 222 migrations applied? | 1.2 completion | Open |
| Q7 | Commit Session 1.2 part A now (recommended, so the server can `git pull` the scripts), or only after part B? | Commit of 1.2A | Open |
| Q8 | **Security:** the repository is public and `basic_data_snapshot.sql` contains user credential hashes/tokens and employee/customer personal data — remediation decision (make repo private now; rotate tokens; consider purging history) | Owner action | **Open — recommended immediate** |
| Q9 | **Security:** revoke the GitHub token that was pasted into chat | Owner action | **Open — recommended immediate** |

## Completed in Session 1.1

- Repository state recorded: `main` @ `d92b5cf`, clean, 24 commits, no tags, no `.env` tracked.
- Stack confirmed: Laravel 12.67.0 / PHP ^8.2 / PostgreSQL 16 / Redis; Tailwind 4 CLI build.
- Application mapped: 12 module groups, 98 models, 93 services, 87 controllers, 13 middleware, 22 policies, 32 commands, ~119.5k lines in `app/`.
- Sales and inventory components located; inventory identified as an append-only ledger (`stock_transactions`) + rebuildable snapshot (`warehouse_stock`).
- Access-control model documented: 10 roles, 4 enforcement layers incl. PostgreSQL RLS on 41 tables driven by `app.branch_id` / `app.is_admin` GUCs (deny-by-default for direct sessions).
- Reporting assets catalogued: 32 reports, 6 dashboard metric services, 10 materialized views (5-minute refresh; count corrected in 1.2), 4 CTE reports (PostgreSQL functions).
- Existing documentation inventoried (4 Markdown files, 220 in-app help pages, API docs); design docs from `debugRC` identified as missing.

## Technical unknowns carried forward

U1–U12 — see `ARCHITECTURE/EXISTING_ERP_ARCHITECTURE.md` §13; U13–U17 added in Session 1.2 (`SESSIONS/SESSION_001_2_DATABASE_DISCOVERY.md` §8): `sales_invoices.id` global uniqueness, transactional volumes, pg_cron/pg_partman presence, which partition-migration variants ran, which outgoing FKs were lost by partition conversion. **All are answerable by part B** — `DATABASE/scripts/`. Highest-impact: live RLS state (U3), trigger-enforced FKs (U6), `rcerp_app` privileges (U8), attached partitions and 2027 coverage (U4).

## Decisions log

| ID | Decision | Date |
|---|---|---|
| D1 | AI BI documentation lives at `docs/ai-bi/` (repo root), outside the Laravel app | 2027-01-02 |
| D2 | Evidence tags (`[Verified]`/`[Hypothesis]`/`[Unknown]`/`[Decision]`) mandatory in all technical docs | 2027-01-02 |
| D3 | No KPI definition is adopted from code reading alone; inconsistencies are logged for owner resolution | 2027-01-02 |
| D4 | Only documents required by the current session are created — no placeholders | 2027-01-02 |
| D5 | Session 1.2 is split: part A from the repository (done), part B live inspection by the owner (read-only scripts); the session is complete only after reconciliation | 2027-01-02 |
| D6 | Schema catalog generation is scripted and vendored (`DATABASE/scripts/extract/`) so the live catalog and a diff can be produced with the same tooling | 2027-01-02 |
| D7 | The AI never connects to production in Phase 1; live metadata is captured by the owner with read-only scripts | 2027-01-02 |
| D8 | Row counts from the committed snapshot (2026-07-30) may be cited; values never | 2027-01-02 |

## Production safety log

| Date | Action touching production | Approval |
|---|---|---|
| 2027-01-02 | None. Session 1.1 was repository-only; no DB/SSH/HTTP contact; no application file changed. | — |
| 2027-01-02 | None. Session 1.2 part A was repository-only. Part B scripts prepared but **not executed** — they are read-only by construction and will be run by the owner. | pending (owner runs) |

## Commit history (AI BI)

| Commit | Session | Message |
|---|---|---|
| `6ae4829` | 1.1 | `docs(ai-bi): add project vision, roadmap, status and Session 1.1 repository discovery` |
| `6872cf0` | 1.1 | `docs(ai-bi): record Session 1.1 commit hash in status and session log` |
| — | 1.2A | *in working tree, uncommitted — awaiting owner approval (Q7)* |
