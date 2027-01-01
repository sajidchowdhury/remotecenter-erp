# Database Relationships — Remote Center ERP

| | |
|---|---|
| **Document** | `DATABASE/DATABASE_RELATIONSHIPS.md` |
| **Phase / Session** | Phase 1 — Session 1.2, part A |
| **Date** | 2027-01-02 |
| **Commit examined** | `main` @ `d92b5cf` |
| **Evidence level** | **[Verified: repo]** — layers 1–3 below; the live set of layers 2–3 is pending part B |
| **Companion file** | `ELOQUENT_RELATIONSHIPS_REPO.md` — all 234 `belongsTo` edges and 72 reverse edges |

Relationships in this ERP are expressed in **three different layers**. Any AI-generated join must be justified by at least one of them, and the three do not fully agree.

| Layer | Where it lives | Count (repo) | Enforced by |
|---|---|---|---|
| **1. Declarative foreign keys** | `pg_constraint` (created by baseline SQL) | **192 single-column edges on 74 of 102 tables** | PostgreSQL |
| **2. Trigger-enforced FKs** | trigger functions created by migrations (`fn_fk_si_check`, `fn_st_reversal_fk_check`, `fn_fk_ce_si_check`, `fn_trg_branch_demand_repricing_journal_entry_id_debtor_je_fk`, …) | ≥ 4 functions; children of partitioned parents | PL/pgSQL `BEFORE INSERT/UPDATE` triggers |
| **3. Application relationships** | Eloquent `belongsTo`/`hasMany`/… in `app/Models` | **234 distinct `belongsTo` edges**, 66 `hasMany`, 4 `hasOne`, 2 `belongsToMany` | Laravel only |

**Overlap (layers 1 vs 3):** 156 of the 234 Eloquent `belongsTo` edges have a declarative FK; **78 do not** and are enforced only by code or by trigger functions.

Why layer 2 exists: PostgreSQL 12–17 cannot declare a foreign key **to** a partitioned table, and `sales_invoices` and `stock_transactions` are partitioned. Every child that points at them therefore uses a trigger — and the baseline shows exactly that: *no declarative FK points into `sales_invoices` or `stock_transactions`*. `stock_adjustment_items.stock_transaction_id` is the single declarative FK into the ledger, declared on `(stock_transaction_id, stock_transaction_date)` and described in the model as a later migration addition.

---

## 1. Sales domain — relationship map **[Verified: repo]**

```
branches (5) ──< customers ──< sales_invoices (PARTITION BY invoice_date; PK id+invoice_date; RLS) >── employees (salesman_id)
                     │                │  │  │  │
                     │                │  │  │  └──< sales_invoice_dispatches >── products / warehouses        (no FK → parent; trigger/app)
                     │                │  │  └─────< sales_invoice_dispatchers >── employees (pivot, dispatch_role)
                     │                │  └────────< sales_invoice_items >── products, warehouses (warehouse_id NULL until godown)
                     │                └───────────< sales_challans (PARTITIONED by migration; RLS) ──< sales_challan_items >── products/warehouses
                     │                                 │  (stock OUT recorded in stock_transactions with reference_type='sales_challan')
                     │                                 └──< sales_returns (PARTITIONED by migration; RLS) ──< sales_return_items ──> sales_invoice_items
                     │                                      │                                                       └──> damage_invoices
                     │                                      └──> customers
                     ├──< customer_payments (PARTITIONED by migration; RLS) >── banks, employees (collected_by)
                     │          └──< invoice_payment_allocations >── sales_invoices   (M:N payment ↔ invoice; no-overallocation trigger)
                     └──< customer_ledger (PARTITIONED transaction_date by migration; RLS; running balance) ──> journal_entries

journal_entries (PARTITIONED by migration) ──< journal_lines >── ledgers
   ▲ referenced by: sales_invoices (journal_entry_id = revenue JE, cogs_journal_entry_id), sales_challans (journal_entry_id,
     adjustment_journal_entry_id), sales_returns (journal_entry_id, cogs_journal_entry_id), customer_payments (journal_entry_id,
     intercompany_journal_entry_id), customer_ledger (journal_entry_id)
```

### Edge table (sales)

