# Remote Center ERP — Existing Application Architecture

| | |
|---|---|
| **Document** | `ARCHITECTURE/EXISTING_ERP_ARCHITECTURE.md` |
| **Phase / Session** | Phase 1 — Session 1.1 (Repository and Application Discovery) |
| **Author** | AI Systems Architect (Z CLI) |
| **Date** | 2027-01-02 |
| **Repository** | `sajidchowdhury/remotecenter-erp` |
| **Commit examined** | `main` @ `d92b5cf` |
| **Status** | Approved by owner 2027-01-02 (Session 1.1 complete) |

> **Amendments from Session 1.2 (2027-01-02)** — kept inline rather than rewritten, so the record of what 1.1 concluded stays visible:
> - §7.3 said 9 materialized views; the baseline defines **10** (adds `mv_consolidated_trial_balance`, `08_consolidation.sql`).
> - §6.3 lists the **41 baseline** RLS tables; migrations add RLS to ~20 more tables (commission, audit logs, approvals, notifications, fixed assets, consolidation, damage, branch demand). Live count pending part B.
> - §8.1/§9.1 mention two partitioned tables; migrations partition **~21 more** (14 transaction headers, 5 sub-ledgers, `journal_entries`, `journal_lines`, `daily_warehouse_stock_summary`) — see `DATABASE/DATABASE_OVERVIEW.md` §5.
> - §8.1/§9.1 said child FKs to partitioned parents are trigger-enforced: confirmed — **no declarative FK points into `sales_invoices` or `stock_transactions`**; the trigger functions live in migrations, not the baseline.
> - The database does carry **192 declarative FK edges on 74 tables** (1.1 did not count them); 78 of 234 Eloquent relationships have no FK — `DATABASE/DATABASE_RELATIONSHIPS.md`.
>
> **Amendments from Session 1.2 part B — live inspection (2027-01-02; the live database is authoritative, decision D9)** — see `DATABASE/DATABASE_OVERVIEW.md` (amendments block) and `DATABASE/LIVE_VS_REPO_RECONCILIATION.md`:
> - §1/§3: production runs **exactly `e146e30`** with 222/222 migrations; PostgreSQL 16.15; the committed config paths are templates (real path still unconfirmed).
> - §6.3: RLS is live on **70 tables / 325 policies** (not 41), but **the database carries `app.is_admin = true` as a default for every role** — a direct connection is *admin*, not deny-by-default as §6.3 states. The BI service must set the GUCs explicitly per transaction (D11).
> - §7.3: **14 MVs / 12 views / 167 functions live**; `pg_cron` and `pg_partman` are **not installed**, so the in-database jobs named in §10 do not run — only the Laravel scheduler can.
> - §8.1/§9.1: child FKs into `sales_invoices` are trigger-enforced (7 constraint triggers); one declarative composite FK into `stock_transactions` exists; `sales_invoices.id`/`stock_transactions.id` are identity columns on the parent → unique across partitions; 2027 partitions exist only for the GL tables (other tables use `_default`).
> - §10: three scheduled layers are configured; live, the pg_cron layer is inert and no application backend was observed at inspection time (worker status unverified).
> - **Scale:** production holds master data plus a handful of transactions (≈8 invoice lines, 2 payments, 5 products) — pilot scale; see `PROJECT_STATUS.md` Q11.

---

## 0. How to read this document

Every statement is tagged with an evidence level:

| Tag | Meaning |
|---|---|
| **[Verified]** | Read directly from the repository at `d92b5cf`. A `path:line` reference is given. |
| **[Hypothesis]** | Inferred from code structure or comments; not yet confirmed against the live system. |
| **[Unknown]** | Not determinable from the repository; requires database or server inspection, or owner input. |
| **[Decision]** | Requires owner approval before any implementation. |

Scope of this document: what the application *is* and *where things live*. It deliberately does **not** define business formulas (gross sales, net sales, stock balance, etc.) — those are Phase 1 Sessions 1.3–1.5. Where a business rule is mentioned here, it is because it was read in a model docblock and is tagged as a hypothesis until the service code is audited.

---

## 1. Repository identity **[Verified]**

| Item | Value | Evidence |
|---|---|---|
| Remote | `https://github.com/sajidchowdhury/remotecenter-erp.git` | `git remote -v` |
| Branch | `main` (only branch; `origin/main` in sync) | `git branch -vv` |
| HEAD | `d92b5cf` — *feat(menus): role menu defaults — one-time per-role setup + A-Z sub-menu ordering* (2026-12-27) | `git log` |
| Working tree | Clean at start of session | `git status` |
| Commit count | 24 (history starts 2026-08-19; this is a fresh repo derived from `sajidchowdhury/debugRC`) | `git rev-list --count HEAD` |
| Tags | None | `git tag` |
| Contributors | `Z User` (18), `sajidchowdhury` (4), `sajid` (2) | `git shortlog -sn` |
| Secrets in repo | No `.env` tracked | `git ls-files \| grep '\.env$'` |

History summary: initial production release (2026-08-19) → migration idempotency fixes (Aug) → PostgreSQL audit-array fix (2026-12-14) → sidebar search / dropdowns / notice ticker / HR profiles / role menu defaults (2026-12-26/27).

