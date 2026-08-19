-- ============================================================
-- RC_ERP PostgreSQL Schema — Part 7: Views + Updated-at Triggers
-- ============================================================
-- Run AFTER all table-creation SQL files (01-06).

-- ===================== VIEWS =====================

-- v_journal_entries_with_lines: JOIN of journal_entries ⨝ journal_lines ⨝ ledgers.
-- Used by General Ledger report and journal entries listing.
CREATE OR REPLACE VIEW v_journal_entries_with_lines AS
SELECT
    je.id AS journal_entry_id,
    je.entry_no,
    je.entry_date,
    je.reference_type,
    je.reference_id,
    je.branch_id,
    je.description,
    je.is_reversed,
    je.created_at,
    jl.id AS journal_line_id,
    jl.ledger_id,
    l.ledger_code,
    l.ledger_name,
    l.account_type,
    l.ledger_nature,
    jl.debit,
    jl.credit,
    jl.entity_type,
    jl.entity_id,
    jl.memo
FROM journal_entries je
JOIN journal_lines jl ON jl.journal_entry_id = je.id
LEFT JOIN ledgers l ON l.id = jl.ledger_id;

-- ===================== UPDATED_AT TRIGGERS =====================
-- MySQL used ON UPDATE CURRENT_TIMESTAMP on many tables.
-- PG doesn't have that clause, so we use a trigger function.

CREATE OR REPLACE FUNCTION update_updated_at_column()
RETURNS TRIGGER AS $$
BEGIN
    NEW.updated_at = CURRENT_TIMESTAMP;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Apply the trigger to every table with an updated_at column.
-- Each table gets: CREATE TRIGGER trg_<table>_updated_at BEFORE UPDATE ON <table> FOR EACH ROW EXECUTE FUNCTION update_updated_at_column()

DO $$
DECLARE
    t text;
    tables_with_updated_at text[] := ARRAY[
        'branches','employees','users','menus','user_menu_permissions',
        'product_categories','product_groups','products','product_price_history',
        'customers','suppliers','banks','bank_ledger_mappings','warehouses',
        'ledgers','journal_entries','document_sequences','accounting_periods',
        'manual_journals','branch_ledger','branch_cash','branch_expenses',
        'branch_product_cost','cash_ledger',
        'stock_adjustments','stock_take_sessions','warehouse_transfers',
        'damage_invoices','branch_demands',
        'sales_invoices','sales_challans','sales_draft_carts','sales_returns',
        'purchase_orders','purchase_receives','purchase_returns',
        'customer_payments','supplier_payments','money_transfers',
        'other_incomes','other_expenses','employee_transactions',
        'investigation_activators'
    ];
BEGIN
    FOREACH t IN ARRAY tables_with_updated_at LOOP
        BEGIN
            EXECUTE format(
                'CREATE TRIGGER trg_%s_updated_at BEFORE UPDATE ON %I FOR EACH ROW EXECUTE FUNCTION update_updated_at_column()',
                t, t
            );
        EXCEPTION WHEN duplicate_object THEN
            NULL; -- trigger already exists, skip
        END;
    END LOOP;
END;
$$;

-- ===================== ADD MISSING FOREIGN KEYS =====================
-- The MySQL dump was missing FKs on legacy sales/customer/supplier tables.
-- Phase 2 is the moment to enforce them. These are ADDED here (after data migration)
-- so the ETL doesn't fail on existing orphan rows.
-- NOTE: Run these AFTER pgloader ETL + data cleanup. If orphans exist, clean them first.

-- sales_invoices FKs (were missing in MySQL)
ALTER TABLE sales_invoices
    ADD CONSTRAINT fk_si_customer FOREIGN KEY (customer_id) REFERENCES customers(id),
    ADD CONSTRAINT fk_si_branch FOREIGN KEY (branch_id) REFERENCES branches(id);

-- customer_ledger FKs (were missing in MySQL)
ALTER TABLE customer_ledger
    ADD CONSTRAINT fk_cl_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE;

-- supplier_ledger FKs (were missing in MySQL)
ALTER TABLE supplier_ledger
    ADD CONSTRAINT fk_sl_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE;

-- employee_ledger FKs (were missing in MySQL)
ALTER TABLE employee_ledger
    ADD CONSTRAINT fk_el_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE;

-- money_transfers FKs (were missing in MySQL)
ALTER TABLE money_transfers
    ADD CONSTRAINT fk_mt_from_bank FOREIGN KEY (from_bank_id) REFERENCES banks(id),
    ADD CONSTRAINT fk_mt_to_bank FOREIGN KEY (to_bank_id) REFERENCES banks(id);

-- ledgers self-referential FK (was using parent_id=0 sentinel, no FK)
-- NOTE: only add if no parent_id=0 rows exist (0 is not a valid id).
-- This is commented out because the legacy data uses 0 as "no parent".
-- In Phase 3 (Laravel), we will migrate parent_id=0 → parent_id=NULL and add the FK.
-- ALTER TABLE ledgers ADD CONSTRAINT fk_ledger_parent FOREIGN KEY (parent_id) REFERENCES ledgers(id)

-- ===================== SEED: DOCUMENT SEQUENCE TYPES =====================
-- Ensure document_sequences has rows for all needed types per branch.
-- This is a data seed, not schema. Run after ETL.

-- ===================== PERFORMANCE INDEXES FOR REPORTS =====================
-- Additional indexes for common report queries (not in MySQL original).
CREATE INDEX IF NOT EXISTS idx_cl_customer_branch ON customer_ledger(customer_id, branch_id);
CREATE INDEX IF NOT EXISTS idx_sl_supplier_branch ON supplier_ledger(supplier_id, branch_id);
CREATE INDEX IF NOT EXISTS idx_je_date_branch ON journal_entries(entry_date, branch_id);
CREATE INDEX IF NOT EXISTS idx_jl_ledger_entry ON journal_lines(ledger_id, journal_entry_id);

-- ===================== PARTIAL INDEXES FOR BUSINESS QUERIES =====================
-- PostgreSQL partial indexes (WHERE clause) index only the rows matching the
-- predicate, producing much smaller indexes and faster scans for the common
-- "active subset" queries the ERP runs on every page load.
-- Mirrors migration 2025_01_20_000001_add_partial_indexes_business_queries.php.

-- 1. OPEN INVOICES — confirmed sales with outstanding balance (AR aging, collections)
CREATE INDEX IF NOT EXISTS idx_si_open_invoice
    ON sales_invoices (customer_id, due_amount, invoice_date)
    WHERE status = 'confirmed' AND is_reversed = false AND due_amount > 0;

CREATE INDEX IF NOT EXISTS idx_si_open_by_branch
    ON sales_invoices (branch_id, invoice_date)
    WHERE status = 'confirmed' AND is_reversed = false AND due_amount > 0;

-- 2. UNPAID / ACTIVE PAYMENTS — non-reversed payments (AR/AP dashboards)
CREATE INDEX IF NOT EXISTS idx_cp_active
    ON customer_payments (customer_id, payment_date)
    WHERE is_reversed = false;

CREATE INDEX IF NOT EXISTS idx_sp_active
    ON supplier_payments (supplier_id, payment_date)
    WHERE is_reversed = false;

CREATE INDEX IF NOT EXISTS idx_cp_active_by_branch
    ON customer_payments (branch_id, payment_date)
    WHERE is_reversed = false;

CREATE INDEX IF NOT EXISTS idx_sp_active_by_branch
    ON supplier_payments (branch_id, payment_date)
    WHERE is_reversed = false;

-- 3. PENDING RETURNS — awaiting confirmation / processing
CREATE INDEX IF NOT EXISTS idx_sr_pending
    ON sales_returns (branch_id, return_date)
    WHERE status = 'created' AND is_reversed = false;

CREATE INDEX IF NOT EXISTS idx_prtn_pending
    ON purchase_returns (supplier_id, branch_id)
    WHERE is_reversed = false;

-- 4. ACTIVE LEDGER — open sub-ledger rows & live GL entries
CREATE INDEX IF NOT EXISTS idx_cl_outstanding
    ON customer_ledger (customer_id, transaction_date, balance)
    WHERE balance > 0;

CREATE INDEX IF NOT EXISTS idx_sl_outstanding
    ON supplier_ledger (supplier_id, transaction_date, balance)
    WHERE balance > 0;

-- idx_bl_active was REMOVED from here — it depends on branch_ledger.is_reversed
-- which doesn't exist when this SQL file runs during 2025_01_01_000001.
-- The index is now created by 02_accounting.sql (which defines the new
-- branch_ledger schema with is_reversed) and is also re-created idempotently
-- by migration 2026_07_29_000013_create_branch_ledger_table.php.

CREATE INDEX IF NOT EXISTS idx_je_active
    ON journal_entries (entry_date, branch_id, reference_type)
    WHERE is_reversed = false;

CREATE INDEX IF NOT EXISTS idx_ledgers_active_by_type
    ON ledgers (account_type, ledger_code)
    WHERE is_active = true;

