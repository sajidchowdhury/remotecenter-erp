# Sales Data Model — Remote Center ERP

| | |
|---|---|
| **Document** | `DATABASE/SALES_DATA_MODEL.md` |
| **Phase / Session** | Phase 1 — Session 1.3 (Sales Module Discovery) |
| **Date** | 2027-01-02 |
| **Code examined** | `main` @ `53ea60b` (= production `e146e30` for all files cited; the two later commits are documentation only) |
| **Live schema** | from `SCHEMA_CATALOG_PRODUCTION.md` (inspection 2027-01-01 UTC) |
| **Status** | DRAFT — investigation complete; **awaiting owner review and the decisions in §14** |

Evidence tags: **[Verified: code]** read directly in the cited source · **[Verified: live]** read from the production catalog · **[Hypothesis]** inferred by reading, not executed — verify before relying on it · **[Unknown]** needs owner input or data · **[Decision]** owner approval required.

Path aliases (all under `laravel/`): `SVC` `app/Services/Sales/SalesInvoiceService.php` · `CHS` `…/SalesChallanService.php` · `SRS` `…/SalesReturnService.php` · `SRQ` `…/SalesReturnableQty.php` · `SRRG` `…/SalesReturnReversalGuard.php` · `CPS` `…/CustomerPaymentService.php` · `SLS` `app/Services/Accounting/SubLedgerService.php` · `JPS` `…/JournalPostingService.php` · `STK` `app/Services/Stock/StockService.php` · `SP`/`CM` `app/Services/Dashboard/SalesPerformanceMetricsService.php`/`CollectionMetricsService.php` · `PRH` `…/Dashboard/Concerns/PeriodRangeHelpers.php` · `CPC`/`SFC`/`RC` `app/Http/Controllers/Admin/CustomerPerformanceController.php`/`SalesFunnelController.php`/`ReportController.php` · `CTL` `…/SalesInvoiceController.php` · `SA` `app/Services/Sales/SalesAuditService.php` · `BFY` `app/Models/Concerns/BelongsToFiscalYear.php` · `M-<name>` `app/Models/<name>.php` · `D:L…` line in the owner-run catalog dump (not committed).

---

## 0. Purpose

Everything an analytical layer must know to compute sales, delivery, returns, receipts and receivables **the way this ERP actually does** — and to know where the ERP's own reports disagree with each other. It records facts and candidate definitions; it does **not** adopt KPI definitions (decision D3).

---

## 1. Tables in scope **[Verified: live]**

| Table | Key columns (live) | Partitioning / integrity | Role |
|---|---|---|---|
| `sales_invoices` | `id` (identity), `invoice_date`, `customer_id`, `salesman_id`, `sales_person`, `branch_id`, `sub_total`, `discount_amount`, `tax_amount`, `transport_cost`, `pre_challan_transport`, `pre_challan_total`, `total_amount`, `paid_amount`, **`due_amount` STORED = total − paid** (pos. 40), `payment_mode`, `status`, `is_godown_prepared`, `is_blank_godown_printed`, `is_challan_issued`, `challan_issued_at`, `journal_entry_id`, `cogs_journal_entry_id`, `is_reversed`, `reversed_*`, `is_soft_hold`, `call_a_day`, `created_by`, `fiscal_year_id`, `deleted_at` | RANGE(`invoice_date`), PK `(id, invoice_date)`, **id unique across partitions**; FKs customer/branch (deferrable), fiscal year, **two** `salesman_id` FKs; RLS forced; 18 indexes (5 partial) | header; workflow state lives here |
| `sales_invoice_items` | `sales_invoice_id`, `product_id`, `warehouse_id` (NULL until godown), `qty`, `rate`, **`amount` STORED = qty×rate**, `price_min/max/default`, `cost_rate`, `price_classification`, `branch_demand_item_id`, `below_min_override_id`, `fiscal_year_id` | no `branch_id`; link to header enforced by **constraint trigger** `trg_fk_sii_si` | one row per sale line — **split per FIFO demand allocation**, so several rows may share a product |
| `sales_invoice_dispatches` | `sales_invoice_id`, `product_id`, `warehouse_id`, `qty` (= ordered), `dispatched_qty`, `dispatched_ctn` | trigger FK | pipeline per product |
| `sales_invoice_dispatchers` | pivot invoice ↔ employee, `dispatch_role` | trigger FK | people |
| `sales_challans` | `challan_code`, `challan_date`, `sales_invoice_id`, `branch_id`, `transport_cost`, `transport_adjustment`, `issue_cost` (header Σ), `journal_entry_id` (COGS), `adjustment_journal_entry_id`, `is_reversed`, `is_dispatch_soft_hold`, `deleted_at`, `fiscal_year_id` | RANGE(`challan_date`); **no `status` column** | delivery document (one *active* per invoice) |
| `sales_challan_items` | `sales_challan_id`, `product_id`, `warehouse_id`, `qty`, `issue_rate`, **`cogs_amount` STORED = round(qty×issue_rate,2)** | no link to `sales_invoice_items` (only `product_id` via header) | per-line COGS |
| `sales_returns` | `return_code`, `return_date`, `sales_invoice_id` (trigger FK), `customer_id` (**no FK live**), `branch_id`, `total_amount`, `cogs_amount`, `status` ∈ created/confirmed/reversed, `journal_entry_id`, `cogs_journal_entry_id`, `is_reversed`, `confirmed_*`, `deleted_at`, `fiscal_year_id` | RANGE(`return_date`); RLS forced | return header |
| `sales_return_items` | `sales_return_id`, `sales_invoice_item_id` (nullable), `product_id`, `warehouse_id`, `qty`, `rate`, `original_cost`, `amount`, `condition_state` ∈ Good/Damage, `damage_invoice_id` | no `branch_id` | return lines |
| `customer_payments` | `payment_code`, `payment_date`, `customer_id` (**no FK live**), `branch_id`, `bank_id`, `payment_mode`, `amount`, `discount_amount`, **`transaction_type` ∈ receive/discount/write_off/payment**, `journal_entry_id`, `intercompany_journal_entry_id`, `is_reversed`, `collected_by`, `reference_no`, `deleted_at`, `fiscal_year_id` | **not partitioned live**; RLS forced; 14 indexes (4 partial) | receipts / discounts / write-offs / refunds |
| `invoice_payment_allocations` | `invoice_id` (trigger FK), `payment_id`, `allocated_amount` (>0), `created_at` | **no `branch_id`, no `fiscal_year_id`**; constraint trigger `trg_ipa_no_overallocation`; rows **hard-deleted** on payment cancel | M:N payment ↔ invoice |
| `customer_ledger` | `customer_id` (**no FK live**), `branch_id` (nullable), `transaction_date`, `transaction_type`, `reference_type`, `reference_id`, `debit`, `credit`, `balance` (insert-time snapshot), `journal_entry_id`, `is_reversed`, `fiscal_year_id` | RANGE(`transaction_date`); RLS forced | AR sub-ledger |
| `customers` | `customer_code`, `customer_name`, `branch_id`, `sales_person_id`, `credit_limit`, `opening_balance`, `balance_type` (live: all `debit`), `is_active`, `deleted_at` | RLS forced | master |
| `journal_entries` / `journal_lines` | `entry_date`, `entry_no`, `reference_type`, `reference_id`, `source`, `is_reversed`, `reversal_of_entry_id`, `branch_id` | RANGE(`entry_date`); all links **trigger-enforced** (`fn_trg_*_je_fk`) | GL |
| `stock_transactions` | `transaction_date`, `warehouse_id`, `product_id`, `qty` (signed), `rate`, `total_value`, `reference_type`, `reference_id`, `is_reversed`, `reversal_of_transaction_id` | RANGE(`transaction_date`); no `branch_id` | inventory ledger (sales rows: `sales_challan`, `sales_return`, `damage`, `reversal`) |