> **[Unknown]** Whether the production server runs exactly `d92b5cf`. Commit `ee5b6bd` ("Update VPS Laravel project files", 2026-12-26) suggests the VPS may be updated by file upload rather than `git pull`. Must be verified in Session 1.2 (`git rev-parse HEAD` on the server, or `php artisan migrate:status` diff).

---

## 2. Technology stack **[Verified]**

| Layer | Technology | Evidence |
|---|---|---|
| Framework | Laravel Framework **v12.67.0** (locked) | `laravel/composer.lock` |
| Language | PHP `^8.2` | `laravel/composer.json:8` |
| Database | PostgreSQL 16 | `README.md:21`; `deployment/DEPLOYMENT.md` |
| Cache / Queue / Session | Redis 7 via `predis/predis ^2.0` | `README.md:22`; `composer.json` |
| Auth | Session-based (web) + Laravel Sanctum package present + **custom bearer-token API auth** (`users.api_token`, hashed) | `app/Http/Middleware/ApiAuth.php:12-25` |
| PDF | `barryvdh/laravel-dompdf ^3.0` | `composer.json:13` |
| Frontend | Blade + Bootstrap 5 + Tailwind v4 (CLI build, **not** Vite; compiled CSS committed) | `laravel/README.md`; `package.json` |
| Real-time | PostgreSQL `LISTEN/NOTIFY` worker → Server-Sent Events (`SseController`) | `supervisor/rcerp-listen-notify.conf`; `app/Services/Notification/ListenNotifyService.php` |
| Dev tooling | PHPUnit 11, Larastan 3, Pint, Pail, Debugbar | `composer.json` `require-dev` |
| Legacy archive | `mysql_archive` connection + `app/Archive/LegacyMySQLRepository` (read-only lookups into the old MySQL app) | `config/database.php:29`; `app/Archive/` |

Note: `laravel/README.md` still says "Laravel 11 application" — stale text; the locked framework is 12.67.0.

---

## 3. Repository layout **[Verified]**

```
remotecenter-erp/
├── laravel/                 # The application (the only runtime code)
│   ├── app/                 # 472 PHP files, ~119.5k lines
│   ├── bootstrap/           # 2 files (app.php, providers.php)
│   ├── config/              # 30 config files
│   ├── database/
│   │   ├── migrations/      # 222 migration files
│   │   ├── sql/             # 14 raw baseline SQL files (10,211 lines) — see §5.3
│   │   ├── etl/             # pgloader config + ETL verification SQL
│   │   ├── seeders/         # 2
│   │   └── factories/       # 17
│   ├── public/              # web root + compiled CSS/JS (118 files)
│   ├── resources/           # 343 Blade templates + 220 help-page PHP files + CSS source
│   ├── routes/              # web.php (2,001 lines), api.php (594), console.php (119)
│   ├── storage/             # structure only
│   └── tests/               # 134 test files, 2,057 test methods
├── deployment/              # DEPLOYMENT.md, nginx.conf, cron, opcache.ini
├── postgres/init/           # 01-init-database.sql (role + DB init)
├── supervisor/              # queue worker (2 procs) + LISTEN/NOTIFY worker (1 proc)
├── .env.example             # template only (keys inspected; values not recorded)
├── .gitignore
└── README.md
```

`README.md` figures are slightly stale (218 migrations → actual 222; 339 Blade → actual 343).

**Deployment paths — three different values appear in the repo:**

| Source | Path |
|---|---|
| `README.md`, `deployment/DEPLOYMENT.md`, `deployment/cron` | `/var/www/rcerp` |
| `supervisor/*.conf` (`command=` lines) | `/var/www/rcerp_v2/laravel` |
| Owner-stated (master instruction) | `/var/www/remotecenter.com.bd/laravel_project/laravel` |

> **[Unknown]** The committed configs are templates. The real path must be confirmed on the server in Session 1.2.

---

## 4. Application code map (`laravel/app/`) **[Verified]**

| Directory | Files | Lines | Role |
|---|---|---|---|
| `Http/Controllers/Admin/` | 61 | 26,074 | Web UI controllers (one per module) |
| `Http/Controllers/Api/V1/` | 15 | 4,978 | REST API (`/api/v1/*`), bearer-token auth |
| `Http/Controllers/` (root, Auth, Api) | 10 | 3,152 | Dashboard, SSE, auth, API docs, help |
| `Http/Middleware/` | 13 | — | RBAC, branch isolation, RLS GUC, system policy (see §6) |
| `Http/Requests/` | 74 | — | Form requests (validation) incl. 29 API requests |
| `Http/Resources/Api/` | 22 | — | API transformers |
| `Models/` | 98 classes | 12,343 | Eloquent models (96 root + 2 `Accounting/`) |
| `Models/Scopes/` | 4 | 250 | Branch global scopes |
| `Services/` | 93 | 50,372 | **Business logic lives here**, not in controllers |
| `Policies/` | 22 | 2,874 | Authorization policies |
| `Console/Commands/` | 32 | 9,123 | Artisan commands (workers, verify/reconcile, backups, partition ops) |
| `Archive/` | 6 | 700 | Legacy MySQL archive lookups |
| `Support/`, `Rules/`, `Traits/`, `Helpers/` | 10 | 1,400 | Fiscal-year resolver, price classifier, reports catalogue, etc. |

