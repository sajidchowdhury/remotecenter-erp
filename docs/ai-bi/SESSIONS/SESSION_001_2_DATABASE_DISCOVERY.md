# Session 1.2 — Database Architecture Discovery (part A: repository-derived)

| | |
|---|---|
| **Session ID** | 1.2 (Phase 1 — Existing System Discovery and Architecture Audit) |
| **Date** | 2027-01-02 |
| **Repository / commit examined** | `sajidchowdhury/remotecenter-erp` · `main` @ `d92b5cf` |
| **Status** | **Part A complete — pushed to `main`** (`f3073dc`) · **Part B pending** (owner runs `DATABASE/scripts/` on the server) · session **not complete** until part B is reconciled |
| **Primary deliverables** | `DATABASE/DATABASE_OVERVIEW.md`, `DATABASE/DATABASE_SCHEMA.md`, `DATABASE/DATABASE_RELATIONSHIPS.md`, `DATABASE/SCHEMA_CATALOG_REPO_BASELINE.md`, `DATABASE/ELOQUENT_RELATIONSHIPS_REPO.md`, `DATABASE/scripts/` |

---

## 1. Session objective

Verify the PostgreSQL connectivity configuration without exposing credentials; inspect schemas, tables, columns, primary keys, foreign keys, indexes, views and database functions; identify relationships implemented in application code.

**Constraint discovered at the start:** the AI sandbox has no route to the production database (and should not). The session was therefore split: **part A** — build the complete schema/relationship model from the repository (baseline SQL, migrations, models) with reproducible tooling; **part B** — the owner runs a read-only catalog script on the server, and the repository model is reconciled against the live database. This document records part A and prepares part B.

---

## 2. What was investigated

1. `config/database.php`, `.env.example` keys (values redacted), `postgres/init/01-init-database.sql` — connectivity, grants, extensions.
2. All 14 baseline SQL files (`laravel/database/sql/`), parsed statement by statement.
3. All 222 migration files, indexed by operation (create/alter/raw DDL), including the partitioning, RLS, trigger-FK and pg_cron/pg_partman migrations.
4. All 97 Eloquent models — tables, traits, global scopes, 360 relationship methods.
5. The committed data snapshot — column lists and row counts only.

---

## 3. Commands and tools used

Four pure-Python (stdlib) parsers were written in the AI sandbox (`scripts/`), then vendored to `docs/ai-bi/DATABASE/scripts/extract/` so the results are reproducible:

| Script | Input | Output |
|---|---|---|
| `extract_schema.py` | `database/sql/*.sql` | JSON model: 102 tables (columns, PK, FK, unique, check, generated, partition key, RLS flags), 71 partition children, 338 indexes, 14 views/MVs, 21 functions, 36 triggers, 196 policies, dynamic blocks, seed census — runs in 0.9 s |
| `index_migrations.py` | `database/migrations/*.php` | per-migration schema ops, column ops, raw DDL classification (2,524 statements), tables created only by migrations |
| `extract_eloquent.py` | `app/Models/**/*.php` | 97 models, 360 relations (288 `belongsTo`, 66 `hasMany`, 4 `hasOne`, 2 `belongsToMany`) |
| `render_schema_md.py` | the three JSON files | `SCHEMA_CATALOG_REPO_BASELINE.md`, `ELOQUENT_RELATIONSHIPS_REPO.md` |

Reproduction check: re-running the vendored copies regenerates both catalogs **byte-identically**. No PHP executed, no database connection, no package installed. Cross-checks: grep counts (`REFERENCES` 204, `$this->belongsTo(` 290 vs 288 parsed), `CREATE POLICY` 196, `ROW LEVEL SECURITY` 41 tables.