---

## 2. The sales state machine **[Verified: code]**

### 2.1 `status` and what it really means

`status` ∈ {`draft`, `confirmed`, `cancelled`, `reversed`} (CHECK, live). In application code:

| value | written by | meaning in practice |
|---|---|---|
| `draft` | `finalizeFromCart` (`SVC:201`) | **invoice exists, revenue + AR already posted** (§3 event 0); editable; may be awaiting godown |
| `confirmed` | `prepareGodown` (`CHS:295-305`) | **godown prepared** — items assigned to a warehouse; *not* "order confirmed", *not* delivered |
| `cancelled` | `cancelInvoice` (`SVC:529-538`, with `is_reversed=true`); pg_cron stale-draft job (status only) | draft cancelled; GL/AR reversed through the service path |
| `reversed` | **never written by any code path** (grep of `app/`; only read defensively `SA:220`, `CTL:920`, `SP:58`) | unreachable via the application |

### 2.2 Transitions

| # | Transition | Method | Guards | Also writes |
|---|---|---|---|---|
| T1 | *(cart)* → `draft` | `finalizeFromCart` (`SVC:86-485`) | customer/branch ids, active branch, non-empty validated cart (stock + price range), credit limit (+ override ≥ 10 chars), idempotency token | items, dispatch rows (`dispatched_qty=0`), **revenue JE**, **`customer_ledger` debit = total_amount**, `journal_entry_id`, dispatchers, `sale_created` audit, notification |
| T2 | `draft` → `confirmed` | `prepareGodown` (`CHS:117-314`) | draft, or godown-prepared-but-not-issued; blank-godown gate; warehouse + availability per item | `items.warehouse_id`, dispatch warehouse/ctn, optional transport edit (§4), `is_godown_prepared=true`, `godown_prepared_at` — **no stock, no GL** |
| T3 | `confirmed` → `draft` | `cancelChallan` (`CHS:561-699`) | challan not already reversed; no confirmed non-reversed return | COGS JE reversed, stock rows reversed (+qty), dispatch qty zeroed, challan `is_reversed=true`, flags reset to draft — **revenue JE untouched** |
| T4 | `draft` → `cancelled` | `cancelInvoice` (`SVC:496-552`) | `status='draft'`, no active challan, **no payment allocations**; reason ≥ 5 chars | revenue JE + ledger debit reversed; `is_reversed=true`, `reversed_at/by/reason`; `sale_cancelled` audit. Items/dispatches **kept** |
| T5 | `draft` → `draft` (edit) | `updateInvoice` (`SVC:584-911`) | draft, not godown-prepared, not issued, no payments | old JE + ledger reversed; items/dispatches **hard-deleted** and re-created; new JE + ledger; re-snapshots prices |
| T6 | `draft` → `cancelled` (status only) | pg_cron SQL (`2025_01_20_000009:92-95`) | draft, not prepared/issued, > 14 days old | **no GL/AR reversal, `is_reversed` stays false** — **inert in production: pg_cron is not installed** **[Verified: live, F16]** |