Architecture pattern: **Controller → FormRequest (validation) → Policy (authorize) → Service (transaction + business rule + audit log) → Model**. Services are large (StockTakeService 2,932 lines; BranchDemandService 1,320; SalesInvoiceService 1,257) and carry the real business rules.

---

## 5. Business modules **[Verified from routes, models, services]**

Route counts (grep of `routes/web.php`): 291 GET, 170 POST, 5 PUT, 5 DELETE, 39 other registrations. `routes/api.php`: ~101 registrations under `/api/v1`.

| # | Module | Route prefix(es) | Key models | Key services |
|---|---|---|---|---|
| 1 | **Master data** | `admin/products`, `product-categories`, `product-groups`, `customers`, `suppliers`, `employees`, `banks`, `ledgers`, `branches`, `warehouses`, `users` | `Product`, `ProductCategory`, `ProductGroup`, `ProductPriceHistory`, `ProductUomConversion`, `UnitOfMeasure`, `Customer`, `Supplier`, `Employee`, `Bank`, `Ledger`, `Branch`, `Warehouse`, `Company`, `User` | `MasterData/CodeGenerator`, `Auth/*` |
| 2 | **Sales** | `admin/sales`, `sales-invoices`, `sales-challans`, `sales-returns`, `customer-payments`, `commission-rules`, `sales/below-min-approvals` | `SalesDraftCart`, `SalesInvoice`, `SalesInvoiceItem`, `SalesInvoiceDispatch`, `SalesChallan`, `SalesChallanItem`, `SalesReturn`, `SalesReturnItem`, `CustomerPayment`, `InvoicePaymentAllocation`, `CustomerLedger`, `CommissionRule*`, `CommissionEntry` | `Sales/SalesCartService`, `SalesInvoiceService`, `SalesChallanService`, `SalesReturnService`, `SalesReturnReversalGuard`, `SalesReturnableQty`, `CustomerPaymentService`, `CommissionService`, `BelowMinApprovalService`, `SalesAccess`, `SalesAuditService` |
| 3 | **Inventory / Stock** | `admin/stock`, `stock-take`, `warehouse-transfers`, `stock-adjustments` (inside `admin/stock` prefix) | `StockTransaction`, `WarehouseStock`, `StockTake*` (4), `StockAdjustment*` (3), `WarehouseTransfer` (+Item), `DamageInvoice` (+Item, Reason, Attachment) | `Stock/StockService`, `StockAvailabilityService`, `StockTakeService` (2,932 lines), `StockAdjustmentService`, `WarehouseTransferService`, `DamageService`, `UomConversionService`, `AbcClassificationService`, `*AuditService`, `*ShadowService` |
| 4 | **Purchasing** | `admin/purchase-orders`, `purchase-receives`, `purchase-returns`, `supplier-transactions` | `PurchaseOrder` (+Item), `PurchaseReceive` (+Item), `PurchaseReturn` (+Item), `SupplierPayment`, `SupplierLedger` | `Purchase/PurchaseOrderService`, `PurchaseReceiveService`, `PurchaseReturnService`, `Accounting/SupplierTransactionService` |
| 5 | **Branch demand / inter-branch** | `admin/branch-demands`, `branch-demand-shadow`, `shadow-mode`, `branch-demand-repricing` | `BranchDemand`, `BranchDemandItem`, `BranchDemandRepricing`, `*Settlement` (2) | `BranchDemand/BranchDemandService` (1,320), `BranchIntercompanyService` (1,213), `BranchDemandRepricingService`, `BranchDemandShadowService`, `DemandItemFifoResolver` |
| 6 | **Accounting / finance** | `admin/accounting`, `fiscal-years`, `money-transfers`, `other-incomes`, `other-expenses`, `manual-journals`, `employee-transactions`, `bank-reconciliation`, `fixed-assets` | `JournalEntry`, `JournalLine`, `FiscalYear`, `FiscalPeriod`, `MoneyTransfer`, `OtherIncome`, `OtherExpense`, `ManualJournal` (+Line), `EmployeeTransaction`, `BankReconciliation*`, `FixedAsset`, `AssetDisposal` | `Accounting/*` (17 services: journal posting/reversal, period close, sub-ledgers, reconciliation, depreciation, bank rec) |
| 7 | **Approvals** | `admin/approvals` | `ApprovalWorkflow`, `ApprovalRequest`, `ApprovalStep`, `ApprovalAction` | `Approval/ApprovalService` |
| 8 | **Budgeting / dimensions** | `admin/budgets`, `dimensions` | `Budget`, `BudgetLine`, `Dimension`, `DimensionValue` | `Budgeting/BudgetService`, `DimensionReportingService` |
| 9 | **Consolidation** | `admin/consolidation` | `ConsolidationRun`, `EliminationRule`, `EliminationEntry` | `Consolidation/ConsolidationService` |
| 10 | **Compliance / system** | `admin/compliance`, `audit`, `notifications` | `SystemPolicy`, `NotificationRule*`, `DatabaseBackup`, `Menu`, `RoleMenuPermission`, `UserMenuPermission` | `Compliance/SystemPolicyService`, `Notification/*`, `MenuService`, `DatabaseBackupService` |
| 11 | **Reports & dashboard** | `admin/reports`, `dashboard`, `admin/archive`, CSV exports | — | `Reports/ReportService`, `Reports/CteReportService`, `Reports/DamageReportService`, `Dashboard/*` (5 metric services), `Export/CsvExporter`, `Helpers/ReportsCatalog` |
| 12 | **Help / realtime / archive** | `help`, `sse`, `ui-preview` | — | `Help/HelpService`, `Archive/Services/ArchiveService` |

