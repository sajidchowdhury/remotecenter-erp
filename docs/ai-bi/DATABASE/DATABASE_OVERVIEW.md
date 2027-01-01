# Database Overview — Remote Center ERP (PostgreSQL)

| | |
|---|---|
| **Document** | `DATABASE/DATABASE_OVERVIEW.md` |
| **Phase / Session** | Phase 1 — Session 1.2 (Database Architecture Discovery) |
| **Date** | 2027-01-02 |
| **Commit examined** | `main` @ `d92b5cf` (part A) → deployed `e146e30` (part B, live) |
| **Status** | **Complete** — Part A (repository-derived) + Part B (live inspection reconciled 2027-01-02). Live facts in the amendments block below; full evidence in `LIVE_VS_REPO_RECONCILIATION.md`; live column-level catalog in `SCHEMA_CATALOG_PRODUCTION.md`. |

Evidence tags: **[Verified: repo]** read from the repository · **[Verified: live]** read from the owner-run read-only inspection (2027-01-01 21:41 UTC, PostgreSQL 16.15) · **[Hypothesis]** inferred · **[Unknown]** needs more evidence · **[Decision]** needs owner approval.

> **Amendments from Part B — live inspection (2027-01-02).** The sections below keep the part-A text so the record of what the repository said stays visible; where the live database disagrees, **the live database is authoritative** (decision D9).
>
> | § | Part A said (repository) | Live database says | Level |
> |---|---|---|---|
> | §1 | Actual host/version unknown | PostgreSQL **16.15** (Ubuntu 22.04), up since 2026-08-20; `shared_buffers` 1 GB, `effective_cache_size` 2 GB, `work_mem` 16 MB, `max_connections` 100 (24 in use; the cluster is shared with six other application roles); timezone `Etc/UTC`; `search_path "$user", public` | Verified: live |
> | §2 | `archive`, `partman`, `cron` schemas hypothesised | **Only `public` exists** (489 relations incl. children: 104 tables, 25 partitioned parents, 14 MVs, 12 views, 122 sequences). Nothing has been archived. | Verified: live |
> | §3 | pg_cron / pg_partman "Unknown" | **Neither is installed.** Extensions: `btree_gist`, `pg_trgm`, `pgcrypto`, `plpgsql`. All in-database scheduled jobs are therefore inert; only the Laravel scheduler can run them. | Verified: live |
> | §4 | `rcerp_app` owner, live privileges unknown | Confirmed: `NOSUPERUSER`, `NOBYPASSRLS`, `LOGIN`; owner of all 129 tables; full DML on 501 objects; sole grantee; **no default ACLs**; **no read-only role exists**. | Verified: live |
> | §5 | ~28 partitioned expected; 2027 coverage unknown | **25 partitioned parents**, all with `DEFAULT`. 2027 partitions exist **only** for `journal_entries`/`journal_lines` (Jan–Jun 2027). `sales_invoices`/`stock_transactions` have 2025 months + default; the rest 2026 + `pre2026` + default. 2026/2027 rows outside those ranges land in `_default`. Partitioning GUCs from the migration are **not in effect** (`partitionwise_join/aggregate = off`, `max_locks_per_transaction = 64`). | Verified: live |
> | §6 | RLS 41 + "live count > 41"; deny-by-default by absence | **70 tables, 325 policies**; all `FORCE`d except `shadow_demand_comparisons`. **The database carries a default `app.branch_id=0, app.is_admin=true` for all roles** — set outside version control — so a direct connection is *admin*, not denied. No parameter ACLs. | Verified: live |
> | §7 | 10 MVs / 4 views / 21 functions / 36 triggers (repo) | Live: **14 MVs** (all populated, 16–80 kB), **12 views** (+8 partition-health/summary views), **167 functions** owned by `rcerp_app` (one `SECURITY DEFINER`: `fn_financial_audit_trigger`), **242 triggers** (none disabled). | Verified: live |
> | §8 | Snapshot counts (1,230 products, 5 branches); transactional volumes unknown | Live counters (cumulative since 2026-08-20): `customers` 2,448, `suppliers` 107, `employees` 146, `users` 136, `warehouses` 22, **`branches` 4, `products` 5**, `product_groups` 0, `product_uom_conversions` 0, **`sales_invoice_items` 8** (11 ins / 3 del), `sales_invoice_dispatches` 8, **`customer_payments` 2**, `invoice_payment_allocations` 0, `sales_draft_carts` 11, `purchase_orders` 1, `branch_demands` 3, `stock_take_sessions` 1, `warehouse_stock` 2, `sales_challans` 0, `sales_returns` 0. **The production database holds master data plus a handful of transactions — pilot scale.** | Verified: live |
>
> **Consequences for the AI BI design (supersede the part-A text where they differ):**
> 1. The BI connection must issue `SET LOCAL app.is_admin = false` and `SET LOCAL app.branch_id = <authenticated user's branch>` inside every analytical transaction; it can never rely on a deny-by-default. (§6, §11)
> 2. The BI role needs `ALTER DEFAULT PRIVILEGES … GRANT SELECT` because none exist — otherwise every new table from a migration is invisible to it. (§4.1)
> 3. Three sub-ledger FKs do not exist live (`customer_ledger → customers`, `supplier_ledger → suppliers`, `employee_ledger → employees`): analytical joins on them must be `LEFT JOIN` + orphan reporting. (→ `DATABASE_RELATIONSHIPS.md` §5)
> 4. Partition pruning still works via the `DEFAULT` partition, but 2027 data for 23 tables currently lives in `_default`; the SQL layer must not assume named 2027 partitions. (§5)
> 5. KPI validation cannot rely on production volumes in Phase 2–4; a representative dataset (legacy export or synthetic) is needed — owner decision (`PROJECT_STATUS.md` Q10). (§8)