### 2.3 Flags and reachable combinations **[Verified: code]**

| Flag | Set / reset | Reachable combinations |
|---|---|---|
| `is_godown_prepared` | set with `status='confirmed'` (`CHS:295-305`); reset with return to draft (`CHS:672-673`) | `confirmed` ⇔ `is_godown_prepared=true` via app code. The invoice list's "pending godown" chip filters on `status='confirmed' AND is_godown_prepared=false` (`CTL:1029-1033`) — **unreachable through the app** (legacy rows **[Unknown]**) |
| `is_challan_issued` | set at challan issue with `challan_issued_at`, `cogs_journal_entry_id` (`CHS:500-507`); reset on challan cancel | `confirmed` + `is_challan_issued=false` = **godown prepared, not delivered** (normal open-pipeline state); `true` ⇒ stock out + COGS posted |
| `is_blank_godown_printed` | first print only, never reset | informational gate for first godown prep |
| `is_reversed` | only `cancelInvoice` | always with `status='cancelled'` via the app (T6 inert) |
| `is_soft_hold` | from the form (`SVC:205`); **no logic reads it** | informational only |
| `call_a_day` | `callItADay` (`SVC:1008-1016`) | UI hide flag — "no GL, ledger, or stock impact" (`SVC:973`) |

**Therefore, in practice:** `draft` = billed-not-picked · `confirmed ∧ ¬is_challan_issued` = picked-not-delivered · `is_challan_issued` = delivered · `cancelled` = voided draft (GL reversed) · `reversed` = never.

---

## 3. Chronology of writes — when each fact is recognised **[Verified: code]**

| # | Event | Tables written | Recognised |
|---|---|---|---|
| 0 | **Cart finalized** (`SVC:86`) | `sales_invoices` (`draft`, totals, `paid_amount=0`), `sales_invoice_items`, `sales_invoice_dispatches`, **`journal_entries`/`lines`** (Dr AR / Cr Revenue / Dr Discount / Cr Transport), **`customer_ledger` debit**, `branch_demand_items.consumed_qty` | **Revenue, AR** — while still `draft` (`SVC:358-383`) |
| 1 | Blank godown printed | `sales_invoices` flag + `sales_invoice_dispatchers` | — |
| 2 | **Godown prepared** (`CHS:117`) | `items.warehouse_id`, dispatch warehouse, optional transport edit + `customer_ledger` `invoice_adjustment`, `status='confirmed'` | — |
| 3 | **Challan issued** (`CHS:331`) | `sales_challans`, `sales_challan_items`, **`stock_transactions` (−qty, `sales_challan`)**, `warehouse_stock`, dispatch qty, **COGS JE** (Dr `cogs` / Cr `inventory`), optional transport-adjustment JE, `sales_invoices.is_challan_issued/challan_issued_at/cogs_journal_entry_id` | **Stock out, COGS** (`CHS:383-427, 706-748`) |
| 3r | Challan cancelled (`CHS:561`) | reversal JE; `stock_transactions` reversal (+qty, `reference_type='reversal'`); invoice back to `draft` | undoes 3 only |
| 4 | Return **created** (`SRS:69`) | `sales_returns` (`created`), `sales_return_items` | — (but consumes returnable qty, `SRQ:51-58`) |
| 5 | Return **confirmed** (`SRS:184`) | **`stock_transactions` IN** (`sales_return`, rate = original cost), `warehouse_stock`, revenue-reversal JE (Dr `sales_return` / Cr `ar`), COGS-reversal JE (Dr `inventory` / Cr `cogs`), **`customer_ledger` credit = total_amount**; Damage lines → `damage_invoices` + `damage` stock OUT + loss JE; `commission_entries` (negative) | **Revenue reversed, COGS reversed, stock back** (`SRS:199-292, 562-639`) — **`sales_invoices` is not updated** (no write to the header in `SRS:184-353`) |
| 5r | Return reversed (`SRS:364`) | both JEs reversed; ledger row reversed + `_reversal` debit dated now; damage cancelled; stock reversal rows; `status='reversed'`, `is_reversed=true` | undoes 5 |
| 6 | Payment created (`CPS:88`) | `customer_payments` (`journal_entry_id` NULL) | — (unconfirmed drafts exist via API `auto_confirm=false` / failed web confirm) |
| 7 | **Payment confirmed** (`CPS:144`) | JE by `transaction_type`; **`customer_ledger` credit**; `invoice_payment_allocations` rows + **`sales_invoices.paid_amount += allocated`** (`CPS:819-824`); `banks.balance` (bank mode); intercompany JE + `branch_ledger` (cross-branch bank); `commission_entries` | **Cash, AR reduced** |
| 7r | Payment cancelled (`CPS:325`) | JE reversed; ledger reversal; `paid_amount` decremented (floored at 0); **allocations deleted**; `is_reversed=true` | undoes 7 |
| 8 | Invoice cancelled (`SVC:496`) | revenue JE + ledger reversed; `status='cancelled'`, `is_reversed=true` | undoes 0 |

Implication: there is **no single status column** that tells you whether revenue, COGS, stock or cash has been recognised; each has its own evidence table (revenue → `journal_entries` `reference_type='sales_invoice'`; COGS → `sales_challans.journal_entry_id`; cash → `customer_payments` + allocations).

---

