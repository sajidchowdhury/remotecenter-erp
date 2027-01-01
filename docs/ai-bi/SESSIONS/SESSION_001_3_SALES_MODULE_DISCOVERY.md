# Session 1.3 — Sales Module Discovery

| | |
|---|---|
| **Session ID** | 1.3 (Phase 1 — Existing System Discovery and Architecture Audit) |
| **Date** | 2027-01-02 |
| **Code examined** | `main` @ `53ea60b` (application code identical to production `e146e30`) |
| **Status** | Investigation **complete**; documentation **draft — pending owner review and decisions Q14–Q17**. Pushed as a clearly labelled draft to preserve progress; the session is marked complete only on approval. |
| **Primary deliverable** | `DATABASE/SALES_DATA_MODEL.md` |

---

## 1. Session objective

Investigate sales invoices, sales invoice details, customers, products, discounts, returns, payment relationships, branch relationships and transaction statuses; identify the **actual** sales transaction lifecycle — without assuming any formula — and locate the ERP's own definitions of sales, returns, collections and receivables.

---

## 2. What was investigated

1. **Invoice lifecycle** — `SalesInvoiceService` (finalize, edit, cancel, call-it-a-day), `SalesInvoice`/`Item`/`Dispatch` models, `SalesCartService` hand-over, controller state changes, `SalesAuditLogger`/`SalesAuditService`.
2. **Delivery, returns, payments** — `SalesChallanService`, `SalesReturnService` (+ `SalesReturnReversalGuard`, `SalesReturnableQty`), `CustomerPaymentService`, the related models, `StockService::applyTransaction/reverseTransaction`, `SubLedgerService`, `JournalPostingService`, controller guards.
3. **Existing KPI definitions** — the per-user dashboard services (`SalesPerformanceMetricsService`, `CollectionMetricsService`, `PeriodRangeHelpers`), `CustomerPerformanceController`, `SalesFunnelController`, `ReportController` (`revenueOverview`, `customerPerformance`, `receivableAging`), `CteReportService`, `SalesAuditService`, and the **live PostgreSQL function bodies** of `rcerp_today_summary`, `rcerp_ar_aging_cte`, `rcerp_gross_margin_cte`, `rcerp_general_ledger_cte` from the part-B dump.
4. **Fiscal-year semantics** — `config/fiscal.php`, `FiscalYearResolver::activeId`, `BelongsToFiscalYear`, `FiscalYear` model.
5. **Live schema** of every table in scope from `SCHEMA_CATALOG_PRODUCTION.md` (part B).

Method: three parallel **read-only** code audits (no file modified, nothing executed, snapshot file not opened), followed by the AI's own spot-verification of every pivotal claim (list in §10).

---

## 3. Commands and tools used

`grep`/`sed -n`/Read over ~25 PHP files (≈ 9,000 lines read by the auditors) and `sed -n` over line ranges of the 3.9 MB catalog dump (never read whole). Three background agents, each with a bounded brief and a "path:line for every claim" output rule; the AI re-read 30+ cited line ranges directly (§10). No `composer`, no `artisan`, no database connection, no package installed.

---

## 4. Actual findings

Full detail with evidence: `DATABASE/SALES_DATA_MODEL.md` (§1–§14). Summary:

| # | Finding | Level |
|---|---|---|
| S1 | Finalize creates the invoice as **`draft`** with `paid_amount = 0`, `payment_mode='cash'` (dead column) — and **posts the revenue JE and the AR ledger debit immediately**, before any stock moves (`SVC:187-211, 358-383`) | Verified: code |
| S2 | `status='confirmed'` means **godown prepared** (set with `is_godown_prepared=true`, `CHS:295-305`), not "order confirmed" and not delivered; `is_challan_issued` is the delivery marker | Verified: code |
| S3 | **`status='reversed'` is never written for invoices**; cancellation (drafts only) sets `cancelled` + `is_reversed=true` and reverses GL/AR; challan cancel returns the invoice to `draft`. The only other writer is a pg_cron job that cancels without reversing GL — **inert live (pg_cron not installed)** | Verified: code + live |
| S4 | `total_amount = sub_total − discount_amount + transport_cost`; discount is per invoice; `tax_amount` never written; `due_amount` is a STORED generated column live (U-closed) | Verified: code + live |
| S5 | **No UOM conversion in the sales path** — `qty` stored as entered (**U11 resolved**) | Verified: code |
| S6 | COGS = Σ qty × **`warehouse_stock.avg_cost` at challan issue**, per item; one stock row per invoice item; COGS JE Dr `cogs`/Cr `inventory`; `issue_cost` is a header total, `cost_rate` is a demand/purchase rate — three different "cost" numbers | Verified: code |
| S7 | **No partial delivery**; one active challan per invoice; several challan rows possible after cancel + re-issue; **no line key** between challan items and invoice items | Verified: code |
| S8 | Returns: `created` (no effect) → `confirmed` (stock IN, revenue + COGS reversal JEs, ledger credit) → `reversed`. **`sales_invoices` is never updated by returns** — invoice `due_amount` ignores returns. Damage lines do produce a stock IN and then a damage write-off (contradicts a model docblock) | Verified: code |
| S9 | Payments: `transaction_type` ∈ receive/discount/write_off/**payment = refund**; no status column (unconfirmed drafts exist); **allocations are manual**; `paid_amount` incrementally maintained; allocations **hard-deleted** on cancel; a `receive` payment's `discount_amount` clears AR but is not applied to invoices; payments can be allocated to **draft** invoices | Verified: code |
| S10 | "Customer due" has **five definitions** (ledger FY-scoped / ledger all-FY `abs()` / outstanding invoices incl. drafts / `ar_aging_cte` / invoice-based aging) | Verified: code |
| S11 | Every Eloquent read of invoices/challans/returns/payments/ledger/stock/JEs is filtered to the **active fiscal year for all users** (`current_fy` scope); `fiscal_year_id` on new rows = FY active **at insert time**, not of the business date | Verified: code |
| S12 | **Thirteen distinct filter combinations** on `sales_invoices` across the ERP's reports (A1–A13); "sales this month" has **six** answers; drafts are included by `revenueOverview`, `today_summary` and the funnel | Verified: code + live function text |
| S13 | **Returns never net against revenue** in any sales KPI | Verified: code |
| S14 | Gross-margin "revenue" = Σ qty×rate (excludes discount/transport) and cannot equal `SUM(total_amount)` | Verified: live function text |
| S15 | **Probable defects** in existing reports — period growth always 0 and churn always "Low" (Carbon 3 sign), an unparenthesised `OR` in open opportunities, binding mismatches in pipeline trend and one audit item, funnel KPIs ignoring the selected period, GL closing = `MAX(running_balance)` | **Hypothesis — derived, not executed** |

---

## 5. Files and modules inspected

Read in full by the auditors: `SalesInvoiceService`, `SalesChallanService`, `SalesReturnService`, `SalesReturnReversalGuard`, `SalesReturnableQty`, `CustomerPaymentService`, `SalesCartService` (hand-over parts), `SubLedgerService`, `JournalPostingService`, `JournalReversalService`, `StockService` (signatures), models `SalesInvoice`, `SalesInvoiceItem`, `SalesInvoiceDispatch`, `SalesChallan(+)Item`, `SalesReturn(+)Item`, `CustomerPayment`, `InvoicePaymentAllocation`, `CustomerLedger`, `Customer`, `BranchScope`, `BelongsToFiscalYear`, `FiscalYear`, `FiscalYearResolver`; controllers `SalesInvoiceController`, `SalesChallanController`, `SalesReturnController`, `CustomerPaymentController`, `CustomerPerformanceController`, `SalesFunnelController`, `ReportController` (three methods), `UserPerformanceDashboardController`; services `SalesPerformanceMetricsService`, `CollectionMetricsService`, `PeriodRangeHelpers`, `CteReportService`, `ReportService::receivableAging`, `SalesAuditService`, `SalesAuditLogger`; `routes/web.php` (sales section), `routes/console.php`, Form Requests for sales; migrations `2025_01_20_000007`, `2025_01_20_000009`, `2025_01_21_000003/4`, `2025_01_23_000002`, `2025_01_09_000005`, `2025_01_20_000000`, `2026_09_05_000005`, `2026_10_16_*`, `2026_10_21_000001`; baseline DDL `01_auth_and_master.sql`, `02_accounting.sql`, `03_stock.sql`, `04_sales.sql`, `05_purchase.sql`, `06_payment_and_misc.sql`; dump §08, §10a, §11a, §12, §15, §14b (four function bodies, `D:L9336-10431`).

---

## 6. Important business rules discovered

Recorded as **evidence, not adopted definitions** (D3):

- Revenue, AR, COGS, stock and cash are recognised at **four different moments**: finalize (draft), challan issue, return confirm, payment confirm — §3 chronology.
- GL split at finalize: Dr AR total; Cr Revenue `sub_total` (or net of discount when no discount ledger); Dr Discount; Cr Transport Revenue.
- COGS rate is the warehouse moving-average cost at issue time; the reversal of a stock row is a new `reversal` row referencing the original row id.
- Returns credit the customer ledger by `total_amount` but leave the invoice header untouched.
- Payments: GL by `transaction_type`; all non-bank modes post to one `cash_bank` ledger; over-allocation guard ignores returns.
- Fiscal-year stamping at insert time vs business date — mixed semantics since the 2026-10 migration.
- Partial indexes define "open invoice" as `status='confirmed' AND is_reversed=false AND due_amount>0`, but no query uses that predicate verbatim.

---

## 7. Decisions made

- **D12** *(new)* — Existing ERP reports are treated as a **menu of candidate definitions**, not ground truth; each KPI in Phase 2 is derived from transaction semantics first and reconciled against the report the owner names as authoritative (Q16).
- **D13** *(new)* — Defects found in the ERP's own reports are **recorded, not fixed**, in this programme (they are outside AI BI scope and any fix is an application change requiring the owner's approval) → Q17.
- Carried: D3 (no KPI adopted from code reading), D9 (live authoritative), D11 (BI sets GUCs per transaction).

---

## 8. Unknown information

| # | Unknown | Resolve in |
|---|---|---|
| U22 | Fiscal-year start month / period-close semantics (values) | Owner / Session 1.5 |
| U24 | Do migrated rows carry `status='reversed'`, `deleted_at`, or `confirmed ∧ ¬is_godown_prepared`? (needs a 1-row count query) | Owner (optional) |
| U25 | Do split invoice lines occur in real data? | Phase 2 data checks |
| U26 | `customer_payments.discount_amount` on `receive` — invoice-level or customer-level discount? | Owner |
| C6/C7/C14/C15/C16/C18/C24 | Whether the derived defects manifest at runtime | Owner one-line checks (Q17) |
| Q11 | Validation dataset (production is pilot-scale) | Owner (carried) |

Closed in this session: **U11** (UOM basis = product unit, no conversion), `due_amount` reliability (live STORED column).

---

## 9. Security considerations

- No production contact; no code executed; the data snapshot was not opened by the AI or the auditors.
- **Branch isolation observation (for the owner):** `CustomerPerformanceController` and `SalesFunnelController` take `?branch_id=` **raw from the request** with no `resolveBranchScope()` and no `branch.isolation` middleware (`CPC:34, 116`; `SFC:33, 124`; `WEB:424`). For non-admin users the protection is PostgreSQL RLS alone — which, with the live database default `app.is_admin=true` (part B F18), the web middleware overrides per request, so web users are still scoped; but any **direct** connection is not. Reinforces Q10.
- The published document contains schema and code logic only — no data values.

---

## 10. Validation performed

**AI spot-verification of pivotal auditor claims (read directly):** `SVC:186-211` (insert: `draft`, `paid_amount=0`, `payment_mode='cash'`), `SVC:356-385` (GL → ledger → `journal_entry_id` at finalize), grep of `app/` for `status => 'reversed'` writes (none for invoices), `BelongsToFiscalYear.php:80-95` (`current_fy` scope for all), `SalesChallanService.php:293-306` (`confirmed` at godown), `CustomerPaymentService.php:758-766` (allocation guard has no status check), `:819-824` (`paid_amount` increment), `:22-26, 60-66` (transaction types), `SalesInvoiceController.php:932-941` (due computed on the fly), `SalesInvoiceService.php:1190-1232` (GL split), `PeriodRangeHelpers.php:24-39` + `composer.lock:2494-2495` (Carbon 3.13.2), `SalesFunnelController.php:474-479` (unparenthesised `OR`), `SalesChallanService.php:383-403` (avg-cost COGS, per-item stock OUT), `SalesReturnService.php:199-211, 263-275` and the absence of any `sales_invoices` write in `:184-353`, `fiscal_year_id => activeId()` in `StockService:108`, `SalesChallanService:368/415`, `CustomerPaymentService:116`; dump `D:L10244-10248` (`today_summary` keeps drafts), `D:L2318` (`due_amount` STORED).

| Check | Result |
|---|---|
| Every claim in `SALES_DATA_MODEL.md` carries `path:line` or `D:L…` | yes |
| Derived (not executed) claims tagged **[Hypothesis]** | yes — §11.2, C23 |
| Auditor discrepancies resolved | `due_amount` "not reliably generated" (auditor, repo-only) → **live is STORED generated** (D9); pg_cron cancel path "UNCONFIRMED" → **inert** (part B F16) |
| Sensitive-data scan of the new document | no data values, credentials, IPs or tokens |
| Reproduction | n/a (documentation from source reading) |

---

## 11. Git commit reference

Draft pushed as `docs(ai-bi): Session 1.3 draft — sales data model, lifecycle, KPI filter catalogue (pending owner review)` — hash recorded in `PROJECT_STATUS.md` by the follow-up status commit.

---

## 12. Next session objectives

**Session 1.4 — Inventory Module Discovery:** starting points sharpened by this session — `StockService::applyTransaction/reverseTransaction` (signed qty, `reversal` rows), `StockAvailabilityService` (physical / available / pipeline), `WarehouseStock.avg_cost` (moving average; IN recompute vs OUT unchanged), the 14 `reference_type` values and their writers (purchase receive/return, challan, return, adjustment, stock take, transfer, damage, branch demand ×4, opening balance), `UomConversionService` (used by stock adjustments only — does that make `stock_transactions.qty` unit-inconsistent with sales qty?), `StockAdjustmentService` (two-phase, GL), `StockTakeService` (variance), `WarehouseTransferService`, `DamageService`, `BranchDemandService` (inter-branch), `ReconcileStockDrift` / `StockReplayVerify` (what "drift" means), `mv_stock_valuation`, `daily_warehouse_stock_summary`, `AbcClassificationService`.

**Owner actions before 1.5:** Q14–Q17 (§14 of the data model), U22 (fiscal-year start), U24/U26 if convenient.

---

## 13. Items requiring owner approval / input

1. **Approve Session 1.3 documentation** (`DATABASE/SALES_DATA_MODEL.md`) — or request changes.
2. **Q14 — canonical "sale" definition(s)** per KPI family (billed / delivered / net of returns; are drafts sales?).
3. **Q15 — returns**: net them at invoice level? Is invoice `due_amount` ignoring returns a defect?
4. **Q16 — ground truth** for "total sales": which existing report is authoritative, or the GL?
5. **Q17 — probable ERP defects** (§11.2): confirm with the one-line checks and decide whether to file them as application issues.
6. Carried: Q10 (RLS default), Q11 (validation dataset), Q8/Q9 (security), U22.