> **Nothing in the part-A sections was read from the production database.** The AI sandbox has no route to production. Everything marked *repo* comes from configuration files, the baseline SQL (`laravel/database/sql/`), migrations, and models. The live database is the only authority on what actually exists; Part B (`DATABASE/scripts/`) reconciles the two.

---

## 1. Identity and connectivity **[Verified: repo]**

| Item | Value | Source |
|---|---|---|
| Engine | PostgreSQL 16 (per deployment guide) | `README.md:21`, `deployment/DEPLOYMENT.md` |
| Default connection | `pgsql` (Laravel `pgsql` driver / PDO) | `config/database.php:5-23` |
| Database / user | from env: `DB_DATABASE` (default `rcerp`), `DB_USERNAME` (default `rcerp_app`); host/port/password from env only (`DB_HOST`, `DB_PORT` default `5432`, `DB_PASSWORD`, optional `DB_URL`) | `config/database.php:9-23` |
| Connection options | `charset utf8`, `search_path = public`, `sslmode = prefer`, `prefix_indexes = true` | `config/database.php:18-22` |
| Second connection | `mysql_archive` — legacy MySQL read-only archive (`rcerp_legacy`), used by `migrate:legacy-*` commands; optional container | `config/database.php:29-45` |
| Migration bookkeeping | table `migrations` | `config/database.php:49` |
| `.env` in Git | none; `.env.example` holds keys only (values were redacted before display and are not recorded here) | `git ls-files` |

What could **not** be verified from the repository: actual host, port, SSL enforcement, pooler presence, `max_connections`, server version actually running → Part B §00, §05b.

## 2. Schemas **[Verified: repo + Hypothesis]**

| Schema | Purpose | Evidence |
|---|---|---|
| `public` | All application tables, views, materialized views, functions | baseline SQL, models |
| `archive` | Target schema for detached/archived partitions (pg_partman retention) — **[Hypothesis: live]** | migration `2026_08_15_000004_schedule_partman_maintenance_and_create_archive_schema.php` (`CREATE SCHEMA IF NOT EXISTS archive`, `GRANT USAGE ON SCHEMA archive`) |
| `partman`, `cron` | Extension schemas if pg_partman / pg_cron are installed — **[Hypothesis: live]** | migrations reference `partman.run_maintenance`, `cron.schedule` |

## 3. Extensions **[Verified: repo; live set Unknown]**

| Extension | Referenced by | Purpose |
|---|---|---|
| `pgcrypto` | `CREATE EXTENSION` in baseline SQL | hashing (API tokens) |
| `pg_trgm` | `postgres/init/01-init-database.sql:25` | trigram matching for `ILIKE` |
| `pg_cron` | migrations `2025_01_20_000009_add_pg_cron_scheduled_jobs.php`, `2025_08_04_000001_phase12_pg_cron_stock_take_jobs.php` | in-database scheduled jobs (`cancel_stale_sales_drafts`, `purge_old_notifications`, `vacuum_analyze_high_write_tables`, stock-take jobs) |
| `pg_partman` | migrations `2026_08_15_000004_…`, `2026_08_25_000002_create_archival_procedures.php`, … | partition maintenance and retention |