Mistakes made and corrected during the session (recorded for honesty): (a) the first parser counted only named FK constraints → "10 FKs" — wrong; inline column `REFERENCES` raised the true count to 192; (b) a quadratic string-slice made the parser hang on the 4,489-line snapshot file — fixed with a positional regex match; (c) a return-type regex mis-escaped `\Relations\` → 0 relations — fixed by scanning method bodies.

---

## 4. Actual findings

| # | Finding | Level |
|---|---|---|
| F1 | Connectivity: `pgsql` default connection; all secrets from env; `search_path=public`, `sslmode=prefer`; second `mysql_archive` connection for the legacy app | Verified: repo |
| F2 | `rcerp_app` is the **database owner with `GRANT ALL ON SCHEMA public`** — not read-only; a migration forces `NOBYPASSRLS`; audit log has `REVOKE UPDATE, DELETE` | Verified: repo |
| F3 | Baseline schema: 102 tables, 7 partitioned parents, 71 monthly partition children (**2026 only** + `pre2026` + `default`), 10 MVs, 4 views, 21 functions, 36 triggers, 338 indexes, RLS on 41 tables / 196 policies | Verified: repo |
| F4 | Migrations **partition ~21 more tables** (14 transaction headers, 5 sub-ledgers, `journal_entries`, `journal_lines`, `daily_warehouse_stock_summary`) → ~28 partitioned tables expected live; pg_partman maintenance + `archive` schema + parquet export exist | Verified: repo (live set Unknown) |
| F5 | **192 declarative FK edges on 74 tables**; **no declarative FK points into `sales_invoices` or `stock_transactions`** (partitioned) — children use trigger functions created by migrations (`fn_fk_si_check`, `fn_st_reversal_fk_check`, …) | Verified: repo |
| F6 | **234 Eloquent `belongsTo` edges; 156 backed by a FK, 78 application-enforced only** — incl. `customer_payments.customer_id`, `sales_returns.customer_id`, `customers.sales_person_id`, `products.unit` | Verified: repo |
| F7 | `stock_transactions.reference_type/reference_id` is a **polymorphic link** to 14 source document types with no FK | Verified: repo (mapping Hypothesis) |
| F8 | Partial indexes encode business definitions: "open invoice" = `status='confirmed' AND is_reversed=false AND due_amount>0`; active payments = `is_reversed=false`; pending returns = `status='created' AND is_reversed=false` | Verified: repo (to confirm 1.3) |
| F9 | Status vocabularies (CHECK constraints): invoices `draft/confirmed/cancelled/reversed`; payment modes `cash/bank/mobile_banking/cheque/adjustment`; returns `created/confirmed/reversed` | Verified: repo |
| F10 | `due_amount` is a plain column in the baseline but becomes **generated** `total_amount - paid_amount` via migration; several `*.amount = qty*rate` columns are generated | Verified: repo |
| F11 | RLS deny-by-default works by **absence** of GUC defaults (the migration deliberately does not run `ALTER DATABASE … SET app.branch_id`); GUCs are settable by any role | Verified: repo |
| F12 | The four "CTE reports" are PostgreSQL functions (`rcerp_gross_margin_cte`, `rcerp_ar_aging_cte`, `rcerp_general_ledger_cte`, `rcerp_today_summary`) — reusable verified SQL | Verified: repo |
| F13 | Scale indicators (snapshot 2026-07-30, counts only): 5 branches, 22 warehouses, 2,448 customers, 1,230 products, 146 employees, 136 users | Verified: repo |
| F14 | Extensions: `pgcrypto` (baseline), `pg_trgm` (init), `pg_cron` + `pg_partman` (migrations; installation on production Unknown) | Verified: repo |

---

## 5. Files and modules inspected

Read in full: `config/database.php` (pgsql + mysql_archive sections), `postgres/init/01-init-database.sql`, baseline headers of all SQL files via the parser, `2025_01_20_000007_add_rls_branch_isolation.php:40-70` (GUC rationale), `2026_08_15_000005_set_partitioning_gucs.php` (ALTER SYSTEM: `enable_partitionwise_join/aggregate`, `max_locks_per_transaction`), partition-migration table lists, `basic_data_snapshot.sql` header and INSERT column lists (no values). Parsed wholesale: `database/sql/**`, `database/migrations/**`, `app/Models/**`.

---

## 6. Important business rules discovered

Recorded as **evidence for Sessions 1.3–1.5, not adopted definitions**:

- "Open invoice" predicate implied by partial indexes: `status = 'confirmed' AND is_reversed = false AND due_amount > 0` — but the `status` CHECK also allows `draft`/`cancelled`/`reversed`, and the Eloquent docblock says the workflow has `challan_issued`/`paid` states that are **flags**, not `status` values (`is_challan_issued`, paid = `paid_amount`). This narrows the Session 1.3 question: which of the four `status` values count as a sale.
- Stock leaves the warehouse at **challan** (`reference_type='sales_challan'`), not at invoice.
- Reversals everywhere are new rows + `is_reversed` flags (ledger, payments, returns, challans, transfers, JEs).
- Payment ↔ invoice is M:N through `invoice_payment_allocations` with a no-overallocation trigger — "paid" for an invoice is `SUM(allocations)`-derived or the `paid_amount` snapshot (to verify).
- Inter-branch movement (`branch_demands`, `warehouse_transfers`) writes stock rows with 4 reference types and two journal entries each (debtor/creditor) — intercompany accounting.

---

## 7. Decisions made

- **D5** — Session 1.2 is split into part A (repository) and part B (live); part A is documented now; part B completes the session. The session is **not** marked complete until part B is reconciled.
- **D6** — Catalog generation is scripted and vendored (`DATABASE/scripts/extract/`) so the same tooling can later render the live catalog and a diff.
- **D7** — The live inspection is read-only by construction (`default_transaction_read_only = on`, catalogs only, timeouts, `application_name` marker) and is executed by the owner, not by the AI.
- **D8** — Counts from the committed data snapshot may be cited; values never.

---

## 8. Unknown information (→ part B)

U1 deployed commit & migrations · U2 deploy path · U3 live RLS/GUC · U4 partitions & 2027 coverage & archive · U5 `branch_id` live · U6 trigger FK functions live · U7 function set live · U8 `rcerp_app` privileges · U9 fiscal configuration · U10 `debugRC` docs access · **new:** U13 is `sales_invoices.id` globally unique across partitions · U14 transactional volumes · U15 are pg_cron/pg_partman installed · U16 which partition-migration variants executed (`low_fk` vs `multi_fk`) · U17 which outgoing FKs were lost by partition conversion.

---

## 9. Security considerations

1. **Public repository + committed data snapshot (owner decision required).** `laravel/database/sql/basic_data_snapshot.sql` (2026-07-30) contains personal data and credential material: 136 `users` rows (`password_hash` bcrypt, `remember_token`, `api_token`, `last_login_ip`), 146 `employees` rows (`nid`, `salary`, `bank_account`, `date_of_birth`, parents' names), 2,448 `customers` rows (names, phones, e-mails, addresses), 107 `suppliers`. The repository is publicly readable (anonymous `git ls-remote` succeeded). Nothing from this file appears in any AI BI document. Options (not mutually exclusive), in order of speed:
   - **Immediately:** make the repository private (Settings → Danger Zone). One click; stops further exposure. The BI docs are unaffected.
   - **Soon:** invalidate `api_token` and `remember_token` values for all users (forces re-login), and consider a password reset for the 136 accounts.
   - **Then:** decide whether to remove the file from history. The project protocol forbids history rewrites for session commits; purging a leaked secret is the usual exception and would need `git filter-repo` + force-push + re-clone on the server — an owner decision. At minimum, stop regenerating the snapshot into the repo (`php artisan db:snapshot-basic` writes it; migration `82ea8cb` loads it for fresh deploys).
   - The AI BI project never reads this file.
2. **GitHub token shared in chat.** The token used for the Session 1.1 push was pasted into the conversation in plain text. It was used once for `git push`, never written to any file, remote or document (verified: `grep -r ghp_ .git/config docs/` → none). **Recommend revoking it now** (GitHub → Settings → Developer settings → Personal access tokens) and, for future sessions, using a credential helper or the GitHub connector instead of a pasted token.
3. **Design input for the BI role:** the GUC trust model (F11) means the BI service must set `app.branch_id`/`app.is_admin` from the authenticated ERP user, never from user input; the BI role must not be able to `EXECUTE` trigger/refresh functions (criterion recorded in `DATABASE_OVERVIEW.md` §4.1). Creation of the role is a production change requiring separate approval.

---

## 10. Validation performed

| Check | Result |
|---|---|
| Parser coverage | 0 unparsed column definitions; 2 notes (MySQL file; duplicate guarded `CREATE TABLE`) |
| Cross-checks | `CREATE POLICY` 196 = parsed 196; RLS tables 41 = 41; `belongsTo` grep 290 vs parsed 288; `REFERENCES` 204 occurrences vs 192 distinct single-column edges (rest are multi-column/comments/drops) |
| FK count correction | first pass 10 → corrected 192 (inline `REFERENCES`); Eloquent overlap 9 → 156 |
| Reproducibility | vendored scripts regenerate both catalogs byte-identically |
| Inspection script static check | 36 `SELECT`, 5 `SET`, 0 write/DDL, 0 non-catalog relations; read-only transaction enforced |
| Inspection script dry-run | **not possible** — no PostgreSQL in the sandbox; first live run is the test (`ON_ERROR_STOP` protects) |
| Secrets | no credentials, tokens, IPs or personal values in any document; snapshot values never copied |

---

## 11. Git commit reference

- **Part A:** `f3073dc` — `docs(ai-bi): Session 1.2 part A — repository-derived database catalog, relationships and read-only inspection scripts` (pushed to `main` 2027-01-02, owner instruction "push all updates"). Validation before commit: `git diff --cached --check` clean; vendored extractors re-run → both generated catalogs byte-identical; sensitive-data scan of `DATABASE/` clean (no e-mails, hashes, IPs, phone numbers, tokens or data rows); `scripts/` re-read — §18b uses `pg_stats.most_common_vals`, confirming the catalog-only claim.
- **Part B:** no commit — not performed. Owner instruction of 2027-01-02 also asked to "reconcile live vs repo, close U1–U17, and mark 1.2 complete". That cannot be done without the live output: no part-B output has been received, and the AI has no route to production (D7). The session therefore stays **open at part B**; U1–U17 remain open. Owner also directed that Session 1.3 start now — recorded in `PROJECT_STATUS.md`; 1.3 is repository-only and does not depend on part B.

---

## 12. Next steps — part B (owner) and then Session 1.3

**Owner actions (≈10 minutes, read-only):**
1. Run `docs/ai-bi/DATABASE/scripts/01_readonly_catalog_inspection.sql` and `02_optional_runtime_metadata.sql` on the server (instructions in `scripts/README.md`), plus `php artisan migrate:status` and `git rev-parse HEAD`.
2. Review the output files, then share them (they contain schema metadata only).
3. Optionally (off-peak): `pg_dump --schema-only --no-owner --no-privileges rcerp` for a complete DDL artifact.
4. Decide on the public-repository / snapshot remediation (§9.1) and revoke the pasted token (§9.2).

**AI actions after receiving part B:** render `SCHEMA_CATALOG_PRODUCTION.md`, produce a diff against the baseline catalog, resolve U1–U17, append §5 to `DATABASE_RELATIONSHIPS.md`, mark Session 1.2 complete, and commit.

**Session 1.3 (Sales Module Discovery) will start from:** the four `status` values, the `is_*` workflow flags, `invoice_payment_allocations`, `customer_ledger` running balance, `rcerp_gross_margin_cte`, and the partial-index predicates — tracing `SalesInvoiceService`, `SalesChallanService`, `SalesReturnService`, `CustomerPaymentService` to fix the canonical "sale" definition with the owner.

---

## 13. Items requiring owner approval / input

1. ~~Approve part A documentation for commit now, or commit only after part B is reconciled~~ — **Resolved 2027-01-02:** part A pushed as `f3073dc` on owner instruction.
2. **Run part B (read-only scripts) and share the output** — the scripts are now on GitHub (`f3073dc`), so the server can `git pull` them. This is the single remaining step to reconcile live vs repo, close U1–U17 and complete Session 1.2.
3. Remediation decision for the public data snapshot (§9.1) and revocation of both pasted tokens (§9.2).
4. Still open from 1.1: `debugRC` design docs access (Q4); deployment path (Q5).