Initial AI BI scope (Sales + Inventory) maps to modules **2** and **3**, with unavoidable dependencies on **1** (master data), **5** (branch demand writes stock movements), **4** (purchases write stock movements), and **6** (GL postings mirror every sale).

---

## 6. Access-control architecture **[Verified]**

This section matters directly to the BI service because it determines what any database connection can see.

### 6.1 Roles

10 canonical roles in 3 tiers — `config/roles.php`: `superadmin`, `admin` (admin tiers); `manager`, `accountant`, `salesman`, `warehouse_manager`, `dispatcher`, `hr`, `user`, `other` (operational). Role is read from the **Employee** relationship (`User::getRole()`), not a column on `users`.

### 6.2 Four enforcement layers (defence in depth)

| Layer | Mechanism | Where |
|---|---|---|
| 1. Eloquent global scope | `BranchScope` — non-admin users only see rows of their session branch | `app/Models/Scopes/BranchScope.php`; applied in e.g. `SalesInvoice.php:88-91` |
| 2. Route middleware | `role:…` (`EnsureRole`), `branch.isolation` (`EnforceBranchIsolation`), `EnsureMenuPermission` | `routes/web.php`; `app/Http/Middleware/` |
| 3. Policy | 22 policies via `$this->authorize()` | `app/Policies/` |
| 4. **PostgreSQL Row-Level Security** | 41 tables `ENABLE` + `FORCE ROW LEVEL SECURITY`; 196 policies in baseline SQL | `database/sql/07_views_triggers_constraints.sql:474-…`; `08_budgeting_and_dimensions.sql` |

### 6.3 RLS mechanics — critical for BI **[Verified from baseline SQL; live DB to confirm in 1.2]**

- Every authenticated request runs `SetAppBranchId`, which issues `SET app.branch_id = <int>; SET app.is_admin = true|false; SET app.request_path; SET app.request_ip; SET app.request_id` (`app/Http/Middleware/SetAppBranchId.php:73-79`).
- Policies follow one pattern (`07_views_triggers_constraints.sql:511`):
  `USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int)`
- The file header states: *"Direct psql sessions without SET app.branch_id will see NO branch data (deny by default)"* and *"FORCE ROW LEVEL SECURITY makes even the table owner subject to policies"* (`:490-493`).

**RLS-protected tables (41, baseline):** `accounting_periods, branch_cash, branch_demands, branch_expenses, branch_ledger, branch_product_cost, budgets, cash_ledger, customer_ledger, customer_payments, customers, damage_invoices, dimension_values, document_sequences, employee_ledger, employee_transactions, employees, journal_entries, manual_journals, money_transfers, notification_rule_recipients, notification_rules, notifications, other_expenses, other_incomes, purchase_orders, purchase_receives, purchase_returns, sales_challans, sales_draft_carts, sales_invoices, sales_returns, stock_adjustments, stock_take_items, stock_take_sessions, stock_take_warehouses, supplier_ledger, supplier_payments, suppliers, warehouse_transfers, warehouses`.

**Not in the baseline RLS list (notable):** `products`, `product_categories`, `product_groups`, `sales_invoice_items`, `sales_challan_items`, `sales_return_items`, **`stock_transactions`**, **`warehouse_stock`**, `branches`, `ledgers`, `users`. **[Hypothesis]** these tables have no `branch_id` column and are scoped by join (`warehouse → branch`) or are global master data. Verify in 1.2.

**Implication for BI:** a newly created read-only role that connects without setting the GUCs will receive **zero rows** from `sales_invoices`, `customers`, `warehouses`, etc. The BI service must explicitly set `app.branch_id` / `app.is_admin` per connection according to the requesting user's identity — which is also an opportunity to reuse RLS as a second enforcement layer. **[Decision]** whether the BI role should ever set `app.is_admin = true` (owner-wide analytics) or only per-branch.

### 6.4 System policy modes **[Verified]**

`system_policies` table, one active row: `NORMAL`, `INVESTIGATION` (all users, incl. superadmin, see only current fiscal year — implemented as the `ApplySystemPolicyScope` Eloquent scope clamping a per-model date column, e.g. `invoice_date` for `SalesInvoice`), `READ_ONLY`, `MAINTENANCE`, `EMERGENCY` (the last three marked "future"). `BlockWritesDuringInvestigation` middleware exists. **This clamp is application-layer only** — a direct SQL connection is not affected.

### 6.5 Fiscal calendar **[Verified: presence]**

`fiscal_year_id` on transactional models (`BelongsToFiscalYear` concern), `fiscal_years`, `fiscal_periods`, `accounting_periods`, period-close logs, `config/fiscal.php`, `FiscalYearResolver`. **[Unknown]** fiscal year start month, period status semantics, and how "closed" periods block edits — Session 1.2/1.3.

