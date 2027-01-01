# Session 1.2 — Database Architecture Discovery

| | |
|---|---|
| **Session ID** | 1.2 (Phase 1 — Existing System Discovery and Architecture Audit) |
| **Date** | 2027-01-02 |
| **Repository / commit examined** | `sajidchowdhury/remotecenter-erp` · `main` @ `d92b5cf` (part A) → deployed `e146e30` (part B) |
| **Status** | **Complete** — part A (repository-derived, `f3073dc`) and part B (live reconciliation, this commit). |
| **Primary deliverables** | `DATABASE/DATABASE_OVERVIEW.md`, `DATABASE_SCHEMA.md`, `DATABASE_RELATIONSHIPS.md`, `SCHEMA_CATALOG_REPO_BASELINE.md`, `ELOQUENT_RELATIONSHIPS_REPO.md` (part A) · `SCHEMA_CATALOG_PRODUCTION.md`, `LIVE_VS_REPO_RECONCILIATION.md`, `scripts/extract/parse_catalog.py`, `reconcile_live.py` (part B) |

---

## 1. Session objective

Verify the PostgreSQL connectivity configuration without exposing credentials; inspect schemas, tables, columns, primary keys, foreign keys, indexes, views and database functions; identify relationships implemented in application code.

**Constraint discovered at the start:** the AI sandbox has no route to the production database (and should not). The session was therefore split: **part A** — build the complete schema/relationship model from the repository (baseline SQL, migrations, models) with reproducible tooling; **part B** — the owner runs a read-only catalog script on the server, and the repository model is reconciled against the live database.

---

## 2. What was investigated

**Part A (repository):** `config/database.php`, `.env.example` keys (values redacted), `postgres/init/01-init-database.sql`; all 14 baseline SQL files parsed statement by statement; all 222 migration files indexed by operation; all 97 Eloquent models (360 relationship methods); the committed data snapshot (column lists and row counts only).

**Part B (live, 2027-01-01 21:41 UTC):** the owner ran `scripts/01_readonly_catalog_inspection.sql` and `02_optional_runtime_metadata.sql` as `postgres` on the production server (PostgreSQL 16.15, `transaction_read_only = on`), plus `php artisan migrate:status` and `git rev-parse HEAD`. The 12,270-line / 3.9 MB output (32 sections, schema metadata only) was parsed and reconciled against the part-A model with `scripts/extract/parse_catalog.py` and `reconcile_live.py`. The raw output is **not** committed (it contains server-level detail); the derived documents are.

---

## 3. Commands and tools used

**Part A** — four pure-Python (stdlib) parsers, vendored to `DATABASE/scripts/extract/`: `extract_schema.py` (102 tables, 71 children, 338 indexes, 14 views/MVs, 21 functions, 36 triggers, 196 policies), `index_migrations.py` (222 migrations, 2,524 raw statements), `extract_eloquent.py` (97 models, 360 relations), `render_schema_md.py`. Reproduction check: both catalogs regenerate byte-identically.

**Part B** — `parse_catalog.py` splits the psql "aligned" dump into 32 sections and recovers rows despite multi-line cells (29/30 sections match the declared row count exactly; §14b function bodies are bounded by design). `reconcile_live.py` computes every U-item and diff below and renders `LIVE_VS_REPO_RECONCILIATION.md` + `SCHEMA_CATALOG_PRODUCTION.md`. Reproduction check with the vendored copies: both documents regenerate **byte-identically**. No PHP executed, no database connection from the sandbox, no package installed.