| Child | FK | → Parent | Declarative FK (baseline) | Trigger FK (migration) | Eloquent |
|---|---|---|---|---|---|
| `sales_invoice_items` | `sales_invoice_id` | `sales_invoices` | — | `fn_fk_si_check` **[Hypothesis: applies to this table — confirm from function body]** | `invoice()` |
| `sales_invoice_dispatches` | `sales_invoice_id` | `sales_invoices` | — | as above | `invoice()` |
| `sales_challans` | `sales_invoice_id` | `sales_invoices` | — | as above | `salesInvoice()` |
| `sales_returns` | `sales_invoice_id` | `sales_invoices` | — | as above | `salesInvoice()` |
| `invoice_payment_allocations` | `invoice_id` | `sales_invoices` | — | as above | `invoice()` |
| `sales_return_items` | `sales_invoice_item_id` | `sales_invoice_items` | YES | — | — (no relation method) |
| `sales_challan_items` | `sales_challan_id` | `sales_challans` | YES | — | `challan()` |
| `sales_return_items` | `sales_return_id` | `sales_returns` | YES | — | `salesReturn()` |
| `invoice_payment_allocations` | `payment_id` | `customer_payments` | — | — | `payment()` |
| `customer_payments` | `customer_id` | `customers` | — | — | `customer()` |
| `sales_returns` | `customer_id` | `customers` | — | — | `customer()` |
| `sales_invoices` | `customer_id` | `customers` | YES (`fk_si_customer`) | — | `customer()` |
| `sales_invoices` | `salesman_id` | `employees` | YES (ON DELETE SET NULL) | — | `salesman()` |
| `customers` | `sales_person_id` | `employees` | — | — | `salesPerson()` |
| `customer_ledger` | `customer_id` | `customers` | YES | — | `customer()` |
| `customer_ledger` | `branch_id` | `branches` | — | — | `branch()` |
| `sales_invoices`, `sales_challans`, `sales_returns`, `customer_payments` | `branch_id` | `branches` | YES | — | `branch()` |
| all transaction headers | `journal_entry_id`, `cogs_journal_entry_id`, … | `journal_entries` | YES (baseline) **[Unknown: whether partition conversion kept them — part B §10]** | — | `journalEntry()` etc. |
| `commission_entries` | `sales_invoice_id` | `sales_invoices` | — | `fn_fk_ce_si_check` (trigger `trg_fk_ce_si`) | — |

## 2. Inventory domain — relationship map **[Verified: repo]**

```
branches ──< warehouses (RLS) ──< warehouse_stock (PK warehouse_id+product_id; qty, avg_cost, stock_value) >── products (global, no branch_id)
                 │                     ▲ snapshot rebuilt from
                 │                     └──────────── stock_transactions (PARTITION BY transaction_date; PK id+transaction_date; APPEND-ONLY; NO branch_id, NO RLS)
                 │                                        │  qty (+IN / −OUT), rate, total_value, is_reversed, reversal_of_transaction_id (self, trigger FK)
                 │                                        │  reference_type + reference_id  → polymorphic link to the source document (NOT a FK)
                 │                                        ├── purchase_receive  → purchase_receives (PARTITIONED; RLS) ──< purchase_receive_items, purchase_orders, suppliers
                 │                                        ├── purchase_return   → purchase_returns
                 │                                        ├── sales_challan     → sales_challans            (stock leaves the warehouse HERE, not at invoice)
                 │                                        ├── sales_return      → sales_returns
                 │                                        ├── stock_adjustment  → stock_adjustments (PARTITIONED; RLS) ──< stock_adjustment_items (FK stock_transaction_id+date)
                 │                                        ├── stock_take        → stock_take_sessions ── stock_take_items (difference = physical − system)
                 │                                        ├── warehouse_transfer→ warehouse_transfers (from/to warehouse + branch; 2 JEs)
                 │                                        ├── damage            → damage_invoices (PARTITIONED; RLS) ── damage_invoice_items, damage_reasons, employee accountability
                 │                                        ├── branch_demand / demand_send / demand_receive / demand_reversal → branch_demands ── branch_demand_items (from/to warehouse)
                 │                                        └── opening_balance / reversal
                 products ──< product_price_history, product_uom_conversions >── units_of_measure ; products >── product_categories, product_groups
```

### Edge table (inventory)