---

## 7. Existing reporting and analytics assets **[Verified]**

These are the owner's current, production-tested definitions. They are the primary **ground truth to reverse-engineer KPI definitions from** in Phase 2.

### 7.1 Reports catalogue — 32 reports in 6 categories (`app/Helpers/ReportsCatalog.php`)

| Category | Reports (catalogue title → controller) |
|---|---|
| Sales & Revenue | Date Wise Sales (`ReportController::revenueOverview`), Dispatch/Sales Funnel (`SalesFunnelController`), Invoice Details / Gross Margin (`grossMarginCte` → `CteReportService::grossMargin`), Customer Performance (`CustomerPerformanceController` — CLV, churn risk) |
| Purchase & Payables | Supplier-wise Purchase, Supplier Due (payable aging), Customer Due (receivable aging) |
| Inventory & Stock | Stock Report (`productStockAnalysis` → `ReportService::stockValuation`), Product Movement, Warehouse Transfer Summary, ABC Classification (`mv_product_abc_classification`) |
| Finance & Control | Trial Balance, P&L, Cash Flow, Balance Sheet, General Ledger, Journal Entries, Day Book, Branch Intercompany, Branch-wise Ledger, Budget Variance |
| Operations | Sales Audit Checklist (+ run), Purchase Audit, Stock Take Variance (+export, GL drill-down), Stock Take Weekly, Branch Demand Weekly, Damage Report, Reconciliation Hub |
| CTE Reports | Today Summary, AR Aging, General Ledger, Gross Margin — single-query PostgreSQL CTE aggregations (`CteReportService`) |

### 7.2 Dashboard metric services (`app/Services/Dashboard/`)

`SalesPerformanceMetricsService` (sales KPIs, sales trend, sales by product group, top customers, customer acquisition), `CollectionMetricsService` (collection KPIs, receivable aging, return KPIs, payment-mode mix), `OperationalMetricsService` (velocity, pipeline snapshot, work pattern, activity summary), `StockDisciplineMetricsService` (stock discipline, accuracy KPIs), `CommissionMetricsService`, `ApprovalWorkloadService`. Consumed by `UserPerformanceDashboardController` (782 lines, the `/dashboard` route) and `DashboardApiController`. Results cached 60 s (`config/reports.php`).

### 7.3 Materialized views — 8 (`database/sql/10_materialized_views.sql`)

`mv_ledger_balances`, `mv_ar_aging`, `mv_ap_aging`, `mv_stock_valuation`, `mv_journal_entry_summary`, `mv_branch_intercompany`, `mv_product_movement_summary`, `mv_commission_summary`, plus `mv_product_abc_classification` (defined in `03_stock.sql`). Refreshed by `reports:refresh` **every 5 minutes** (`routes/console.php:12-13`), `REFRESH … CONCURRENTLY` by default; refreshes are logged in `mv_refresh_log`. ABC view also refreshed by a **pg_cron** job `stock-take-abc-refresh`. **Implication:** MV data may be up to ~5 minutes stale; base tables are real-time.

### 7.4 Plain views, export, audit

Views: `v_journal_entries_with_lines`, `v_listen_notify_channels`. CSV export pipeline (`Export/CsvExporter`, `CsvExportController`) with `export_audit_log` (append-only, 365-day retention) and a 365-day cap on export ranges (`config/reports.php`).

---

## 8. Sales components (located) **[Verified: file inventory; rules = Session 1.3]**

### 8.1 Tables / models

| Model | Table | Notes read from docblocks **[Hypothesis until 1.3]** |
|---|---|---|
| `SalesInvoice` | `sales_invoices` (**PARTITION BY RANGE(invoice_date)**, monthly; PK `(id, invoice_date)`) | Workflow `draft → confirmed → challan_issued → paid → reversed/cancelled`; `due_amount` is a **generated column** `total_amount − paid_amount`; soft deletes; dual reversal signal: `status='reversed'` **and** `is_reversed` flag (`SalesInvoice.php:227-230`) |
| `SalesInvoiceItem` | `sales_invoice_items` | `amount` generated `qty × rate`; `warehouse_id` NULL until godown assigns; snapshots `price_min/max/default`, `cost_rate`, `price_classification` |
| `SalesInvoiceDispatch` | `sales_invoice_dispatches` | `ordered_qty` vs `dispatched_qty` pipeline |
| `SalesChallan` / `…Item` | `sales_challans`, `sales_challan_items` | Delivery document; **stock OUT happens at challan issue** (`SalesInvoice.php:17`); `issue_cost` is a parent-level summary (deprecated as per-item COGS source — `ReportController.php:1023-1031`) |
| `SalesReturn` / `…Item` | `sales_returns`, `sales_return_items` | `status created|confirmed|reversed`; separate `total_amount` (revenue reversal) and `cogs_amount`; `condition_state` (Good/Damage) |
| `CustomerPayment` | `customer_payments` | Payments; allocations via `invoice_payment_allocations` |
| `CustomerLedger` | `customer_ledger` | AR sub-ledger (running balance) |
| `Customer` | `customers` | `credit_limit`, `opening_balance`, `balance_type`, `branch_id`, `sales_person_id`; FTS `search_vector` |
| `SalesDraftCart` | `sales_draft_carts` | Pre-invoice cart; stale drafts auto-cancelled daily 02:00 |