Whether `pg_cron` and `pg_partman` are actually installed on production is **[Unknown]** — the init script does not create them. Part B `02_optional_runtime_metadata.sql` answers this.

## 4. Roles and privileges — intended state **[Verified: repo; live Unknown]**

| Fact | Source |
|---|---|
| `rcerp_app` is created as the **owner** of the database (`createdb -O rcerp_app rcerp`) and receives `GRANT ALL ON SCHEMA public TO rcerp_app` | `README.md:132-133`; `postgres/init/01-init-database.sql:22` |
| A migration forces `ALTER ROLE … NOBYPASSRLS` on application roles | `2026_10_22_000001_fix_fy_default_trigger_orphans.php` |
| `REVOKE UPDATE, DELETE ON financial_audit_log FROM PUBLIC / <role>` — audit log is append-only even for the app role | `2026_08_02_000001_partition_audit_log_tables.php`, `2026_08_15_000001_…` |
| `GRANT USAGE ON SCHEMA archive TO <role>` | `2026_08_15_000004_…` |
| A test database `rcerp_test` also grants `ALL` to `rcerp_app` | init script |

**Conclusion (verified from repo):** `rcerp_app` is a full-privilege schema owner. It is **not** read-only and must never be used by the AI BI service — confirming the master instruction's rule. The live privilege matrix (U8) is captured by Part B §02a, §04a–c.

### 4.1 Design inputs for a dedicated BI read-only role *(criteria only — creation is a separate approval item)*

| Property | Rationale |
|---|---|
| `LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS` | minimum privilege; `NOBYPASSRLS` keeps the BI subject to the same RLS as the application |
| `GRANT CONNECT ON DATABASE rcerp`, `GRANT USAGE ON SCHEMA public` (+ `archive` only if detached partitions must be queried) | no schema-wide write grants |
| `GRANT SELECT ON ALL TABLES IN SCHEMA public` + `ALTER DEFAULT PRIVILEGES … GRANT SELECT` (future tables/MVs) | read only; no `INSERT/UPDATE/DELETE/TRUNCATE/TRIGGER` |
| `REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA public FROM <bi_role>` (then allow none) | trigger functions and `refresh_all_report_views()` must not be callable by the BI connection |
| `ALTER ROLE <bi_role> SET statement_timeout = '15s'`, `SET lock_timeout = '3s'`, `SET default_transaction_read_only = on`, `CONNECTION LIMIT 3` | cost control enforced even if the service misbehaves |
| RLS interaction | policies read `current_setting('app.branch_id' / 'app.is_admin')`. **Live: the database default is `app.is_admin = true` for every role** (Part B), so the BI service must `SET LOCAL app.is_admin = false` and `SET LOCAL app.branch_id = <n>` at the start of every analytical transaction from the **authenticated ERP user's** branch/admin status — never from the question text, never relying on the default |
| Audit | `pgaudit` or application-side query log — **[Decision]** for Phase 7 |

## 5. Partitioning strategy **[Verified: repo; live partition inventory Unknown]**

| Source | Partitioned tables | Key |
|---|---|---|
| Baseline SQL (7) | `sales_invoices`, `stock_transactions`, `journal_posting_logs`, `financial_audit_log`, `user_audit_log`, `stock_take_audit_log`, `stock_adjustment_audit_log` | first two by business date (`invoice_date`, `transaction_date`); audit logs by `created_at` |
| Migrations "partition_transaction_headers" (14) | `customer_payments`, `damage_invoices`, `employee_transactions`, `manual_journals`, `money_transfers`, `other_expenses`, `other_incomes`, `purchase_receives`, `purchase_returns`, `sales_challans`, `sales_returns`, `stock_adjustments`, `supplier_payments`, `warehouse_transfers` | `2026_08_02_000004_partition_transaction_headers_low_fk.php`, `2026_08_20_000001_partition_transaction_headers_multi_fk.php` |
| Migrations sub-ledgers (5) | `customer_ledger`, `supplier_ledger`, `employee_ledger`, `cash_ledger`, `branch_ledger` | `2026_08_02_000002_partition_sub_ledger_tables.php` (`PARTITION BY RANGE (transaction_date)`) |
| Migrations GL (2) | `journal_entries`, `journal_lines` | `2026_08_22_000002/3` |
| Migration | `daily_warehouse_stock_summary` | `2026_08_02_000003` |