| Child | FK | → Parent | Declarative FK | Trigger FK | Eloquent |
|---|---|---|---|---|---|
| `stock_transactions` | `product_id` | `products` | YES | — | `product()` |
| `stock_transactions` | `warehouse_id` | `warehouses` | YES | — | `warehouse()` |
| `stock_transactions` | `reversal_of_transaction_id` | `stock_transactions` | — (partitioned self-ref) | `fn_st_reversal_fk_check` (`trg_st_reversal_fk`) | `reversalOf()` |
| `stock_adjustment_items` | `stock_transaction_id, stock_transaction_date` | `stock_transactions` | YES (composite) | — | `stockTransaction()` |
| `warehouse_stock` | `warehouse_id`, `product_id` | `warehouses`, `products` | YES (both) | — | `warehouse()`, `product()` |
| `warehouses` | `branch_id` | `branches` | YES | — | `branch()` |
| `sales_challan_items`, `sales_return_items`, `purchase_receive_items`, `sales_invoice_items`, `sales_invoice_dispatches` | `product_id`, `warehouse_id` | `products`, `warehouses` | YES | — | `product()`, `warehouse()` |
| `stock_adjustments` | `warehouse_id`, `branch_id`, `journal_entry_id` | `warehouses`, `branches`, `journal_entries` | YES | — | yes |
| `warehouse_transfers` | `from_/to_warehouse_id`, `from_/to_branch_id`, 2× `journal_entry_id*` | `warehouses`, `branches`, `journal_entries` | YES | `enforce_same_branch_transfer` (branch consistency, not an FK) | yes |
| `warehouse_transfers` | `branch_demand_id` | `branch_demands` | — | — | `branchDemand()` |
| `branch_demand_items` | `branch_demand_id`, `product_id`, `from_/to_warehouse_id` | `branch_demands`, `products`, `warehouses` | YES | — | yes |
| `branch_demands` | `from_/to_branch_id`, `warehouse_transfer_id`, 2× `journal_entry_id*` | `branches`, `warehouse_transfers`, `journal_entries` | YES | — | yes |
| `damage_invoices` | `warehouse_id`, `branch_id`, `journal_entry_id` | `warehouses`, `branches`, `journal_entries` | YES | — | yes |
| `damage_invoices` | `accountable_employee_id`, `witness_employee_id`, `employee_ledger_entry_id`, `reason_code`, `recovery_journal_entry_id` | `employees`, `employee_ledger`, `damage_reasons`, `journal_entries` | — | — | yes (5 relations) |
| `products` | `unit` | `units_of_measure.code` | — | — | `baseUnit()` |

### The polymorphic ledger link — the single most important BI join rule

`stock_transactions.reference_type` ∈ {`purchase_receive`, `purchase_return`, `sales_challan`, `sales_return`, `stock_adjustment`, `stock_take`, `warehouse_transfer`, `damage`, `branch_demand`, `demand_send`, `demand_receive`, `demand_reversal`, `opening_balance`, `reversal`} and `reference_id` → the `id` of the corresponding document. **There is no FK and no database-level guarantee** that `(reference_type, reference_id)` is valid. The mapping of `reference_type` → table is **[Hypothesis]** from the model constant and service names; it will be confirmed in Session 1.4 from `StockService::applyTransaction()` callers and from part B §18b (values actually in use).

## 3. Cross-layer discrepancies to resolve **[Verified: repo; resolution pending]**