### 8.2 Services and controllers

`Sales/SalesInvoiceService` (`finalizeFromCart`, `cancelInvoice`, `updateInvoice`, `assignDispatchers`, `callItADay`), `SalesChallanService`, `SalesReturnService` + `SalesReturnReversalGuard` + `SalesReturnableQty`, `CustomerPaymentService` (1,202 lines), `SalesCartService`, `CommissionService`, `BelowMinApprovalService` (below-minimum-price approvals), `SalesAuditService`/`SalesAuditLogger`. Controllers: `SalesInvoiceController` (1,216), `SalesChallanController`, `SalesReturnController`, `CustomerPaymentController`, `SalesFunnelController`, `CustomerPerformanceController`, `SalesBelowMinApprovalController`, `SalesCartController`. API: `Api/V1/Sales/*` (6 controllers).

### 8.3 Observed inconsistency — flagged, not resolved

"Sales" is filtered differently across existing read paths:

| Read path | Status filter | Evidence |
|---|---|---|
| `revenueOverview` (Date Wise Sales Report) | **none** — only `deleted_at IS NULL` (drafts, cancelled, reversed all included) | `ReportController.php:998-1010` |
| `customerPerformance` | `status NOT IN ('draft','cancelled')` (reversed included unless soft-deleted) | `ReportController.php:1058-1061` |
| `Customer::salesInvoices()` docblock | advises `is_reversed = false AND status NOT IN ('cancelled')` | `Customer.php:143-146` |

This is exactly the kind of ambiguity the master instruction warns about. **No definition is adopted here.** Session 1.3 must trace the lifecycle in `SalesInvoiceService`/`SalesChallanService`/`SalesReturnService` and confirm with the owner which statuses constitute "a sale" for each KPI.

---

## 9. Inventory components (located) **[Verified: file inventory; rules = Session 1.4]**

### 9.1 Tables / models

| Model | Table | Notes read from docblocks **[Hypothesis until 1.4]** |
|---|---|---|
| `StockTransaction` | `stock_transactions` (**PARTITION BY RANGE(transaction_date)**; PK `(id, transaction_date)`) | **Immutable append-only ledger = single source of truth (SSOT)**. Signed `qty` (+IN / −OUT), snapshotted `rate`, generated `total_value`. `reference_type` ∈ 14 values: `purchase_receive, purchase_return, sales_challan, sales_return, stock_adjustment, stock_take, warehouse_transfer, damage, branch_demand, demand_send, demand_receive, demand_reversal, opening_balance, reversal`. Reversal = new opposite row; original flagged `is_reversed`. Balance = sum of non-reversed rows (`StockTransaction.php:9-33, 99-114, 138-141`) |
| `WarehouseStock` | `warehouse_stock` | **Snapshot of current balance**; composite PK `(warehouse_id, product_id)`; `qty`, `avg_cost` (perpetual moving average), generated `stock_value = qty × avg_cost`; "re-playable from scratch — see `StockService::replay`" (`WarehouseStock.php:7-25`) |
| `Warehouse` | `warehouses` | Belongs to a branch; `is_frozen_for_count` |
| `Product` | `products` | `purchase_rate`, `sales_rate`, `min_stock`, `max_stock`, `reorder_level`, `unit`, FTS |
| `ProductUomConversion`, `UnitOfMeasure` | `product_uom_conversions`, `units_of_measure` | Carton→Pcs conversions; base unit = product's `unit` |
| `StockTake*` | `stock_take_sessions/_warehouses/_items/_audit_log/_policies` | Physical counts, variance posting |
| `StockAdjustment*` | `stock_adjustments/_items/_audit_log` | "Bookkeeping correction tool" (opening balances, migration, UOM fixes); two-phase draft → submit → approve → confirm; accountant/admin only (`routes/web.php:491-521`) |
| `WarehouseTransfer` (+Item) | `warehouse_transfers`, `warehouse_transfer_items` | Inter-warehouse moves |
| `DamageInvoice` (+Item, Reason, Attachment) | `damage_invoices`, `damage_invoice_items`, `damage_reasons` | Damage/loss tracking |

### 9.2 Services and controllers

`Stock/StockService` (`applyTransaction`, `reverseTransaction`, `getWarehouseQty/AvgCost`), **`StockAvailabilityService`** — distinguishes **physical qty**, **available qty**, and **pipeline qty** per branch/warehouse (`StockAvailabilityService.php:69-177`), `StockTakeService`, `StockAdjustmentService` + `StockAdjustmentReconcileService` (drift between `warehouse_stock` and the ledger; `rebuildSnapshot` is admin-only and destructive), `WarehouseTransferService` + `WarehouseTransferShadowService`, `DamageService` + `DamageIntegrityService`, `UomConversionService`, `AbcClassificationService`. Controllers: `StockTransactionController` (transactions, warehouse-stock, availability, breakdown, drift), `StockTakeController` (1,356), `StockAdjustmentController`, `WarehouseTransferController`, `DamageController`. Commands: `stock:reconcile-drift` (daily 03:00), `StockReplayVerify`, `StockManualVerify`. API: `Api/V1/StockAdjustment`, `StockTake`, `WarehouseTransfer`.