Mistakes made and corrected (recorded for honesty): (a) first parser pass counted only named FK constraints → "10 FKs" — corrected to 192 with inline `REFERENCES`; (b) a quadratic string-slice hung the parser on the 4,489-line snapshot file — fixed with a positional regex; (c) a return-type regex mis-escaped `\Relations\` → 0 relations — fixed by scanning method bodies; (d) the first catalog parser treated psql continuation lines (which still draw `|` borders) as new rows → 44 phantom policies — fixed by merging lines whose first cell is blank; (e) two parser artefacts (`if`, `so` from `CREATE TABLE IF NOT EXISTS`) were removed from the table diff.

---

## 4. Actual findings

### Part A (repository) — unchanged from `f3073dc`

| # | Finding | Level |
|---|---|---|
| F1 | Connectivity: `pgsql` default connection; all secrets from env; `search_path=public`, `sslmode=prefer`; second `mysql_archive` connection for the legacy app | Verified: repo |
| F2 | `rcerp_app` is the **database owner with `GRANT ALL ON SCHEMA public`** — not read-only; a migration forces `NOBYPASSRLS`; audit log has `REVOKE UPDATE, DELETE` | Verified: repo |
| F3 | Baseline schema: 102 tables, 7 partitioned parents, 71 monthly partition children (**2026 only** + `pre2026` + `default`), 10 MVs, 4 views, 21 functions, 36 triggers, 338 indexes, RLS on 41 tables / 196 policies | Verified: repo |
| F4 | Migrations partition ~21 more tables; pg_partman maintenance + `archive` schema + parquet export exist in code | Verified: repo |
| F5 | 192 declarative FK edges on 74 tables; no declarative FK into `sales_invoices`/`stock_transactions` in the baseline; children use trigger functions created by migrations | Verified: repo |
| F6 | 234 Eloquent `belongsTo` edges; 156 backed by a FK, 78 application-enforced only | Verified: repo |
| F7 | `stock_transactions.reference_type/reference_id` is a polymorphic link to 14 source document types with no FK | Verified: repo |
| F8 | Partial indexes encode business definitions: "open invoice" = `status='confirmed' AND is_reversed=false AND due_amount>0` | Verified: repo |
| F9–F14 | Status vocabularies; `due_amount` becomes generated; GUC rationale; CTE reports are PG functions; snapshot scale indicators; extensions referenced | Verified: repo |

### Part B (live) — new in this session

| # | Finding | Level |
|---|---|---|
| F15 | **U1 — Production is exactly the repository.** Deployed commit `e146e30` (= `origin/main`); **222/222 migrations ran** in 8 batches, 0 pending, none missing, none extra. Server up since 2026-08-20 13:37 UTC. | **Verified: live** |
| F16 | **U15 — `pg_cron` and `pg_partman` are NOT installed.** Extensions: `btree_gist`, `pg_trgm`, `pgcrypto`, `plpgsql`. The migrations that schedule pg_cron jobs and partman maintenance are marked "Ran" but their extension-dependent parts did not take effect. In-database jobs (stale-draft cancel, notification purge, `vacuum_analyze_high_write_tables`, stock-take reminders, ABC refresh) are **not running**; only the Laravel scheduler can be running them. | **Verified: live** |
| F17 | **U3 — RLS live: 70 tables, 325 policies** (41 + 29 added by migrations; none removed). All `FORCE`d except **`shadow_demand_comparisons`** (enabled, not forced → the owning role bypasses it). Policy shapes: 208 `admin OR branch_id`, 37 admin-only, 69 `admin OR EXISTS/other`, 11 other. 28 RLS tables have no `branch_id` column. | **Verified: live** |
| F18 | **U3 — The database default is the opposite of the repository's intent.** `pg_db_role_setting`: database `rcerp`, all roles → `app.branch_id=0, app.is_admin=true`. The repo deliberately does *not* set defaults and documents "deny by default" (`2025_01_20_000007_…:50-61`). Live, **every direct connection is admin** unless it explicitly sets the GUCs. No parameter ACLs exist, so any role can `SET app.*`. | **Verified: live** |
| F19 | **U4 — 25 partitioned parents**, all with a `DEFAULT` partition. Only `journal_entries`/`journal_lines` have 2027 partitions (Jan–Jun 2027). `sales_invoices` and `stock_transactions` have **2025** months + default (no 2026 partitions); the other 21 have 2026 months + `pre2026` + default. **All 2026/2027 rows outside those ranges land in `_default`.** No `archive` schema → nothing has been detached/archived. | **Verified: live** |
| F20 | **U5 — `branch_id` absence confirmed on core tables:** `products` (+ categories, groups, UOM), all item/dispatch tables, `invoice_payment_allocations`, `stock_transactions`, `warehouse_stock`, `warehouse_transfers(+items)`, `damage_invoice_items`, `branch_demands`(+items), `journal_lines`, `users`, `branches`. 22 core tables are RLS-protected. | **Verified: live** |
| F21 | **U6 — Trigger-enforced relationships, live:** 23 **constraint triggers** — 7 into `sales_invoices` (`trg_fk_sii_si`, `trg_fk_sid_si`, `trg_fk_sdis_si`, `trg_fk_sc_si`, `trg_fk_ipa_si`, `trg_fk_ce_si`, `trg_fk_sr_si` → `fn_fk_si_check`/`fn_fk_ce_si_check`), the self-reversal FK on `stock_transactions` (`trg_st_reversal_fk` → `fn_st_reversal_fk_check`), 12 ON DELETE CASCADE emulations on `journal_entries`, 1 over-allocation guard. In addition ~80 regular `fn_trg_*_je_fk` / `*_je_cascade` triggers enforce links into partitioned `journal_entries`/`journal_lines` from ~25 tables. **One declarative FK into a partitioned table exists live:** `stock_adjustment_items (stock_transaction_id, stock_transaction_date) → stock_transactions` (`sai_stock_tx_fk`, composite, includes the partition key) — the baseline comment "not possible in PG 12–17" is outdated. | **Verified: live** |
| F22 | **U17 — Declarative FKs live: 244 edges on 95 tables** (baseline 192/74). **Lost vs baseline:** `customer_ledger.fk_cl_customer`, `employee_ledger.fk_el_employee`, `supplier_ledger.fk_sl_supplier` — the three sub-ledgers have **no FK to their party** live (application-enforced only). `money_transfers.fk_mt_from_bank/to_bank` were replaced by equivalently named new FKs (not lost). **Duplicate FK:** `sales_invoices.salesman_id` carries two identical constraints to `employees`. | **Verified: live** |
| F23 | **U7 — Functions live:** 167 owned by `rcerp_app` (21 baseline all present); the 4 CTE report functions exist (`rcerp_ar_aging_cte`, `rcerp_general_ledger_cte`, `rcerp_gross_margin_cte`, `rcerp_today_summary`); one `SECURITY DEFINER` function (`fn_financial_audit_trigger`); 242 triggers, none disabled. | **Verified: live** |
| F24 | **U8 — `rcerp_app` live:** `NOSUPERUSER`, `NOBYPASSRLS`, `LOGIN`; owner of all 129 tables; `SELECT/INSERT/UPDATE/DELETE/TRUNCATE/REFERENCES/TRIGGER` on 501 objects; the only grantee; **no default privileges** (a future BI role must be re-granted after every migration that creates tables). **No read-only role exists.** The cluster hosts 6 other application roles (names withheld); `max_connections = 100`, 24 in use at inspection. | **Verified: live** |
| F25 | **U12 — `mv_stock_valuation`** ≡ `warehouse_stock ⋈ products ⋈ warehouses ⋈ branches WHERE qty > 0`, `stock_value = qty × avg_cost` — verified from the live definition; it equals `SUM(warehouse_stock.stock_value)` for positive-stock rows at refresh time. | **Verified: live** |
| F26 | **U13 — `sales_invoices.id` and `stock_transactions.id` are `GENERATED ALWAYS AS IDENTITY` on the partitioned parent** (`sales_invoices_id_seq`, `stock_transactions_id_seq` owned by the parent) → one sequence → **unique across partitions**; the PK remains composite `(id, date)`. | **Verified: live** |
| F27 | **U14 — Production holds almost no transaction data.** `pg_stat_all_tables` (cumulative since 2026-08-20): `customers` 2,448 · `suppliers` 107 · `employees` 146 · `users` 136 · `warehouses` 22 · `branches` **4** · `products` **5** · `product_categories` 3 · `product_groups` 0 · `product_uom_conversions` 0 · `sales_invoice_items` **8** live (11 inserted, 3 deleted) · `sales_invoice_dispatches` 8 · `customer_payments` 2 · `invoice_payment_allocations` 0 · `sales_draft_carts` 11 · `purchase_orders` 1 · `branch_demands` 3 · `stock_take_sessions` 1 · `warehouse_stock` 2 · `sales_challans` 0 · `sales_returns` 0. Inference: at most 8 invoices have ever been created. Partitioned parents report 0 (counters live on children, which §17 does not list — residual gap). | **Verified: live** (counters) · inference flagged |
| F28 | **U16 — Partition-migration variants:** both `partition_transaction_headers_low_fk` and `…_multi_fk` ran (batch 4). Live shape: 14 transaction headers partitioned **with** outgoing FKs (deferrable); sub-ledgers partitioned with the party FK dropped; GL links converted to cascade triggers. The partitioning GUCs from `2026_08_15_000005_set_partitioning_gucs` (`enable_partitionwise_join/aggregate`, `max_locks_per_transaction`) are **not in effect** (live: `off`, `off`, 64; source `default`). | **Verified: live** |
| F29 | **Vocabularies (live CHECK constraints):** `sales_invoices.status` ∈ draft/confirmed/cancelled/reversed · `payment_mode` (invoices, payments) ∈ cash/bank/mobile_banking/cheque/adjustment · `sales_returns.status` ∈ created/confirmed/reversed · `stock_transactions.reference_type` = the 14 values of the model constant (confirmed) · `stock_adjustments.status` ∈ draft/submitted/approved/confirmed/cancelled/rejected, `adjustment_category` ∈ opening_balance/data_migration/uom_correction/post_conversion_fix/legacy_cleanup/reconciliation_variance/other · `damage_invoices.status` same six, `damage_type` ∈ real_damage/missing/theft/quality_reject/customer_return/other · `warehouse_transfers`, `purchase_receives`, `purchase_returns` status ∈ draft/confirmed/cancelled. **Planner vocabularies** (§18b): `customers.balance_type` = {debit} only; `suppliers.balance_type` = {credit}; `employees.role` = {user} for 99.3 %; ledger `account_type` distribution. No planner statistics exist for any transactional table (never analysed — too few rows). | **Verified: live** |
| F30 | **Views/MVs live:** 14 materialized views (10 baseline + 4 `*_balance_check`), all populated, 16–80 kB each; 12 views (4 baseline + 8 added: `v_today_summary`, `v_ar_aging_today`, `v_missing_future_partitions`, `v_default_partition_check`, `v_partition_sizes`, `v_partition_vacuum_stats`, `v_catalog_bloat`, `v_unreconciled_bank_entries`). MV refresh cadence is not determinable from catalogs. | **Verified: live** |
| F31 | **Schema drift is fully explained.** 11 live tables absent from the baseline SQL (commission ×5, `damage_attachments`, `partition_exports`, `partition_health_alerts`, `partition_performance_measurements`, `reconciliation_snapshots`, Laravel `migrations`) — all created by migrations; 1 baseline table dropped intentionally (`customer_payment_settlements`). 54 tables differ at column level; every live-only core column is attributable to a migration (`fiscal_year_id` everywhere, soft deletes, HR fields, price classification, …). Only structural difference: live `budgets` lacks `cancel_reason/cancelled_at/cancelled_by` (the migration-created definition won). Type differences: `integer → bigint/smallint` on migration-created tables; `money_transfers.transfer_code` widened to 50. | **Verified: live** |
| F32 | **Indexes live:** 674 on non-partition relations (baseline 338). Core: `sales_invoices` 18 (5 partial), `customer_payments` 14 (4 partial), `stock_transactions` 11 (2 partial), `customer_ledger` 11 (BRIN + btree). | **Verified: live** |
| F33 | **Server settings relevant to BI:** `shared_buffers` 1 GB, `effective_cache_size` 2 GB, `work_mem` 16 MB, `random_page_cost` 1.1, `jit` on, `max_connections` 100, `idle_in_transaction_session_timeout` 120 s, timezone `Etc/UTC`, `search_path "$user", public`. No `rcerp_app` backend existed at inspection time → the LISTEN/NOTIFY worker was **not observed** running (needs `supervisorctl status`). | **Verified: live** (observation) |

---

## 5. Files and modules inspected

**Part A:** read in full — `config/database.php`, `postgres/init/01-init-database.sql`, RLS migration `:40-70`, partitioning-GUC migration; parsed wholesale — `database/sql/**`, `database/migrations/**`, `app/Models/**`; snapshot header and column lists only.

**Part B:** owner-run output `rcerp_catalog_2027-01-02.txt` (all 32 sections), `rcerp_migrations_2027-01-02.txt`, `rcerp_git_commit.txt`. Repository side re-read: `2025_01_20_000007_add_rls_branch_isolation.php:44-61` (GUC rationale), table lists of the soft-delete and fiscal-year migrations, `2026_10_17_000004`, `2026_10_18_000007/8`, `2025_01_20_000000` (column attribution).

---

## 6. Important business rules discovered

Recorded as **evidence for Sessions 1.3–1.5, not adopted definitions**:

- "Open invoice" predicate is enforced by two partial indexes live: `status = 'confirmed' AND is_reversed = false AND due_amount > 0` (`idx_si_open_invoice`, `idx_si_open_by_branch`). `due_amount` is a `STORED` generated column `(total_amount - paid_amount)` at position 40 (the original plain column was dropped).
- Stock leaves the warehouse at **challan** (`reference_type='sales_challan'`), not at invoice; the 14 reference types are confirmed by the live CHECK.
- Reversals everywhere are new rows + `is_reversed` flags; `sales_invoices` carries both `status='reversed'` and `is_reversed`.
- Payment ↔ invoice is M:N through `invoice_payment_allocations` with a constraint trigger `trg_ipa_no_overallocation`; the table is empty in production.
- Sub-ledger → party integrity (`customer_ledger.customer_id`, `supplier_ledger.supplier_id`, `employee_ledger.employee_id`) is **application-enforced only** live; BI joins must be LEFT JOINs with orphan reporting.
- All customers are `balance_type = debit`, all suppliers `credit` (planner vocabulary).
- Inter-branch movement writes stock rows with 4 demand reference types and two journal entries each — confirmed structurally.

---

## 7. Decisions made

- **D5** — Session 1.2 split into part A (repository) and part B (live); complete only after reconciliation — **satisfied**.
- **D6** — Catalog generation is scripted and vendored — extended in part B with `parse_catalog.py` and `reconcile_live.py`.
- **D7** — The AI never connects to production in Phase 1; the owner ran the read-only scripts — **respected**.
- **D8** — Snapshot counts may be cited, values never — **respected**; the raw inspection output is likewise **not committed** (server-level detail); only derived schema metadata is.
- **D9** *(new)* — Where live and repository disagree, the **live database is authoritative** for Phase 2 (schema metadata, relationships, RLS) and the discrepancy is recorded for the owner rather than "fixed" in documentation.
- **D10** *(new)* — The raw inspection dump stays outside Git; `SCHEMA_CATALOG_PRODUCTION.md` + `LIVE_VS_REPO_RECONCILIATION.md` are the published artifacts (both reproducible from the dump with the vendored scripts).

---

## 8. Unknown information — resolution of U1–U17

| # | Unknown | Resolution | Level |
|---|---|---|---|
| U1 | Deployed commit & migrations | `e146e30`; 222/222 ran; 0 pending | Closed |
| U2 | Deployment path on the server | **Still open** — the output files do not include the path (owner to confirm; three candidates) | Open |
| U3 | Live RLS / GUC state | 70 tables, 325 policies, all forced but one; **DB default `app.is_admin=true`**; no parameter ACLs | Closed |
| U4 | Partitions, 2027 coverage, archive | 25 parents, all with default; 2027 partitions only on GL tables; no archive schema | Closed |
| U5 | `branch_id` presence | Confirmed (F20) | Closed |
| U6 | Trigger-FK functions live | 23 constraint triggers + ~80 `je_fk`/`je_cascade` triggers; functions named (F21) | Closed |
| U7 | Function set live | 167 app-owned; all baseline functions present | Closed |
| U8 | `rcerp_app` privileges | Owner, full DML, NOBYPASSRLS; no read-only role exists | Closed |
| U9 | Fiscal configuration | Structure present (`fiscal_years` 1 row, `fiscal_periods` 12); **values not captured** (data, not schema) → Session 1.3 / owner | Partial |
| U10 | `debugRC` design docs access | Owner decision | Open |
| U11 | UOM basis of `sales_invoice_items.qty` | Code question → Session 1.4 | Open |
| U12 | `mv_stock_valuation` vs `warehouse_stock` | Equal by definition for `qty > 0` (F25) | Closed |
| U13 | `sales_invoices.id` unique across partitions | Identity on parent → unique (F26) | Closed |
| U14 | Transactional volumes | Pilot-scale: ≤ 8 invoices, 2 payments, 5 products (F27) | Closed |
| U15 | pg_cron / pg_partman installed | **Neither installed** (F16) | Closed |
| U16 | Which partition-migration variants ran | Both; GUC changes not in effect (F28) | Closed |
| U17 | Outgoing FKs lost by partition conversion | Three sub-ledger party FKs (F22) | Closed |

**New unknowns created by part B (carried forward):**

| # | Unknown | Resolve in |
|---|---|---|
| U18 | Is the LISTEN/NOTIFY worker (`listen-notify:worker`) and the Laravel cron actually running? (no `rcerp_app` backend observed; pg_cron jobs absent) | Owner: `supervisorctl status`, `crontab -l` |
| U19 | MV refresh cadence live (`mv_refresh_log` latest timestamps) | Owner: one `SELECT max(refreshed_at) FROM mv_refresh_log` |
| U20 | Why production has 5 products / 4 branches while the committed snapshot has 1,230 / 5 — is the ERP in pilot use, with real operations still on the legacy system? | **Owner — strategic** |
| U21 | Partitioned-table row counts (children not in §17) | Inference from item counters (≤ 8 invoices); optional 1-line query |
| U22 | Fiscal-year start month and period-close semantics (values) | Session 1.3 |
| U23 | Clean-up decisions: duplicate FK on `sales_invoices.salesman_id`; `shadow_demand_comparisons` not FORCE RLS; 2027 partitions missing on 23 tables; partitioning GUCs not applied | Owner |

---

## 9. Security considerations

1. **Public repository + committed data snapshot** (unchanged from part A; owner decision pending — `PROJECT_STATUS.md` Q8). Nothing from the snapshot or from the raw inspection dump is in any AI BI document.
2. **GitHub tokens pasted in chat** — two so far; revoke both (Q9). The part-B push used the second token in memory only; verified absent from `.git/config`, `FETCH_HEAD`, logs and all documents.
3. **New — RLS default inverted in production (F18).** Any direct connection to `rcerp` (psql, pgAdmin, a future BI role, a compromised app box) sees **all branches** by default. This contradicts the repository's documented design and was set outside version control. **Decision for the owner:** (a) keep it and document it as an operational exception, or (b) restore deny-by-default (`ALTER DATABASE rcerp RESET app.is_admin` / `RESET app.branch_id`) and make console commands set `app.is_admin = true` explicitly where intended (the codebase already does this in `DbRestoreBasic`, `CustomersDiagnose`). Option (b) is the safer posture; it is a production change and needs approval. **Either way, the BI service must `SET LOCAL app.is_admin = false` and `SET LOCAL app.branch_id = <user branch>` at the start of every analytical transaction — it can never rely on the default.**
4. **New — one table's RLS is not forced** (`shadow_demand_comparisons`), so the owning application role bypasses it. Low impact (shadow-mode comparison data), but it should be `FORCE`d for consistency.
5. **New — three sub-ledger party FKs are absent** (`customer_ledger`, `supplier_ledger`, `employee_ledger`). Not a vulnerability, but orphan rows are possible; BI must not assume referential integrity on those joins.
6. **New — shared cluster.** The PostgreSQL instance hosts six other application roles; `max_connections` is 100 with 24 in use. A BI pool must stay small (≤ 3) and set `statement_timeout`.
7. **Design input for the BI role (updated from part A):** `NOBYPASSRLS`; `GRANT SELECT` only; **explicit `REVOKE EXECUTE` on all functions** (one is `SECURITY DEFINER`); **`ALTER DEFAULT PRIVILEGES` is mandatory** because none exist (F24); `CONNECTION LIMIT 3`; `SET default_transaction_read_only = on`; and per-transaction `SET LOCAL app.is_admin = false` (F18). Creation remains a separate approval item.

---

## 10. Validation performed

| Check | Result |
|---|---|
| Parser coverage (part B) | 29/30 sections parse to exactly the declared row count; §14b bounded by design |
| Reproducibility (part B) | vendored `parse_catalog.py` + `reconcile_live.py` regenerate both documents byte-identically |
| Cross-checks (part B) | policies 325 = §12 row count; RLS tables 70 = §12b; FKs 244 = §10a `contype='f'`; constraint triggers 23; migrations 222 = repo files = ran |
| Column-level reconciliation | 54 tables differ; every live-only core column attributed to a migration (0 unattributed); 1 structural difference (`budgets`) explained |
| Sensitive-data scan of published artifacts | no e-mails, IPs, hostnames, tokens, phone numbers, data rows; other applications' role names withheld; raw dump not committed |
| Inspection safety | output header confirms `transaction_read_only = on`, `application_name = ai-bi-readonly-inspection`, superuser `postgres`, `statement_timeout 30 s` |
| Not validated | anything requiring row data (volumes of partitioned tables, MV cadence, worker status) — listed as U18–U21 |

---

## 11. Git commit reference

- **Part A:** `f3073dc` (pushed 2027-01-02).
- **Part B:** this commit — `docs(ai-bi): Session 1.2 part B — live inspection reconciliation, production schema catalog, U1–U17 closed`. Hash recorded in `PROJECT_STATUS.md` by the follow-up status commit.

---

## 12. Next steps

**Session 1.3 — Sales Module Discovery (starting).** The live evidence sharpens its starting points: the four `status` values and the `is_*` workflow flags; the "open invoice" predicate; `invoice_payment_allocations` + `trg_ipa_no_overallocation`; `customer_ledger` running balance (now known to have no FK to customers); `rcerp_gross_margin_cte`; and the duplicate `salesman_id` FK. Trace `SalesInvoiceService`, `SalesChallanService`, `SalesReturnService`, `CustomerPaymentService` to fix the canonical "sale" definition with the owner.

**Owner actions (non-blocking for 1.3):** decide F18 (GUC default), Q8 (public repo), Q9 (tokens); confirm U2 (deploy path); run `supervisorctl status` + `crontab -l` (U18); answer U20 (is the ERP in pilot use?).

---

## 13. Items requiring owner approval / input

1. ~~Approve part A for commit~~ — resolved (`f3073dc`).
2. ~~Run part B and share the output~~ — resolved (received 2027-01-02; reconciled).
3. **Approve part B documentation** (committed on the standing instruction to reconcile, close U1–U17 and push).
4. **Decide F18** — keep or revert the `app.is_admin=true` database default.
5. **Answer U20** — production data volume vs the programme's expectations (see `PROJECT_STATUS.md` Q10).
6. Remediation decisions: Q8 (public repository / snapshot), Q9 (revoke tokens), U23 (schema hygiene list).