| # | Observation | Why it matters for BI | Resolve in |
|---|---|---|---|
| D1 | No declarative FK points into `sales_invoices` / `stock_transactions` (partitioned); children rely on trigger functions created by migrations | Join validity is guaranteed only if the triggers exist and are enabled on every partition | **Resolved (live, Part B):** 7 constraint triggers into `sales_invoices` + 1 self-reversal trigger on `stock_transactions`, all enabled; **one declarative composite FK into `stock_transactions` exists** (`stock_adjustment_items.stock_transaction_id, stock_transaction_date`); ~80 regular triggers enforce links into `journal_entries`/`journal_lines`. §5 |
| D2 | Several outgoing FKs are absent on tables that migrations later partitioned (`customer_payments.customer_id`, `sales_returns.customer_id`, `sales_challans.sales_invoice_id`, `sales_invoices.is`… — see the 78 app-only edges) | Orphan rows are *possible*; reconciliation queries must use `LEFT JOIN` + null checks or rely on the Eloquent layer's assumptions | **Confirmed and extended (live):** the three sub-ledgers lost their party FK (`customer_ledger → customers`, `supplier_ledger → suppliers`, `employee_ledger → employees`); `customer_payments` and `sales_returns` are RLS-protected but have no `customer_id` FK. Phase 2 orphan checks (off-peak) |
| D3 | `customers.sales_person_id`, `customer_payments.collected_by`, `damage_invoices.*employee*`, `products.unit → units_of_measure.code` have Eloquent relations but no FK | Salesman-performance and employee-accountability analyses depend on app-maintained integrity | Session 1.3 / Phase 2 |
| D4 | `sales_invoices.id` is unique only as `(id, invoice_date)` by constraint; `id` alone is an identity value | Joining children on `id` alone is logically what the app does, but BI queries should carry `invoice_date` where possible (also for pruning) | **Resolved (live):** `id` is `GENERATED ALWAYS AS IDENTITY` on the parent (one sequence) → unique across partitions. Still carry `invoice_date` for pruning. |
| D5 | `sales_return_items.sales_invoice_item_id` has a DB FK but no Eloquent relation | Item-level return↔sale matching must be done in SQL, not via models | Session 1.3 |
| D6 | Item/dispatch tables carry no `branch_id`; branch scoping is via the parent header | Every branch-scoped BI query on items must join the header | Design rule (Phase 2) |
| D7 | `products` is global (no `branch_id`, no RLS); stock is per `warehouse_id` → `warehouses.branch_id` | "Stock in branch X" = join `stock_transactions/warehouse_stock → warehouses.branch_id` | Design rule (Phase 2) |

## 4. Preliminary join rules for the AI BI SQL layer (to be formalised in Phase 2)

1. Join children to headers on the header's declared key; include the partition key (`invoice_date`, `transaction_date`) in predicates and, where available, in the join condition.
2. Scope every branch-dependent query through the header (`branch_id`) or through `warehouses.branch_id`; never assume items carry `branch_id`.
3. Treat `stock_transactions.reference_type/reference_id` as an application-level link; validate with a LEFT JOIN and report unmatched rows rather than silently dropping them.
4. Respect soft deletes on 38 models (`deleted_at IS NULL`) — item tables have none.
5. Respect the dual reversal signal (`status = 'reversed'` **and** `is_reversed`) and `is_reversed` on payments/returns/ledger rows until Session 1.3 fixes the canonical rule.
6. Use `ELOQUENT_RELATIONSHIPS_REPO.md` as the authoritative list of application-level joins; use `SCHEMA_CATALOG_REPO_BASELINE.md` for the declarative ones; after part B, add `pg_constraint`/trigger output as the third source.

---

## 5. Live relationship set (Part B, read-only inspection 2027-01-01 UTC) **[Verified: live]**

Source: `LIVE_VS_REPO_RECONCILIATION.md` §4 (generated by `scripts/extract/reconcile_live.py`). 244 declarative FK constraints on 95 tables (baseline SQL: 192 on 74). All triggers enabled.

### 5.1 Constraint triggers — the trigger-enforced foreign keys (23)

| Child table | Trigger | Function | Target |
|---|---|---|---|
| `sales_invoice_items` | `trg_fk_sii_si` | `fn_fk_si_check` | `sales_invoices` (partitioned) |
| `sales_invoice_dispatchers` | `trg_fk_sid_si` | `fn_fk_si_check` | `sales_invoices` |
| `sales_invoice_dispatches` | `trg_fk_sdis_si` | `fn_fk_si_check` | `sales_invoices` |
| `sales_challans` | `trg_fk_sc_si` | `fn_fk_si_check` | `sales_invoices` |
| `invoice_payment_allocations` | `trg_fk_ipa_si` | `fn_fk_si_check` | `sales_invoices` |
| `commission_entries` | `trg_fk_ce_si` | `fn_fk_ce_si_check` | `sales_invoices` |
| `sales_returns` | `trg_fk_sr_si` | `fn_fk_si_check` | `sales_invoices` |
| `stock_transactions` | `trg_st_reversal_fk` | `fn_st_reversal_fk_check` | `stock_transactions` (self, partitioned) |
| `invoice_payment_allocations` | `trg_ipa_no_overallocation` | `fn_ipa_no_overallocation` | business rule (Σ allocations ≤ invoice due), not an FK |
| `journal_entries` (×12) | `trg_je_del_cascade_<child>_<column>` | `fn_trg_<child>_<column>_je_cascade` | ON DELETE CASCADE emulations for children pointing at partitioned `journal_entries` (`branch_demand_repricing`, `branch_demands`, `customer_payments`, `sales_challans`, `stock_adjustments`, `stock_take_sessions`, `supplier_payments`, `warehouse_transfers`, …) |