### 9.3 Concepts that must be pinned down in 1.4

- **Three "stock" numbers** (physical / available / pipeline) — which one does "current stock" mean in a given question?
- **Stock leaves at challan issue, not at invoice** — so `SUM(sales_invoice_items.qty)` ≠ stock out.
- **Valuation** = moving-average cost in `warehouse_stock.avg_cost`; `mv_stock_valuation` exists — its formula and freshness must be verified.
- **UOM**: whether `sales_invoice_items.qty` is in base units or sale units **[Unknown]**.
- **Branch demand** (`demand_send/receive/reversal`) and **warehouse transfers** move stock between locations without a sale or purchase.

---

## 10. Scheduled and background work — three layers **[Verified]**

| Layer | Jobs | Evidence |
|---|---|---|
| Laravel scheduler (cron `* * * * *`) | `reports:refresh` every 5 min; `sales:cancel-stale-drafts` daily 02:00; `stock:reconcile-drift` daily 03:00; `partition:export-parquet`; `partition:verify-join` & `partition:measure-perf` weekly; `depreciation:post-monthly`; `budget:variance-report` monthly | `routes/console.php`; `deployment/cron` |
| Supervisor | `queue:work` ×2 (`--sleep=3 --tries=3 --max-time=3600`); `listen-notify:worker` ×1 (exactly one) | `supervisor/*.conf` |
| PostgreSQL `pg_cron` | `stock-take-stale-session-reminder`, `stock-take-abc-refresh` | `database/migrations/2025_08_04_000001_phase12_pg_cron_stock_take_jobs.php:200-219` |

Partition maintenance: `FiscalYearPartitionService`, `DetachFiscalYearPartitions`, `ExportArchivedPartitionsToParquet`, `System/PartitionHealthController` — old partitions are detached and archived, so **historical ranges may not be fully online**. **[Unknown]** which partitions are currently attached.

---

## 11. Existing documentation inventory **[Verified]**

| Document | Content | Notes |
|---|---|---|
| `README.md` | Project snapshot, repo structure, exclusions, quick start | Slightly stale counts |
| `deployment/DEPLOYMENT.md` | 15-section server provisioning guide | Paths are examples |
| `supervisor/README.md` | Worker setup and ops | — |
| `laravel/README.md` | CSS build | Says "Laravel 11" (stale) |
| `laravel/resources/help/**` (220 PHP pages) | **In-app contextual help for every screen** — business-level descriptions of each module, workflow, and audit page | Rich, current, closest thing to a business glossary in the repo |
| `app/Http/Controllers/Api/ApiDocController.php` | Self-contained interactive API reference at `GET /api/docs` (≈100 endpoints) + `CheckApiDocDrift` command | — |
| Code comments | Extensive; reference design docs by name (`avg_cost_rule.md`, `reports-catalog.md`, `csv-export.md`, `dashboards.md`, `materialized-views.md`, `ISSUES_REGISTER`) | **These design docs are NOT in this repo** — `README.md:84` confirms `AI_CONTEXT/` and `docs/` were excluded from the clean repo |

> **[Decision]** The original `sajidchowdhury/debugRC` repository contains `AI_CONTEXT/` (4.2 MB of architecture docs) and `docs/` (3.8 MB). Access to them would substantially accelerate Phases 1–2. Owner to confirm whether they can be shared (read-only) for this project.

---

## 12. Findings most relevant to the AI BI programme (ranked)

1. **RLS deny-by-default on 41 tables** — a direct DB connection sees nothing on core sales tables unless `app.branch_id`/`app.is_admin` are set. Design the BI connection to set these per user context; never use `rcerp_app` for BI. *(§6.3)*
2. **Inventory SSOT is an append-only ledger** with reversal rows; balances are sums of non-reversed rows, snapshotted in `warehouse_stock`. *(§9.1)*
3. **"Sale" is not consistently filtered** across existing reports — KPI definitions must be settled with the owner before any SQL is generated. *(§8.3)*
4. **Composite PKs and trigger-enforced FKs on partitioned tables** — `information_schema`/`pg_constraint` will **not** show child→parent FKs to `sales_invoices`/`stock_transactions`; Session 1.2 must also read trigger functions and application code. SQL generation must always carry the partition-key predicate. *(§8.1, §9.1)*
5. **Materialized views are ≤5 min stale** — fine for trends, not for "right now". *(§7.3)*
6. **Branch is the dominant access dimension**; stock tables are scoped via warehouse→branch, not RLS. *(§6.3, §9.1)*
7. **A rich set of owner-approved KPI implementations already exists** (32 reports, 6 dashboard services, 9 MVs) — Phase 2 should catalogue these before inventing new definitions. *(§7)*
8. **Operational tables and GL are written in parallel** for every transaction; reconciliation tooling exists (`ReconciliationService`, `SubLedgerReconcile`, `RunningBalanceReconcile`). Financial BI should read GL; sales/inventory BI should read operational tables. *(§5 module 6)*
9. **Archived partitions** may put older history offline — trend questions over long ranges need a data-availability check. *(§10)*
10. **Business-level in-app help pages (220)** are the best in-repo source for a business glossary. *(§11)*
11. **A code-level security self-check exists** (`php artisan sales:pen-test` — verifies RBAC + branch isolation) and should become a regression gate when BI integration adds routes or roles. *(§6)*

