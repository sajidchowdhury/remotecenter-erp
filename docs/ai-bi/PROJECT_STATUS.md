# Project Status

**Last updated:** 2027-01-02 (Session 1.2 **complete** — part B reconciled from the live inspection; Session 1.3 in progress)
**Current phase:** 1 — Existing System Discovery and Architecture Audit
**Next session:** finish 1.3 — Sales Module Discovery (investigation started; documentation in progress)

## Session tracker

| Session | Title | Status | Commit | Date |
|---|---|---|---|---|
| 1.1 | Repository and Application Discovery | **Complete — approved, pushed to `main`** | `6ae4829` | 2027-01-02 |
| 1.2 | Database Architecture Discovery | **Complete** — part A (repository catalog, `f3073dc`) + part B (live reconciliation, U1–U17 resolved, production catalog) pushed to `main` `f3073dc` (A) + `864d51f` (B) | 2027-01-02 |
| 1.3 | Sales Module Discovery | **In progress** — started on owner direction 2027-01-02 | — | — |
| 1.4 | Inventory Module Discovery | Not started | — | — |
| 1.5 | Existing Business Logic Documentation | Not started | — | — |

> **Record of owner instructions (2027-01-02):** (1) "push all updates; reconcile live vs repo, close U1–U17, and mark 1.2 complete and starting 1.3" — reconciliation was deferred until the live output arrived; (2) owner uploaded `rcerp_catalog_2027-01-02.txt`, `rcerp_migrations_2027-01-02.txt`, `rcerp_git_commit.txt` and said "ok start next phase" — part B reconciled on the standing instruction, 1.2 marked complete, 1.3 started.

## Completed in Session 1.2 (part B — live reconciliation)

- **Production = repository:** deployed commit `e146e30`, 222/222 migrations ran, 0 pending (U1 closed).
- Live object inventory captured and catalogued: 104 tables + 25 partitioned parents, 244 declarative FKs, 23 constraint triggers + ~80 GL link triggers, 70 RLS tables / 325 policies, 14 MVs, 12 views, 167 app-owned functions, 674 indexes. Every schema difference from the baseline SQL is attributable to a migration.
- U3–U8, U12–U17 closed with live evidence; U9 partial; U2, U10, U11 open; new U18–U23 recorded.
- Three discrepancies between repository and production documented for owner decision (see Q10–Q12).

## Key open questions (owner input needed)

| # | Question | Blocks | Status |
|---|---|---|---|
| Q1 | Approve Session 1.1 documentation | Commit of 1.1 | **Resolved 2027-01-02 — approved** |
| Q2 | Commit to `main` directly or via branch + PR? | Commit of 1.1 | **Resolved 2027-01-02 — `main` directly** |
| Q3 | Session 1.2 part B: owner runs read-only catalog SQL and shares output | 1.2 completion | **Resolved 2027-01-02 — received and reconciled** |
| Q4 | Can the `debugRC` design docs (`AI_CONTEXT/`, `docs/`) be shared read-only? | Accelerates 1.3–1.5 and Phase 2 | Open |
| Q5 | Actual production deployment path (three candidates in repo vs owner-stated) | Documentation accuracy only | Open — not present in the inspection output |
| Q6 | Does production run the repository HEAD with all migrations applied? | 1.2 completion | **Resolved — `e146e30`, 222/222** |
| Q7 | Commit Session 1.2 part A now or after part B? | Commit of 1.2A | **Resolved 2027-01-02 — done, `f3073dc`** |
| Q8 | **Security:** the repository is public and `basic_data_snapshot.sql` contains credential hashes/tokens and personal data — make private / rotate / purge | Owner action | **Open — recommended immediate** |
| Q9 | **Security:** revoke the two GitHub tokens pasted into chat | Owner action | **Open — recommended immediate** |
| Q10 | **RLS default inverted:** production has `ALTER DATABASE rcerp SET app.is_admin = true` (all roles), contradicting the repository's deny-by-default design. Keep and document, or revert and make CLI commands set the GUC explicitly? (Production change — needs approval) | BI security design; Phase 2 | **Open — recommended: revert** |
| Q11 | **Data volume:** production holds ~8 invoice lines, 2 payments, 5 products (pilot scale). Is the ERP in pilot use with real operations still on the legacy system? Which dataset should KPI validation use in Phases 2–4? | Phase 2–4 validation strategy | **Open — strategic** |
| Q12 | **Operational hygiene:** 23 partitioned tables have no 2027 partitions (rows land in `_default`); `pg_cron`/`pg_partman` absent so in-DB jobs are inert; partitioning GUCs not applied; duplicate FK on `sales_invoices.salesman_id`; `shadow_demand_comparisons` RLS not forced. Schedule a maintenance session? | Production health (not BI-blocking) | Open |
| Q13 | Are the Supervisor workers (`queue:work`, `listen-notify:worker`) and the Laravel cron running? (no app backend observed at inspection) | U18 | Open — `supervisorctl status`, `crontab -l` |