Properties observed in the baseline: monthly ranges; children named `<table>_YYYY_MM`, plus `<table>_pre2026` and `<table>_default`; **composite primary keys** `(id, <date>)` on `sales_invoices` and `stock_transactions` (and the audit logs); unique constraint includes the partition key (`sales_invoices_code_unique (invoice_code, invoice_date)`); BRIN indexes on the date columns; declarative FKs **from** children **to** partitioned parents are not possible in PG 12–17, so they are enforced by trigger functions (`fn_fk_si_check`, `fn_st_reversal_fk_check`, …) created in migrations.

**[Unknown — must be checked live]:**
- The baseline creates partitions for **2026 only** plus `pre2026` and `default`. Today is 2027-01-02. Whether pg_partman (or manual maintenance) has created 2027 monthly partitions, or whether new rows are landing in `_default`, is unknown. Part B §07a/b answers this.
- Which "low_fk" vs "multi_fk" variants actually executed on production (the migrations are conditional/idempotent).
- Which old partitions have been detached into `archive` (affects long-range trend questions).

**Implications for BI:** every query on a partitioned table must filter on the partition key to get pruning; joins to `sales_invoices`/`stock_transactions` should carry the date column; a "last 6 months" question touches ≤ 7 partitions per table.

## 6. Row-Level Security **[Verified: repo; live set Unknown]**

- Baseline: **41 tables** with `ENABLE` + `FORCE ROW LEVEL SECURITY`, **196 policies** (`database/sql/07_views_triggers_constraints.sql`, `08_budgeting_and_dimensions.sql`).
- Migrations add RLS on at least: `commission_rules`, `commission_entries`, `stock_take_audit_log`, `stock_adjustment_audit_log`, `damage_reasons`, `damage_attachments`, `branch_demand_audit_log`, `shadow_demand_comparisons`, `approval_workflows/actions/requests/steps`, `notifications`, `notification_rules`, `fixed_assets`, `asset_*`, `consolidation_*`, `elimination_*`, `companies`, `branch_demand_*_settlements`, `branch_demand_items`, `system_policies`, … (`2026_01_*`, `2026_07_*`, `2026_08_30_000001/2`, …). **Live count is therefore > 41 — Part B §12/12b.**
- Policy pattern: `current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int`; multi-branch tables (`warehouse_transfers`, `branch_demands`, `branch_ledger`) use `from_branch_id`/`to_branch_id` variants (Eloquent scopes `WarehouseTransferBranchScope`, `MoneyTransferBranchScope`).
- **Deny by default is by absence, not by database defaults:** the RLS migration explicitly does *not* run `ALTER DATABASE … SET app.branch_id` (`2025_01_20_000007_…:55-60`); an unset GUC yields `NULL` → no rows.
- Trust model: the GUCs are ordinary custom parameters that any role can `SET`. RLS therefore protects against application bugs and missing `WHERE branch_id` clauses, **not** against the database role itself. For BI this means the service — not the database — is responsible for setting the GUCs correctly from a trusted identity.

Tables **without** `branch_id` (verified from baseline columns): `products`, `product_categories`, `product_groups`, `sales_invoice_items`, `sales_invoice_dispatches`, `sales_challan_items`, `sales_return_items`, `warehouse_stock`, `stock_transactions`, `purchase_*_items`, `invoice_payment_allocations`, `journal_lines`, `users`, `warehouses` *has* `branch_id` (RLS-protected). Branch scoping of the stock tables goes through `warehouses.branch_id`.

## 7. Views, materialized views, functions, triggers **[Verified: repo]**