## 4. Money **[Verified: code]**

### 4.1 Header amounts

```php
// SVC:119-122 (finalize), SVC:616-622 (edit), CHS:250-252 (godown transport edit)
$subTotal   = Σ round(qty × rate, 2)             // per item, CART:195
$discount   = (float) form value                 // PER INVOICE; items.discount_amount never written
$transport  = (float) form value
$totalAmount = $subTotal + $transport - $discount;
```

- `total_amount = sub_total − discount_amount + transport_cost` everywhere.
- `tax_amount` exists but is **never written** (always 0) — `SVC:187-211` omits it.
- `paid_amount = 0` at finalize; **finalize accepts no payment** (`CTL:160-176`, `FinalizeInvoiceRequest:26-46`); `payment_mode` is written once as the literal `'cash'` (`SVC:200`) and **never again — a dead column**. Real payment modes live on `customer_payments.payment_mode`.
- `due_amount` is a **STORED generated column** live (`D:L2318`) = `total_amount − paid_amount` — the controller computes it on the fly out of historical caution (`CTL:934-940`); both agree.
- `pre_challan_transport` / `pre_challan_total`: snapshot of transport/total before the first godown transport edit; NULL if never edited; restored on challan cancel (`CHS:239-258, 646-657`). `total_amount` is always the current amount owed.
- GL split at finalize (`SVC:1190-1232`): Dr AR `total_amount`; Cr Sales Revenue `sub_total` (if a `sales_discount` ledger exists) else `sub_total − discount`; Dr Sales Discount `discount`; Cr Transport Revenue `transport`.

### 4.2 Item snapshot **[Verified: code]**

- `qty` stored **exactly as entered in the cart — no UOM conversion in the sales path** (`CART:193`, `SVC:255, 303`); `UomConversionService` is used only by stock adjustments. Resolves **U11**: sale quantity is in the product's `unit`.
- `price_min/max/default` from `product_price_history` effective today, falling back to `products.sales_rate` (`CART:776-805`).
- `cost_rate` = FIFO-oldest open `branch_demand_items` cost ?? `products.purchase_rate` (`SVC:235-245`) — **not COGS**; NULL if ≤ 0.
- `price_classification` via `PriceClassifier::classify(rate, min, max, default, costRate)`; forced `below_min` with an override (`SVC:265-286`).
- Lines may be **split per FIFO demand allocation** into several rows with the same `product_id` (`SVC:293-338`); edit re-snapshots prices but does not set `branch_demand_item_id` (`SVC:766-782`).

### 4.3 Revenue vs "quantity × rate"

`SUM(sales_invoice_items.amount)` = Σ qty×rate = `sub_total` only if every line rounds identically; it **excludes** header discount and transport. The gross-margin function uses it as "revenue" (`D:L9695`), while every other report uses `total_amount` or `sub_total` — see §11 C1.

---

## 5. Delivery and COGS **[Verified: code]**

- `sales_challans` has **no status**; state = `is_reversed`. Only **one active challan per invoice** (`CHS:346-348`); several rows can exist over time after cancel + re-issue. `SalesInvoice::challan()` returns the latest by id **regardless of `is_reversed`** (`M-SalesInvoice:212-216`).
- **No partial delivery**: every item is issued at full qty in one challan; `dispatched_qty = ordered_qty` (`CHS:374-377, 420-427`).
- At issue, per invoice item: `sales_challan_items.issue_rate = warehouse_stock.avg_cost` read immediately before the OUT (`CHS:384`); `stock_transactions` row `qty = −item.qty`, `rate = avg_cost`, `reference_type='sales_challan'`, `reference_id = challan id` (`CHS:393-403`); `warehouse_stock.qty -= qty`, `avg_cost` unchanged on OUT (`STK:127-152`).
- **COGS JE** (one per challan): Dr `cogs` / Cr `inventory` for Σ qty × avg_cost (`CHS:706-743`); skipped (< 0.01) → `cogs_journal_entry_id = 0`.
- Three different "cost" numbers — do not confuse: `sales_challans.issue_cost` (header Σ of the challan), `sales_challan_items.cogs_amount` (per line, generated), `sales_invoice_items.cost_rate` (demand/purchase rate at finalize — not COGS).
- **There is no line-level key between `sales_challan_items` and `sales_invoice_items`** — they relate only through `(challan → invoice, product_id)`. With split invoice lines, one challan item + one stock row per split line, but the dispatch update is per `(invoice, product)`.
- Challan cancel: COGS JE reversed; stock reversed with `reference_type='reversal'`, `reference_id = <original stock row id>` (`STK:242-252`); invoice back to `draft`; **revenue JE untouched**.

---

## 6. Returns **[Verified: code]**

