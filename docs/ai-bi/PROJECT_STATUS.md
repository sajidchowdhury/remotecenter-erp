# Project Status

**Last updated:** 2027-01-02 (Session 1.3 investigation complete — **draft pushed, awaiting owner review and decisions Q14–Q17**; next: Session 1.4)
**Current phase:** 1 — Existing System Discovery and Architecture Audit
**Next session:** 1.4 — Inventory Module Discovery (after 1.3 review), or incorporate 1.3 feedback first

## Session tracker

| Session | Title | Status | Commit | Date |
|---|---|---|---|---|
| 1.1 | Repository and Application Discovery | **Complete — approved, pushed to `main`** | `6ae4829` | 2027-01-02 |
| 1.2 | Database Architecture Discovery | **Complete** — part A (repository catalog) + part B (live reconciliation, U1–U17 resolved, production catalog) | `f3073dc` (A) + `864d51f` (B) | 2027-01-02 |
| 1.3 | Sales Module Discovery | **Investigation complete — DRAFT pushed, awaiting owner review (Q14–Q17).** Marked complete on approval. | *(this commit)* | 2027-01-02 |
| 1.4 | Inventory Module Discovery | Not started | — | — |
| 1.5 | Existing Business Logic Documentation | Not started | — | — |

> **Record of owner instructions (2027-01-02):** (1) "push all updates; reconcile live vs repo, close U1–U17, and mark 1.2 complete and starting 1.3" — reconciliation was deferred until the live output arrived; (2) owner uploaded the three inspection files and said "ok start next phase" — part B reconciled on the standing instruction, 1.2 marked complete, 1.3 started; (3) 1.3 is pushed as a labelled draft to preserve progress, not as an approved session.

## Completed in Session 1.3 (draft)

- Sales transaction lifecycle traced end-to-end with evidence: finalize creates a **`draft`** that already posts revenue GL + AR; `confirmed` = godown prepared; **`reversed` is never written**; delivery = `is_challan_issued`; COGS = warehouse moving-average cost at challan issue; returns never touch the invoice header; payments allocated manually with `transaction_type` as the axis.
- U11 closed (no UOM conversion in sales); `due_amount` confirmed as a live STORED column.
- The ERP's own reports use **13 different filter combinations** for "a sale"; "sales this month" has six answers; returns never net against revenue; **seven probable defects** in existing reports recorded as hypotheses with one-line checks (not fixed — D13).
- Open decisions for the owner: canonical sale definition (Q14), returns netting (Q15), ground-truth report (Q16), defect handling (Q17).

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
| Q14 | **Canonical "sale" definition(s)** per KPI family — billed (`draft`+`confirmed`, GL agrees), delivered (`is_challan_issued`), net of confirmed returns? Do drafts count in management reporting? | Phase 2 KPI catalogue; 1.3 approval | **Open — decision** |
| Q15 | **Returns**: net them at invoice level (no existing report does)? Is invoice `due_amount` ignoring returns a defect? | KPI definitions | **Open — decision** |
| Q16 | **Ground truth** for "total sales": dashboard (per user), `today_summary` (incl. drafts), Customer Performance, Date Wise report (unfiltered), or the GL? | KPI reconciliation | **Open — decision** |
| Q17 | **Probable ERP defects** found while cataloguing KPIs (period growth always 0, churn always "Low", unparenthesised `OR`, binding mismatches, funnel KPIs ignoring the period) — confirm with the one-line checks and decide whether to file as application issues (not fixed in this programme, D13) | Owner action | Open |
| U22 | Fiscal-year start month and period-close semantics | 1.5 / Phase 2 | Open |

## Technical unknowns carried forward

U1–U17 from 1.1/1.2A: **closed** except U2 (deploy path), U9 (fiscal values → U22), U10 (`debugRC` docs), **U11 (closed in 1.3 — no UOM conversion in sales)**. **New from part B:** U18 worker/scheduler status · U19 MV refresh cadence · U20 pilot vs live operations (= Q11) · U21 partitioned-table row counts · U22 fiscal-year semantics · U23 schema hygiene list (= Q12). **New from 1.3:** U24 migrated-row states (`reversed`/`deleted_at`) · U25 split invoice lines in real data · U26 meaning of `customer_payments.discount_amount`. Full tables: `SESSIONS/SESSION_001_2_…` §8, `SESSIONS/SESSION_001_3_…` §8.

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
| D12 | Existing ERP reports are a menu of candidate KPI definitions, not ground truth; each KPI is derived from transaction semantics and reconciled against the report the owner names as authoritative (Q16) | 2027-01-02 |
| D13 | Defects found in the ERP's own reports are recorded, not fixed, in this programme (application change → owner approval) | 2027-01-02 |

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
| `53ea60b` | 1.2B | `docs(ai-bi): record Session 1.2 part B commit hash; Session 1.2 complete` |
| *(this commit)* | 1.3 | `docs(ai-bi): Session 1.3 draft — sales data model, lifecycle, KPI filter catalogue (pending owner review)` — hash recorded in the next status update |