| Object | Baseline | Added by migrations (examples) |
|---|---|---|
| Materialized views (10) | `mv_ledger_balances`, `mv_ar_aging`, `mv_ap_aging`, `mv_stock_valuation`, `mv_journal_entry_summary`, `mv_branch_intercompany`, `mv_product_movement_summary`, `mv_commission_summary` (10_materialized_views.sql); `mv_product_abc_classification` (03_stock.sql); `mv_consolidated_trial_balance` (08_consolidation.sql) | `reports:refresh` every 5 min (`REFRESH … CONCURRENTLY`), logged in `mv_refresh_log`; `stock-take-abc-refresh` via pg_cron |
| Views (4) | `v_journal_entries_with_lines`, `v_listen_notify_channels`, `v_financial_audit_chain_verification`, `budget_vs_actual` | — |
| Functions (21 baseline) | trigger fns `enforce_balanced_journal_entry`, `prevent_negative_stock`, `prevent_overlapping_frozen_stock_take`, `fn_financial_audit_trigger`, `update_updated_at_column`, `rcerp_notify_*` (8), `trg_fn_audit_log_to_mv_refresh_log`; scalar `stock_take_abc_threshold_a/b`, `stock_take_abc_lookback_days`, `doc_seq_advisory_key`, `rcerp_notify`, `refresh_all_report_views`, `cleanup_orphan_approval_requests` | 34 more: `rcerp_today_summary`, `rcerp_ar_aging_cte`, `rcerp_general_ledger_cte`, `rcerp_gross_margin_cte` (the CTE reports live **in the database**), `fn_fk_si_check`, `fn_fk_si_cascade_delete`, `fn_st_reversal_fk_check`, `fn_fk_ce_si_check`, `fn_set_fiscal_year_id_default`, `enforce_same_branch_transfer`, `cancel_stale_sales_drafts`, `purge_old_notifications`, `vacuum_analyze_high_write_tables`, `stock_take_*` (pg_cron procedures) |
| Triggers (36 baseline) | LISTEN/NOTIFY on `sales_invoices`, `sales_challans`, `sales_returns`, `customer_payments`, `stock_transactions`, `journal_entries`, `system_policies`; `prevent_negative_stock`; balanced-JE; audit | `trg_fk_si_check`-style FK triggers on children of partitioned parents, `trg_ipa_no_overallocation`, `trg_enforce_same_branch_transfer`, `trg_ce_*`, damage/notify triggers, `trg_audit_log_mv_refresh` |

**Implication:** the four "CTE reports" are PostgreSQL functions — verified SQL the owner already trusts, directly reusable as ground truth for KPI definitions in Phase 2.

## 8. Data-scale indicators **[Verified: repo snapshot, 2026-07-30; live volumes Unknown]**

The committed `basic_data_snapshot.sql` (generated 2026-07-30) inserts master/config rows only. **Counts are listed; contents are personal data and are not reproduced (see §10).**

| Table | Rows (snapshot) | Table | Rows (snapshot) |
|---|---|---|---|
| `customers` | 2,448 | `banks` | 31 |
| `products` | 1,230 | `product_categories` | 25 |
| `employees` | 146 | `warehouses` | 22 |
| `users` | 136 | `notification_rules` | 22 |
| `suppliers` | 107 | `branches` | **5** |
| `menus` / `user_menu_permissions` | 52 | `units_of_measure` | 6 |
| `ledgers` | 41 | `product_groups` | 2 |

Transactional volumes (invoices/day, ledger rows, stock movements) are **[Unknown]** → Part B §06/§17 (`reltuples`, `n_live_tup`).

## 9. Repository-derived vs live — reconciliation results (Part B, 2027-01-02)

