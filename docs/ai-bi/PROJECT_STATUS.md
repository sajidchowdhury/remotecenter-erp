# Project Status

**Last updated:** 2027-01-02 (Session 1.1 complete and pushed)
**Current phase:** 1 — Existing System Discovery and Architecture Audit
**Next session:** 1.2 — Database Architecture Discovery

## Session tracker

| Session | Title | Status | Commit | Date |
|---|---|---|---|---|
| 1.1 | Repository and Application Discovery | **Complete — approved, pushed to `main`** | see *Commit history* | 2027-01-02 |
| 1.2 | Database Architecture Discovery | Not started | — | — |
| 1.3 | Sales Module Discovery | Not started | — | — |
| 1.4 | Inventory Module Discovery | Not started | — | — |
| 1.5 | Existing Business Logic Documentation | Not started | — | — |

## Completed in Session 1.1

- Repository state recorded: `main` @ `d92b5cf`, clean, 24 commits, no tags, no `.env` tracked.
- Stack confirmed: Laravel 12.67.0 / PHP ^8.2 / PostgreSQL 16 / Redis; Tailwind 4 CLI build.
- Application mapped: 12 module groups, 98 models, 93 services, 87 controllers, 13 middleware, 22 policies, 32 commands, ~119.5k lines in `app/`.
- Sales and inventory components located; inventory identified as an append-only ledger (`stock_transactions`) + rebuildable snapshot (`warehouse_stock`).
- Access-control model documented: 10 roles, 4 enforcement layers incl. PostgreSQL RLS on 41 tables driven by `app.branch_id` / `app.is_admin` GUCs (deny-by-default for direct sessions).
- Reporting assets catalogued: 32 reports, 6 dashboard metric services, 9 materialized views (5-minute refresh), 4 CTE reports.
- Existing documentation inventoried (4 Markdown files, 220 in-app help pages, API docs); design docs from `debugRC` identified as missing.

## Key open questions (owner input needed)

| # | Question | Blocks | Status |
|---|---|---|---|
| Q1 | Approve Session 1.1 documentation as drafted? | Commit of 1.1 | **Resolved 2027-01-02 — approved** |
| Q2 | Commit to `main` directly or via branch + PR? | Commit of 1.1 | **Resolved 2027-01-02 — `main` directly** |
| Q3 | Session 1.2 mode: owner runs read-only catalog SQL on the server and shares output — confirmed? Which role (`postgres` vs `rcerp_app`)? | 1.2 completion | **Open** |
| Q4 | Can the `debugRC` design docs (`AI_CONTEXT/`, `docs/`) be shared read-only? | Accelerates 1.3–1.5 and Phase 2 | Open |
| Q5 | Actual production deployment path (three candidates in repo vs owner-stated)? | 1.2 completion | Open |
| Q6 | Does production run `d92b5cf` with all 222 migrations applied? | 1.2 completion | Open |

## Technical unknowns carried forward

U1–U12 — see `ARCHITECTURE/EXISTING_ERP_ARCHITECTURE.md` §13. Highest-impact for the BI design: live RLS state (U3), trigger-enforced FKs on partitioned tables (U6), `rcerp_app` privileges (U8), attached partitions (U4).

## Decisions log

| ID | Decision | Date |
|---|---|---|
| D1 | AI BI documentation lives at `docs/ai-bi/` (repo root), outside the Laravel app | 2027-01-02 |
| D2 | Evidence tags (`[Verified]`/`[Hypothesis]`/`[Unknown]`/`[Decision]`) mandatory in all technical docs | 2027-01-02 |
| D3 | No KPI definition is adopted from code reading alone; inconsistencies are logged for owner resolution | 2027-01-02 |
| D4 | Only documents required by the current session are created — no placeholders | 2027-01-02 |

## Production safety log

| Date | Action touching production | Approval |
|---|---|---|
| 2027-01-02 | None. Session 1.1 was repository-only; no DB/SSH/HTTP contact; no application file changed. | — |

## Commit history (AI BI)

| Commit | Session | Message |
|---|---|---|
| (recorded by follow-up commit) | 1.1 | `docs(ai-bi): add project vision, roadmap, status and Session 1.1 repository discovery` |