-- ===================== COVERING INDEXES (INCLUDE) FOR HIGH-FREQ QUERIES =====================
-- PostgreSQL covering indexes store INCLUDE columns in leaf pages only,
-- enabling index-only scans — PG never visits the heap for these queries.
-- Mirrors migration 2025_01_20_000002_add_covering_indexes_high_freq_queries.php.

-- P0: Customer ledger balance (every invoice finalize + credit check)
-- Query: SELECT SUM(debit) - SUM(credit) FROM customer_ledger WHERE customer_id = ? AND is_reversed = false


-- P0: Outstanding invoices per customer (payment allocation AJAX)
-- Query: SELECT id, invoice_code, invoice_date, total_amount, paid_amount, due_amount
--        FROM sales_invoices WHERE customer_id = ? AND is_reversed = false AND due_amount > 0.01
CREATE INDEX IF NOT EXISTS idx_si_customer_due_covering
    ON sales_invoices (customer_id, is_reversed)
    INCLUDE (id, invoice_code, invoice_date, total_amount, paid_amount, due_amount)
    WHERE due_amount > 0;

-- P1: Journal entries by reference (every reversal, cancel, show page)
CREATE INDEX IF NOT EXISTS idx_je_reference_covering
    ON journal_entries (reference_type, reference_id, is_reversed)
    INCLUDE (id, entry_no, entry_date, branch_id, description, source, created_by);

-- P1: Journal lines per-entry detail (every journal show page)
CREATE INDEX IF NOT EXISTS idx_jl_entry_covering
    ON journal_lines (journal_entry_id)
    INCLUDE (id, ledger_id, debit, credit, entity_type, entity_id, memo);

-- P1: Journal lines per-ledger reporting (GL report, trial balance)
CREATE INDEX IF NOT EXISTS idx_jl_ledger_date_covering
    ON journal_lines (ledger_id, journal_entry_id)
    INCLUDE (debit, credit);

-- P2: Sales invoices listing (DataTable with branch + status + date filters)
CREATE INDEX IF NOT EXISTS idx_si_listing_covering
    ON sales_invoices (branch_id, status, invoice_date DESC, id DESC)
    INCLUDE (customer_id, invoice_code, total_amount, paid_amount, due_amount,
             is_godown_prepared, is_challan_issued, is_reversed);

-- P2: Customer payments listing
CREATE INDEX IF NOT EXISTS idx_cp_listing_covering
    ON customer_payments (branch_id, payment_date DESC, id DESC)
    INCLUDE (customer_id, payment_code, payment_mode, amount, is_reversed);

-- P2: Supplier payments listing
CREATE INDEX IF NOT EXISTS idx_sp_listing_covering
    ON supplier_payments (branch_id, payment_date DESC, id DESC)
    INCLUDE (supplier_id, payment_code, payment_mode, amount, is_reversed);

-- P2: Invoice payment allocations (paid-so-far per invoice)
CREATE INDEX IF NOT EXISTS idx_ipa_invoice_covering
    ON invoice_payment_allocations (invoice_id)
    INCLUDE (payment_id, allocated_amount);

-- P2: Warehouse stock reverse lookup (product → warehouses)
CREATE INDEX IF NOT EXISTS idx_ws_product_covering
    ON warehouse_stock (product_id, warehouse_id)
    INCLUDE (qty, avg_cost);

-- P2: Sales challans listing
CREATE INDEX IF NOT EXISTS idx_sc_listing_covering
    ON sales_challans (branch_id, challan_date DESC, id DESC)
    INCLUDE (sales_invoice_id, challan_code, is_reversed, issue_cost, transport_cost);

-- P3: Purchase receives listing
CREATE INDEX IF NOT EXISTS idx_pr_listing_covering
    ON purchase_receives (branch_id, receive_date DESC, id DESC)
    INCLUDE (supplier_id, receive_code, total_amount, is_reversed, purchase_order_id);

-- P3: Supplier ledger by reference
CREATE INDEX IF NOT EXISTS idx_sl_reference_covering
    ON supplier_ledger (reference_type, reference_id)
    INCLUDE (id, supplier_id, branch_id, transaction_date, transaction_type,
             debit, credit, balance, journal_entry_id, created_by);

-- P3: Stock transactions by reference
CREATE INDEX IF NOT EXISTS idx_st_reference_covering
    ON stock_transactions (reference_type, reference_id)
    INCLUDE (id, warehouse_id, product_id, qty, rate, transaction_date, created_by);

-- P3: Customer ledger by reference
CREATE INDEX IF NOT EXISTS idx_cl_reference_covering
    ON customer_ledger (reference_type, reference_id)
    INCLUDE (id, customer_id, branch_id, transaction_date, transaction_type,
             debit, credit, balance, journal_entry_id, created_by);

-- P3: Purchase orders listing
CREATE INDEX IF NOT EXISTS idx_po_listing_covering
    ON purchase_orders (branch_id, po_date DESC, id DESC)
    INCLUDE (supplier_id, po_code, total_amount, status);

-- ===================== BRIN INDEXES FOR TIME-SERIES / APPEND-MOSTLY TABLES =====================
-- PostgreSQL BRIN (Block Range Index) indexes store only min/max summaries per block range,
-- making them tiny (~0.1% of table size vs ~10% for B-tree) and ideal for chronologically-
-- ordered columns. They complement B-tree indexes — B-tree handles equality/point lookups,
-- BRIN handles date-range scans efficiently at near-zero cost.
-- Mirrors migration 2025_01_20_000003_add_brin_indexes_time_series_tables.php.