## Technical unknowns carried forward

U1–U17 from 1.1/1.2A: **closed** except U2 (deploy path), U9 (fiscal values → 1.3), U10 (`debugRC` docs), U11 (UOM basis → 1.4). **New from part B:** U18 worker/scheduler status · U19 MV refresh cadence · U20 pilot vs live operations (= Q11) · U21 partitioned-table row counts (inferred ≤ 8 invoices) · U22 fiscal-year semantics (→ 1.3) · U23 schema hygiene list (= Q12). Full table: `SESSIONS/SESSION_001_2_DATABASE_DISCOVERY.md` §8.

## Decisions log

| ID | Decision | Date |
|---|---|---|
| D1 | AI BI documentation lives at `docs/ai-bi/` (repo root), outside the Laravel app | 2027-01-02 |
| D2 | Evidence tags mandatory in all technical docs | 2027-01-02 |
| D3 | No KPI definition is adopted from code reading alone; inconsistencies are logged for owner resolution | 2027-01-02 |
| D4 | Only documents required by the current session are created — no placeholders | 2027-01-02 |
| D5 | Session 1.2 split into part A (repository) and part B (live); complete only after reconciliation | 2027-01-02 |
| D6 | Schema catalog generation is scripted and vendored so live and repository catalogs are produced with the same tooling | 2027-01-02 |
| D7 | The AI never connects to production in Phase 1; live metadata is captured by the owner with read-only scripts | 2027-01-02 |
| D8 | Counts from the committed snapshot may be cited; values never | 2027-01-02 |
| D9 | Where live and repository disagree, the live database is authoritative for Phase 2 and the discrepancy is recorded for the owner | 2027-01-02 |
| D10 | The raw inspection dump stays outside Git; reproducible derived documents are the published artifacts | 2027-01-02 |
| D11 | The BI connection must `SET LOCAL app.is_admin = false` + `app.branch_id` per transaction from the authenticated user's context — never rely on database defaults | 2027-01-02 |

## Production safety log

| Date | Action touching production | Approval |
|---|---|---|
| 2027-01-02 | None (Session 1.1, repository-only) | — |
| 2027-01-02 | None (Session 1.2 part A, repository-only) | — |
| 2027-01-02 | Read-only catalog inspection executed **by the owner** as `postgres` with `default_transaction_read_only = on` and `application_name = ai-bi-readonly-inspection`; AI processed the output offline | owner-run (Q3) |

## Commit history (AI BI)

| Commit | Session | Message |
|---|---|---|
| `6ae4829` | 1.1 | `docs(ai-bi): add project vision, roadmap, status and Session 1.1 repository discovery` |
| `6872cf0` | 1.1 | `docs(ai-bi): record Session 1.1 commit hash in status and session log` |
| `f3073dc` | 1.2A | `docs(ai-bi): Session 1.2 part A — repository-derived database catalog, relationships and read-only inspection scripts` |
| `e146e30` | 1.2A | `docs(ai-bi): record 1.2A push, start Session 1.3 per owner, carry part B (U1–U17) forward` |
| `864d51f` | 1.2B | `docs(ai-bi): Session 1.2 part B — live inspection reconciliation, production schema catalog, U1–U17 closed` |
| *(this commit)* | 1.2B | `docs(ai-bi): record Session 1.2 part B commit hash; Session 1.2 complete` |