---

## 13. Unknowns carried forward

| # | Unknown | To resolve in |
|---|---|---|
| U1 | Does production run `d92b5cf`? Are all 222 migrations applied? | 1.2 |
| U2 | Actual deployment path (three candidates) | 1.2 |
| U3 | Live RLS state: which tables/policies exist today; GUC defaults on the database; whether any parameter-level `GRANT SET` restricts `app.*` | 1.2 |
| U4 | Which date partitions are attached vs archived | 1.2 |
| U5 | Which columns `branch_id` actually exists on (especially stock tables) | 1.2 |
| U6 | FK relationships enforced by trigger functions (`fn_fk_si_check`, `fn_st_reversal_fk_check`, …) — full list | 1.2 |
| U7 | Database functions (avg-cost, document sequences, negative-stock trigger, audit triggers) and their side effects on reads | 1.2 |
| U8 | `rcerp_app` actual privileges (owner? write? BYPASSRLS?) — needed to justify the dedicated read-only role | 1.2 |
| U9 | Fiscal year start month and period-close semantics | 1.2 / 1.3 |
| U10 | Whether `debugRC` design docs (`AI_CONTEXT/`, `docs/`) can be made available | Owner |
| U11 | UOM basis of `sales_invoice_items.qty` | 1.4 |
| U12 | Whether `mv_stock_valuation` equals `SUM(warehouse_stock.stock_value)` | 1.4 |

---

## 14. Evidence index (commands run, all read-only)

```bash
git status && git branch -vv && git remote -v && git rev-list --count HEAD && git tag
git shortlog -sn HEAD && git log --reverse --format='%h %ad %an %s' --date=short
git log --format='%h %ad %an %s' --date=short -25
cat laravel/composer.json laravel/package.json
grep -A3 '"name": "laravel/framework"' laravel/composer.lock
for d in app bootstrap config database public resources routes storage tests; do printf "%-12s %5s files\n" "$d" "$(find $d -type f | wc -l)"; done   # in laravel/
find app -type d | sort | while read d; do n=$(find "$d" -maxdepth 1 -type f -name '*.php' | wc -l); [ "$n" -gt 0 ] && printf "%-50s %4s\n" "$d" "$n"; done
for d in app/*/; do printf "%-30s %7s lines\n" "$d" "$(find $d -name '*.php' -exec cat {} + | wc -l)"; done
find app/Models app/Services app/Archive app/Http/Controllers -name '*.php' | sort | xargs wc -l
wc -l routes/*.php
grep -nE "Route::prefix\('" routes/web.php
grep -cE "^\s*Route::get\(" routes/web.php   # (+ post/put/delete/other)
find database/sql -type f | sort | xargs wc -l
grep -hoiE "CREATE TABLE (IF NOT EXISTS )?[a-z_]+" database/sql/*.sql | awk '{print $NF}' | sort -u
grep -niE "CREATE MATERIALIZED VIEW" database/sql/10_materialized_views.sql
grep -rniE "ROW LEVEL SECURITY" database/sql/ | sed -E 's/.*ALTER TABLE (ONLY )?([a-z_]+).*/\2/' | sort -u
grep -rciE "CREATE POLICY" database/sql/
grep -rlE "app\.branch_id" database/sql/ app/
grep -nE "PARTITION BY RANGE" database/sql/*.sql database/migrations/*.php
grep -nE "Schedule::|->(daily|hourly|everyMinute|weekly|monthly|dailyAt|monthlyOn|weeklyOn|everyFiveMinutes)\(" routes/console.php
find resources/help -type f | sort
grep -nE "^\s*public function [a-zA-Z]+\(" app/Services/Dashboard/*.php app/Services/Reports/*.php app/Http/Controllers/Admin/ReportController.php app/Services/Stock/StockService.php app/Services/Stock/StockAvailabilityService.php app/Services/Sales/SalesInvoiceService.php
grep -rhoE "function test[A-Za-z_]+" tests/ | wc -l
grep -nE "command=|numprocs|user=" supervisor/*.conf
git ls-files | grep -E "(^|/)\.env$"   # → none
```

Files read in full or in large part: `README.md`, `laravel/composer.json`, `app/Models/{SalesInvoice,SalesInvoiceItem,StockTransaction,WarehouseStock,Product,Customer,Warehouse}.php`, `app/Helpers/ReportsCatalog.php`, `app/Http/Middleware/{SetAppBranchId,EnsureRole,ApiAuth}.php`, `config/{roles,reports}.php`, `app/Models/SystemPolicy.php`, `app/Traits/ApplySystemPolicyScope.php`, `database/sql/07_views_triggers_constraints.sql:470-580`, `routes/web.php:120-146, 420-634`, `app/Http/Controllers/Admin/ReportController.php:990-1114`.

---

*End of document. Next: Session 1.2 — Database Architecture Discovery (read-only catalog inspection; see `SESSIONS/SESSION_001_1_REPOSITORY_DISCOVERY.md` §12).*