-- 1. CORE TRANSACTION TABLES — date-range reports & dashboards
CREATE INDEX IF NOT EXISTS idx_si_created_at_brin
    ON sales_invoices USING BRIN (created_at)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_si_invoice_date_brin
    ON sales_invoices USING BRIN (invoice_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_cp_payment_date_brin
    ON customer_payments USING BRIN (payment_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_cp_created_at_brin
    ON customer_payments USING BRIN (created_at)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_sp_payment_date_brin
    ON supplier_payments USING BRIN (payment_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_sp_created_at_brin
    ON supplier_payments USING BRIN (created_at)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_sr_return_date_brin
    ON sales_returns USING BRIN (return_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_pr_receive_date_brin
    ON purchase_receives USING BRIN (receive_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_prtn_return_date_brin
    ON purchase_returns USING BRIN (return_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_po_po_date_brin
    ON purchase_orders USING BRIN (po_date)
    WITH (pages_per_range = 32);

-- 2. SUB-LEDGERS — AR/AP aging, running balance queries
CREATE INDEX IF NOT EXISTS idx_cl_transaction_date_brin
    ON customer_ledger USING BRIN (transaction_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_cl_created_at_brin
    ON customer_ledger USING BRIN (created_at)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_sl_transaction_date_brin
    ON supplier_ledger USING BRIN (transaction_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_sl_created_at_brin
    ON supplier_ledger USING BRIN (created_at)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_el_transaction_date_brin
    ON employee_ledger USING BRIN (transaction_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_bl_transaction_date_brin
    ON branch_ledger USING BRIN (transaction_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_cashl_transaction_date_brin
    ON cash_ledger USING BRIN (transaction_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_be_expense_date_brin
    ON branch_expenses USING BRIN (expense_date)
    WITH (pages_per_range = 32);

-- 3. INVENTORY LEDGER — stock_transactions (pure append, largest table)
CREATE INDEX IF NOT EXISTS idx_st_transaction_date_brin
    ON stock_transactions USING BRIN (transaction_date)
    WITH (pages_per_range = 64);

CREATE INDEX IF NOT EXISTS idx_st_created_at_brin
    ON stock_transactions USING BRIN (created_at)
    WITH (pages_per_range = 64);

-- 4. AUDIT & LOG TABLES — pure append-only, never updated
-- NOTE: user_audit_log and journal_posting_logs BRIN indexes are now created
-- in the base SQL files (06_payment_and_misc.sql, 02_accounting.sql) as part
-- of Phase 10.1 partitioning. The IF NOT EXISTS guards here are kept for
-- backward compatibility with databases that have not yet been partitioned.
CREATE INDEX IF NOT EXISTS idx_ual_created_at_brin
    ON user_audit_log USING BRIN (created_at)
    WITH (pages_per_range = 64);

CREATE INDEX IF NOT EXISTS idx_notif_created_at_brin
    ON notifications USING BRIN (created_at)
    WITH (pages_per_range = 64);

CREATE INDEX IF NOT EXISTS idx_jpl_performed_at_brin
    ON journal_posting_logs USING BRIN (performed_at)
    WITH (pages_per_range = 64);

-- 5. DAILY SUMMARIES — snapshot tables with date dimension
CREATE INDEX IF NOT EXISTS idx_dwss_summary_date_brin
    ON daily_warehouse_stock_summary USING BRIN (summary_date)
    WITH (pages_per_range = 32);

-- 6. OTHER TRANSACTION TABLES — income/expense/employee/transfers
CREATE INDEX IF NOT EXISTS idx_oi_income_date_brin
    ON other_incomes USING BRIN (income_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_oe_expense_date_brin
    ON other_expenses USING BRIN (expense_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_et_transaction_date_brin
    ON employee_transactions USING BRIN (transaction_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_mt_transfer_date_brin
    ON money_transfers USING BRIN (transfer_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_sc_challan_date_brin
    ON sales_challans USING BRIN (challan_date)
    WITH (pages_per_range = 32);

CREATE INDEX IF NOT EXISTS idx_mj_journal_date_brin
    ON manual_journals USING BRIN (journal_date)
    WITH (pages_per_range = 32);

-- ===================== GIN INDEX FOR JSONB CART ITEMS =====================
-- GIN (Generalized Inverted Index) on sales_draft_carts.items_json enables
-- @> containment queries for cart item lookups (e.g., "which carts contain
-- product X?"). jsonb_path_ops produces a smaller, faster index than default GIN
-- at the cost of only supporting @> (not ? existence operators).
-- Mirrors migration 2025_01_20_000004_add_gin_index_draft_carts_items_json.php.

CREATE INDEX IF NOT EXISTS idx_sdc_items_gin
    ON sales_draft_carts USING GIN (items_json jsonb_path_ops);

-- ===================== FULL-TEXT SEARCH (TSVECTOR + GIN) =====================
-- PostgreSQL full-text search replaces LIKE '%term%' / ILIKE '%term%' with
-- index-accelerated tsvector @@ plainto_tsquery lookups. Benefits:
--   1. GIN index: sub-millisecond on millions of rows (vs. sequential scan with LIKE)
--   2. Ranking: ts_rank() returns best matches first
--   3. Weighted columns: name > code > phone > address in relevance
--   4. 'simple' dictionary: no stemming (preserves product codes, Bengali names, phone numbers)
-- GENERATED ALWAYS AS ... STORED: auto-maintained by PG on every INSERT/UPDATE.
-- Mirrors migration 2025_01_20_000005_add_fulltext_search_products_customers.php.

-- PRODUCTS: search_vector (product_name=A, product_code=B)
ALTER TABLE products ADD COLUMN IF NOT EXISTS search_vector tsvector
    GENERATED ALWAYS AS (
        setweight(to_tsvector('simple', coalesce(product_name, '')), 'A') ||
        setweight(to_tsvector('simple', coalesce(product_code, '')), 'B')
    ) STORED;

CREATE INDEX IF NOT EXISTS idx_products_search
    ON products USING GIN (search_vector);

-- CUSTOMERS: search_vector (customer_name=A, customer_code=B, phone/mobile=C, address=D)
ALTER TABLE customers ADD COLUMN IF NOT EXISTS search_vector tsvector
    GENERATED ALWAYS AS (
        setweight(to_tsvector('simple', coalesce(customer_name, '')), 'A') ||
        setweight(to_tsvector('simple', coalesce(customer_code, '')), 'B') ||
        setweight(to_tsvector('simple', coalesce(phone, '')), 'C') ||
        setweight(to_tsvector('simple', coalesce(mobile, '')), 'C') ||
        setweight(to_tsvector('simple', coalesce(address, '')), 'D')
    ) STORED;

CREATE INDEX IF NOT EXISTS idx_customers_search
    ON customers USING GIN (search_vector);

-- ===================== RUNNING BALANCE RECONCILIATION (WINDOW FUNCTIONS) =====================
-- Task 18: Window-function running balance reconciliation for sub-ledgers.
--
-- REMOVED FROM THIS FILE — these objects are created by migration
-- 2025_01_20_000006_add_running_balance_reconciliation.php which runs
-- AFTER migration 2025_01_02_000002_add_is_reversed_to_sub_ledgers.php
-- adds the `is_reversed` column to customer_ledger, supplier_ledger,
-- and employee_ledger. Defining the MVs here (during 2025_01_01_000001
-- execution) would fail because `is_reversed` does not exist yet.
-- cash_ledger NEVER gets an `is_reversed` column (no migration adds it).


-- ===================== ROW-LEVEL SECURITY (RLS) — BRANCH ISOLATION =====================
-- Task 19: Database-level branch isolation that cannot be bypassed even by raw SQL.
--
-- This is the ultimate defense-in-depth layer:
--   Layer 1 (Query):  BranchScope Eloquent global scope — filters reads
--   Layer 2 (Route):  EnforceBranchIsolation middleware — validates writes
--   Layer 3 (DB):     RLS policies — enforced by PostgreSQL, no bypass possible
--
-- How it works:
--   1. SetAppBranchId middleware runs on every authenticated request:
--      SET app.branch_id = <session_branch_id>
--      SET app.is_admin = true|false
--   2. RLS policies check: current_setting('app.is_admin', true) = 'true'
--      → admin bypass (see all branches)
--      OR branch_id = current_setting('app.branch_id', true)::int
--      → non-admin sees own branch only
--   3. FORCE ROW LEVEL SECURITY makes even the table owner subject to policies
--
-- Safe defaults: Database-level GUC defaults are app.branch_id=0, app.is_admin=false.
-- Direct psql sessions without SET app.branch_id will see NO branch data (deny by default).
--
-- Mirrors migration 2025_01_20_000007_add_rls_branch_isolation.php.

-- Custom GUC defaults (deny-by-default for direct SQL sessions).
-- These require database owner privilege; if they fail, RLS still works
-- because current_setting(name, true) returns NULL → not admin → no access.
-- ALTER DATABASE <dbname> SET app.branch_id = 0
-- ALTER DATABASE <dbname> SET app.is_admin = false

-- ============================================================
-- SINGLE branch_id tables (31 tables)
-- Each gets 5 policies: SELECT, INSERT, UPDATE, DELETE + admin bypass
-- ============================================================

-- Auth & Master
ALTER TABLE employees ENABLE ROW LEVEL SECURITY;
ALTER TABLE employees FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_employees_select ON employees FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employees_insert ON employees FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employees_update ON employees FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employees_delete ON employees FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employees_admin ON employees FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE customers ENABLE ROW LEVEL SECURITY;
ALTER TABLE customers FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_customers_select ON customers FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customers_insert ON customers FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customers_update ON customers FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customers_delete ON customers FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customers_admin ON customers FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE suppliers ENABLE ROW LEVEL SECURITY;
ALTER TABLE suppliers FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_suppliers_select ON suppliers FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_suppliers_insert ON suppliers FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_suppliers_update ON suppliers FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_suppliers_delete ON suppliers FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_suppliers_admin ON suppliers FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE warehouses ENABLE ROW LEVEL SECURITY;
ALTER TABLE warehouses FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_warehouses_select ON warehouses FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_warehouses_insert ON warehouses FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_warehouses_update ON warehouses FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_warehouses_delete ON warehouses FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_warehouses_admin ON warehouses FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- Accounting
ALTER TABLE journal_entries ENABLE ROW LEVEL SECURITY;
ALTER TABLE journal_entries FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_journal_entries_select ON journal_entries FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_journal_entries_insert ON journal_entries FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_journal_entries_update ON journal_entries FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_journal_entries_delete ON journal_entries FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_journal_entries_admin ON journal_entries FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- document_sequences: global sequences (branch_id=0) must be accessible to ALL branches
-- for atomic code generation. Advisory locks (Task 20) replace SELECT FOR UPDATE,
-- so RLS policies must allow branch_id=0 reads/writes for all authenticated users.
ALTER TABLE document_sequences ENABLE ROW LEVEL SECURITY;
ALTER TABLE document_sequences FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_document_sequences_global_select ON document_sequences FOR SELECT USING (branch_id = 0);
CREATE POLICY rls_document_sequences_global_insert ON document_sequences FOR INSERT WITH CHECK (branch_id = 0);
CREATE POLICY rls_document_sequences_global_update ON document_sequences FOR UPDATE USING (branch_id = 0) WITH CHECK (branch_id = 0);
CREATE POLICY rls_document_sequences_admin ON document_sequences FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE customer_ledger ENABLE ROW LEVEL SECURITY;
ALTER TABLE customer_ledger FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_customer_ledger_select ON customer_ledger FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customer_ledger_insert ON customer_ledger FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customer_ledger_update ON customer_ledger FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customer_ledger_delete ON customer_ledger FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customer_ledger_admin ON customer_ledger FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE supplier_ledger ENABLE ROW LEVEL SECURITY;
ALTER TABLE supplier_ledger FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_supplier_ledger_select ON supplier_ledger FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_supplier_ledger_insert ON supplier_ledger FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_supplier_ledger_update ON supplier_ledger FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_supplier_ledger_delete ON supplier_ledger FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_supplier_ledger_admin ON supplier_ledger FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE employee_ledger ENABLE ROW LEVEL SECURITY;
ALTER TABLE employee_ledger FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_employee_ledger_select ON employee_ledger FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employee_ledger_insert ON employee_ledger FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employee_ledger_update ON employee_ledger FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employee_ledger_delete ON employee_ledger FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employee_ledger_admin ON employee_ledger FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE branch_cash ENABLE ROW LEVEL SECURITY;
ALTER TABLE branch_cash FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_branch_cash_select ON branch_cash FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_cash_insert ON branch_cash FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_cash_update ON branch_cash FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_cash_delete ON branch_cash FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_cash_admin ON branch_cash FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE branch_expenses ENABLE ROW LEVEL SECURITY;
ALTER TABLE branch_expenses FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_branch_expenses_select ON branch_expenses FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_expenses_insert ON branch_expenses FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_expenses_update ON branch_expenses FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_expenses_delete ON branch_expenses FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_expenses_admin ON branch_expenses FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE branch_product_cost ENABLE ROW LEVEL SECURITY;
ALTER TABLE branch_product_cost FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_branch_product_cost_select ON branch_product_cost FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_product_cost_insert ON branch_product_cost FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_product_cost_update ON branch_product_cost FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_product_cost_delete ON branch_product_cost FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_product_cost_admin ON branch_product_cost FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE cash_ledger ENABLE ROW LEVEL SECURITY;
ALTER TABLE cash_ledger FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_cash_ledger_select ON cash_ledger FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_cash_ledger_insert ON cash_ledger FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_cash_ledger_update ON cash_ledger FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_cash_ledger_delete ON cash_ledger FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_cash_ledger_admin ON cash_ledger FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE accounting_periods ENABLE ROW LEVEL SECURITY;
ALTER TABLE accounting_periods FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_accounting_periods_select ON accounting_periods FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_accounting_periods_insert ON accounting_periods FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_accounting_periods_update ON accounting_periods FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_accounting_periods_delete ON accounting_periods FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_accounting_periods_admin ON accounting_periods FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE manual_journals ENABLE ROW LEVEL SECURITY;
ALTER TABLE manual_journals FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_manual_journals_select ON manual_journals FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_manual_journals_insert ON manual_journals FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_manual_journals_update ON manual_journals FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_manual_journals_delete ON manual_journals FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_manual_journals_admin ON manual_journals FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- Stock
ALTER TABLE stock_adjustments ENABLE ROW LEVEL SECURITY;
ALTER TABLE stock_adjustments FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_stock_adjustments_select ON stock_adjustments FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_adjustments_insert ON stock_adjustments FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_adjustments_update ON stock_adjustments FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_adjustments_delete ON stock_adjustments FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_adjustments_admin ON stock_adjustments FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE stock_take_sessions ENABLE ROW LEVEL SECURITY;
ALTER TABLE stock_take_sessions FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_stock_take_sessions_select ON stock_take_sessions FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_sessions_insert ON stock_take_sessions FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_sessions_update ON stock_take_sessions FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_sessions_delete ON stock_take_sessions FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_sessions_admin ON stock_take_sessions FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- Phase 8 (Stock Take plan): RLS on the two stock-take child tables that
-- were missing it after Phases 0–7. Before this, a non-admin user from
-- Branch A could read stock_take_warehouses / stock_take_items for a
-- Branch B session via direct query (the EnforceBranchIsolation middleware
-- only checks the session row, not the child rows). branch_id is
-- denormalized onto both tables at insert time (migration
-- 2025_08_01_000001) so the policies can scope by branch without a join.
ALTER TABLE stock_take_warehouses ENABLE ROW LEVEL SECURITY;
ALTER TABLE stock_take_warehouses FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_stock_take_warehouses_select ON stock_take_warehouses FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_warehouses_insert ON stock_take_warehouses FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_warehouses_update ON stock_take_warehouses FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_warehouses_delete ON stock_take_warehouses FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_warehouses_admin ON stock_take_warehouses FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE stock_take_items ENABLE ROW LEVEL SECURITY;
ALTER TABLE stock_take_items FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_stock_take_items_select ON stock_take_items FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_items_insert ON stock_take_items FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_items_update ON stock_take_items FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_items_delete ON stock_take_items FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_stock_take_items_admin ON stock_take_items FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- Phase 8 (Stock Take plan): the EXCLUDE constraint the plan asked for —
-- prevent two ACTIVE frozen sessions from covering the same warehouse. The
-- plan noted the "active + frozen" predicate spans two tables (stw + sts),
-- which a plain partial unique index cannot express; the trigger is the
-- cleanest DB-level enforcement. App logic in StockTakeService::
-- createSession provides the friendly error; the trigger is the race-
-- condition backstop (two concurrent createSession calls would otherwise
-- both pass the app check and both insert).
CREATE OR REPLACE FUNCTION prevent_overlapping_frozen_stock_take()
RETURNS trigger AS $$
DECLARE
    conflict_count integer;
BEGIN
    IF NEW.freeze_outbound IS NOT TRUE THEN
        RETURN NEW;
    END IF;

    SELECT count(*) INTO conflict_count
    FROM stock_take_warehouses stw
    JOIN stock_take_sessions sts ON sts.id = stw.stock_take_session_id
    WHERE stw.warehouse_id = NEW.warehouse_id
      AND stw.freeze_outbound = true
      AND stw.id IS DISTINCT FROM NEW.id
      AND stw.stock_take_session_id IS DISTINCT FROM NEW.stock_take_session_id
      AND sts.status IN ('draft','counting','submitted','approved');

    IF conflict_count > 0 THEN
        RAISE EXCEPTION
            'Warehouse % is already covered by an active frozen stock-take session. Post or cancel the existing session first, or create this session without the outbound freeze.',
            NEW.warehouse_id
            USING ERRCODE = '23000';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_stw_no_overlapping_frozen ON stock_take_warehouses;
CREATE TRIGGER trg_stw_no_overlapping_frozen
    BEFORE INSERT OR UPDATE OF warehouse_id, freeze_outbound ON stock_take_warehouses
    FOR EACH ROW EXECUTE FUNCTION prevent_overlapping_frozen_stock_take();

ALTER TABLE damage_invoices ENABLE ROW LEVEL SECURITY;
ALTER TABLE damage_invoices FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_damage_invoices_select ON damage_invoices FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_damage_invoices_insert ON damage_invoices FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_damage_invoices_update ON damage_invoices FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_damage_invoices_delete ON damage_invoices FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_damage_invoices_admin ON damage_invoices FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- Sales
ALTER TABLE sales_invoices ENABLE ROW LEVEL SECURITY;
ALTER TABLE sales_invoices FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_sales_invoices_select ON sales_invoices FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_invoices_insert ON sales_invoices FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_invoices_update ON sales_invoices FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_invoices_delete ON sales_invoices FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_invoices_admin ON sales_invoices FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE sales_challans ENABLE ROW LEVEL SECURITY;
ALTER TABLE sales_challans FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_sales_challans_select ON sales_challans FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_challans_insert ON sales_challans FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_challans_update ON sales_challans FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_challans_delete ON sales_challans FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_challans_admin ON sales_challans FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE sales_draft_carts ENABLE ROW LEVEL SECURITY;
ALTER TABLE sales_draft_carts FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_sales_draft_carts_select ON sales_draft_carts FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_draft_carts_insert ON sales_draft_carts FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_draft_carts_update ON sales_draft_carts FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_draft_carts_delete ON sales_draft_carts FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_draft_carts_admin ON sales_draft_carts FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE sales_returns ENABLE ROW LEVEL SECURITY;
ALTER TABLE sales_returns FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_sales_returns_select ON sales_returns FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_returns_insert ON sales_returns FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_returns_update ON sales_returns FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_returns_delete ON sales_returns FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_sales_returns_admin ON sales_returns FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- Purchase
ALTER TABLE purchase_orders ENABLE ROW LEVEL SECURITY;
ALTER TABLE purchase_orders FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_purchase_orders_select ON purchase_orders FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_orders_insert ON purchase_orders FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_orders_update ON purchase_orders FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_orders_delete ON purchase_orders FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_orders_admin ON purchase_orders FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE purchase_receives ENABLE ROW LEVEL SECURITY;
ALTER TABLE purchase_receives FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_purchase_receives_select ON purchase_receives FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_receives_insert ON purchase_receives FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_receives_update ON purchase_receives FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_receives_delete ON purchase_receives FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_receives_admin ON purchase_receives FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE purchase_returns ENABLE ROW LEVEL SECURITY;
ALTER TABLE purchase_returns FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_purchase_returns_select ON purchase_returns FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_returns_insert ON purchase_returns FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_returns_update ON purchase_returns FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_returns_delete ON purchase_returns FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_purchase_returns_admin ON purchase_returns FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- Payment & Misc
ALTER TABLE customer_payments ENABLE ROW LEVEL SECURITY;
ALTER TABLE customer_payments FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_customer_payments_select ON customer_payments FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customer_payments_insert ON customer_payments FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customer_payments_update ON customer_payments FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customer_payments_delete ON customer_payments FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_customer_payments_admin ON customer_payments FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE supplier_payments ENABLE ROW LEVEL SECURITY;
ALTER TABLE supplier_payments FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_supplier_payments_select ON supplier_payments FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_supplier_payments_insert ON supplier_payments FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_supplier_payments_update ON supplier_payments FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_supplier_payments_delete ON supplier_payments FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_supplier_payments_admin ON supplier_payments FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE other_incomes ENABLE ROW LEVEL SECURITY;
ALTER TABLE other_incomes FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_other_incomes_select ON other_incomes FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_other_incomes_insert ON other_incomes FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_other_incomes_update ON other_incomes FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_other_incomes_delete ON other_incomes FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_other_incomes_admin ON other_incomes FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE other_expenses ENABLE ROW LEVEL SECURITY;
ALTER TABLE other_expenses FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_other_expenses_select ON other_expenses FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_other_expenses_insert ON other_expenses FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_other_expenses_update ON other_expenses FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_other_expenses_delete ON other_expenses FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_other_expenses_admin ON other_expenses FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE employee_transactions ENABLE ROW LEVEL SECURITY;
ALTER TABLE employee_transactions FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_employee_transactions_select ON employee_transactions FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employee_transactions_insert ON employee_transactions FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employee_transactions_update ON employee_transactions FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employee_transactions_delete ON employee_transactions FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_employee_transactions_admin ON employee_transactions FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- ============================================================
-- DUAL branch_id tables (4 tables — inter-branch operations)
-- Policy: user sees rows where they are the from-branch OR to-branch
-- ============================================================

ALTER TABLE branch_ledger ENABLE ROW LEVEL SECURITY;
ALTER TABLE branch_ledger FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_branch_ledger_select ON branch_ledger FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_ledger_insert ON branch_ledger FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_ledger_update ON branch_ledger FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_ledger_delete ON branch_ledger FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_ledger_admin ON branch_ledger FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE warehouse_transfers ENABLE ROW LEVEL SECURITY;
ALTER TABLE warehouse_transfers FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_warehouse_transfers_select ON warehouse_transfers FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_warehouse_transfers_insert ON warehouse_transfers FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_warehouse_transfers_update ON warehouse_transfers FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_warehouse_transfers_delete ON warehouse_transfers FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_warehouse_transfers_admin ON warehouse_transfers FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE money_transfers ENABLE ROW LEVEL SECURITY;
ALTER TABLE money_transfers FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_money_transfers_select ON money_transfers FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_money_transfers_insert ON money_transfers FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_money_transfers_update ON money_transfers FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_money_transfers_delete ON money_transfers FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_money_transfers_admin ON money_transfers FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

ALTER TABLE branch_demands ENABLE ROW LEVEL SECURITY;
ALTER TABLE branch_demands FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_branch_demands_select ON branch_demands FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_demands_insert ON branch_demands FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_demands_update ON branch_demands FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_demands_delete ON branch_demands FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR from_branch_id = current_setting('app.branch_id', true)::int OR to_branch_id = current_setting('app.branch_id', true)::int);
CREATE POLICY rls_branch_demands_admin ON branch_demands FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- ============================================================
-- ADVISORY LOCKS FOR DOCUMENT SEQUENCE GENERATION (Task 20)
-- ============================================================
--
-- PostgreSQL advisory locks replace SELECT FOR UPDATE on document_sequences.
-- The PHP service (DocumentSequenceService) uses pg_advisory_xact_lock()
-- to serialize concurrent code generation for the same doc_type/branch_id/period_key.
--
-- Key construction (PHP side):
--   $lockKey = crc32("{$docType}:{$branchId}:{$periodKey}") converted to signed int4
--
-- SQL helper function for diagnostics:
--   doc_seq_advisory_key(doc_type, branch_id, period_key) → int4
--
-- Benefits over SELECT FOR UPDATE:
--   1. No disk I/O — locks live in shared memory
--   2. Non-blocking reads — other sessions can SELECT without waiting
--   3. Transaction-scoped auto-release on COMMIT/ROLLBACK
--   4. No RLS conflict — advisory locks are independent of RLS policies
--
-- Covering index for fast lookups under advisory lock:
--   idx_doc_seq_covering ON (doc_type, branch_id, period_key) INCLUDE (last_number, id)
--
-- RLS compatibility: document_sequences uses branch_id=0 (global sequences).
-- The policies above allow all users to read/insert/update branch_id=0 rows,
-- which is required because advisory locks don't depend on row visibility.

-- Helper function: compute advisory lock key from doc_type/branch_id/period_key.
-- Mirrors DocumentSequenceService::computeLockKey() in PHP for SQL diagnostics.
CREATE OR REPLACE FUNCTION doc_seq_advisory_key(
    p_doc_type  varchar,
    p_branch_id integer DEFAULT 0,
    p_period_key varchar DEFAULT ''
) RETURNS integer
LANGUAGE sql IMMUTABLE STRICT
AS $$
    SELECT (
        ('x' || left(md5(p_doc_type || ':' || p_branch_id::text || ':' || p_period_key), 8))::bit(32)::int
    );
$$;

-- Covering index: satisfies advisory-lock read pattern entirely from index.
CREATE INDEX IF NOT EXISTS idx_doc_seq_covering
    ON document_sequences (doc_type, branch_id, period_key)
    INCLUDE (last_number, id);

-- ============================================================
-- PG_CRON — Database-Level Scheduled Jobs
-- ============================================================
-- REMOVED FROM THIS FILE — pg_cron jobs, function definitions, and the
-- v_pg_cron_jobs view are created by migration
-- 2025_01_20_000009_add_pg_cron_scheduled_jobs.php, which first creates
-- the pg_cron extension before scheduling jobs. Defining them here
-- (during 2025_01_01_000001 execution) would fail with
-- "schema 'cron' does not exist" because pg_cron is not yet installed.

-- ============================================================
-- MATERIALIZED VIEWS + CTE FUNCTIONS
-- ============================================================
-- REMOVED FROM THIS FILE — these objects are created by migrations:
--   * 2025_01_03_000001_create_report_materialized_views.php
--     (7 MVs + refresh_all_report_views() + indexes)
--   * 2025_01_21_000002_add_cte_complex_queries.php
--     (4 rcerp_*_cte PL/pgSQL functions + 2 convenience views)
--   * 2026_09_07_000020_create_commission_summary_mv.php
--     (mv_commission_summary)
--   * 2026_09_04_000001_rewrite_refresh_all_report_views_with_isolation_and_audit
--     (supersedes the original refresh_all_report_views with audit-logged version)
--
-- Why not here? The MVs reference customer_ledger.is_reversed and
-- supplier_ledger.is_reversed which are added by migration
-- 2025_01_02_000002_add_is_reversed_to_sub_ledgers.php — which runs AFTER
-- the baseline migration (2025_01_01_000001) that loads this file.
-- Defining them here would fail with "column is_reversed does not exist".
-- The CTE functions have the same problem.
--
-- On a fresh DB: `php artisan migrate` creates all of these idempotently.
-- 10_materialized_views.sql contains the post-migration DDL mirror for
-- documentation / DBA point-in-time recovery reference.

-- ============================================================
-- HIGH-WAVE-1 (G-091 / G-182): LISTEN / NOTIFY + Notification-RLS baseline mirror.
-- Mirrors the FINAL post-migration state of 4 migrations:
--   - 2025_01_21_000001_add_listen_notify_triggers.php (Task 31 — rcerp_notify()
--     helper + 7 trigger functions + 7 triggers + v_listen_notify_channels view)
--   - 2026_01_02_000001_damage_listen_notify_and_audit.php (rcerp_notify_damage()
--     + trg_notify_damage_invoices)
--   - 2026_09_07_000011_fix_rcerp_notify_system_policy_trigger.php (MEDIUM-WAVE-2-A
--     G-244 fix — REPLACES the original broken rcerp_notify_system_policy() with
--     the 3-case logic + recreates trg_notify_system_policies as AFTER INSERT OR
--     UPDATE instead of just AFTER UPDATE)
--   - 2026_08_30_000002_add_rls_mvs_notifications_approvals.php (G-093 / G-179 —
--     RLS policies on notifications + notification_rules + notification_rule_recipients)
--
-- `php artisan migrate` remains the canonical install path; this appendix is the
-- SQL baseline mirror for DBA point-in-time recovery / documentation parity.
-- The SQL below is copied VERBATIM from the migration heredocs (no paraphrasing)
-- so the baseline exactly matches what the migrations produce.
-- ============================================================

-- ===================== LISTEN / NOTIFY TRIGGERS =====================
-- PostgreSQL LISTEN/NOTIFY for Real-Time Updates.
-- When key business events occur (invoice finalized, challan issued, payment
-- received, etc.), a database trigger fires pg_notify() which pushes a JSON
-- payload to a named channel. A long-running PHP worker (ListenNotifyWorker
-- artisan command) LISTENs on these channels and forwards events to:
--   1. Redis Pub/Sub (for SSE endpoint consumption)
--   2. Laravel's NotificationService (for rule-based dispatch)
--
-- Channels:
--   - rcerp_sales_invoice    — sales_invoices INSERT/UPDATE
--   - rcerp_sales_challan    — sales_challans INSERT/UPDATE
--   - rcerp_sales_return     — sales_returns INSERT/UPDATE
--   - rcerp_customer_payment — customer_payments INSERT/UPDATE
--   - rcerp_stock_change     — stock_transactions INSERT
--   - rcerp_journal_entry    — journal_entries INSERT
--   - rcerp_damage_change    — damage_invoices INSERT/UPDATE/DELETE
--   - rcerp_system           — system_policies INSERT/UPDATE

-- ============================================================
-- 1. Helper function: rcerp_notify(channel, table, action, id, branch_id, changes)
--    Central function to send structured notifications via pg_notify.
--    All trigger functions delegate to this for consistent payload format.
-- ============================================================
CREATE OR REPLACE FUNCTION rcerp_notify(
    p_channel   text,
    p_table     text,
    p_action    text,
    p_id        integer,
    p_branch_id integer DEFAULT NULL,
    p_changes   jsonb  DEFAULT '{}'::jsonb
)
RETURNS void AS $$
DECLARE
    v_payload jsonb;
BEGIN
    v_payload := jsonb_build_object(
        'table',        p_table,
        'action',       p_action,
        'id',           p_id,
        'branch_id',    p_branch_id,
        'changes',      p_changes,
        'triggered_at', CURRENT_TIMESTAMP
    );

    PERFORM pg_notify(p_channel, v_payload::text);
END;
$$ LANGUAGE plpgsql
;

-- ============================================================
-- 2. Trigger function: rcerp_notify_sales_invoice()
--    Fires on sales_invoices INSERT and UPDATE.
--    On INSERT: notifies with key fields (status, customer_id, total).
--    On UPDATE: only notifies if important columns changed
--      (status, is_godown_prepared, is_challan_issued, is_reversed,
--       total_amount, paid_amount, call_a_day).
-- ============================================================
CREATE OR REPLACE FUNCTION rcerp_notify_sales_invoice()
RETURNS trigger AS $$
DECLARE
    v_changes jsonb := '{}'::jsonb;
BEGIN
    IF TG_OP = 'INSERT' THEN
        v_changes := jsonb_build_object(
            'status',            NEW.status,
            'customer_id',       NEW.customer_id,
            'total_amount',      NEW.total_amount,
            'is_godown_prepared', NEW.is_godown_prepared,
            'is_challan_issued',  NEW.is_challan_issued
        );
        PERFORM rcerp_notify('rcerp_sales_invoice', TG_TABLE_NAME, 'INSERT', NEW.id, NEW.branch_id, v_changes);
        RETURN NEW;
    END IF;

    IF TG_OP = 'UPDATE' THEN
        -- Only notify on meaningful column changes (avoid noise from updated_at)
        IF NEW.status            IS DISTINCT FROM OLD.status OR
           NEW.is_godown_prepared IS DISTINCT FROM OLD.is_godown_prepared OR
           NEW.is_challan_issued  IS DISTINCT FROM OLD.is_challan_issued OR
           NEW.is_reversed        IS DISTINCT FROM OLD.is_reversed OR
           NEW.total_amount       IS DISTINCT FROM OLD.total_amount OR
           NEW.paid_amount        IS DISTINCT FROM OLD.paid_amount OR
           NEW.call_a_day      IS DISTINCT FROM OLD.call_a_day
        THEN
            -- Build changes object with only the changed columns
            v_changes := '{}'::jsonb;
            IF NEW.status IS DISTINCT FROM OLD.status THEN
                v_changes := jsonb_set(v_changes, '{status}', to_jsonb(NEW.status));
            END IF;
            IF NEW.is_godown_prepared IS DISTINCT FROM OLD.is_godown_prepared THEN
                v_changes := jsonb_set(v_changes, '{is_godown_prepared}', to_jsonb(NEW.is_godown_prepared));
            END IF;
            IF NEW.is_challan_issued IS DISTINCT FROM OLD.is_challan_issued THEN
                v_changes := jsonb_set(v_changes, '{is_challan_issued}', to_jsonb(NEW.is_challan_issued));
            END IF;
            IF NEW.is_reversed IS DISTINCT FROM OLD.is_reversed THEN
                v_changes := jsonb_set(v_changes, '{is_reversed}', to_jsonb(NEW.is_reversed));
            END IF;
            IF NEW.total_amount IS DISTINCT FROM OLD.total_amount THEN
                v_changes := jsonb_set(v_changes, '{total_amount}', to_jsonb(NEW.total_amount));
            END IF;
            IF NEW.paid_amount IS DISTINCT FROM OLD.paid_amount THEN
                v_changes := jsonb_set(v_changes, '{paid_amount}', to_jsonb(NEW.paid_amount));
            END IF;
            IF NEW.call_a_day IS DISTINCT FROM OLD.call_a_day THEN
                v_changes := jsonb_set(v_changes, '{call_a_day}', to_jsonb(NEW.call_a_day));
            END IF;

            PERFORM rcerp_notify('rcerp_sales_invoice', TG_TABLE_NAME, 'UPDATE', NEW.id, NEW.branch_id, v_changes);
        END IF;
        RETURN NEW;
    END IF;

    RETURN COALESCE(NEW, OLD);
END;
$$ LANGUAGE plpgsql
;

-- ============================================================
-- 3. Trigger function: rcerp_notify_sales_challan()
--    Fires on sales_challans INSERT and UPDATE.
--    Tracks status changes and reversal flags.
-- ============================================================
CREATE OR REPLACE FUNCTION rcerp_notify_sales_challan()
RETURNS trigger AS $$
DECLARE
    v_changes jsonb := '{}'::jsonb;
BEGIN
    IF TG_OP = 'INSERT' THEN
        -- sales_challans has no `status` column — use is_reversed and
        -- is_dispatch_soft_hold as the state flags. The invoice link is
        -- sales_invoice_id (not invoice_id).
        v_changes := jsonb_build_object(
            'sales_invoice_id',     NEW.sales_invoice_id,
            'is_reversed',          NEW.is_reversed,
            'is_dispatch_soft_hold', NEW.is_dispatch_soft_hold
        );
        PERFORM rcerp_notify('rcerp_sales_challan', TG_TABLE_NAME, 'INSERT', NEW.id, NEW.branch_id, v_changes);
        RETURN NEW;
    END IF;

    IF TG_OP = 'UPDATE' THEN
        IF NEW.is_reversed          IS DISTINCT FROM OLD.is_reversed OR
           NEW.is_dispatch_soft_hold IS DISTINCT FROM OLD.is_dispatch_soft_hold
        THEN
            IF NEW.is_reversed IS DISTINCT FROM OLD.is_reversed THEN
                v_changes := jsonb_set(v_changes, '{is_reversed}', to_jsonb(NEW.is_reversed));
            END IF;
            IF NEW.is_dispatch_soft_hold IS DISTINCT FROM OLD.is_dispatch_soft_hold THEN
                v_changes := jsonb_set(v_changes, '{is_dispatch_soft_hold}', to_jsonb(NEW.is_dispatch_soft_hold));
            END IF;
            PERFORM rcerp_notify('rcerp_sales_challan', TG_TABLE_NAME, 'UPDATE', NEW.id, NEW.branch_id, v_changes);
        END IF;
        RETURN NEW;
    END IF;

    RETURN COALESCE(NEW, OLD);
END;
$$ LANGUAGE plpgsql
;

-- ============================================================
-- 4. Trigger function: rcerp_notify_sales_return()
--    Fires on sales_returns INSERT and UPDATE.
--    Tracks status progression (pending → confirmed → reversed).
-- ============================================================
CREATE OR REPLACE FUNCTION rcerp_notify_sales_return()
RETURNS trigger AS $$
DECLARE
    v_changes jsonb := '{}'::jsonb;
BEGIN
    IF TG_OP = 'INSERT' THEN
        -- sales_returns has `status` (created/confirmed/reversed) and
        -- `sales_invoice_id` (not invoice_id).
        v_changes := jsonb_build_object(
            'status',          NEW.status,
            'sales_invoice_id', NEW.sales_invoice_id,
            'is_reversed',     NEW.is_reversed
        );
        PERFORM rcerp_notify('rcerp_sales_return', TG_TABLE_NAME, 'INSERT', NEW.id, NEW.branch_id, v_changes);
        RETURN NEW;
    END IF;

    IF TG_OP = 'UPDATE' THEN
        IF NEW.status      IS DISTINCT FROM OLD.status OR
           NEW.is_reversed IS DISTINCT FROM OLD.is_reversed
        THEN
            IF NEW.status IS DISTINCT FROM OLD.status THEN
                v_changes := jsonb_set(v_changes, '{status}', to_jsonb(NEW.status));
            END IF;
            IF NEW.is_reversed IS DISTINCT FROM OLD.is_reversed THEN
                v_changes := jsonb_set(v_changes, '{is_reversed}', to_jsonb(NEW.is_reversed));
            END IF;
            PERFORM rcerp_notify('rcerp_sales_return', TG_TABLE_NAME, 'UPDATE', NEW.id, NEW.branch_id, v_changes);
        END IF;
        RETURN NEW;
    END IF;

    RETURN COALESCE(NEW, OLD);
END;
$$ LANGUAGE plpgsql
;

-- ============================================================
-- 5. Trigger function: rcerp_notify_customer_payment()
--    Fires on customer_payments INSERT and UPDATE.
--    Tracks status and amount changes.
-- ============================================================
CREATE OR REPLACE FUNCTION rcerp_notify_customer_payment()
RETURNS trigger AS $$
DECLARE
    v_changes jsonb := '{}'::jsonb;
BEGIN
    IF TG_OP = 'INSERT' THEN
        -- customer_payments has no `status` column — use is_reversed and
        -- payment_mode for state. transaction_type is added by migration
        -- 2025_01_09_000005 (which runs before this one).
        v_changes := jsonb_build_object(
            'transaction_type', NEW.transaction_type,
            'payment_mode',     NEW.payment_mode,
            'amount',           NEW.amount,
            'customer_id',      NEW.customer_id
        );
        PERFORM rcerp_notify('rcerp_customer_payment', TG_TABLE_NAME, 'INSERT', NEW.id, NEW.branch_id, v_changes);
        RETURN NEW;
    END IF;

    IF TG_OP = 'UPDATE' THEN
        IF NEW.is_reversed      IS DISTINCT FROM OLD.is_reversed OR
           NEW.amount           IS DISTINCT FROM OLD.amount
        THEN
            IF NEW.is_reversed IS DISTINCT FROM OLD.is_reversed THEN
                v_changes := jsonb_set(v_changes, '{is_reversed}', to_jsonb(NEW.is_reversed));
            END IF;
            IF NEW.amount IS DISTINCT FROM OLD.amount THEN
                v_changes := jsonb_set(v_changes, '{amount}', to_jsonb(NEW.amount));
            END IF;
            PERFORM rcerp_notify('rcerp_customer_payment', TG_TABLE_NAME, 'UPDATE', NEW.id, NEW.branch_id, v_changes);
        END IF;
        RETURN NEW;
    END IF;

    RETURN COALESCE(NEW, OLD);
END;
$$ LANGUAGE plpgsql
;

-- ============================================================
-- 6. Trigger function: rcerp_notify_stock_change()
--    Fires on stock_transactions INSERT only.
--    Notifies for real-time stock level updates (dashboard, availability).
-- ============================================================
CREATE OR REPLACE FUNCTION rcerp_notify_stock_change()
RETURNS trigger AS $$
DECLARE
    v_branch_id integer;
BEGIN
    -- stock_transactions has no branch_id column directly — look it up
    -- from the warehouse. qty and rate are the actual column names
    -- (not qty_change / avg_cost).
    SELECT w.branch_id INTO v_branch_id
    FROM warehouses w
    WHERE w.id = NEW.warehouse_id;

    PERFORM rcerp_notify('rcerp_stock_change', TG_TABLE_NAME, 'INSERT', NEW.id, v_branch_id,
        jsonb_build_object(
            'product_id',     NEW.product_id,
            'warehouse_id',   NEW.warehouse_id,
            'reference_type', NEW.reference_type,
            'reference_id',   NEW.reference_id,
            'qty',            NEW.qty,
            'rate',           NEW.rate
        )
    );
    RETURN NEW;
END;
$$ LANGUAGE plpgsql
;

-- ============================================================
-- 7. Trigger function: rcerp_notify_journal_entry()
--    Fires on journal_entries INSERT only.
--    Notifies for real-time GL dashboard updates.
-- ============================================================
CREATE OR REPLACE FUNCTION rcerp_notify_journal_entry()
RETURNS trigger AS $$
BEGIN
    PERFORM rcerp_notify('rcerp_journal_entry', TG_TABLE_NAME, 'INSERT', NEW.id, NEW.branch_id,
        jsonb_build_object(
            'entry_no',       NEW.entry_no,
            'reference_type', NEW.reference_type,
            'reference_id',   NEW.reference_id,
            'is_reversed',    NEW.is_reversed
        )
    );
    RETURN NEW;
END;
$$ LANGUAGE plpgsql
;

-- ============================================================
-- 8. Trigger function: rcerp_notify_system_policy()
--    MEDIUM-WAVE-2-A (G-244) — 3-case logic from migration
--    2026_09_07_000011_fix_rcerp_notify_system_policy_trigger.php.
--    This REPLACES the original broken version from migration
--    2025_01_21_000001 (which only fired on UPDATE with NEW.mode IS
--    DISTINCT FROM OLD.mode — never triggered by SystemPolicyService).
--    Fires on system_policies INSERT (new active policy) + UPDATE
--    (is_active true→false or mode change). Notifies for policy
--    activations / deactivations.
-- ============================================================
CREATE OR REPLACE FUNCTION rcerp_notify_system_policy()
RETURNS trigger AS $$
DECLARE
    v_old_mode text;
    v_new_mode text;
    v_action   text;
BEGIN
    -- Case 1: INSERT of a new active policy.
    -- Captures SystemPolicyService::activate() step 2 (the new policy
    -- INSERT). The just-deactivated prior policy (step 1 UPDATE) is in the
    -- same transaction, so we look up its mode as old_mode. If no prior
    -- policy existed (first-ever activation), old_mode defaults to NORMAL.
    IF TG_OP = 'INSERT' AND NEW.is_active = true THEN
        SELECT mode INTO v_old_mode
        FROM system_policies
        WHERE is_active = false
          AND deactivated_at IS NOT NULL
          AND id <> NEW.id
        ORDER BY deactivated_at DESC
        LIMIT 1;

        v_old_mode := COALESCE(v_old_mode, 'NORMAL');
        v_new_mode := NEW.mode;
        v_action   := 'INSERT';

        PERFORM rcerp_notify('rcerp_system', TG_TABLE_NAME, v_action, NEW.id, NULL,
            jsonb_build_object(
                'policy_id', NEW.id,
                'old_mode',  v_old_mode,
                'new_mode',  v_new_mode
            )
        );
        RETURN NEW;
    END IF;

    -- Case 2: UPDATE on is_active from true to false.
    -- Captures BOTH SystemPolicyService::deactivate() (no following INSERT —
    -- the policy returns to NORMAL) AND activate() step 1 (the prior policy
    -- is being deactivated; the following INSERT in step 2 will emit its
    -- own event under Case 1 with the real new_mode). new_mode for this
    -- case is 'NORMAL' (no active policy after this UPDATE).
    IF TG_OP = 'UPDATE' AND OLD.is_active = true AND NEW.is_active = false THEN
        v_old_mode := OLD.mode;
        v_new_mode := 'NORMAL';
        v_action   := 'DEACTIVATE';

        PERFORM rcerp_notify('rcerp_system', TG_TABLE_NAME, v_action, NEW.id, NULL,
            jsonb_build_object(
                'policy_id', NEW.id,
                'old_mode',  v_old_mode,
                'new_mode',  v_new_mode
            )
        );
        RETURN NEW;
    END IF;

    -- Case 3 (defensive, original behaviour): UPDATE on mode change.
    -- The current SystemPolicyService NEVER updates `mode` on an existing
    -- row (it INSERTs a new row instead), so this case is dead in practice.
    -- It is retained for safety: a future DBA hot-fix or a new code path
    -- that does an in-place mode change will still emit a notification.
    IF TG_OP = 'UPDATE' AND NEW.mode IS DISTINCT FROM OLD.mode THEN
        v_old_mode := OLD.mode;
        v_new_mode := NEW.mode;
        v_action   := 'UPDATE';

        PERFORM rcerp_notify('rcerp_system', TG_TABLE_NAME, v_action, NEW.id, NULL,
            jsonb_build_object(
                'policy_id', NEW.id,
                'old_mode',  v_old_mode,
                'new_mode',  v_new_mode
            )
        );
        RETURN NEW;
    END IF;

    RETURN COALESCE(NEW, OLD);
END;
$$ LANGUAGE plpgsql
;

-- ============================================================
-- 9. Trigger function: rcerp_notify_damage()
--    Fires on damage_invoices INSERT / UPDATE / DELETE.
--    On INSERT: notifies with damage_type + status + total_value.
--    On UPDATE: only notifies if a meaningful column changed
--      (status, is_reversed, total_value, damage_type,
--       journal_entry_id, branch_id, warehouse_id).
--    On DELETE: always notifies (row removed → index must refresh).
-- ============================================================
CREATE OR REPLACE FUNCTION rcerp_notify_damage()
RETURNS trigger AS $$
DECLARE
    v_changes jsonb := '{}'::jsonb;
    v_id      integer;
    v_branch  integer;
BEGIN
    IF TG_OP = 'DELETE' THEN
        -- DELETE has no NEW row; use OLD for id + branch_id so branch-
        -- scoped SSE clients still receive the removal event.
        v_id     := OLD.id;
        v_branch := OLD.branch_id;
        v_changes := jsonb_build_object('status', OLD.status, 'is_reversed', OLD.is_reversed);
        PERFORM rcerp_notify('rcerp_damage_change', TG_TABLE_NAME, 'DELETE', v_id, v_branch, v_changes);
        RETURN OLD;
    END IF;

    -- INSERT
    IF TG_OP = 'INSERT' THEN
        v_changes := jsonb_build_object(
            'status',           NEW.status,
            'damage_type',      NEW.damage_type,
            'total_value',      NEW.total_value,
            'is_reversed',      NEW.is_reversed,
            'journal_entry_id', NEW.journal_entry_id
        );
        PERFORM rcerp_notify('rcerp_damage_change', TG_TABLE_NAME, 'INSERT', NEW.id, NEW.branch_id, v_changes);
        RETURN NEW;
    END IF;

    -- UPDATE: only notify on meaningful changes (skip updated_at noise).
    IF NEW.status           IS DISTINCT FROM OLD.status OR
       NEW.is_reversed      IS DISTINCT FROM OLD.is_reversed OR
       NEW.total_value      IS DISTINCT FROM OLD.total_value OR
       NEW.damage_type      IS DISTINCT FROM OLD.damage_type OR
       NEW.journal_entry_id IS DISTINCT FROM OLD.journal_entry_id OR
       NEW.branch_id        IS DISTINCT FROM OLD.branch_id OR
       NEW.warehouse_id     IS DISTINCT FROM OLD.warehouse_id
    THEN
        IF NEW.status IS DISTINCT FROM OLD.status THEN
            v_changes := jsonb_set(v_changes, '{status}', to_jsonb(NEW.status));
        END IF;
        IF NEW.is_reversed IS DISTINCT FROM OLD.is_reversed THEN
            v_changes := jsonb_set(v_changes, '{is_reversed}', to_jsonb(NEW.is_reversed));
        END IF;
        IF NEW.total_value IS DISTINCT FROM OLD.total_value THEN
            v_changes := jsonb_set(v_changes, '{total_value}', to_jsonb(NEW.total_value));
        END IF;
        IF NEW.damage_type IS DISTINCT FROM OLD.damage_type THEN
            v_changes := jsonb_set(v_changes, '{damage_type}', to_jsonb(NEW.damage_type));
        END IF;
        IF NEW.journal_entry_id IS DISTINCT FROM OLD.journal_entry_id THEN
            -- journal_entry_id is nullable: to_jsonb(NULL) returns SQL NULL,
            -- which would nullify the whole v_changes object via jsonb_set.
            -- COALESCE to JSON 'null' so the key is recorded as a JSON null
            -- instead (matches the INSERT branch's jsonb_build_object behaviour).
            v_changes := jsonb_set(v_changes, '{journal_entry_id}', COALESCE(to_jsonb(NEW.journal_entry_id), 'null'::jsonb));
        END IF;
        IF NEW.branch_id IS DISTINCT FROM OLD.branch_id THEN
            v_changes := jsonb_set(v_changes, '{branch_id}', to_jsonb(NEW.branch_id));
        END IF;
        IF NEW.warehouse_id IS DISTINCT FROM OLD.warehouse_id THEN
            v_changes := jsonb_set(v_changes, '{warehouse_id}', to_jsonb(NEW.warehouse_id));
        END IF;

        PERFORM rcerp_notify('rcerp_damage_change', TG_TABLE_NAME, 'UPDATE', NEW.id, NEW.branch_id, v_changes);
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql
;

-- ============================================================
-- 10. Attach triggers to tables.
--     DROP TRIGGER IF EXISTS before CREATE TRIGGER for idempotency on
--     re-runs (mirrors the migration pattern + the existing baseline
--     convention at L341 trg_audit_system_policies + L709
--     trg_stw_no_overlapping_frozen).
-- ============================================================
DROP TRIGGER IF EXISTS trg_notify_sales_invoices ON sales_invoices;
CREATE TRIGGER trg_notify_sales_invoices
    AFTER INSERT OR UPDATE ON sales_invoices
    FOR EACH ROW EXECUTE FUNCTION rcerp_notify_sales_invoice();

DROP TRIGGER IF EXISTS trg_notify_sales_challans ON sales_challans;
CREATE TRIGGER trg_notify_sales_challans
    AFTER INSERT OR UPDATE ON sales_challans
    FOR EACH ROW EXECUTE FUNCTION rcerp_notify_sales_challan();

DROP TRIGGER IF EXISTS trg_notify_sales_returns ON sales_returns;
CREATE TRIGGER trg_notify_sales_returns
    AFTER INSERT OR UPDATE ON sales_returns
    FOR EACH ROW EXECUTE FUNCTION rcerp_notify_sales_return();

DROP TRIGGER IF EXISTS trg_notify_customer_payments ON customer_payments;
CREATE TRIGGER trg_notify_customer_payments
    AFTER INSERT OR UPDATE ON customer_payments
    FOR EACH ROW EXECUTE FUNCTION rcerp_notify_customer_payment();

DROP TRIGGER IF EXISTS trg_notify_stock_transactions ON stock_transactions;
CREATE TRIGGER trg_notify_stock_transactions
    AFTER INSERT ON stock_transactions
    FOR EACH ROW EXECUTE FUNCTION rcerp_notify_stock_change();

DROP TRIGGER IF EXISTS trg_notify_journal_entries ON journal_entries;
CREATE TRIGGER trg_notify_journal_entries
    AFTER INSERT ON journal_entries
    FOR EACH ROW EXECUTE FUNCTION rcerp_notify_journal_entry();

DROP TRIGGER IF EXISTS trg_notify_damage_invoices ON damage_invoices;
CREATE TRIGGER trg_notify_damage_invoices
    AFTER INSERT OR UPDATE OR DELETE ON damage_invoices
    FOR EACH ROW EXECUTE FUNCTION rcerp_notify_damage();

-- system_policies: drop BOTH the canonical plural name + the defensive
-- singular-name variant (in case a prior partial run of migration
-- 2026_09_07_000011 created it under the singular name). The canonical
-- name (per 2025_01_21_000001 convention `trg_notify_<table>`) is the
-- plural form `trg_notify_system_policies`.
DROP TRIGGER IF EXISTS trg_notify_system_policies ON system_policies;
DROP TRIGGER IF EXISTS trg_notify_system_policy ON system_policies;
CREATE TRIGGER trg_notify_system_policies
    AFTER INSERT OR UPDATE ON system_policies
    FOR EACH ROW EXECUTE FUNCTION rcerp_notify_system_policy();

-- ============================================================
-- 11. Monitoring view: v_listen_notify_channels
--     Shows active LISTEN/NOTIFY activity via pg_stat_activity.
-- ============================================================
CREATE OR REPLACE VIEW v_listen_notify_channels AS
SELECT
    pid,
    usename,
    application_name,
    client_addr,
    backend_start,
    query_start,
    state,
    query
FROM pg_stat_activity
WHERE query ILIKE '%LISTEN%'
   OR query ILIKE '%rcerp_%'
ORDER BY backend_start DESC
;

-- ============================================================
-- 12. RLS policies on the 3 notification tables (G-093 / G-179).
--     Mirrors migration 2026_08_30_000002_add_rls_mvs_notifications_approvals.php
--     (the G-093/G-179 section). Admin-only SELECT/UPDATE/DELETE for all
--     3 tables; INSERT for `notifications` is authenticated-user (app
--     creates notifications from many non-admin contexts like
--     sales_invoice finalize). The user-scoped SELECT policy
--     (notifiable_id = current_setting('app.user_id', true)::bigint)
--     would be the correct long-term fix, BUT the `app.user_id` GUC is
--     NOT set by any middleware (verified by grep on app/Http/Middleware/
--     — only `app.branch_id` + `app.is_admin` + `app.request_*` audit-
--     trail GUCs are set). Admin-only is the safe interim posture.
--     notification_rules + notification_rule_recipients are admin-managed
--     config (route middleware `role:admin`) — admin-only for ALL verbs.
-- ============================================================

-- --- notifications ---
ALTER TABLE notifications ENABLE ROW LEVEL SECURITY;
ALTER TABLE notifications FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_notifications_select ON notifications FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notifications_insert ON notifications FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR (current_setting('app.branch_id', true) IS NOT NULL));
CREATE POLICY rls_notifications_update ON notifications FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR (false)) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notifications_delete ON notifications FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notifications_admin ON notifications FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- --- notification_rules ---
ALTER TABLE notification_rules ENABLE ROW LEVEL SECURITY;
ALTER TABLE notification_rules FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_notification_rules_select ON notification_rules FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notification_rules_insert ON notification_rules FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notification_rules_update ON notification_rules FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR (false)) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notification_rules_delete ON notification_rules FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notification_rules_admin ON notification_rules FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- --- notification_rule_recipients ---
ALTER TABLE notification_rule_recipients ENABLE ROW LEVEL SECURITY;
ALTER TABLE notification_rule_recipients FORCE ROW LEVEL SECURITY;
CREATE POLICY rls_notification_rule_recipients_select ON notification_rule_recipients FOR SELECT USING (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notification_rule_recipients_insert ON notification_rule_recipients FOR INSERT WITH CHECK (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notification_rule_recipients_update ON notification_rule_recipients FOR UPDATE USING (current_setting('app.is_admin', true) = 'true' OR (false)) WITH CHECK (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notification_rule_recipients_delete ON notification_rule_recipients FOR DELETE USING (current_setting('app.is_admin', true) = 'true' OR (false));
CREATE POLICY rls_notification_rule_recipients_admin ON notification_rule_recipients FOR ALL USING (current_setting('app.is_admin', true) = 'true') WITH CHECK (current_setting('app.is_admin', true) = 'true');

-- End of HIGH-WAVE-1 LISTEN/NOTIFY + Notification-RLS baseline mirror (G-091 / G-182).