- States: `created` → `confirmed` → `reversed` (both `status` and `is_reversed` set on reverse, `SRS:454-463`). No cancel/delete action for a `created` return in web routes.
- `created` writes header + items only (amounts computed now: `total_amount = Σ qty × rate`, `cogs_amount = Σ qty × original_cost`, `SRS:97-114`).
- **`confirmed` is the only state with financial effect**: stock IN per item (`rate = original_cost` from the challan's stock row, `SRS:709-723`), revenue-reversal JE (`total_amount`), COGS-reversal JE (`cogs_amount`), `customer_ledger` credit `total_amount` (`SRS:263-275`), commission reversal.
- **`sales_invoices.total_amount` / `paid_amount` / `due_amount` are untouched by returns** → invoice-level `due_amount` ignores returns while `customer_ledger` includes them.
- `condition_state`: **stock IN is written for every item including `Damage`** (`SRS:199-211`, no filter); Damage lines are then written off through a linked `damage_invoices` row (`damage_type='customer_return'`), a `damage` stock OUT and a `damage_loss` JE (`SRS:808-848`). The model docblock "Damage = NO stock IN" (`M-SalesReturnItem:20`) contradicts the service.
- Returnable qty = invoice item qty − Σ returns with `status IN ('created','confirmed') AND is_reversed=false` (`SRQ:51-58`); the Mobile API does not require `sales_invoice_item_id`, so API returns can bypass the cap (`APIR:33-44`).
- Returns link to the invoice **item**, not to a challan item; the challan is reached via invoice → first non-reversed challan → stock row by `(reference_id, product, warehouse)` (`SRS:88-91, 709-715`).

---

## 7. Payments and allocations **[Verified: code]**

- `customer_payments` has **no status**; "unconfirmed" = `journal_entry_id IS NULL` (API `auto_confirm=false`, or a failed web confirm leaves an orphan row because create and confirm run in separate transactions, `CPS:100, 146`).
- `transaction_type` (`CPS:22-26`): **`receive`** customer pays (Dr Bank/Cash, Cr AR) · **`discount`** (Dr Sales Discount, Cr AR) · **`write_off`** (Dr Bad Debt, Cr AR) · **`payment`** = **refund to customer** (Dr AR, Cr Bank/Cash). There is no `transaction_type='adjustment'`; `'adjustment'` is a `payment_mode` intended for discount/write-off but not enforced.
- GL/ledger are driven by `transaction_type`, not `payment_mode`. `cash`, `mobile_banking`, `cheque`, `adjustment` all post to the single nature-`cash_bank` ledger; only `bank` mode syncs `banks.balance` (`CPS:839-858, 222-224`).
- **Allocations are manual** (parallel arrays from the form), not FIFO (`CTL/C/CustomerPaymentController:147-151`; `CPS:170-203, 811-816`). Unallocated payments stay as customer credit (`CPS:129-130`).
- **`paid_amount` is incrementally maintained**: `paid_amount = paid_amount + allocated_amount` (`CPS:819-824`); refund allocations decrement it (floored at 0, `CPS:787-792`). A `receive` payment's `discount_amount` clears AR but is **not** applied to any invoice (`CPS:554-560` vs `822`).
- Over-allocation guard: Σ non-reversed allocations ≤ `total_amount` (`CPS:797-808`; DB trigger repeats it) — **returns are not considered**, so a returned invoice still shows full allocable `total_amount`. The invoice guard checks only `is_reversed=false` — **payments can be allocated to `draft` invoices** (`CPS:760-764`), after which the draft can no longer be cancelled or edited.
- Payment cancel **hard-deletes** `invoice_payment_allocations` (`CPS:406`) — the history of an allocation is not retained.
- Commission is calculated on allocation (`CPS:187-191`).

---

## 8. Customer ledger and the five definitions of "customer due" **[Verified: code]**

`customer_ledger` rows: invoice finalize (debit `total_amount`, `sales_invoice`), edit (reversed + new debit), godown transport delta (`invoice_adjustment`, `journal_entry_id` NULL until issue), return confirm (credit `total_amount`, `sales_return`), payments (credit or debit by type, `customer_payment*`), reversals (original `is_reversed=true` + opposite `<type>_reversal` row **dated now()**, `journal_entry_id NULL`, `SLS:190-208`). `balance` is an **insert-time snapshot** (`SLS:56-57`), not recomputed on later reversal.

| # | Definition | Source | Scope |
|---|---|---|---|
| 1 | `CustomerLedger::getBalance` = SUM(debit) − SUM(credit), `is_reversed=false` | `M-CustomerLedger:90-96` | **active fiscal year only** (`current_fy` scope) |
| 2 | `getCustomerReceivable` = `abs(ledger balance)` via `DB::table`, fallback Σ `due_amount` | `C/CustomerPaymentController:469-497` | all fiscal years; `abs()` turns credit into positive "due" |
| 3 | Outstanding invoices: `due_amount > 0.01 AND is_reversed=false` | `C/CustomerPaymentController:388-393` | **no status filter** — drafts included |
| 4 | `rcerp_ar_aging_cte`: ledger by `transaction_date`, `HAVING > 0.005`, strict branch, GL control | `D:L9366-9383` | as-of date |
| 5 | Invoice-based aging by `invoice_date` (5 buckets incl. "Current") | `CM:176-224` | per user |

Invoice-level due (#3/#5) ignores returns and unallocated credits; ledger-level (#1/#2/#4) includes them. They are different questions, not competing answers.

---

## 9. Scoping that changes what a query sees **[Verified: code + live]**

| Layer | Applies to | Effect |
|---|---|---|
| `BranchScope` (Eloquent global scope) | `SalesInvoice`, `SalesChallan`, `SalesReturn`, `CustomerPayment` only | non-admin users see their session branch; **not** on `Customer`, `CustomerLedger`, items, allocations, `StockTransaction` |
| `current_fy` scope (`BelongsToFiscalYear`) | invoices, items, challans, returns, payments, ledger, stock, JEs | **every Eloquent read is filtered to the active fiscal year — for all users incl. superadmin** (`BFY:87-93`); `DB::table()` bypasses it |
| `ApplySystemPolicyScope` | invoiced models | INVESTIGATION mode clamps to current FY (fail-open) |
| PostgreSQL RLS | `sales_invoices`, `sales_challans`, `sales_returns`, `customer_payments`, `customer_ledger`, `customers`, `warehouses` | **live default `app.is_admin=true`** (part B, F18) — a direct connection sees all branches unless it `SET`s the GUCs; item tables, allocations and `stock_transactions` have **no RLS and no `branch_id`** (scope via header or `warehouses.branch_id`) |
| Report-level branch handling | — | B1 `resolveBranchScope()` (superadmin → request branch or all; others pinned, `RC:1725-1740`) · B2 **raw `?branch_id=`** (CPC, SFC — isolation rests on RLS alone) · B3 none (dashboard services) · B4 audit |
| Fiscal-year stamping | all new rows | `fiscal_year_id = FiscalYearResolver::activeId()` **at insert time**, not the FY of the business date (`STK:108`, `CHS:368`, `CPS:116`); pre-migration rows were backfilled by business date (`2026_10_16_000002:108-111`) → **mixed semantics across the migration boundary** |
| Date clamping | `ReportController` reports | non-superadmins clamped to the current fiscal year (`RC:1749-1776`); CPC/SFC not clamped |

**Rules for analytics:** filter periods on **business dates** (`invoice_date`, `challan_date`, `return_date`, `payment_date`, `transaction_date`), never on `fiscal_year_id`; always include `invoice_date` on `sales_invoices` for partition pruning; expect 2026/2027 rows in `_default` partitions (part B F19).

---

## 10. The ERP's own definitions — thirteen ways to filter a sale **[Verified: code + live function text]**

| # | Predicate on `sales_invoices` (verbatim core) | Drafts? | Used by |
|---|---|---|---|
| A1 | `invoice_date BETWEEN … AND deleted_at IS NULL` — **nothing else** | yes | `revenueOverview` "Date Wise Sales Report" (`RC:1002-1003`) |
| A2 | `status NOT IN ('draft','cancelled') AND deleted_at IS NULL` — no `is_reversed` | no | unrouted `RC::customerPerformance` (`RC:1059-1061`); every audit check (`SA:148-151`) |
| A3 | `is_reversed = false AND deleted_at IS NULL AND status NOT IN ('cancelled','draft')` | no | all Customer Performance metrics (`CPC:114, 361-363, 415-417`) |
| A4 | `is_reversed = false AND deleted_at IS NULL` — **no status** | yes | funnel stages, conversion rates, open opportunities (`SFC:121-123, 200, 305, 476`) |
| A5 | A4 + `status NOT IN ('cancelled')` | yes | open/weighted pipeline, total deals, salesman totals (`SFC:210, 242, 424`) |
| A6 | A4 + `is_challan_issued AND due_amount <= 0` | — | closed-won, win rate (`SFC:234-235`) |
| A7 | per-user: `created_by = ? AND is_reversed=false AND status NOT IN ('cancelled','reversed','draft') AND deleted_at IS NULL` | no | dashboard sales KPIs, trend, top customers, aging (`SP:55-59`) |
| A8 | `status NOT IN ('draft','cancelled') AND is_reversed = false AND deleted_at IS NULL` + branch | no | `rcerp_gross_margin_cte` (`D:L9639-9643`) |
| A9 | `is_reversed = false AND status NOT IN ('cancelled','reversed') AND deleted_at IS NULL` — **drafts included** | **yes** | `rcerp_today_summary` today/MTD/growth/top/branch revenue (`D:L10244-10247`) |
| A10 | A9 + `status NOT IN ('draft') AND due_amount > 0` | no | today_summary outstanding (`D:L10288-10289`) |
| A11 | A9 + `due_amount > 0 AND invoice_date < as_of − 30 d` | no | `rcerp_ar_aging_cte` overdue invoices (`D:L9398-9403`) |
| A12 | `status = 'draft'` counts (all-time; `created_at < now−7 d`; `invoice_date < now−14 d`) | — | draft_count, stale drafts, audit (`D:L10319`, `SFC:270-273`, `SA:546-548`) |
| A13 | `status = 'confirmed' AND is_reversed = false AND due_amount > 0` | — | partial indexes `idx_si_open_invoice`/`idx_si_open_by_branch` (`D:L4042-4043`) — **no query uses it verbatim** |

Key metrics (condensed; the full 47-row catalogue is in the session log §4):

| Metric | Grain | Date | Filter | Amount | Source |
|---|---|---|---|---|---|
| Dashboard `total_sales`, `aov`, `growth_pct` | per **user** (`created_by`) / period | `invoice_date` | A7 | `SUM(total_amount)` | `SP:37-106` |
| Dashboard sales by product group | per user / group | `invoice_date` | A7 | `SUM(items.amount)`, `SUM(qty)` | `SP:166-202` |
| Dashboard collection rate | per user / period | `payment_date` ÷ `invoice_date` | payments `is_reversed=false` + `transaction_type='receive'` ÷ A7 | `SUM(amount)` | `CM:61-165` |
| Dashboard receivable aging | per user / 5 buckets | `invoice_date` | A7 + `due_amount > 0` | `SUM(due_amount)` | `CM:176-224` |
| Customer Performance revenue, CLV, segments | per customer / 365 d default | `invoice_date` | A3 | `SUM(total_amount)`; CLV = aov × freq × 3 | `CPC:111-206` |
| Funnel open / closed / win rate | per branch / MTD | `invoice_date` | A5 / A6 | `SUM(total_amount)` | `SFC:206-275` |
| today_summary today / MTD / growth | per branch | `invoice_date` | **A9 (drafts)** | `SUM(total_amount)` | `D:L10251-10299` |
| Gross margin | per invoice / product | `invoice_date` | A8 | revenue `SUM(qty×rate)`; COGS Σ `ABS(st.qty)×st.rate` via challans | `D:L9628-9739` |
| AR aging | per customer×branch, as-of | `transaction_date` | ledger `is_reversed=false`, `HAVING>0.005` | `SUM(debit−credit)` | `D:L9346-9383` |
| Receivable aging report | per customer | — | `mv_ar_aging` (as of last refresh) or ledger | `SUM(debit−credit)` | `RS:855-913` |

---

## 11. Where the ERP's own definitions disagree — and probable defects

Each item is **[Verified: code]** where the predicates were read verbatim, and **[Hypothesis — derived, not executed]** where the consequence depends on runtime behaviour (Carbon semantics, SQL precedence, binding counts). None has been executed; the one-line checks in §14 let the owner confirm them.

### 11.1 Genuine definitional disagreements (facts)

| # | Same question, different answers |
|---|---|
| C1 | **"Sales this month" has six definitions**: A1 (incl. drafts/cancelled), A9 (incl. drafts), A5 (incl. drafts), A3, A7 (per user), and gross margin's `Σ qty×rate` (excludes discount/transport). Even inside `today_summary`, `top_customers.revenue = SUM(total_amount)` but `top_products.revenue = SUM(qty*rate)` (`D:L10328` vs `L10345`). |
| C2 | Collection rate: dashboard counts only `transaction_type='receive'`; `today_summary` counts **all** payment types incl. `discount`/`write_off`/`refund` (`D:L10277-10281`); neither uses allocations. |
| C3 | Receivables have five bases (§8). `today_summary.ar_aging` has no customer join and no `HAVING>0`, so credit-balance customers net against debtors (`D:L10356-10366`). |
| C4 | "Overdue" assumes a 30-day term from `invoice_date` (`CM:35, 123-130`); there is **no `due_date` column** on `sales_invoices` (live §08). |
| C5 | Outstanding: `today_summary` guards `due_amount > 0`; dashboard does not, so overpaid (negative) rows reduce it (`CM:113-118`). |
| C8–C12 | Two "At Risk" rules, two "High Value" populations, "lost customers" as a count difference, two CLV formulas, two "repeat/new" rules (`CPC:143-184, 249-267, 384, 483-536`; `SP:281-298`). |
| C13 | Funnel `closed_won` (A6) has no status filter while `total_deals` (A5) excludes cancelled → numerator can exceed denominator population. |
| C19 | `status='reversed'` is excluded explicitly by A7/A9/A11 and ignored by A2/A3/A8/A13 — moot while the value is never written, relevant only for migrated rows **[Unknown]**. |
| C20 | Soft-delete gaps: dashboard payment and return queries omit `deleted_at` although the columns exist (`CM:79-82, 255-258, 353-356`). |
| C21 | **Returns never net against revenue** in any sales KPI; dashboard `return_count` counts all non-reversed returns while `return_value` counts only `confirmed` (`CM:255-267`). |
| C22 | Branch scoping differs by entry point (B1 vs raw B2 vs none) — CPC/SFC rely on RLS alone. |
| C23 | Gross-margin COGS joins `stock_transactions` on `(challan id, product_id)`, not on a line key, with no date/branch predicate (`D:L9672-9685`) — a challan with two lines of the same product multiplies its stock rows **[Hypothesis]**. |
| C25 | The receivable-aging report may read `mv_ar_aging` as of its last refresh while `rcerp_ar_aging_cte` is live (`RS:857-864`). |

### 11.2 Probable defects (derived — verify)

| # | Symptom | Mechanism | Check |
|---|---|---|---|
| C6 | Dashboard **period-over-period growth is always 0** for multi-day periods | `PRH:31` `$length = $end->diffInDays($start) + 1` — Carbon **3.13.2** (locked, `composer.lock:2494-2495`) returns a **negative** diff when the argument is earlier, so `subDays($length)` lands *after* the range | `php artisan tinker` → `Carbon::parse('2026-07-31')->diffInDays(Carbon::parse('2026-07-01'))` → expect `-30` |
| C7 | Customer churn is always "Low"; churn days negative | same sign issue on `now()->diffInDays($lastOrder)` (`CPC:254-255, 313, 386, 505-535`) | inspect `churn_days` on the Customer Performance report |
| C14 | Open-opportunities list can show reversed / other-branch / cancelled invoices with due > 0 | `AND … AND NOT si.is_challan_issued OR (…)` — `OR` without parentheses (`SFC:476-478`, verbatim above) | read the predicate |
| C15 | Pipeline trend off by a month / empty when a branch is chosen | placeholder/binding mismatch (`SFC:364-377`) → caught, returns `[]` | compare with `?branch_id` |
| C16 | Funnel velocity, stale drafts, forecast and cart count **ignore the selected period** | no `invoice_date` predicate (`SFC:144-146, 259-262, 506-517`) | change the date range |
| C18 | Audit item `com_stale` renders `warn −1` | binding-count mismatch (`SA:374-379, 784-791`) | run the Sales Audit Checklist |
| C24 | GL closing balance uses `MAX(running_balance)`, not the last row (`D:L9542-9543`) | read the function text | compare with the GL report |

**Consequence for Phase 2:** the owner's existing reports are a rich *source* of candidate definitions, but they cannot all be treated as ground truth; each KPI must be re-derived from the transaction semantics in §2–§8 and then reconciled against the report the owner considers authoritative.

---

## 12. Candidate definitions of "a sale" (facts, not decisions)

| Bucket | Predicate | Notes |
|---|---|---|
| (a) **Billed revenue still owed** | `is_reversed = false AND status IN ('draft','confirmed') AND (total_amount − paid_amount) > 0.01` | the UI's "awaiting payment" chip (`CTL:1167-1174`) — includes drafts; GL agrees because revenue is posted at finalize |
| (b) **Delivered revenue** | `is_challan_issued = true AND is_reversed = false` | implies `confirmed` + `is_godown_prepared`; backed by a non-reversed challan and its COGS JE. The dashboard's A7 (`status='confirmed'`) also counts picked-but-not-delivered |
| (c) **Voided** | `is_reversed = true` (⇒ `status='cancelled'` via the app) with revenue JE and ledger debit reversed | the pg_cron-only variant `cancelled ∧ is_reversed=false` cannot occur live (pg_cron absent) |
| (d) **Net of returns** | any of (a)/(b) **minus** confirmed non-reversed `sales_returns.total_amount` | no existing report does this; ledger-based figures include it implicitly |
| Never-real | the code defines no such bucket for invoices — a draft is already in GL and AR from finalize. The only pre-accounting state is the cart (`sales_draft_carts`) | "draft" ≠ "not a sale" in accounting terms |

---

## 13. Preliminary BI join rules for sales (to be formalised in Phase 2)

1. Items → header on `sales_invoice_items.sales_invoice_id = sales_invoices.id`, and put `invoice_date` in the predicate (pruning + composite PK).
2. **Do not join `sales_challan_items` to `sales_invoice_items`** — there is no key. Per-product COGS for an invoice = Σ `sales_challan_items.cogs_amount` through `sales_challans.sales_invoice_id` **and `sales_challans.is_reversed = false`**; expect one row per split invoice line.
3. Stock movements for a sale: `stock_transactions` with `reference_type='sales_challan' AND reference_id = <challan id>`; its reversals live under `reference_type='reversal'` with `reference_id = <original stock row id>` — filter business rows with `is_reversed = false` instead of chasing reversals.
4. Same pattern for the GL: revenue JEs `reference_type='sales_invoice'`, COGS `sales_challan`, returns `sales_return`; reversal JEs are `reference_type='reversal'` referencing the *original JE id* — use `journal_entries.is_reversed = false`.
5. `customer_ledger`: always `is_reversed = false`; `LEFT JOIN customers` (no FK live); sums across branches unless `branch_id` filtered; never use the `balance` snapshot for aggregates.
6. Payments: exclude unconfirmed (`journal_entry_id IS NULL`) and reversed; treat `transaction_type` as the axis (receipts = `receive`; `payment` = refund). Allocations have no branch/FY — derive from the payment or the invoice.
7. Returns: posted = `status='confirmed' AND is_reversed=false`; `created` returns have no financial effect.
8. Branch scope via the header (`branch_id`) or `warehouses.branch_id`; never assume item tables carry it.
9. Period logic on business dates; `fiscal_year_id` is unreliable across the 2026-10 migration boundary.
10. Treat the 13 filter combinations in §10 as a menu to be **resolved by the owner** (§14 Q14), not as alternatives the BI may pick freely.

---

## 14. Decisions and unknowns for the owner

| # | Item | Type |
|---|---|---|
| Q14 | **Canonical "sale" definition(s)** — one per KPI family: *billed* (a), *delivered* (b), *net of returns* (d)? Do drafts count as sales in management reporting? | **Decision** |
| Q15 | **Returns**: should "net sales" subtract confirmed returns at invoice level (no existing report does)? Should invoice `due_amount` be considered wrong because it ignores returns? | **Decision** |
| Q16 | **Ground truth**: which existing report (if any) is authoritative for "total sales this month" — dashboard, today_summary, Customer Performance, or the GL? | **Decision** |
| Q17 | **Probable defects** (§11.2 C6, C7, C14, C15, C16, C18, C24): confirm with the one-line checks; file as ERP issues (outside AI BI scope)? | Owner action |
| U22 | Fiscal-year **start month** and period-close semantics (1 fiscal year, 12 periods live — values not captured) | Unknown |
| U24 | Do any migrated invoices carry `status='reversed'`, `deleted_at`, or `status='confirmed' AND is_godown_prepared=false`? (planner stats absent; needs a 1-row count query) | Unknown |
| U25 | Do split invoice lines (same product, several `sales_invoice_items` rows) occur in real data? | Unknown → Phase 2 orphan/dup checks |
| U26 | `customer_payments.discount_amount` on `receive` payments — intended as invoice-level discount or customer-level discount? | Unknown |
| Q11 | Validation dataset — production is pilot-scale (≈ 8 invoice lines); which data validates sales KPIs? | **Decision** (carried) |

---

*Session log with the full 47-row KPI catalogue, evidence index and validation: `SESSIONS/SESSION_001_3_SALES_MODULE_DISCOVERY.md`.*