| # | Question | Repository answer | Live answer | Level |
|---|---|---|---|---|
| U1 | Deployed commit & applied migrations | repo `d92b5cf`, 222 migration files | deployed **`e146e30`**, **222/222 ran**, 0 pending | Verified: live |
| U3 | Live RLS tables/policies; GUC defaults | 41 baseline + migration additions; no DB-level defaults | **70 tables / 325 policies**; DB default `app.is_admin=true` | Verified: live |
| U4 | Attached partitions; 2027 coverage; archive schema | 2026-only children in baseline | 25 parents, all with default; 2027 only on GL tables; no archive schema | Verified: live |
| U5 | `branch_id` presence | per SCHEMA_CATALOG §1 | confirmed (28 RLS tables without it) | Verified: live |
| U6 | Trigger-enforced FKs | `fn_fk_si_check`, `fn_st_reversal_fk_check`, `fn_fk_ce_si_check`, … | 23 constraint triggers + ~80 GL `je_fk`/`je_cascade` triggers; one declarative FK into `stock_transactions` | Verified: live |
| U7 | Database functions | 21 + 34 (names) | 167 owned by `rcerp_app`; all 21 present | Verified: live |
| U8 | `rcerp_app` privileges; BYPASSRLS | owner / `ALL ON SCHEMA` | owner, full DML, `NOBYPASSRLS`; no read-only role | Verified: live |
| U9 | Fiscal-year configuration | `config/fiscal.php`, `fiscal_years` table | structure only (1 fiscal year, 12 periods); values not captured → Session 1.3 | Partial |
| U13 | Is `sales_invoices.id` unique across partitions? | PK `(id, invoice_date)`; identity → practically unique | identity on parent, single sequence → **unique** | Verified: live |
| vocab | Status / type vocabularies in use | CHECK lists in baseline | CHECK lists confirmed live; planner stats exist only for master tables (transactional tables never analysed) | Verified: live |
| U12 | `mv_stock_valuation` definition | — | ≡ `warehouse_stock` for `qty > 0`, `stock_value = qty × avg_cost` | Verified: live |
| U14 | Transactional volumes | unknown | pilot scale (§8 amendment) | Verified: live |
| U15 | pg_cron / pg_partman | referenced by migrations | **not installed** | Verified: live |
| U17 | FKs lost by partition conversion | 78 app-only Eloquent edges | +3 sub-ledger party FKs lost (`customer_ledger`, `supplier_ledger`, `employee_ledger`) | Verified: live |

Evidence appendix with every diff: `LIVE_VS_REPO_RECONCILIATION.md`. Remaining open: U2 (deploy path), U9 (fiscal values), U10 (`debugRC` docs), U11 (UOM basis → 1.4), plus new U18–U23 (`SESSIONS/SESSION_001_2_DATABASE_DISCOVERY.md` §8).

## 10. Security observations **[Verified: repo — owner decision required]**

1. **Committed production-like data in a public repository.** `laravel/database/sql/basic_data_snapshot.sql` (snapshot 2026-07-30) contains, among others: 136 `users` rows including `password_hash` (bcrypt), `remember_token`, `api_token`, `last_login_ip`; 146 `employees` rows including `nid`, `salary`, `bank_account`, `date_of_birth`, parent names; 2,448 `customers` rows with names, phones/mobiles, e-mails, addresses, credit limits; 107 `suppliers`; 22 warehouses; 5 branches. The repository is **publicly readable** (anonymous `git ls-remote` succeeded on 2027-01-02). This predates the AI BI work; it is flagged here because it violates the project's own rule ("Do not commit … database exports, private customer information"). No values were copied into any AI BI document. **Remediation is the owner's decision**; options are listed in `SESSIONS/SESSION_001_2_DATABASE_DISCOVERY.md` §9.
2. `postgres/init/01-init-database.sql` grants `ALL ON SCHEMA public` to the application role — wide privilege for an app user (common, but worth tightening long-term).
3. The seed restore path uses `SET session_replication_role = 'replica'` (disables FK and trigger enforcement during restore) — fine for a controlled restore, dangerous if reused casually.
4. RLS relies on GUCs settable by any role (§6). Not a vulnerability for the shared app user, but it defines the trust boundary the BI service inherits.
5. The AI BI documents pushed to this public repository describe the application's architecture. They reveal nothing beyond what the (already public) source code shows, but making the repository private would remove the concern entirely.

## 11. Preliminary inputs for the AI BI connection (not decisions)

- Connect as a dedicated read-only role (§4.1) over TLS if the server supports it (`sslmode` currently `prefer`).
- One connection per request context, `SET app.branch_id`/`app.is_admin` immediately after connect based on the ERP user, then run the analytical query inside `BEGIN READ ONLY` with `statement_timeout`.
- Prefer base tables for "current" questions and the 10 MVs only for heavy aggregates with a staleness caveat (≤ 5 min + refresh duration).
- Always include the partition key in predicates on the ~30 partitioned tables.
- Never query `basic_data_snapshot.sql` for anything; it is stale seed data.

---

*Part B completed 2027-01-02 from the owner-run inspection output. Sections marked [Verified: live] and the amendments block are the live truth; residual unknowns are listed in §9.*