### 5.2 Regular triggers that enforce links into the partitioned GL (~80)

For every child table with a `journal_entry_id`-style column there is a pair of triggers: `fn_trg_<child>_<column>_je_fk` (existence check into `journal_entries`) and, where cascade semantics are wanted, `fn_trg_<child>_<column>_je_cascade`. Affected children include `sales_invoices` (`journal_entry_id`, `cogs_journal_entry_id`), `sales_returns` (both), `sales_challans` (`journal_entry_id`, `adjustment_journal_entry_id`), `customer_payments` (+ intercompany), `supplier_payments`, `employee_transactions`, `money_transfers`, `other_incomes/expenses`, `purchase_receives/returns`, `warehouse_transfers` (2), `branch_demands` (2), `branch_demand_repricing` (2), `branch_ledger`, `cash_ledger`, `customer_ledger`, `supplier_ledger`, `employee_ledger`, `stock_adjustments`, `stock_take_sessions`, `damage_invoices`, `manual_journals`, `journal_posting_logs`, `elimination_entries`, `bank_reconciliations`, `bank_reconciliation_items`, `fixed-asset tables`; and into `journal_lines` (`bank_reconciliation_items.journal_line_id`, `stock_take_items.journal_line_id / revaluation_line_id`). **These relationships will not appear in `pg_constraint`; a metadata extraction for Phase 2 must parse `pg_trigger` as well.**

### 5.3 Declarative FKs into partitioned tables (1)

`stock_adjustment_items (stock_transaction_id, stock_transaction_date) → stock_transactions (id, transaction_date)` — `sai_stock_tx_fk`. Composite, includes the partition key. Proves the baseline comment "PG 12–17 cannot reference a partitioned table" is outdated; the project chose triggers for the other links anyway.

### 5.4 Outgoing FKs lost or changed vs the baseline SQL

| Table | Baseline FK | Live | Consequence |
|---|---|---|---|
| `customer_ledger` | `fk_cl_customer → customers` | **absent** (only `fiscal_year_id` FK) | `LEFT JOIN customers`; report orphans |
| `supplier_ledger` | `fk_sl_supplier → suppliers` | **absent** | same |
| `employee_ledger` | `fk_el_employee → employees` | **absent** (0 FKs) | same |
| `money_transfers` | `fk_mt_from_bank`, `fk_mt_to_bank` | replaced by `money_transfers_from_bank_id_fkey1`, `…_to_bank_id_fkey1` (+ branch FKs, fiscal-year FK) | none |
| `sales_invoices` | `fk_si_customer`, `fk_si_branch` | both present (deferrable) + `fiscal_year_id` + **two** identical `salesman_id → employees` FKs (`sales_invoices_salesman_id_fkey`, `sales_invoices_salesman_id_foreign`) | redundant constraint/index; hygiene item U23 |
| `stock_transactions` | none in baseline | `product_id`, `warehouse_id` (deferrable), `fiscal_year_id` | stronger than part A assumed |
| `journal_lines` | — | `journal_entry_id → journal_entries` is **trigger-enforced**, not declarative | join rule 1 applies |

### 5.5 Updated join rules (replace §4 items 1, 3, 6)

1. Children of `sales_invoices`, `stock_transactions`, `journal_entries`, `journal_lines` join to the parent on `id` (unique across partitions — identity on the parent) **and** carry the parent's date column in the predicate for pruning; referential integrity on these edges is trigger-maintained, so orphans are unlikely but not impossible if triggers were disabled during a restore (`session_replication_role = replica`).
3. `stock_transactions.reference_type/reference_id` remains an application-level link; the 14 values are confirmed by the live CHECK constraint.
6. Three sources of relationships for Phase 2 metadata: `pg_constraint` (244), `pg_trigger` (23 constraint + ~80 GL triggers), and `ELOQUENT_RELATIONSHIPS_REPO.md` (234 application edges, 78 without any DB enforcement).

---

*Part B completed 2027-01-02. Live FK/trigger/policy sets above come from the owner-run read-only inspection; the full diff is in `LIVE_VS_REPO_RECONCILIATION.md`.*
