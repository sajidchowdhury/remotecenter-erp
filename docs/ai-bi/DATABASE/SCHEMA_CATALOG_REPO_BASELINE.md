# Schema Catalog — Repository Baseline (Session 1.2, part A)

| | |
|---|---|
| **Source** | `laravel/database/sql/*.sql` (14 files) parsed statically at commit `d92b5cf` |
| **Method** | `scripts/extract_schema.py` (stdlib text parser; no DB connection) |
| **Evidence level** | **[Verified: repository]** — what the baseline SQL defines. NOT the live database. |
| **Live verification** | Run `DATABASE/scripts/01_readonly_catalog_inspection.sql` on the server; reconcile against this catalog (Session 1.2, part B) |

How to read: every table below is created by the baseline SQL. Tables created only by migrations are listed in §1.3. Columns added/altered only by migrations are **not** in the per-column tables (see `DATABASE_SCHEMA.md` §6 for the migration delta index).

## 1. Inventory

### 1.1 Tables defined in baseline SQL — 102 real tables, 70 partition children


**Sales** (14)

| Table | Cols | PK | FKs | Idx | branch_id | RLS | Partition key | Soft-delete col |
|---|---|---|---|---|---|---|---|---|
| `customers` | 19 | id | 0 | 3 | Y | ENABLE+FORCE | — | deleted_at |
| `customer_ledger` | 17 | id | 1 | 9 | Y | ENABLE+FORCE | — |  |
| `sales_invoices` | 39 | id, invoice_date | 2 | 13 | Y | ENABLE+FORCE | invoice_date | deleted_at |
| `sales_invoice_items` | 8 | id | 0 | 3 | — | — | — |  |
| `sales_invoice_dispatchers` | 4 | id | 0 | 1 | — | — | — |  |
| `sales_invoice_dispatches` | 12 | id | 0 | 4 | — | — | — |  |
| `sales_challans` | 22 | id | 0 | 5 | Y | ENABLE+FORCE | — |  |
| `sales_challan_items` | 8 | id | 0 | 3 | — | — | — |  |
| `sales_draft_carts` | 8 | id | 0 | 3 | Y | ENABLE+FORCE | — |  |
| `sales_returns` | 22 | id | 0 | 4 | Y | ENABLE+FORCE | — |  |
| `sales_return_items` | 11 | id | 0 | 3 | — | — | — |  |
| `invoice_payment_allocations` | 5 | id | 0 | 3 | — | — | — |  |
| `customer_payments` | 19 | id | 0 | 9 | Y | ENABLE+FORCE | — |  |
| `customer_payment_settlements` | 5 | id | 0 | 2 | — | — | — |  |

**Inventory & stock** (22)

| Table | Cols | PK | FKs | Idx | branch_id | RLS | Partition key | Soft-delete col |
|---|---|---|---|---|---|---|---|---|
| `product_categories` | 8 | id | 0 | 0 | — | — | — | deleted_at |
| `product_groups` | 9 | id | 0 | 0 | — | — | — | deleted_at |
| `products` | 19 | id | 0 | 3 | — | — | — | deleted_at |
| `units_of_measure` | 6 | id | 0 | 0 | — | — | — |  |
| `product_uom_conversions` | 7 | id | 0 | 1 | — | — | — |  |
| `product_price_history` | 9 | id | 0 | 1 | — | — | — |  |
| `warehouses` | 11 | id | 0 | 2 | Y | ENABLE+FORCE | — | deleted_at |
| `stock_transactions` | 18 | id, transaction_date | 0 | 7 | — | — | transaction_date |  |
| `warehouse_stock` | 7 | warehouse_id, product_id | 0 | 1 | — | — | — |  |
| `stock_adjustments` | 27 | id | 0 | 4 | Y | ENABLE+FORCE | — |  |
| `stock_adjustment_items` | 12 | id | 1 | 3 | — | — | — |  |
| `stock_take_sessions` | 28 | id | 0 | 5 | Y | ENABLE+FORCE | — |  |
| `stock_take_warehouses` | 6 | id | 0 | 3 | Y | ENABLE+FORCE | — |  |
| `stock_take_items` | 19 | id | 0 | 4 | Y | ENABLE+FORCE | — |  |
| `stock_take_audit_log` | 11 | id, created_at | 0 | 5 | Y | — | created_at |  |
| `stock_adjustment_audit_log` | 10 | id, created_at | 0 | 5 | Y | — | created_at |  |
| `stock_take_policies` | 7 | id | 0 | 0 | — | — | — |  |
| `warehouse_transfers` | 19 | id | 0 | 2 | — | ENABLE+FORCE | — |  |
| `warehouse_transfer_items` | 5 | id | 0 | 1 | — | — | — |  |
| `damage_invoices` | 22 | id | 0 | 3 | Y | ENABLE+FORCE | — |  |
| `damage_invoice_items` | 5 | id | 0 | 1 | — | — | — |  |
| `daily_warehouse_stock_summary` | 8 | warehouse_id, product_id, summary_date | 0 | 2 | — | — | — |  |

**Purchasing** (10)

| Table | Cols | PK | FKs | Idx | branch_id | RLS | Partition key | Soft-delete col |
|---|---|---|---|---|---|---|---|---|
| `suppliers` | 16 | id | 0 | 0 | Y | ENABLE+FORCE | — | deleted_at |
| `supplier_ledger` | 17 | id | 1 | 8 | Y | ENABLE+FORCE | — |  |
| `purchase_orders` | 23 | id | 0 | 6 | Y | ENABLE+FORCE | — |  |
| `purchase_order_items` | 7 | id | 0 | 2 | — | — | — |  |
| `purchase_receives` | 24 | id | 0 | 9 | Y | ENABLE+FORCE | — |  |
| `purchase_receive_items` | 9 | id | 0 | 4 | — | — | — |  |
| `purchase_returns` | 24 | id | 0 | 8 | Y | ENABLE+FORCE | — |  |
| `purchase_return_items` | 9 | id | 0 | 5 | — | — | — |  |
| `supplier_payments` | 19 | id | 0 | 10 | Y | ENABLE+FORCE | — |  |
| `supplier_payment_settlements` | 5 | id | 0 | 2 | — | — | — |  |

**Branch demand / inter-branch** (13)

| Table | Cols | PK | FKs | Idx | branch_id | RLS | Partition key | Soft-delete col |
|---|---|---|---|---|---|---|---|---|
| `branch_ledger` | 14 | id | 0 | 5 | — | ENABLE+FORCE | — |  |
| `branch_cash` | 5 | id | 0 | 0 | Y | ENABLE+FORCE | — |  |
| `branch_expenses` | 9 | id | 0 | 2 | Y | ENABLE+FORCE | — |  |
| `branch_product_cost` | 5 | id | 0 | 1 | Y | ENABLE+FORCE | — |  |
| `branch_demands` | 24 | id | 0 | 3 | — | ENABLE+FORCE | — |  |
| `branch_demand_items` | 13 | id | 0 | 4 | — | — | — |  |
| `money_transfers` | 19 | id | 2 | 3 | — | ENABLE+FORCE | — |  |
| `branch_demand_repricing` | 11 | id | 0 | 2 | — | — | — |  |
| `branch_demand_audit_log` | 10 | id | 0 | 4 | Y | — | — |  |
| `branch_demand_customer_payment_settlements` | 5 | id | 0 | 2 | — | — | — |  |
| `branch_demand_money_transfer_settlements` | 5 | id | 0 | 2 | — | — | — |  |
| `shadow_demand_comparisons` | 15 | id | 0 | 7 | — | — | — |  |
| `shadow_cutover_log` | 14 | id | 0 | 0 | — | — | — |  |

**Accounting & finance** (22)

| Table | Cols | PK | FKs | Idx | branch_id | RLS | Partition key | Soft-delete col |
|---|---|---|---|---|---|---|---|---|
| `banks` | 11 | id | 0 | 1 | — | — | — |  |
| `bank_ledger_mappings` | 5 | id | 0 | 1 | — | — | — |  |
| `ledgers` | 20 | id | 0 | 5 | — | — | — | deleted_at |
| `journal_entries` | 16 | id | 0 | 7 | Y | ENABLE+FORCE | — |  |
| `journal_lines` | 10 | id | 1 | 7 | — | — | — |  |
| `journal_posting_logs` | 6 | id, performed_at | 0 | 3 | — | — | performed_at |  |
| `cash_ledger` | 12 | id | 0 | 2 | Y | ENABLE+FORCE | — |  |
| `accounting_periods` | 8 | id | 0 | 0 | Y | ENABLE+FORCE | — |  |
| `manual_journals` | 23 | id | 0 | 5 | Y | ENABLE+FORCE | — | deleted_at |
| `manual_journal_lines` | 11 | id | 1 | 4 | — | — | — |  |
| `other_incomes` | 16 | id | 0 | 2 | Y | ENABLE+FORCE | — |  |
| `other_expenses` | 16 | id | 0 | 2 | Y | ENABLE+FORCE | — |  |
| `employee_transactions` | 16 | id | 0 | 3 | Y | ENABLE+FORCE | — |  |
| `investigation_activators` | 6 | id | 0 | 0 | — | — | — |  |
| `dimensions` | 10 | id | 0 | 3 | — | — | — | deleted_at |
| `dimension_values` | 10 | id | 0 | 3 | Y | ENABLE+FORCE | — | deleted_at |
| `budgets` | 16 | id | 0 | 3 | Y | ENABLE+FORCE | — | deleted_at |
| `budget_lines` | 7 | id | 0 | 2 | — | — | — |  |
| `companies` | 18 | id | 0 | 2 | — | — | — | deleted_at |
| `consolidation_runs` | 19 | id | 0 | 4 | — | — | — | deleted_at |
| `elimination_rules` | 15 | id | 0 | 2 | — | — | — | deleted_at |
| `elimination_entries` | 12 | id | 0 | 3 | — | — | — |  |

**Approvals** (4)

| Table | Cols | PK | FKs | Idx | branch_id | RLS | Partition key | Soft-delete col |
|---|---|---|---|---|---|---|---|---|
| `approval_workflows` | 11 | id | 0 | 1 | Y | — | — | deleted_at |
| `approval_steps` | 8 | id | 0 | 0 | — | — | — |  |
| `approval_requests` | 15 | id | 0 | 8 | — | — | — |  |
| `approval_actions` | 8 | id | 0 | 2 | — | — | — |  |

**Organization / master** (15)

| Table | Cols | PK | FKs | Idx | branch_id | RLS | Partition key | Soft-delete col |
|---|---|---|---|---|---|---|---|---|
| `branches` | 12 | id | 0 | 1 | — | — | — | deleted_at |
| `employees` | 16 | id | 0 | 1 | Y | ENABLE+FORCE | — | deleted_at |
| `users` | 15 | id | 0 | 1 | — | — | — | deleted_at |
| `menus` | 10 | id | 0 | 2 | — | — | — |  |
| `user_menu_permissions` | 7 | id | 0 | 2 | — | — | — |  |
| `document_sequences` | 6 | id | 0 | 1 | Y | ENABLE+FORCE | — |  |
| `employee_ledger` | 17 | id | 1 | 2 | Y | ENABLE+FORCE | — |  |
| `schema_migrations` | 2 | filename | 0 | 0 | — | — | — |  |
| `notifications` | 8 | id | 0 | 3 | — | ENABLE+FORCE | — |  |
| `login_rate_limits` | 4 | bucket_key | 0 | 0 | — | — | — |  |
| `user_audit_log` | 10 | id, created_at | 0 | 4 | Y | — | created_at |  |
| `notification_rules` | 11 | id | 0 | 2 | — | ENABLE+FORCE | — | deleted_at |
| `notification_rule_recipients` | 6 | id | 0 | 2 | — | ENABLE+FORCE | — |  |
| `system_policies` | 15 | id | 0 | 3 | — | — | — |  |
| `export_audit_log` | 10 | id | 0 | 2 | — | — | — |  |

**Unclassified** (2): `financial_audit_log`, `mv_refresh_log`

### 1.2 Partition children created by the baseline (monthly, 2026 only, plus `pre2026` and `default`)

- `journal_posting_logs` (14): `journal_posting_logs_pre2026`, `journal_posting_logs_2026_01`, `journal_posting_logs_2026_02`, `journal_posting_logs_2026_03`, `journal_posting_logs_2026_04`, `journal_posting_logs_2026_05`, `journal_posting_logs_2026_06`, `journal_posting_logs_2026_07`, `journal_posting_logs_2026_08`, `journal_posting_logs_2026_09`, `journal_posting_logs_2026_10`, `journal_posting_logs_2026_11`, `journal_posting_logs_2026_12`, `journal_posting_logs_default`
- `financial_audit_log` (14): `financial_audit_log_pre2026`, `financial_audit_log_2026_01`, `financial_audit_log_2026_02`, `financial_audit_log_2026_03`, `financial_audit_log_2026_04`, `financial_audit_log_2026_05`, `financial_audit_log_2026_06`, `financial_audit_log_2026_07`, `financial_audit_log_2026_08`, `financial_audit_log_2026_09`, `financial_audit_log_2026_10`, `financial_audit_log_2026_11`, `financial_audit_log_2026_12`, `financial_audit_log_default`
- `stock_take_audit_log` (14): `stock_take_audit_log_pre2026`, `stock_take_audit_log_2026_01`, `stock_take_audit_log_2026_02`, `stock_take_audit_log_2026_03`, `stock_take_audit_log_2026_04`, `stock_take_audit_log_2026_05`, `stock_take_audit_log_2026_06`, `stock_take_audit_log_2026_07`, `stock_take_audit_log_2026_08`, `stock_take_audit_log_2026_09`, `stock_take_audit_log_2026_10`, `stock_take_audit_log_2026_11`, `stock_take_audit_log_2026_12`, `stock_take_audit_log_default`
- `stock_adjustment_audit_log` (14): `stock_adjustment_audit_log_pre2026`, `stock_adjustment_audit_log_2026_01`, `stock_adjustment_audit_log_2026_02`, `stock_adjustment_audit_log_2026_03`, `stock_adjustment_audit_log_2026_04`, `stock_adjustment_audit_log_2026_05`, `stock_adjustment_audit_log_2026_06`, `stock_adjustment_audit_log_2026_07`, `stock_adjustment_audit_log_2026_08`, `stock_adjustment_audit_log_2026_09`, `stock_adjustment_audit_log_2026_10`, `stock_adjustment_audit_log_2026_11`, `stock_adjustment_audit_log_2026_12`, `stock_adjustment_audit_log_default`
- `user_audit_log` (14): `user_audit_log_pre2026`, `user_audit_log_2026_01`, `user_audit_log_2026_02`, `user_audit_log_2026_03`, `user_audit_log_2026_04`, `user_audit_log_2026_05`, `user_audit_log_2026_06`, `user_audit_log_2026_07`, `user_audit_log_2026_08`, `user_audit_log_2026_09`, `user_audit_log_2026_10`, `user_audit_log_2026_11`, `user_audit_log_2026_12`, `user_audit_log_default`

> **[Unknown]** Partitions for 2027 and later are not created by the baseline. pg_partman maintenance exists (migration `2026_08_15_000004_…`); whether it has created 2027 partitions on production must be verified live.


### 1.3 Tables created only by migrations (not in baseline SQL)

| Table | Created by | Also created via raw SQL in migration |
|---|---|---|
| `asset_depreciation_schedules` | `2026_08_13_000001_create_fixed_assets.php` |  |
| `asset_disposals` | `2026_08_13_000001_create_fixed_assets.php` |  |
| `avg_cost_drift` | `2025_01_04_000002_create_avg_cost_drift_tables.php` |  |
| `bank_reconciliation_items` | `2026_08_12_000001_create_bank_reconciliation.php` |  |
| `bank_reconciliations` | `2026_08_12_000001_create_bank_reconciliation.php` |  |
| `bank_statement_lines` | `2026_08_12_000001_create_bank_reconciliation.php` |  |
| `commission_entries` | `2025_01_22_000001_create_commission_tracking.php` | Y |
| `commission_rule_product_groups` | `2025_01_22_000001_create_commission_tracking.php` | Y |
| `commission_rule_targets` | `2025_01_22_000001_create_commission_tracking.php` | Y |
| `commission_rule_tiers` | `2025_01_22_000001_create_commission_tracking.php` | Y |
| `commission_rules` | `2025_01_22_000001_create_commission_tracking.php` | Y |
| `damage_attachments` | `2026_01_03_000001_damage_attachments.php` | Y |
| `damage_reasons` | `2026_01_01_000001_damage_category_and_reason_taxonomy.php` |  |
| `database_backups` | `2026_10_16_000003_create_database_backups_table.php` |  |
| `fcm_tokens` | `2025_01_20_000010_drop_fcm_and_telegram_fields.php` | Y |
| `fiscal_periods` | `2026_08_10_000004_create_enhanced_period_and_fiscal_year_controls.php` |  |
| `fiscal_years` | `2026_08_10_000004_create_enhanced_period_and_fiscal_year_controls.php` |  |
| `fixed_assets` | `2026_08_13_000001_create_fixed_assets.php` |  |
| `password_reset_tokens` | `2025_01_02_000001_create_auth_support_tables.php` |  |
| `period_close_log` | `2026_08_10_000004_create_enhanced_period_and_fiscal_year_controls.php` |  |
| `reconciliation_snapshots` | `2025_01_20_000006_add_running_balance_reconciliation.php` | Y |
| `remember_tokens` | `2025_01_02_000001_create_auth_support_tables.php` |  |
| `role_menu_permissions` | `2026_12_27_000005_create_role_menu_permissions_table.php` |  |
| `shadow_transfer_comparisons` | `2025_07_28_000012_create_shadow_mode_tables.php` |  |
| `warehouse_stock_shadow` | `2025_01_04_000002_create_avg_cost_drift_tables.php` |  |

### 1.4 Views and materialized views (baseline)

| Name | Kind | Lines | Reads from | Source |
|---|---|---|---|---|
| `v_financial_audit_chain_verification` | view | 6 | `financial_audit_log` | `02_accounting.sql:511` |
| `mv_product_abc_classification` | materialized_view | 43 | `products`, `ranked`, `stock_transactions`, `usage`, `wh_totals` | `03_stock.sql:580` |
| `v_journal_entries_with_lines` | view | 25 | `journal_entries`, `journal_lines`, `ledgers` | `07_views_triggers_constraints.sql:1` |
| `v_listen_notify_channels` | view | 14 | `pg_stat_activity` | `07_views_triggers_constraints.sql:1484` |
| `budget_vs_actual` | view | 34 | `budget_lines`, `budgets`, `entry_date`, `journal_entries`, `journal_lines` | `08_budgeting_and_dimensions.sql:137` |
| `mv_consolidated_trial_balance` | materialized_view | 35 | `consolidation_runs`, `elimination_entries`, `journal_entries`, `journal_lines`, `ledgers` | `08_consolidation.sql:150` |
| `mv_ledger_balances` | materialized_view | 20 | `journal_entries`, `journal_lines`, `ledgers` | `10_materialized_views.sql:1` |
| `mv_ar_aging` | materialized_view | 23 | `branches`, `customer_ledger`, `customers` | `10_materialized_views.sql:69` |
| `mv_ap_aging` | materialized_view | 23 | `branches`, `supplier_ledger`, `suppliers` | `10_materialized_views.sql:100` |
| `mv_stock_valuation` | materialized_view | 18 | `branches`, `products`, `warehouse_stock`, `warehouses` | `10_materialized_views.sql:129` |
| `mv_journal_entry_summary` | materialized_view | 21 | `branches`, `journal_entries`, `journal_lines` | `10_materialized_views.sql:156` |
| `mv_branch_intercompany` | materialized_view | 15 | `branch_ledger`, `branches` | `10_materialized_views.sql:189` |
| `mv_product_movement_summary` | materialized_view | 24 | `branches`, `products`, `stock_transactions`, `warehouses` | `10_materialized_views.sql:212` |
| `mv_commission_summary` | materialized_view | 25 | `commission_entries`, `employees`, `sales_invoices` | `10_materialized_views.sql:244` |

### 1.5 Functions (baseline) and triggers

| Function | Returns | Trigger fn | Language | SECURITY DEFINER | Writes | Raises | Source |
|---|---|---|---|---|---|---|---|
| `enforce_balanced_journal_entry` | `TRIGGER` | Y | plpgsql |  | — | 1 | `02_accounting.sql:81` |
| `fn_financial_audit_trigger` | `TRIGGER` | Y | plpgsql | Y | financial_audit_log | 0 | `02_accounting.sql:423` |
| `prevent_negative_stock` | `TRIGGER` | Y | plpgsql |  | — | 1 | `03_stock.sql:77` |
| `stock_take_abc_threshold_a` | `numeric` |  | sql |  | — | 0 | `03_stock.sql:537` |
| `stock_take_abc_threshold_b` | `numeric` |  | sql |  | — | 0 | `03_stock.sql:560` |
| `stock_take_abc_lookback_days` | `integer` |  | sql |  | — | 0 | `03_stock.sql:570` |
| `update_updated_at_column` | `TRIGGER` | Y | plpgsql |  | — | 0 | `07_views_triggers_constraints.sql:34` |
| `prevent_overlapping_frozen_stock_take` | `trigger` | Y | plpgsql |  | — | 1 | `07_views_triggers_constraints.sql:670` |
| `doc_seq_advisory_key` | `integer` |  | sql |  | — | 0 | `07_views_triggers_constraints.sql:856` |
| `rcerp_notify` | `void` |  | plpgsql |  | — | 0 | `07_views_triggers_constraints.sql:902` |
| `rcerp_notify_sales_invoice` | `trigger` | Y | plpgsql |  | — | 0 | `07_views_triggers_constraints.sql:1006` |
| `rcerp_notify_sales_challan` | `trigger` | Y | plpgsql |  | — | 0 | `07_views_triggers_constraints.sql:1075` |
| `rcerp_notify_sales_return` | `trigger` | Y | plpgsql |  | — | 0 | `07_views_triggers_constraints.sql:1118` |
| `rcerp_notify_customer_payment` | `trigger` | Y | plpgsql |  | — | 0 | `07_views_triggers_constraints.sql:1160` |
| `rcerp_notify_stock_change` | `trigger` | Y | plpgsql |  | — | 0 | `07_views_triggers_constraints.sql:1204` |
| `rcerp_notify_journal_entry` | `trigger` | Y | plpgsql |  | — | 0 | `07_views_triggers_constraints.sql:1236` |
| `rcerp_notify_system_policy` | `trigger` | Y | plpgsql |  | on | 0 | `07_views_triggers_constraints.sql:1257` |
| `rcerp_notify_damage` | `trigger` | Y | plpgsql |  | — | 0 | `07_views_triggers_constraints.sql:1349` |
| `refresh_all_report_views` | `void` |  | plpgsql |  | financial_audit_log | 0 | `10_materialized_views.sql:295` |
| `trg_fn_audit_log_to_mv_refresh_log` | `trigger` | Y | plpgsql |  | mv_refresh_log, set | 0 | `10_materialized_views.sql:591` |
| `cleanup_orphan_approval_requests` | `integer` |  | plpgsql |  | approval_requests | 0 | `11_approval_workflow.sql:146` |

| Trigger | Timing / events | Table | For | Function | Source |
|---|---|---|---|---|---|
| `trg_journal_balanced` | AFTER INSERT OR UPDATE OR DELETE | `journal_lines` | row | `enforce_balanced_journal_entry` | `02_accounting.sql:103` |
| `trg_audit_journal_entries` | AFTER INSERT OR UPDATE OR DELETE | `journal_entries` | row | `fn_financial_audit_trigger` | `02_accounting.sql:492` |
| `trg_audit_journal_lines` | AFTER INSERT OR UPDATE OR DELETE | `journal_lines` | row | `fn_financial_audit_trigger` | `02_accounting.sql:494` |
| `trg_audit_manual_journals` | AFTER INSERT OR UPDATE OR DELETE | `manual_journals` | row | `fn_financial_audit_trigger` | `02_accounting.sql:496` |
| `trg_audit_manual_journal_lines` | AFTER INSERT OR UPDATE OR DELETE | `manual_journal_lines` | row | `fn_financial_audit_trigger` | `02_accounting.sql:498` |
| `trg_warehouse_stock_no_negative_insert` | BEFORE INSERT | `warehouse_stock` | row | `prevent_negative_stock` | `03_stock.sql:89` |
| `trg_warehouse_stock_no_negative_update` | BEFORE UPDATE | `warehouse_stock` | row | `prevent_negative_stock` | `03_stock.sql:93` |
| `trg_audit_stock_adjustments` | AFTER INSERT OR UPDATE OR DELETE | `stock_adjustments` | row | `fn_financial_audit_trigger` | `03_stock.sql:832` |
| `trg_audit_damage_invoices` | AFTER INSERT OR UPDATE OR DELETE | `damage_invoices` | row | `fn_financial_audit_trigger` | `03_stock.sql:837` |
| `trg_audit_damage_invoice_items` | AFTER INSERT OR UPDATE OR DELETE | `damage_invoice_items` | row | `fn_financial_audit_trigger` | `03_stock.sql:842` |
| `trg_audit_stock_take_sessions` | AFTER INSERT OR UPDATE OR DELETE | `stock_take_sessions` | row | `fn_financial_audit_trigger` | `03_stock.sql:847` |
| `trg_audit_stock_take_items` | AFTER INSERT OR UPDATE OR DELETE | `stock_take_items` | row | `fn_financial_audit_trigger` | `03_stock.sql:852` |
| `trg_audit_stock_transactions` | AFTER INSERT OR UPDATE OR DELETE | `stock_transactions` | row | `fn_financial_audit_trigger` | `03_stock.sql:860` |
| `trg_audit_customer_payments` | AFTER INSERT OR UPDATE OR DELETE | `customer_payments` | row | `fn_financial_audit_trigger` | `06_payment_and_misc.sql:184` |
| `trg_audit_supplier_payments` | AFTER INSERT OR UPDATE OR DELETE | `supplier_payments` | row | `fn_financial_audit_trigger` | `06_payment_and_misc.sql:186` |
| `trg_audit_money_transfers` | AFTER INSERT OR UPDATE OR DELETE | `money_transfers` | row | `fn_financial_audit_trigger` | `06_payment_and_misc.sql:188` |
| `trg_audit_other_incomes` | AFTER INSERT OR UPDATE OR DELETE | `other_incomes` | row | `fn_financial_audit_trigger` | `06_payment_and_misc.sql:190` |
| `trg_audit_other_expenses` | AFTER INSERT OR UPDATE OR DELETE | `other_expenses` | row | `fn_financial_audit_trigger` | `06_payment_and_misc.sql:192` |
| `trg_audit_employee_transactions` | AFTER INSERT OR UPDATE OR DELETE | `employee_transactions` | row | `fn_financial_audit_trigger` | `06_payment_and_misc.sql:194` |
| `trg_audit_notification_rules` | AFTER INSERT OR UPDATE OR DELETE | `notification_rules` | row | `fn_financial_audit_trigger` | `06_payment_and_misc.sql:333` |
| `trg_audit_notification_rule_recipients` | AFTER INSERT OR UPDATE OR DELETE | `notification_rule_recipients` | row | `fn_financial_audit_trigger` | `06_payment_and_misc.sql:344` |
| `trg_audit_system_policies` | AFTER INSERT OR UPDATE OR DELETE | `system_policies` | row | `fn_financial_audit_trigger` | `06_payment_and_misc.sql:417` |
| `trg_stw_no_overlapping_frozen` | BEFORE INSERT OR UPDATE OF WAREHOUSE_ID, FREEZE_OUTBOUND | `stock_take_warehouses` | row | `prevent_overlapping_frozen_stock_take` | `07_views_triggers_constraints.sql:709` |
| `trg_notify_sales_invoices` | AFTER INSERT OR UPDATE | `sales_invoices` | row | `rcerp_notify_sales_invoice` | `07_views_triggers_constraints.sql:1440` |
| `trg_notify_sales_challans` | AFTER INSERT OR UPDATE | `sales_challans` | row | `rcerp_notify_sales_challan` | `07_views_triggers_constraints.sql:1445` |
| `trg_notify_sales_returns` | AFTER INSERT OR UPDATE | `sales_returns` | row | `rcerp_notify_sales_return` | `07_views_triggers_constraints.sql:1450` |
| `trg_notify_customer_payments` | AFTER INSERT OR UPDATE | `customer_payments` | row | `rcerp_notify_customer_payment` | `07_views_triggers_constraints.sql:1455` |
| `trg_notify_stock_transactions` | AFTER INSERT | `stock_transactions` | row | `rcerp_notify_stock_change` | `07_views_triggers_constraints.sql:1460` |
| `trg_notify_journal_entries` | AFTER INSERT | `journal_entries` | row | `rcerp_notify_journal_entry` | `07_views_triggers_constraints.sql:1465` |
| `trg_notify_damage_invoices` | AFTER INSERT OR UPDATE OR DELETE | `damage_invoices` | row | `rcerp_notify_damage` | `07_views_triggers_constraints.sql:1470` |
| `trg_notify_system_policies` | AFTER INSERT OR UPDATE | `system_policies` | row | `rcerp_notify_system_policy` | `07_views_triggers_constraints.sql:1481` |
| `trg_audit_log_mv_refresh` | AFTER INSERT | `financial_audit_log` | row | `trg_fn_audit_log_to_mv_refresh_log` | `10_materialized_views.sql:618` |
| `trg_audit_approval_workflows` | AFTER INSERT OR UPDATE OR DELETE | `approval_workflows` | row | `fn_financial_audit_trigger` | `11_approval_workflow.sql:205` |
| `trg_audit_approval_steps` | AFTER INSERT OR UPDATE OR DELETE | `approval_steps` | row | `fn_financial_audit_trigger` | `11_approval_workflow.sql:217` |
| `trg_audit_approval_requests` | AFTER INSERT OR UPDATE OR DELETE | `approval_requests` | row | `fn_financial_audit_trigger` | `11_approval_workflow.sql:218` |
| `trg_audit_approval_actions` | AFTER INSERT OR UPDATE OR DELETE | `approval_actions` | row | `fn_financial_audit_trigger` | `11_approval_workflow.sql:219` |

### 1.6 Extensions and other DDL

- Extensions in baseline SQL: pgcrypto (plus `pg_trgm` from `postgres/init/01-init-database.sql`; `pg_cron`/`pg_partman` referenced by migrations — all to be confirmed live)
- Dynamic `DO $$ … $$` blocks: `02_accounting.sql:499` (3 EXECUTE); `05_purchase.sql:203` (2 EXECUTE); `07_views_triggers_constraints.sql:46` (1 EXECUTE); `08_consolidation.sql:134` (0 EXECUTE)
- `admin_employee.sql` is **MySQL** syntax (legacy app) — not PostgreSQL; ignore for the PostgreSQL schema.

### 1.7 Seed data shipped in the repository (counts only)

`basic_data_snapshot.sql` (generated 2026-07-30) inserts master/config rows. **Counts only are listed here — the file contains personal data and credential hashes (see the session security note).**

| Table | Rows (snapshot) |
|---|---|
| `customers` | 2448 |
| `products` | 1230 |
| `employees` | 146 |
| `users` | 136 |
| `suppliers` | 107 |
| `menus` | 52 |
| `user_menu_permissions` | 52 |
| `ledgers` | 41 |
| `notification_rule_recipients` | 36 |
| `banks` | 31 |
| `product_categories` | 25 |
| `warehouses` | 22 |
| `notification_rules` | 22 |
| `stock_take_policies` | 10 |
| `units_of_measure` | 6 |
| `branches` | 5 |
| `approval_steps` | 2 |
| `product_groups` | 2 |
| `approval_workflows` | 1 |
| `system_policies` | 1 |

## 2. Column-level catalog

Conventions: `PK` primary key · `FK → table` declarative foreign key (the only ones in the baseline) · `G` generated stored column · `I` identity · `U` unique · `D` default · `ND` not null.


### 2.1 Sales


#### `customers` — 19 columns · RLS ENABLE+FORCE  `01_auth_and_master.sql:196`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `customer_code` | `varchar(30)` | ND |  | U |
| 3 | `customer_name` | `varchar(200)` | ND |  |  |
| 4 | `shop_name` | `varchar(200)` |  |  |  |
| 5 | `phone` | `varchar(30)` |  |  |  |
| 6 | `mobile` | `varchar(30)` |  |  |  |
| 7 | `email` | `varchar(100)` |  |  |  |
| 8 | `address` | `text` |  |  |  |
| 9 | `branch_id` | `integer` |  |  | FK → branches(id) |
| 10 | `sales_person_id` | `integer` |  |  |  |
| 11 | `credit_limit` | `numeric(14,2)` |  | `0` |  |
| 12 | `opening_balance` | `numeric(14,2)` |  | `0` |  |
| 13 | `balance_type` | `varchar(10)` |  | `'debit'` | CHECK `(balance_type IN ('debit','credit'))` |
| 14 | `is_active` | `boolean` | ND | `true` |  |
| 15 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 16 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 17 | `deleted_at` | `timestamp(0)` |  |  |  |
| 18 | `deleted_by` | `integer` |  |  |  |
| 19 | `search_vector` | `tsvector` |  |  | G = `setweight(to_tsvector('simple', coalesce(customer_name, '')), 'A') || setweight(to_tsvector('simple', coalesce(customer_code, '')), 'B') || setweight(to_tsvector('simple', coalesce(phone, '')), 'C') || setweight(to_tsvector('simple', coalesce(mobile, '')), 'C') || setweight(to_tsvector('simple', coalesce(address, '')), 'D')` |

Table constraints: `customers_customer_code_unique` UNIQUE (customer_code)

Indexes: `idx_customers_branch` (branch_id); `idx_customers_salesperson` (sales_person_id); `idx_customers_search` (search_vector) [gin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `customer_ledger` — 17 columns · RLS ENABLE+FORCE  `02_accounting.sql:152`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `customer_id` | `integer` | ND |  | FK → customers(id) ON DELETE CASCADE |
| 3 | `branch_id` | `integer` |  |  |  |
| 4 | `transaction_date` | `date` | ND |  |  |
| 5 | `transaction_type` | `varchar(30)` | ND |  |  |
| 6 | `reference_type` | `varchar(30)` |  |  |  |
| 7 | `reference_id` | `integer` |  |  |  |
| 8 | `debit` | `numeric(14,2)` |  | `0` |  |
| 9 | `credit` | `numeric(14,2)` |  | `0` |  |
| 10 | `balance` | `numeric(14,2)` |  | `0` |  |
| 11 | `description` | `text` |  |  |  |
| 12 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 13 | `created_by` | `integer` |  |  |  |
| 14 | `is_reversed` | `boolean` | ND | `false` |  |
| 15 | `reversed_at` | `timestamp(0)` |  |  |  |
| 16 | `reversed_by` | `integer` |  |  |  |
| 17 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `fk_cl_customer` FK (customer_id) → `customers`

Indexes: `idx_cl_customer_date` (customer_id, transaction_date); `idx_cl_reference` (reference_type, reference_id); `idx_cl_branch` (branch_id); `idx_cl_journal` (journal_entry_id); `idx_cl_customer_branch` (customer_id, branch_id); `idx_cl_outstanding` (customer_id, transaction_date, balance) WHERE balance > 0; `idx_cl_reference_covering` (reference_type, reference_id); `idx_cl_transaction_date_brin` (transaction_date) [brin]; `idx_cl_created_at_brin` (created_at) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `sales_invoices` — 39 columns · PARTITION BY RANGE (invoice_date) · RLS ENABLE+FORCE  `04_sales.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `invoice_code` | `varchar(30)` | ND |  |  |
| 3 | `invoice_date` | `date` | ND |  | PK |
| 4 | `customer_id` | `integer` | ND |  | FK → customers(id) |
| 5 | `salesman_id` | `integer` |  |  | FK → employees(id) |
| 6 | `sales_person` | `varchar(100)` |  |  |  |
| 7 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 8 | `sub_total` | `numeric(14,2)` |  | `0` |  |
| 9 | `discount_amount` | `numeric(14,2)` |  | `0` |  |
| 10 | `tax_amount` | `numeric(14,2)` |  | `0` |  |
| 11 | `transport_cost` | `numeric(12,2)` |  | `0` |  |
| 12 | `total_amount` | `numeric(14,2)` |  | `0` |  |
| 13 | `pre_challan_transport` | `numeric(12,2)` |  |  |  |
| 14 | `pre_challan_total` | `numeric(14,2)` |  |  |  |
| 15 | `paid_amount` | `numeric(14,2)` |  | `0` |  |
| 16 | `due_amount` | `numeric(14,2)` |  | `0` |  |
| 17 | `payment_mode` | `varchar(20)` |  | `'cash'` | CHECK `(payment_mode IN ('cash','bank','mobile_banking','cheque','adjustment'))` |
| 18 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','confirmed','cancelled','reversed'))` |
| 19 | `is_godown_prepared` | `boolean` | ND | `false` |  |
| 20 | `godown_prepared_at` | `timestamp(0)` |  |  |  |
| 21 | `is_blank_godown_printed` | `boolean` | ND | `false` |  |
| 22 | `blank_godown_printed_at` | `timestamp(0)` |  |  |  |
| 23 | `blank_godown_printed_by` | `integer` |  |  |  |
| 24 | `is_challan_issued` | `boolean` | ND | `false` |  |
| 25 | `challan_issued_at` | `timestamp(0)` |  |  |  |
| 26 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 27 | `cogs_journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 28 | `is_reversed` | `boolean` | ND | `false` |  |
| 29 | `reversed_at` | `timestamp(0)` |  |  |  |
| 30 | `reversed_by` | `integer` |  |  |  |
| 31 | `reverse_reason` | `text` |  |  |  |
| 32 | `is_soft_hold` | `boolean` | ND | `false` |  |
| 33 | `call_a_day` | `boolean` | ND | `false` |  |
| 34 | `notes` | `text` |  |  |  |
| 35 | `created_by` | `integer` |  |  |  |
| 36 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 37 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 38 | `deleted_at` | `timestamp(0)` |  |  |  |
| 39 | `deleted_by` | `integer` |  |  |  |

Table constraints: `fk_si_customer` FK (customer_id) → `customers`; `fk_si_branch` FK (branch_id) → `branches`; `sales_invoices_code_unique` UNIQUE (invoice_code, invoice_date)

Indexes: `idx_si_customer` (customer_id, invoice_date); `idx_si_invoice_date` (invoice_date); `idx_si_salesman` (salesman_id); `idx_si_branch` (branch_id, invoice_date); `idx_si_journal` (journal_entry_id); `idx_si_status` (status); `idx_si_call_a_day_active` (call_a_day) WHERE call_a_day = false; `idx_si_open_invoice` (customer_id, due_amount, invoice_date) WHERE status = 'confirmed' AND is_reversed = false AND d; `idx_si_open_by_branch` (branch_id, invoice_date) WHERE status = 'confirmed' AND is_reversed = false AND d; `idx_si_customer_due_covering` (customer_id, is_reversed) WHERE due_amount > 0; `idx_si_listing_covering` (branch_id, status, invoice_date DESC, id DESC); `idx_si_created_at_brin` (created_at) [brin]; `idx_si_invoice_date_brin` (invoice_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_notify_sales_invoices`

#### `sales_invoice_items` — 8 columns  `04_sales.sql:101`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `sales_invoice_id` | `integer` | ND |  |  |
| 3 | `product_id` | `integer` | ND |  | FK → products(id) |
| 4 | `warehouse_id` | `integer` |  |  | FK → warehouses(id) |
| 5 | `qty` | `numeric(14,4)` | ND |  |  |
| 6 | `rate` | `numeric(12,2)` | ND | `0` |  |
| 7 | `amount` | `numeric(14,2)` |  |  | G = `qty * rate` |
| 8 | `discount_amount` | `numeric(14,2)` |  | `0` |  |

Indexes: `idx_sii_invoice` (sales_invoice_id); `idx_sii_product` (product_id); `idx_sii_warehouse` (warehouse_id)

#### `sales_invoice_dispatchers` — 4 columns  `04_sales.sql:119`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `sales_invoice_id` | `integer` | ND |  |  |
| 3 | `employee_id` | `integer` | ND |  | FK → employees(id) |
| 4 | `dispatch_role` | `varchar(30)` |  | `'dispatcher'` |  |

Indexes: `idx_sid_invoice` (sales_invoice_id)

#### `sales_invoice_dispatches` — 12 columns  `04_sales.sql:127`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `sales_invoice_id` | `integer` | ND |  |  |
| 3 | `product_id` | `integer` | ND |  | FK → products(id) |
| 4 | `warehouse_id` | `integer` |  |  | FK → warehouses(id) |
| 5 | `qty` | `numeric(14,4)` | ND |  |  |
| 6 | `ordered_qty` | `numeric(14,4)` | ND | `0` |  |
| 7 | `dispatched_qty` | `numeric(14,4)` | ND | `0` |  |
| 8 | `dispatched_ctn` | `numeric(14,4)` | ND | `0` |  |
| 9 | `rate` | `numeric(12,2)` |  | `0` |  |
| 10 | `amount` | `numeric(14,2)` |  |  | G = `qty * rate` |
| 11 | `dispatch_date` | `date` |  |  |  |
| 12 | `created_by` | `integer` |  |  |  |

Table constraints: `unique_invoice_product` UNIQUE (sales_invoice_id, product_id)

Indexes: `idx_sdis_invoice` (sales_invoice_id); `idx_sdis_warehouse` (warehouse_id); `idx_sdis_pipeline` (sales_invoice_id, product_id) WHERE dispatched_qty < ordered_qty; `idx_sdis_product_warehouse` (product_id, warehouse_id)

#### `sales_challans` — 22 columns · RLS ENABLE+FORCE  `04_sales.sql:153`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `challan_code` | `varchar(30)` | ND |  | U |
| 3 | `challan_date` | `date` | ND |  |  |
| 4 | `sales_invoice_id` | `integer` | ND |  |  |
| 5 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `transport_name` | `varchar(100)` |  |  |  |
| 7 | `transport_phone` | `varchar(30)` |  |  |  |
| 8 | `vehicle_number` | `varchar(50)` |  |  |  |
| 9 | `driver_name` | `varchar(100)` |  |  |  |
| 10 | `transport_cost` | `numeric(12,2)` |  | `0` |  |
| 11 | `transport_adjustment` | `numeric(12,2)` |  | `0` |  |
| 12 | `adjustment_journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 13 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 14 | `is_reversed` | `boolean` | ND | `false` |  |
| 15 | `reversed_at` | `timestamp(0)` |  |  |  |
| 16 | `reversed_by` | `integer` |  |  |  |
| 17 | `reverse_reason` | `text` |  |  |  |
| 18 | `issue_cost` | `numeric(14,2)` |  | `0` |  |
| 19 | `is_dispatch_soft_hold` | `boolean` | ND | `false` |  |
| 20 | `created_by` | `integer` |  |  |  |
| 21 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 22 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `sales_challans_code_unique` UNIQUE (challan_code)

Indexes: `idx_sc_invoice` (sales_invoice_id); `idx_sc_journal` (journal_entry_id); `idx_sc_adj_journal` (adjustment_journal_entry_id); `idx_sc_listing_covering` (branch_id, challan_date DESC, id DESC); `idx_sc_challan_date_brin` (challan_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_notify_sales_challans`

#### `sales_challan_items` — 8 columns  `04_sales.sql:182`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `sales_challan_id` | `integer` | ND |  | FK → sales_challans(id) ON DELETE CASCADE |
| 3 | `product_id` | `integer` | ND |  | FK → products(id) ON DELETE RESTRICT |
| 4 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) ON DELETE RESTRICT |
| 5 | `qty` | `numeric(14,4)` | ND |  |  |
| 6 | `issue_rate` | `numeric(12,2)` |  | `0` |  |
| 7 | `cogs_amount` | `numeric(14,2)` |  | `0` |  |
| 8 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_sci_challan` (sales_challan_id); `idx_sci_product` (product_id); `idx_sci_wh` (warehouse_id)

#### `sales_draft_carts` — 8 columns · RLS ENABLE+FORCE  `04_sales.sql:206`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `user_id` | `integer` | ND |  | FK → users(id) ON DELETE CASCADE |
| 3 | `branch_id` | `integer` | ND | `0` |  |
| 4 | `customer_id` | `integer` |  |  |  |
| 5 | `items_json` | `jsonb` |  |  |  |
| 6 | `is_soft_hold` | `boolean` | ND | `false` |  |
| 7 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 8 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `uq_sales_draft_user_customer_branch` UNIQUE (user_id, customer_id, branch_id)

Indexes: `idx_sdc_branch` (branch_id); `idx_sdc_updated` (updated_at); `idx_sdc_items_gin` (items_json jsonb_path_ops) [gin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `sales_returns` — 22 columns · RLS ENABLE+FORCE  `04_sales.sql:224`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `return_code` | `varchar(30)` | ND |  | U |
| 3 | `return_date` | `date` | ND |  |  |
| 4 | `sales_invoice_id` | `integer` | ND |  |  |
| 5 | `customer_id` | `integer` | ND |  |  |
| 6 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 7 | `total_amount` | `numeric(14,2)` |  | `0` |  |
| 8 | `cogs_amount` | `numeric(14,2)` |  | `0` |  |
| 9 | `status` | `varchar(20)` | ND | `'created'` | CHECK `(status IN ('created','confirmed','reversed'))` |
| 10 | `confirmed_by` | `integer` |  |  |  |
| 11 | `confirmed_at` | `timestamp(0)` |  |  |  |
| 12 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 13 | `cogs_journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 14 | `is_reversed` | `boolean` | ND | `false` |  |
| 15 | `reversed_at` | `timestamp(0)` |  |  |  |
| 16 | `reversed_by` | `integer` |  |  |  |
| 17 | `reverse_reason` | `text` |  |  |  |
| 18 | `notes` | `text` |  |  |  |
| 19 | `reason` | `text` |  |  |  |
| 20 | `created_by` | `integer` |  |  |  |
| 21 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 22 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `sales_returns_code_unique` UNIQUE (return_code)

Indexes: `idx_sr_invoice` (sales_invoice_id); `idx_sr_journal` (journal_entry_id); `idx_sr_pending` (branch_id, return_date) WHERE status = 'created' AND is_reversed = false; `idx_sr_return_date_brin` (return_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_notify_sales_returns`

#### `sales_return_items` — 11 columns  `04_sales.sql:254`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `sales_return_id` | `integer` | ND |  | FK → sales_returns(id) ON DELETE CASCADE |
| 3 | `sales_invoice_item_id` | `integer` |  |  | FK → sales_invoice_items(id) |
| 4 | `product_id` | `integer` | ND |  | FK → products(id) |
| 5 | `warehouse_id` | `integer` |  |  | FK → warehouses(id) |
| 6 | `qty` | `numeric(14,4)` | ND |  |  |
| 7 | `rate` | `numeric(12,2)` | ND | `0` |  |
| 8 | `amount` | `numeric(14,2)` |  |  | G = `qty * rate` |
| 9 | `condition_state` | `varchar(10)` |  | `'Good'` | CHECK `(condition_state IN ('Good','Damage'))` |
| 10 | `original_cost` | `numeric(12,2)` |  | `0` |  |
| 11 | `damage_invoice_id` | `integer` |  |  | FK → damage_invoices(id) |

Indexes: `idx_sri_return` (sales_return_id); `idx_sri_invoice_item` (sales_invoice_item_id) WHERE sales_invoice_item_id IS NOT NULL; `idx_sri_damage_invoice` (damage_invoice_id) WHERE damage_invoice_id IS NOT NULL

#### `invoice_payment_allocations` — 5 columns  `05_purchase.sql:184`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `invoice_id` | `integer` | ND |  |  |
| 3 | `payment_id` | `integer` | ND |  |  |
| 4 | `allocated_amount` | `numeric(14,2)` | ND | `0` | CHECK `(allocated_amount > 0)` |
| 5 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_ipa_invoice` (invoice_id); `idx_ipa_payment` (payment_id); `idx_ipa_invoice_covering` (invoice_id)

#### `customer_payments` — 19 columns · RLS ENABLE+FORCE  `06_payment_and_misc.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `payment_code` | `varchar(30)` | ND |  | U |
| 3 | `payment_date` | `date` | ND |  |  |
| 4 | `customer_id` | `integer` | ND |  |  |
| 5 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `bank_id` | `integer` |  |  | FK → banks(id) |
| 7 | `payment_mode` | `varchar(20)` | ND |  | CHECK `(payment_mode IN ('cash','bank','mobile_banking','cheque','adjustment'))` |
| 8 | `amount` | `numeric(14,2)` | ND | `0` |  |
| 9 | `discount_amount` | `numeric(14,2)` |  | `0` |  |
| 10 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 11 | `intercompany_journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 12 | `is_reversed` | `boolean` | ND | `false` |  |
| 13 | `reversed_at` | `timestamp(0)` |  |  |  |
| 14 | `reversed_by` | `integer` |  |  |  |
| 15 | `reverse_reason` | `text` |  |  |  |
| 16 | `notes` | `text` |  |  |  |
| 17 | `created_by` | `integer` |  |  |  |
| 18 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 19 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `customer_payments_code_unique` UNIQUE (payment_code)

Indexes: `idx_cp_customer` (customer_id); `idx_cp_bank` (bank_id); `idx_cp_branch` (branch_id); `idx_cp_journal` (journal_entry_id); `idx_cp_active` (customer_id, payment_date) WHERE is_reversed = false; `idx_cp_active_by_branch` (branch_id, payment_date) WHERE is_reversed = false; `idx_cp_listing_covering` (branch_id, payment_date DESC, id DESC); `idx_cp_payment_date_brin` (payment_date) [brin]; `idx_cp_created_at_brin` (created_at) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_customer_payments`, `trg_notify_customer_payments`

#### `customer_payment_settlements` — 5 columns  `06_payment_and_misc.sql:32`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `payment_id` | `integer` | ND |  | FK → customer_payments(id) ON DELETE CASCADE |
| 3 | `invoice_id` | `integer` | ND |  |  |
| 4 | `settled_amount` | `numeric(14,2)` | ND | `0` |  |
| 5 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_cps_payment` (payment_id); `idx_cps_invoice` (invoice_id)

### 2.2 Inventory & stock


#### `product_categories` — 8 columns  `01_auth_and_master.sql:104`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `category_name` | `varchar(100)` | ND |  |  |
| 3 | `description` | `text` |  |  |  |
| 4 | `is_active` | `boolean` | ND | `true` |  |
| 5 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 6 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 7 | `deleted_at` | `timestamp(0)` |  |  |  |
| 8 | `deleted_by` | `integer` |  |  |  |

#### `product_groups` — 9 columns  `01_auth_and_master.sql:119`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `group_name` | `varchar(100)` | ND |  |  |
| 3 | `description` | `text` |  |  |  |
| 4 | `sort_order` | `integer` |  | `0` |  |
| 5 | `is_active` | `boolean` | ND | `true` |  |
| 6 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 7 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 8 | `deleted_at` | `timestamp(0)` |  |  |  |
| 9 | `deleted_by` | `integer` |  |  |  |

#### `products` — 19 columns  `01_auth_and_master.sql:131`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `product_code` | `varchar(50)` | ND |  | U |
| 3 | `product_name` | `varchar(200)` | ND |  |  |
| 4 | `category_id` | `integer` |  |  | FK → product_categories(id) |
| 5 | `group_id` | `integer` |  |  | FK → product_groups(id) |
| 6 | `unit` | `varchar(20)` | ND |  | CHECK `(unit IN ('Pcs','Carton','KG','Bag','Dobe','Set'))` |
| 7 | `purchase_rate` | `numeric(12,2)` |  | `0` |  |
| 8 | `sales_rate` | `numeric(12,2)` |  | `0` |  |
| 9 | `min_stock` | `numeric(12,4)` |  | `0` |  |
| 10 | `max_stock` | `numeric(12,4)` |  | `0` |  |
| 11 | `reorder_level` | `numeric(12,4)` |  | `0` |  |
| 12 | `product_image` | `varchar(255)` |  |  |  |
| 13 | `is_active` | `boolean` | ND | `true` |  |
| 14 | `condition_state` | `varchar(10)` | ND | `'Good'` | CHECK `(condition_state IN ('Good','Damage'))` |
| 15 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 16 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 17 | `deleted_at` | `timestamp(0)` |  |  |  |
| 18 | `deleted_by` | `integer` |  |  |  |
| 19 | `search_vector` | `tsvector` |  |  | G = `setweight(to_tsvector('simple', coalesce(product_name, '')), 'A') || setweight(to_tsvector('simple', coalesce(product_code, '')), 'B')` |

Table constraints: `products_product_code_unique` UNIQUE (product_code)

Indexes: `idx_products_category` (category_id); `idx_products_group` (group_id); `idx_products_search` (search_vector) [gin]

#### `units_of_measure` — 6 columns  `01_auth_and_master.sql:155`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `code` | `varchar(20)` | ND |  | U |
| 3 | `name` | `varchar(60)` | ND |  |  |
| 4 | `type` | `varchar(20)` | ND |  |  |
| 5 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 6 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `(auto)` UNIQUE (code)

#### `product_uom_conversions` — 7 columns  `01_auth_and_master.sql:170`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `product_id` | `integer` | ND |  | FK → products(id) ON DELETE CASCADE |
| 3 | `from_uom_id` | `integer` | ND |  | FK → units_of_measure(id) |
| 4 | `to_uom_id` | `integer` | ND |  | FK → units_of_measure(id) |
| 5 | `factor` | `numeric(14,6)` | ND |  |  |
| 6 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 7 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `puc_product_from_to_unique` UNIQUE (product_id, from_uom_id, to_uom_id)

Indexes: `idx_puc_product` (product_id)

#### `product_price_history` — 9 columns  `01_auth_and_master.sql:182`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `product_id` | `integer` | ND |  | FK → products(id) ON DELETE CASCADE |
| 3 | `min_rate` | `numeric(12,2)` | ND |  |  |
| 4 | `max_rate` | `numeric(12,2)` | ND |  |  |
| 5 | `default_rate` | `numeric(12,2)` | ND |  |  |
| 6 | `effective_from` | `date` | ND |  |  |
| 7 | `effective_to` | `date` |  |  |  |
| 8 | `created_by` | `integer` |  |  |  |
| 9 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `product_price_unique` UNIQUE (product_id, effective_from)

Indexes: `idx_pph_product` (product_id)

#### `warehouses` — 11 columns · RLS ENABLE+FORCE  `01_auth_and_master.sql:266`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `warehouse_code` | `varchar(30)` | ND |  | U |
| 3 | `warehouse_name` | `varchar(100)` | ND |  |  |
| 4 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 5 | `location` | `text` |  |  |  |
| 6 | `is_active` | `boolean` | ND | `true` |  |
| 7 | `is_frozen_for_count` | `boolean` | ND | `false` |  |
| 8 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 9 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 10 | `deleted_at` | `timestamp(0)` |  |  |  |
| 11 | `deleted_by` | `integer` |  |  |  |

Table constraints: `warehouses_warehouse_code_unique` UNIQUE (warehouse_code)

Indexes: `idx_warehouses_branch` (branch_id); `idx_wh_is_frozen` (id) WHERE is_frozen_for_count = true

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `stock_transactions` — 18 columns · PARTITION BY RANGE (transaction_date)  `03_stock.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `transaction_date` | `date` | ND |  | PK |
| 3 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 4 | `product_id` | `integer` | ND |  | FK → products(id) |
| 5 | `qty` | `numeric(14,4)` | ND |  |  |
| 6 | `rate` | `numeric(12,2)` | ND | `0` |  |
| 7 | `total_value` | `numeric(14,2)` |  |  | G = `qty * rate` |
| 8 | `reference_type` | `varchar(30)` | ND |  | CHECK `(reference_type IN ( 'purchase_receive','purchase_return','sales_challan','sales_return', 'stock_adjustment','stock_take','warehouse_transfer','damage', 'branch_demand','opening_balance','reversal' ))` |
| 9 | `reference_id` | `integer` | ND |  |  |
| 10 | `branch_demand_item_id` | `integer` |  |  |  |
| 11 | `notes` | `text` |  |  |  |
| 12 | `is_reversed` | `boolean` |  | `false` |  |
| 13 | `reversal_of_transaction_id` | `integer` |  |  |  |
| 14 | `reversed_at` | `timestamp(0)` |  |  |  |
| 15 | `reversed_by` | `integer` |  |  |  |
| 16 | `reverse_reason` | `text` |  |  |  |
| 17 | `created_by` | `integer` |  |  |  |
| 18 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_st_date_warehouse` (transaction_date, warehouse_id); `idx_st_product` (product_id, transaction_date); `idx_st_reference` (reference_type, reference_id); `idx_st_branch_demand` (branch_demand_item_id); `idx_st_reference_covering` (reference_type, reference_id); `idx_st_transaction_date_brin` (transaction_date) [brin]; `idx_st_created_at_brin` (created_at) [brin]

Triggers: `trg_audit_stock_transactions`, `trg_notify_stock_transactions`

#### `warehouse_stock` — 7 columns  `03_stock.sql:58`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `warehouse_id` | `integer` | ND |  | PK · FK → warehouses(id) |
| 2 | `product_id` | `integer` | ND |  | PK · FK → products(id) |
| 3 | `qty` | `numeric(14,4)` | ND | `0` |  |
| 4 | `avg_cost` | `numeric(12,2)` | ND | `0` |  |
| 5 | `total_qty` | `numeric(14,4)` | ND | `0` |  |
| 6 | `total_value` | `numeric(14,2)` | ND | `0` |  |
| 7 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `ws_qty_nonnegative` CHECK  `qty >= -0.0001`

Indexes: `idx_ws_product_covering` (product_id, warehouse_id)

Triggers: `trg_warehouse_stock_no_negative_insert`, `trg_warehouse_stock_no_negative_update`

#### `stock_adjustments` — 27 columns · RLS ENABLE+FORCE  `03_stock.sql:97`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `adjustment_code` | `varchar(30)` | ND |  | U |
| 3 | `adjustment_date` | `date` | ND |  |  |
| 4 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 5 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `adjustment_type` | `varchar(20)` | ND |  | CHECK `(adjustment_type IN ('increase','decrease'))` |
| 7 | `adjustment_category` | `varchar(40)` | ND | `'other'` | CHECK `(adjustment_category IN ( 'opening_balance','data_migration','uom_correction', 'post_conversion_fix','legacy_cleanup','reconciliation_variance','other' ))` |
| 8 | `total_amount` | `numeric(14,2)` | ND | `0` |  |
| 9 | `reason` | `text` |  |  |  |
| 10 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','submitted','approved','confirmed','cancelled','rejected'))` |
| 11 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 12 | `is_reversed` | `boolean` | ND | `false` |  |
| 13 | `reversed_at` | `timestamp(0)` |  |  |  |
| 14 | `reversed_by` | `integer` |  |  |  |
| 15 | `reverse_reason` | `text` |  |  |  |
| 16 | `cancel_reason` | `text` |  |  |  |
| 17 | `submitted_by` | `integer` |  |  |  |
| 18 | `submitted_at` | `timestamp(0)` |  |  |  |
| 19 | `approved_by` | `integer` |  |  |  |
| 20 | `approved_at` | `timestamp(0)` |  |  |  |
| 21 | `approval_comments` | `text` |  |  |  |
| 22 | `confirmed_by` | `integer` |  |  |  |
| 23 | `confirmed_at` | `timestamp(0)` |  |  |  |
| 24 | `confirm_reason` | `text` |  |  |  |
| 25 | `created_by` | `integer` |  |  |  |
| 26 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 27 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `stock_adjustments_code_unique` UNIQUE (adjustment_code)

Indexes: `idx_sa_warehouse` (warehouse_id); `idx_sa_journal` (journal_entry_id); `idx_sa_category` (adjustment_category); `idx_sa_submitted` (branch_id, submitted_at) WHERE status = 'submitted'

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_stock_adjustments`

#### `stock_adjustment_items` — 12 columns  `03_stock.sql:156`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `stock_transaction_id` | `integer` |  |  |  |
| 3 | `stock_transaction_date` | `date` |  |  |  |
| 4 | `stock_adjustment_id` | `integer` | ND |  | FK → stock_adjustments(id) ON DELETE CASCADE |
| 5 | `product_id` | `integer` | ND |  | FK → products(id) |
| 6 | `qty` | `numeric(14,4)` | ND |  |  |
| 7 | `uom_id` | `integer` |  |  | FK → units_of_measure(id) |
| 8 | `qty_entered` | `numeric(14,4)` |  |  |  |
| 9 | `qty_base` | `numeric(14,4)` |  |  |  |
| 10 | `uom_factor` | `numeric(14,6)` |  |  |  |
| 11 | `rate` | `numeric(12,2)` |  | `0` |  |
| 12 | `reason` | `text` |  |  |  |

Table constraints: `sai_stock_tx_fk` FK (stock_transaction_id, stock_transaction_date) → `stock_transactions`; `sai_adj_product_unique` UNIQUE (stock_adjustment_id, product_id)

Indexes: `idx_sai_adjustment` (stock_adjustment_id); `idx_sai_product` (product_id); `idx_sai_stock_tx` (stock_transaction_id, stock_transaction_date) WHERE stock_transaction_id IS NOT NULL

#### `stock_take_sessions` — 28 columns · RLS ENABLE+FORCE  `03_stock.sql:211`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `session_code` | `varchar(30)` | ND |  | U |
| 3 | `session_date` | `date` | ND |  |  |
| 4 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 5 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','counting','submitted','approved','posted','cancelled','reversed'))` |
| 6 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 7 | `is_reversed` | `boolean` | ND | `false` |  |
| 8 | `reversed_at` | `timestamp(0)` |  |  |  |
| 9 | `reversed_by` | `integer` |  |  |  |
| 10 | `reverse_reason` | `text` |  |  |  |
| 11 | `frozen_at` | `timestamp(0)` |  |  |  |
| 12 | `freeze_outbound` | `boolean` | ND | `false` |  |
| 13 | `count_snapshot` | `jsonb` |  |  |  |
| 14 | `submitted_by` | `integer` |  |  |  |
| 15 | `submitted_at` | `timestamp(0)` |  |  |  |
| 16 | `approved_by` | `integer` |  |  |  |
| 17 | `approved_at` | `timestamp(0)` |  |  |  |
| 18 | `approval_comments` | `text` |  |  |  |
| 19 | `count_scope` | `varchar(20)` | ND | `'full'` | CHECK `(count_scope IN ('full','category','abc','group','ad_hoc','negative_only','zero_only'))` |
| 20 | `count_scope_payload` | `jsonb` |  |  |  |
| 21 | `re_open_count` | `integer` | ND | `0` |  |
| 22 | `last_reopened_at` | `timestamp(0)` |  |  |  |
| 23 | `last_reopened_by` | `integer` |  |  | FK → users(id) |
| 24 | `reversal_of_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 25 | `notes` | `text` |  |  |  |
| 26 | `created_by` | `integer` |  |  |  |
| 27 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 28 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `stock_take_session_code_unique` UNIQUE (session_code)

Indexes: `idx_sts_branch` (branch_id); `idx_sts_is_reversed` (is_reversed) WHERE is_reversed = true; `idx_sts_reversed` (branch_id, reversed_at) WHERE status = 'reversed'; `idx_sts_freeze_outbound` (branch_id) WHERE freeze_outbound = true; `idx_sts_submitted` (branch_id, submitted_at) WHERE status = 'submitted'

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_stock_take_sessions`

#### `stock_take_warehouses` — 6 columns · RLS ENABLE+FORCE  `03_stock.sql:287`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `stock_take_session_id` | `integer` | ND |  | FK → stock_take_sessions(id) ON DELETE CASCADE |
| 3 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 4 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 5 | `freeze_outbound` | `boolean` | ND | `false` |  |
| 6 | `status` | `varchar(20)` |  | `'pending'` | CHECK `(status IN ('pending','counting','completed','recounting'))` |

Table constraints: `uk_stw_session_wh` UNIQUE (stock_take_session_id, warehouse_id)

Indexes: `idx_stw_session` (stock_take_session_id); `idx_stw_branch` (branch_id); `idx_stw_frozen_wh` (warehouse_id) WHERE freeze_outbound = true

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_stw_no_overlapping_frozen`

#### `stock_take_items` — 19 columns · RLS ENABLE+FORCE  `03_stock.sql:326`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `stock_take_session_id` | `integer` | ND |  | FK → stock_take_sessions(id) ON DELETE CASCADE |
| 3 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 4 | `product_id` | `integer` | ND |  | FK → products(id) |
| 5 | `system_qty` | `numeric(14,4)` | ND | `0` |  |
| 6 | `physical_qty` | `numeric(14,4)` | ND | `0` |  |
| 7 | `difference` | `numeric(14,4)` |  |  | G = `physical_qty - system_qty` |
| 8 | `rate` | `numeric(12,2)` |  | `0` |  |
| 9 | `reason` | `text` |  |  |  |
| 10 | `is_applied` | `boolean` | ND | `false` |  |
| 11 | `journal_line_id` | `integer` |  |  | FK → journal_lines(id) |
| 12 | `recounted_at` | `timestamp(0)` |  |  |  |
| 13 | `recounted_by` | `integer` |  |  | FK → users(id) |
| 14 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 15 | `system_rate` | `numeric(18,6)` |  |  |  |
| 16 | `post_rate` | `numeric(18,6)` |  |  |  |
| 17 | `revaluation_amount` | `numeric(18,6)` | ND | `0` |  |
| 18 | `revaluation_line_id` | `integer` |  |  | FK → journal_lines(id) |
| 19 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `uk_sti_session_wh_product` UNIQUE (stock_take_session_id, warehouse_id, product_id)

Indexes: `idx_sti_session` (stock_take_session_id); `idx_sti_warehouse_product` (warehouse_id, product_id); `idx_sti_journal_line` (journal_line_id) WHERE journal_line_id IS NOT NULL; `idx_sti_branch` (branch_id)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_stock_take_items`

#### `stock_take_audit_log` — 11 columns · PARTITION BY RANGE (created_at)  `03_stock.sql:375`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `stock_take_session_id` | `integer` | ND |  | FK → stock_take_sessions(id) ON DELETE CASCADE |
| 3 | `stock_take_warehouse_id` | `integer` |  |  | FK → warehouses(id) |
| 4 | `stock_take_item_id` | `integer` |  |  | FK → stock_take_items(id) |
| 5 | `action` | `varchar(40)` | ND |  | CHECK `( action IN ('create','setup','save_count','mark_complete','submit', 'approve','reject','post','reverse','re_open','delete', 'cancel','recount','scan_count','bulk_upsert','csv_import','autosave') )` |
| 6 | `actor_id` | `integer` |  |  |  |
| 7 | `from_status` | `varchar(20)` |  |  |  |
| 8 | `to_status` | `varchar(20)` |  |  |  |
| 9 | `payload` | `jsonb` |  |  |  |
| 10 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 11 | `created_at` | `timestamp(0)` | ND | `CURRENT_TIMESTAMP` | PK |

Indexes: `idx_stal_session` (stock_take_session_id, created_at); `idx_stal_critical` (stock_take_session_id) WHERE action IN ('post','reverse','re_open','recount'); `idx_stal_branch` (branch_id, created_at); `idx_stal_actor` (actor_id, created_at); `idx_stal_created_at_brin` (created_at) [brin]

#### `stock_adjustment_audit_log` — 10 columns · PARTITION BY RANGE (created_at)  `03_stock.sql:437`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `BIGINT` | ND |  | PK · I |
| 2 | `stock_adjustment_id` | `integer` | ND |  | FK → stock_adjustments(id) ON DELETE CASCADE |
| 3 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 4 | `action` | `varchar(40)` | ND |  | CHECK `( action IN ('create','update','submit','approve','reject','confirm', 'cancel','reverse','force_confirm','reopen','delete','export','print') )` |
| 5 | `actor_id` | `bigint` |  |  |  |
| 6 | `actor_role` | `varchar(40)` |  |  |  |
| 7 | `payload` | `jsonb` |  |  |  |
| 8 | `ip_address` | `varchar(45)` |  |  |  |
| 9 | `user_agent` | `varchar(255)` |  |  |  |
| 10 | `created_at` | `timestamp(0)` | ND | `CURRENT_TIMESTAMP` | PK |

Indexes: `idx_saal_adjustment` (stock_adjustment_id, created_at); `idx_saal_critical` (stock_adjustment_id) WHERE action IN ('confirm','cancel','reverse','force_con; `idx_saal_branch` (branch_id, created_at); `idx_saal_actor` (actor_id, created_at); `idx_saal_created_at_brin` (created_at) [brin]

#### `stock_take_policies` — 7 columns  `03_stock.sql:497`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `key` | `varchar(80)` | ND |  | U |
| 3 | `value` | `jsonb` | ND |  |  |
| 4 | `description` | `text` |  |  |  |
| 5 | `updated_by` | `integer` |  |  |  |
| 6 | `updated_at` | `timestamp(0)` |  |  |  |
| 7 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `stock_take_policies_key_unique` UNIQUE (key)

#### `warehouse_transfers` — 19 columns · RLS ENABLE+FORCE  `03_stock.sql:635`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `transfer_code` | `varchar(30)` | ND |  | U |
| 3 | `transfer_date` | `date` | ND |  |  |
| 4 | `from_warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 5 | `to_warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 6 | `from_branch_id` | `integer` | ND |  | FK → branches(id) |
| 7 | `to_branch_id` | `integer` | ND |  | FK → branches(id) |
| 8 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','confirmed','cancelled'))` |
| 9 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 10 | `journal_entry_id_debtor` | `integer` |  |  | FK → journal_entries(id) |
| 11 | `is_interbranch` | `boolean` | ND | `false` |  |
| 12 | `is_reversed` | `boolean` | ND | `false` |  |
| 13 | `reversed_at` | `timestamp(0)` |  |  |  |
| 14 | `reversed_by` | `integer` |  |  |  |
| 15 | `reverse_reason` | `text` |  |  |  |
| 16 | `notes` | `text` |  |  |  |
| 17 | `created_by` | `integer` |  |  |  |
| 18 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 19 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `warehouse_transfers_code_unique` UNIQUE (transfer_code)

Indexes: `idx_wt_journal_from` (journal_entry_id); `idx_wt_journal_to` (journal_entry_id_debtor)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `warehouse_transfer_items` — 5 columns  `03_stock.sql:663`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `warehouse_transfer_id` | `integer` | ND |  | FK → warehouse_transfers(id) ON DELETE CASCADE |
| 3 | `product_id` | `integer` | ND |  | FK → products(id) |
| 4 | `qty` | `numeric(14,4)` | ND |  |  |
| 5 | `rate` | `numeric(12,2)` |  | `0` |  |

Indexes: `idx_wti_transfer` (warehouse_transfer_id)

#### `damage_invoices` — 22 columns · RLS ENABLE+FORCE  `03_stock.sql:672`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `damage_code` | `varchar(30)` | ND |  | U |
| 3 | `damage_date` | `date` | ND |  |  |
| 4 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 5 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `reason` | `text` |  |  |  |
| 7 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 8 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','submitted','approved','confirmed','cancelled','rejected'))` |
| 9 | `submitted_by` | `integer` |  |  |  |
| 10 | `submitted_at` | `timestamp(0)` |  |  |  |
| 11 | `approved_by` | `integer` |  |  |  |
| 12 | `approved_at` | `timestamp(0)` |  |  |  |
| 13 | `approval_rejected_by` | `integer` |  |  |  |
| 14 | `approval_rejected_at` | `timestamp(0)` |  |  |  |
| 15 | `approval_notes` | `text` |  |  |  |
| 16 | `is_reversed` | `boolean` | ND | `false` |  |
| 17 | `reversed_at` | `timestamp(0)` |  |  |  |
| 18 | `reversed_by` | `integer` |  |  |  |
| 19 | `reverse_reason` | `text` |  |  |  |
| 20 | `created_by` | `integer` |  |  |  |
| 21 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 22 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `damage_invoices_code_unique` UNIQUE (damage_code)

Indexes: `idx_dmg_journal` (journal_entry_id); `idx_dmg_submitted` (branch_id, submitted_at) WHERE status = 'submitted'; `idx_dmg_approved_pending` (branch_id, approved_at) WHERE status = 'approved'

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_damage_invoices`, `trg_notify_damage_invoices`

#### `damage_invoice_items` — 5 columns  `03_stock.sql:709`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `damage_invoice_id` | `integer` | ND |  | FK → damage_invoices(id) ON DELETE CASCADE |
| 3 | `product_id` | `integer` | ND |  | FK → products(id) |
| 4 | `qty` | `numeric(14,4)` | ND |  |  |
| 5 | `rate` | `numeric(12,2)` |  | `0` |  |

Indexes: `idx_dii_damage` (damage_invoice_id)

Triggers: `trg_audit_damage_invoice_items`

#### `daily_warehouse_stock_summary` — 8 columns  `03_stock.sql:718`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `warehouse_id` | `integer` | ND |  | PK · FK → warehouses(id) |
| 2 | `product_id` | `integer` | ND |  | PK · FK → products(id) |
| 3 | `summary_date` | `date` | ND |  | PK |
| 4 | `opening_qty` | `numeric(14,4)` |  | `0` |  |
| 5 | `in_qty` | `numeric(14,4)` |  | `0` |  |
| 6 | `out_qty` | `numeric(14,4)` |  | `0` |  |
| 7 | `closing_qty` | `numeric(14,4)` |  | `0` |  |
| 8 | `avg_cost` | `numeric(12,2)` |  | `0` |  |

Indexes: `idx_dwss_date` (summary_date); `idx_dwss_summary_date_brin` (summary_date) [brin]

### 2.3 Purchasing


#### `suppliers` — 16 columns · RLS ENABLE+FORCE  `01_auth_and_master.sql:220`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `supplier_code` | `varchar(30)` | ND |  | U |
| 3 | `supplier_name` | `varchar(200)` | ND |  |  |
| 4 | `phone` | `varchar(30)` |  |  |  |
| 5 | `mobile` | `varchar(30)` |  |  |  |
| 6 | `email` | `varchar(100)` |  |  |  |
| 7 | `address` | `text` |  |  |  |
| 8 | `branch_id` | `integer` |  |  | FK → branches(id) |
| 9 | `contact_person` | `varchar(100)` |  |  |  |
| 10 | `opening_balance` | `numeric(14,2)` |  | `0` |  |
| 11 | `balance_type` | `varchar(10)` |  | `'credit'` | CHECK `(balance_type IN ('debit','credit'))` |
| 12 | `is_active` | `boolean` | ND | `true` |  |
| 13 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 14 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 15 | `deleted_at` | `timestamp(0)` |  |  |  |
| 16 | `deleted_by` | `integer` |  |  |  |

Table constraints: `suppliers_supplier_code_unique` UNIQUE (supplier_code)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `supplier_ledger` — 17 columns · RLS ENABLE+FORCE  `02_accounting.sql:177`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `supplier_id` | `integer` | ND |  | FK → suppliers(id) ON DELETE CASCADE |
| 3 | `branch_id` | `integer` |  |  |  |
| 4 | `transaction_date` | `date` | ND |  |  |
| 5 | `transaction_type` | `varchar(30)` | ND |  |  |
| 6 | `reference_type` | `varchar(30)` |  |  |  |
| 7 | `reference_id` | `integer` |  |  |  |
| 8 | `debit` | `numeric(14,2)` |  | `0` |  |
| 9 | `credit` | `numeric(14,2)` |  | `0` |  |
| 10 | `balance` | `numeric(14,2)` |  | `0` |  |
| 11 | `description` | `text` |  |  |  |
| 12 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 13 | `created_by` | `integer` |  |  |  |
| 14 | `is_reversed` | `boolean` | ND | `false` |  |
| 15 | `reversed_at` | `timestamp(0)` |  |  |  |
| 16 | `reversed_by` | `integer` |  |  |  |
| 17 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `fk_sl_supplier` FK (supplier_id) → `suppliers`

Indexes: `idx_sl_supplier_date` (supplier_id, transaction_date); `idx_sl_reference` (reference_type, reference_id); `idx_sl_journal` (journal_entry_id); `idx_sl_supplier_branch` (supplier_id, branch_id); `idx_sl_outstanding` (supplier_id, transaction_date, balance) WHERE balance > 0; `idx_sl_reference_covering` (reference_type, reference_id); `idx_sl_transaction_date_brin` (transaction_date) [brin]; `idx_sl_created_at_brin` (created_at) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `purchase_orders` — 23 columns · RLS ENABLE+FORCE  `05_purchase.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `po_code` | `varchar(30)` | ND |  | U |
| 3 | `po_date` | `date` | ND |  |  |
| 4 | `supplier_id` | `integer` | ND |  | FK → suppliers(id) |
| 5 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 7 | `sub_total` | `numeric(14,2)` |  | `0` |  |
| 8 | `discount_amount` | `numeric(14,2)` |  | `0` |  |
| 9 | `tax_amount` | `numeric(14,2)` |  | `0` |  |
| 10 | `total_amount` | `numeric(14,2)` |  | `0` |  |
| 11 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','submitted','approved','rejected','sent','partial','received','cancelled'))` |
| 12 | `expected_date` | `date` |  |  |  |
| 13 | `notes` | `text` |  |  |  |
| 14 | `created_by` | `integer` |  |  |  |
| 15 | `submitted_by` | `bigint` |  |  |  |
| 16 | `submitted_at` | `timestamp(0)` |  |  |  |
| 17 | `approved_by` | `bigint` |  |  |  |
| 18 | `approved_at` | `timestamp(0)` |  |  |  |
| 19 | `approval_comments` | `text` |  |  |  |
| 20 | `rejected_by` | `bigint` |  |  |  |
| 21 | `rejected_at` | `timestamp(0)` |  |  |  |
| 22 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 23 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `purchase_orders_code_unique` UNIQUE (po_code)

Indexes: `idx_po_supplier` (supplier_id); `idx_po_branch` (branch_id); `idx_po_status` (status); `idx_po_submitted` (status, submitted_at); `idx_po_listing_covering` (branch_id, po_date DESC, id DESC); `idx_po_po_date_brin` (po_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `purchase_order_items` — 7 columns  `05_purchase.sql:50`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `purchase_order_id` | `integer` | ND |  | FK → purchase_orders(id) ON DELETE CASCADE |
| 3 | `product_id` | `integer` | ND |  | FK → products(id) |
| 4 | `qty` | `numeric(14,4)` | ND |  |  |
| 5 | `received_qty` | `numeric(14,4)` |  | `0` |  |
| 6 | `rate` | `numeric(12,2)` | ND | `0` |  |
| 7 | `amount` | `numeric(14,2)` |  |  | G = `qty * rate` |

Indexes: `idx_poi_po` (purchase_order_id); `idx_poi_product` (product_id)

#### `purchase_receives` — 24 columns · RLS ENABLE+FORCE  `05_purchase.sql:63`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `receive_code` | `varchar(30)` | ND |  | U |
| 3 | `receive_date` | `date` | ND |  |  |
| 4 | `purchase_order_id` | `integer` |  |  | FK → purchase_orders(id) |
| 5 | `supplier_id` | `integer` | ND |  | FK → suppliers(id) |
| 6 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 7 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 8 | `sub_total` | `numeric(14,2)` |  | `0` |  |
| 9 | `discount_amount` | `numeric(14,2)` |  | `0` |  |
| 10 | `tax_amount` | `numeric(14,2)` |  | `0` |  |
| 11 | `total_amount` | `numeric(14,2)` |  | `0` |  |
| 12 | `paid_amount` | `numeric(14,2)` |  | `0` |  |
| 13 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','confirmed','cancelled'))` |
| 14 | `confirmed_by` | `integer` |  |  |  |
| 15 | `confirmed_at` | `timestamp(0)` |  |  |  |
| 16 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 17 | `is_reversed` | `boolean` | ND | `false` |  |
| 18 | `reversed_at` | `timestamp(0)` |  |  |  |
| 19 | `reversed_by` | `integer` |  |  |  |
| 20 | `reverse_reason` | `text` |  |  |  |
| 21 | `notes` | `text` |  |  |  |
| 22 | `created_by` | `integer` |  |  |  |
| 23 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 24 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `purchase_receives_code_unique` UNIQUE (receive_code)

Indexes: `idx_pr_po` (purchase_order_id); `idx_pr_supplier` (supplier_id); `idx_pr_branch` (branch_id); `idx_pr_journal` (journal_entry_id); `idx_pr_reversed` (is_reversed, reversed_at); `idx_pr_status` (status); `idx_pr_paid` (paid_amount) WHERE paid_amount > 0; `idx_pr_listing_covering` (branch_id, receive_date DESC, id DESC); `idx_pr_receive_date_brin` (receive_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `purchase_receive_items` — 9 columns  `05_purchase.sql:106`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `purchase_receive_id` | `integer` | ND |  | FK → purchase_receives(id) ON DELETE CASCADE |
| 3 | `purchase_order_item_id` | `integer` |  |  | FK → purchase_order_items(id) |
| 4 | `product_id` | `integer` | ND |  | FK → products(id) |
| 5 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 6 | `qty` | `numeric(14,4)` | ND |  |  |
| 7 | `return_qty` | `numeric(14,4)` |  | `0` |  |
| 8 | `rate` | `numeric(12,2)` | ND | `0` |  |
| 9 | `amount` | `numeric(14,2)` |  |  | G = `qty * rate` |

Indexes: `idx_pri_receive` (purchase_receive_id); `idx_pri_poitem` (purchase_order_item_id); `idx_pri_product` (product_id); `idx_pri_warehouse` (warehouse_id)

#### `purchase_returns` — 24 columns · RLS ENABLE+FORCE  `05_purchase.sql:127`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `return_code` | `varchar(30)` | ND |  | U |
| 3 | `return_date` | `date` | ND |  |  |
| 4 | `purchase_receive_id` | `integer` | ND |  | FK → purchase_receives(id) |
| 5 | `supplier_id` | `integer` | ND |  | FK → suppliers(id) |
| 6 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 7 | `warehouse_id` | `integer` | ND |  | FK → warehouses(id) |
| 8 | `sub_total` | `numeric(14,2)` |  | `0` |  |
| 9 | `discount_amount` | `numeric(14,2)` |  | `0` |  |
| 10 | `tax_amount` | `numeric(14,2)` |  | `0` |  |
| 11 | `total_amount` | `numeric(14,2)` |  | `0` |  |
| 12 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','confirmed','cancelled'))` |
| 13 | `confirmed_by` | `integer` |  |  |  |
| 14 | `confirmed_at` | `timestamp(0)` |  |  |  |
| 15 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 16 | `is_reversed` | `boolean` | ND | `false` |  |
| 17 | `reversed_at` | `timestamp(0)` |  |  |  |
| 18 | `reversed_by` | `integer` |  |  |  |
| 19 | `reverse_reason` | `text` |  |  |  |
| 20 | `notes` | `text` |  |  |  |
| 21 | `reason` | `text` |  |  |  |
| 22 | `created_by` | `integer` |  |  |  |
| 23 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 24 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `purchase_returns_code_unique` UNIQUE (return_code)

Indexes: `idx_prtn_receive` (purchase_receive_id); `idx_prtn_supplier` (supplier_id); `idx_prtn_branch` (branch_id); `idx_prtn_journal` (journal_entry_id); `idx_prtn_reversed` (is_reversed, reversed_at); `idx_prtn_status` (status); `idx_prtn_pending` (supplier_id, branch_id) WHERE is_reversed = false; `idx_prtn_return_date_brin` (return_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `purchase_return_items` — 9 columns  `05_purchase.sql:164`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `purchase_return_id` | `integer` | ND |  | FK → purchase_returns(id) ON DELETE CASCADE |
| 3 | `purchase_receive_item_id` | `integer` |  |  | FK → purchase_receive_items(id) |
| 4 | `product_id` | `integer` | ND |  | FK → products(id) |
| 5 | `warehouse_id` | `integer` |  |  | FK → warehouses(id) |
| 6 | `qty` | `numeric(14,4)` | ND |  |  |
| 7 | `rate` | `numeric(12,2)` | ND | `0` |  |
| 8 | `amount` | `numeric(14,2)` |  |  | G = `qty * rate` |
| 9 | `condition` | `varchar(10)` | ND | `'Good'` | CHECK `(condition IN ('Good','Damage'))` |

Indexes: `idx_prti_return` (purchase_return_id); `idx_prti_poitem` (purchase_receive_item_id); `idx_prti_product` (product_id); `idx_prti_warehouse` (warehouse_id); `idx_prti_condition` (condition)

#### `supplier_payments` — 19 columns · RLS ENABLE+FORCE  `06_payment_and_misc.sql:47`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `payment_code` | `varchar(30)` | ND |  | U |
| 3 | `payment_date` | `date` | ND |  |  |
| 4 | `supplier_id` | `integer` | ND |  | FK → suppliers(id) |
| 5 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `bank_id` | `integer` |  |  | FK → banks(id) |
| 7 | `payment_mode` | `varchar(20)` | ND |  | CHECK `(payment_mode IN ('cash','bank','mobile_banking','cheque','adjustment'))` |
| 8 | `amount` | `numeric(14,2)` | ND | `0` |  |
| 9 | `discount_amount` | `numeric(14,2)` |  | `0` |  |
| 10 | `collected_by` | `integer` |  |  | FK → employees(id) |
| 11 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 12 | `is_reversed` | `boolean` | ND | `false` |  |
| 13 | `reversed_at` | `timestamp(0)` |  |  |  |
| 14 | `reversed_by` | `integer` |  |  |  |
| 15 | `reverse_reason` | `text` |  |  |  |
| 16 | `notes` | `text` |  |  |  |
| 17 | `created_by` | `integer` |  |  |  |
| 18 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 19 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `supplier_payments_code_unique` UNIQUE (payment_code)

Indexes: `idx_sp_supplier` (supplier_id); `idx_sp_bank` (bank_id); `idx_sp_branch` (branch_id); `idx_sp_collected_by` (collected_by); `idx_sp_journal` (journal_entry_id); `idx_sp_active` (supplier_id, payment_date) WHERE is_reversed = false; `idx_sp_active_by_branch` (branch_id, payment_date) WHERE is_reversed = false; `idx_sp_listing_covering` (branch_id, payment_date DESC, id DESC); `idx_sp_payment_date_brin` (payment_date) [brin]; `idx_sp_created_at_brin` (created_at) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_supplier_payments`

#### `supplier_payment_settlements` — 5 columns  `06_payment_and_misc.sql:76`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `payment_id` | `integer` | ND |  | FK → supplier_payments(id) ON DELETE CASCADE |
| 3 | `purchase_receive_id` | `integer` | ND |  | FK → purchase_receives(id) |
| 4 | `settled_amount` | `numeric(14,2)` | ND | `0` |  |
| 5 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_sps_payment` (payment_id); `idx_sps_receive` (purchase_receive_id)

### 2.4 Branch demand / inter-branch


#### `branch_ledger` — 14 columns · RLS ENABLE+FORCE  `02_accounting.sql:221`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `transaction_date` | `date` | ND |  |  |
| 3 | `from_branch_id` | `integer` | ND |  | FK → branches(id) |
| 4 | `to_branch_id` | `integer` | ND |  | FK → branches(id) |
| 5 | `reference_type` | `varchar(50)` | ND | `'adjustment'` |  |
| 6 | `reference_id` | `integer` |  |  |  |
| 7 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 8 | `debit` | `numeric(12,2)` |  | `0` |  |
| 9 | `credit` | `numeric(12,2)` |  | `0` |  |
| 10 | `running_balance` | `numeric(12,2)` |  |  |  |
| 11 | `remarks` | `text` |  |  |  |
| 12 | `is_reversed` | `boolean` | ND | `false` |  |
| 13 | `created_by` | `integer` |  |  |  |
| 14 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_bl_branches` (from_branch_id, to_branch_id); `idx_bl_reference` (reference_type, reference_id); `idx_bl_date` (transaction_date); `idx_bl_active` (from_branch_id, to_branch_id, transaction_date) WHERE is_reversed = false; `idx_bl_transaction_date_brin` (transaction_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `branch_cash` — 5 columns · RLS ENABLE+FORCE  `02_accounting.sql:242`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `branch_id` | `integer` | ND |  | FK → branches(id) ON DELETE CASCADE |
| 3 | `cash_point` | `varchar(50)` | ND |  |  |
| 4 | `balance` | `numeric(15,2)` |  | `0` |  |
| 5 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `unique_branch_cash` UNIQUE (branch_id, cash_point)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `branch_expenses` — 9 columns · RLS ENABLE+FORCE  `02_accounting.sql:251`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 3 | `expense_date` | `date` | ND |  |  |
| 4 | `amount` | `numeric(14,2)` | ND |  |  |
| 5 | `description` | `text` |  |  |  |
| 6 | `expense_type` | `varchar(50)` |  |  |  |
| 7 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 8 | `created_by` | `integer` |  |  |  |
| 9 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_be_branch_date` (branch_id, expense_date); `idx_be_expense_date_brin` (expense_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `branch_product_cost` — 5 columns · RLS ENABLE+FORCE  `02_accounting.sql:264`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 3 | `product_id` | `integer` | ND |  | FK → products(id) |
| 4 | `avg_cost` | `numeric(12,2)` |  | `0` |  |
| 5 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_bpc_branch_product` (branch_id, product_id)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `branch_demands` — 24 columns · RLS ENABLE+FORCE  `03_stock.sql:731`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `demand_code` | `varchar(30)` | ND |  | U |
| 3 | `demand_date` | `date` | ND |  |  |
| 4 | `from_branch_id` | `integer` | ND |  | FK → branches(id) |
| 5 | `to_branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `status` | `varchar(20)` | ND | `'pending'` | CHECK `(status IN ('pending','received','rejected','reversed'))` |
| 7 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 8 | `total_value` | `numeric(12,2)` |  |  |  |
| 9 | `settlement_amount` | `numeric(12,2)` |  | `0` |  |
| 10 | `warehouse_transfer_id` | `integer` |  |  | FK → warehouse_transfers(id) |
| 11 | `journal_entry_id_debtor` | `integer` |  |  | FK → journal_entries(id) |
| 12 | `received_at` | `timestamp(0)` |  |  |  |
| 13 | `received_by` | `integer` |  |  |  |
| 14 | `reversed_at` | `timestamp(0)` |  |  |  |
| 15 | `reversed_by` | `integer` |  |  |  |
| 16 | `reverse_reason` | `text` |  |  |  |
| 17 | `is_reversed` | `boolean` | ND | `false` |  |
| 18 | `rejection_reason` | `text` |  |  |  |
| 19 | `rejected_at` | `timestamp(0)` |  |  |  |
| 20 | `rejected_by` | `integer` |  |  |  |
| 21 | `notes` | `text` |  |  |  |
| 22 | `created_by` | `integer` |  |  |  |
| 23 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 24 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `branch_demands_code_unique` UNIQUE (demand_code)

Indexes: `idx_bd_branches` (from_branch_id, to_branch_id); `idx_bd_status` (status); `idx_bd_warehouse_transfer` (warehouse_transfer_id)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `branch_demand_items` — 13 columns  `03_stock.sql:772`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `branch_demand_id` | `integer` | ND |  | FK → branch_demands(id) ON DELETE CASCADE |
| 3 | `product_id` | `integer` | ND |  | FK → products(id) |
| 4 | `from_warehouse_id` | `integer` |  |  | FK → warehouses(id) |
| 5 | `to_warehouse_id` | `integer` |  |  | FK → warehouses(id) |
| 6 | `qty` | `numeric(14,4)` | ND |  |  |
| 7 | `cost_rate` | `numeric(12,4)` |  | `0` |  |
| 8 | `price_min` | `numeric(12,2)` |  | `0` |  |
| 9 | `price_max` | `numeric(12,2)` |  | `0` |  |
| 10 | `price_default` | `numeric(12,2)` |  | `0` |  |
| 11 | `notes` | `text` |  |  |  |
| 12 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 13 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_bdi_demand` (branch_demand_id); `idx_bdi_product` (product_id); `idx_bdi_from_warehouse` (from_warehouse_id); `idx_bdi_to_warehouse` (to_warehouse_id)

#### `money_transfers` — 19 columns · RLS ENABLE+FORCE  `06_payment_and_misc.sql:86`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `transfer_code` | `varchar(30)` | ND |  | U |
| 3 | `transfer_date` | `date` | ND |  |  |
| 4 | `from_branch_id` | `integer` | ND |  | FK → branches(id) |
| 5 | `to_branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `transfer_type` | `varchar(20)` | ND |  | CHECK `(transfer_type IN ('cash_to_bank','bank_to_cash','cash_to_cash','bank_to_bank'))` |
| 7 | `from_bank_id` | `integer` |  |  | FK → banks(id) |
| 8 | `to_bank_id` | `integer` |  |  | FK → banks(id) |
| 9 | `amount` | `numeric(14,2)` | ND | `0` |  |
| 10 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 11 | `intercompany_journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 12 | `is_reversed` | `boolean` | ND | `false` |  |
| 13 | `reversed_at` | `timestamp(0)` |  |  |  |
| 14 | `reversed_by` | `integer` |  |  |  |
| 15 | `reverse_reason` | `text` |  |  |  |
| 16 | `notes` | `text` |  |  |  |
| 17 | `created_by` | `integer` |  |  |  |
| 18 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 19 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `fk_mt_from_bank` FK (from_bank_id) → `banks`; `fk_mt_to_bank` FK (to_bank_id) → `banks`; `money_transfers_code_unique` UNIQUE (transfer_code)

Indexes: `idx_mt_branches` (from_branch_id, to_branch_id); `idx_mt_journal` (journal_entry_id); `idx_mt_transfer_date_brin` (transfer_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_money_transfers`

#### `branch_demand_repricing` — 11 columns  `09_branch_demand.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `branch_demand_id` | `integer` | ND |  | FK → branch_demands(id) ON DELETE CASCADE |
| 3 | `original_total_value` | `numeric(12,2)` | ND |  |  |
| 4 | `new_total_value` | `numeric(12,2)` | ND |  |  |
| 5 | `adjustment_amount` | `numeric(12,2)` | ND |  |  |
| 6 | `reason` | `text` |  |  |  |
| 7 | `approved_by` | `integer` |  |  |  |
| 8 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 9 | `journal_entry_id_debtor` | `integer` |  |  | FK → journal_entries(id) |
| 10 | `created_by` | `integer` |  |  |  |
| 11 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_bdr_demand` (branch_demand_id); `idx_bdr_journal_debtor` (journal_entry_id_debtor)

#### `branch_demand_audit_log` — 10 columns  `09_branch_demand.sql:64`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `bigint` | ND |  | PK · I |
| 2 | `branch_demand_id` | `bigint` | ND |  | FK → branch_demands(id) ON DELETE CASCADE |
| 3 | `branch_id` | `bigint` |  |  |  |
| 4 | `action` | `varchar(40)` | ND |  |  |
| 5 | `actor_id` | `bigint` |  |  |  |
| 6 | `actor_role` | `varchar(50)` |  |  |  |
| 7 | `payload` | `jsonb` |  |  |  |
| 8 | `ip_address` | `varchar(45)` |  |  |  |
| 9 | `user_agent` | `varchar(255)` |  |  |  |
| 10 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `chk_bdal_action` CHECK  `action IN ( 'create', 'send', 'confirm_receipt', 'reverse', 'delete', 'reject', 'reprice', 'settle', 'settlement_reverse', 'export', 'print' )`

Indexes: `idx_bdal_demand` (branch_demand_id); `idx_bdal_branch` (branch_id); `idx_bdal_actor` (actor_id); `idx_bdal_critical` (branch_demand_id, action) WHERE action IN ('reverse', 'delete', 'reprice', 'settle

#### `branch_demand_customer_payment_settlements` — 5 columns  `09_branch_demand.sql:89`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `payment_id` | `integer` | ND |  | FK → customer_payments(id) ON DELETE CASCADE |
| 3 | `demand_id` | `integer` | ND |  | FK → branch_demands(id) ON DELETE CASCADE |
| 4 | `settled_amount` | `numeric(12,2)` | ND |  |  |
| 5 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_bdcps_demand` (demand_id); `idx_bdcps_payment` (payment_id)

#### `branch_demand_money_transfer_settlements` — 5 columns  `09_branch_demand.sql:101`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `transfer_id` | `integer` | ND |  | FK → money_transfers(id) ON DELETE CASCADE |
| 3 | `demand_id` | `integer` | ND |  | FK → branch_demands(id) ON DELETE CASCADE |
| 4 | `settled_amount` | `numeric(12,2)` | ND |  |  |
| 5 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_bdmts_demand` (demand_id); `idx_bdmts_transfer` (transfer_id)

#### `shadow_demand_comparisons` — 15 columns  `09_branch_demand.sql:113`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `bigint` | ND |  | PK · I |
| 2 | `operation` | `varchar(30)` |  |  |  |
| 3 | `branch_demand_id` | `integer` |  |  |  |
| 4 | `demand_code` | `varchar(100)` |  |  |  |
| 5 | `from_branch_id` | `integer` |  |  |  |
| 6 | `to_branch_id` | `integer` |  |  |  |
| 7 | `diff_status` | `varchar(30)` |  |  |  |
| 8 | `diff_details` | `jsonb` |  |  |  |
| 9 | `laravel_data` | `jsonb` |  |  |  |
| 10 | `legacy_data` | `jsonb` |  |  |  |
| 11 | `shadow_mode` | `varchar(10)` | ND | `'passive'` |  |
| 12 | `compared_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 13 | `compared_by` | `integer` |  |  |  |
| 14 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 15 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_shadow_demand_comparisons_branch_demand_id_index` (branch_demand_id); `idx_shadow_demand_comparisons_diff_status_index` (diff_status); `idx_shadow_demand_comparisons_operation_index` (operation); `idx_shadow_demand_comparisons_from_branch_id_index` (from_branch_id); `idx_shadow_demand_comparisons_to_branch_id_index` (to_branch_id); `idx_shadow_demand_comparisons_compared_at_index` (compared_at); `idx_shadow_demand_comparisons_diff_status_compared_at_index` (diff_status, compared_at)

#### `shadow_cutover_log` — 14 columns  `09_branch_demand.sql:140`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `bigint` | ND |  | PK · I |
| 2 | `check_date` | `date` | ND |  | U |
| 3 | `comparisons_total` | `integer` | ND | `0` |  |
| 4 | `comparisons_match` | `integer` | ND | `0` |  |
| 5 | `comparisons_diff` | `integer` | ND | `0` |  |
| 6 | `comparisons_missing_legacy` | `integer` | ND | `0` |  |
| 7 | `comparisons_error` | `integer` | ND | `0` |  |
| 8 | `is_clean_day` | `boolean` | ND | `false` |  |
| 9 | `consecutive_clean_days` | `integer` | ND | `0` |  |
| 10 | `cutover_ready` | `boolean` | ND | `false` |  |
| 11 | `checked_by` | `bigint` |  |  |  |
| 12 | `checked_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 13 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 14 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `shadow_cutover_log_check_date_unique` UNIQUE (check_date)

### 2.5 Accounting & finance


#### `banks` — 11 columns  `01_auth_and_master.sql:240`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `bank_name` | `varchar(100)` | ND |  |  |
| 3 | `account_number` | `varchar(50)` |  |  |  |
| 4 | `account_holder` | `varchar(100)` |  |  |  |
| 5 | `branch_name` | `varchar(100)` |  |  |  |
| 6 | `balance` | `numeric(18,2)` |  | `0` |  |
| 7 | `updated_at` | `date` |  | `CURRENT_DATE` |  |
| 8 | `is_active` | `boolean` | ND | `true` |  |
| 9 | `ledger_id` | `integer` |  |  |  |
| 10 | `created_by` | `integer` |  |  |  |
| 11 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_banks_ledger` (ledger_id)

#### `bank_ledger_mappings` — 5 columns  `01_auth_and_master.sql:257`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `bank_id` | `integer` | ND |  | U |
| 3 | `ledger_id` | `integer` | ND |  |  |
| 4 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 5 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `(auto)` UNIQUE (bank_id)

Indexes: `idx_blm_ledger` (ledger_id)

#### `ledgers` — 20 columns  `02_accounting.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `ledger_code` | `varchar(20)` | ND |  | U |
| 3 | `ledger_name` | `varchar(100)` | ND |  |  |
| 4 | `parent_id` | `integer` |  | `0` |  |
| 5 | `account_type` | `varchar(20)` | ND |  | CHECK `(account_type IN ('Asset','Liability','Equity','Income','Expense'))` |
| 6 | `ledger_nature` | `varchar(50)` |  |  |  |
| 7 | `is_control_account` | `boolean` | ND | `false` |  |
| 8 | `control_account_type` | `varchar(30)` |  |  |  |
| 9 | `is_active` | `boolean` | ND | `true` |  |
| 10 | `is_system` | `boolean` | ND | `false` |  |
| 11 | `normal_balance` | `varchar(10)` |  | `'debit'` | CHECK `(normal_balance IN ('debit', 'credit'))` |
| 12 | `description` | `text` |  |  |  |
| 13 | `opening_balance` | `numeric(15,2)` |  | `0` |  |
| 14 | `sort_order` | `integer` |  | `0` |  |
| 15 | `created_by` | `integer` |  |  |  |
| 16 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 17 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 18 | `deleted_at` | `timestamp(0)` |  |  |  |
| 19 | `deleted_by` | `integer` |  |  |  |
| 20 | `is_elimination` | `boolean` | ND | `false` |  |

Table constraints: `ledgers_ledger_code_unique` UNIQUE (ledger_code)

Indexes: `idx_ledgers_parent` (parent_id); `idx_ledgers_account_type` (account_type); `idx_ledgers_nature` (ledger_nature); `idx_ledgers_active_by_type` (account_type, ledger_code) WHERE is_active = true; `idx_ledgers_elimination` (is_elimination)

#### `journal_entries` — 16 columns · RLS ENABLE+FORCE  `02_accounting.sql:29`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `entry_no` | `varchar(30)` | ND |  | U |
| 3 | `entry_date` | `date` | ND |  |  |
| 4 | `reference_type` | `varchar(30)` |  |  |  |
| 5 | `reference_id` | `integer` |  |  |  |
| 6 | `branch_id` | `integer` |  |  |  |
| 7 | `description` | `text` |  |  |  |
| 8 | `source` | `varchar(30)` |  | `'manual'` |  |
| 9 | `is_reversed` | `boolean` | ND | `false` |  |
| 10 | `reversal_of_entry_id` | `integer` |  |  |  |
| 11 | `reversed_at` | `timestamp(0)` |  |  |  |
| 12 | `reversed_by` | `integer` |  |  |  |
| 13 | `reverse_reason` | `text` |  |  |  |
| 14 | `created_by` | `integer` |  |  |  |
| 15 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 16 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `journal_entries_entry_no_unique` UNIQUE (entry_no)

Indexes: `idx_je_reference` (reference_type, reference_id); `idx_je_entry_date` (entry_date); `idx_je_branch` (branch_id); `idx_je_reversed` (is_reversed); `idx_je_date_branch` (entry_date, branch_id); `idx_je_active` (entry_date, branch_id, reference_type) WHERE is_reversed = false; `idx_je_reference_covering` (reference_type, reference_id, is_reversed)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_journal_entries`, `trg_notify_journal_entries`

#### `journal_lines` — 10 columns  `02_accounting.sql:53`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `journal_entry_id` | `integer` | ND |  | FK → journal_entries(id) ON DELETE CASCADE |
| 3 | `ledger_id` | `integer` | ND |  |  |
| 4 | `debit` | `numeric(15,2)` | ND | `0` |  |
| 5 | `credit` | `numeric(15,2)` | ND | `0` |  |
| 6 | `entity_type` | `varchar(30)` |  |  |  |
| 7 | `entity_id` | `integer` |  |  |  |
| 8 | `memo` | `text` |  |  |  |
| 9 | `dimension_value_id` | `integer` |  |  | FK → dimension_values(id) ON DELETE SET NULL |
| 10 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `fk_jl_dim_value` FK (dimension_value_id) → `dimension_values`; `jl_balanced_check` CHECK  `debit >= 0 AND credit >= 0`; `jl_not_both_zero_check` CHECK  `debit > 0 OR credit > 0`

Indexes: `idx_jl_journal_entry` (journal_entry_id); `idx_jl_ledger` (ledger_id); `idx_jl_entity` (entity_type, entity_id); `idx_jl_dim_value` (dimension_value_id); `idx_jl_ledger_entry` (ledger_id, journal_entry_id); `idx_jl_entry_covering` (journal_entry_id); `idx_jl_ledger_date_covering` (ledger_id, journal_entry_id)

Triggers: `trg_journal_balanced`, `trg_audit_journal_lines`

#### `journal_posting_logs` — 6 columns · PARTITION BY RANGE (performed_at)  `02_accounting.sql:107`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `journal_entry_id` | `integer` | ND |  | FK → journal_entries(id) ON DELETE CASCADE |
| 3 | `action` | `varchar(20)` | ND |  | CHECK `(action IN ('posted','reversed','edited'))` |
| 4 | `performed_by` | `integer` |  |  |  |
| 5 | `performed_at` | `timestamp(0)` | ND | `CURRENT_TIMESTAMP` | PK |
| 6 | `remarks` | `text` |  |  |  |

Indexes: `idx_jpl_entry` (journal_entry_id); `idx_jpl_performed_at_brin` (performed_at) [brin]; `idx_jpl_performed_at_brin` (performed_at) [brin]

#### `cash_ledger` — 12 columns · RLS ENABLE+FORCE  `02_accounting.sql:273`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 3 | `transaction_date` | `date` | ND |  |  |
| 4 | `transaction_type` | `varchar(30)` | ND |  |  |
| 5 | `reference_type` | `varchar(30)` |  |  |  |
| 6 | `reference_id` | `integer` |  |  |  |
| 7 | `amount` | `numeric(15,2)` |  | `0` |  |
| 8 | `balance` | `numeric(15,2)` |  | `0` |  |
| 9 | `description` | `text` |  |  |  |
| 10 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 11 | `created_by` | `integer` |  |  | FK → users(id) |
| 12 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_cashl_branch_date` (branch_id, transaction_date); `idx_cashl_transaction_date_brin` (transaction_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `accounting_periods` — 8 columns · RLS ENABLE+FORCE  `02_accounting.sql:289`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `branch_id` | `integer` | ND |  | U |
| 3 | `closed_through_date` | `date` | ND |  |  |
| 4 | `closed_by` | `integer` |  |  |  |
| 5 | `closed_at` | `timestamp(0)` |  |  |  |
| 6 | `notes` | `text` |  |  |  |
| 7 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 8 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `uk_accounting_period_branch` UNIQUE (branch_id)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `manual_journals` — 23 columns · RLS ENABLE+FORCE  `02_accounting.sql:301`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `journal_code` | `varchar(30)` | ND |  | U |
| 3 | `journal_date` | `date` | ND |  |  |
| 4 | `branch_id` | `integer` | ND |  |  |
| 5 | `description` | `text` |  |  |  |
| 6 | `total_debit` | `numeric(15,2)` | ND | `0` |  |
| 7 | `total_credit` | `numeric(15,2)` | ND | `0` |  |
| 8 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','submitted','approved','posted','reversed','rejected'))` |
| 9 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 10 | `created_by` | `integer` |  |  |  |
| 11 | `reversed_by` | `integer` |  |  |  |
| 12 | `reversed_at` | `timestamp(0)` |  |  |  |
| 13 | `reverse_reason` | `varchar(500)` |  |  |  |
| 14 | `submitted_by` | `integer` |  |  |  |
| 15 | `submitted_at` | `timestamp(0)` |  |  |  |
| 16 | `approved_by` | `integer` |  |  |  |
| 17 | `approved_at` | `timestamp(0)` |  |  |  |
| 18 | `approval_comments` | `text` |  |  |  |
| 19 | `rejected_by` | `integer` |  |  |  |
| 20 | `rejected_at` | `timestamp(0)` |  |  |  |
| 21 | `deleted_at` | `timestamp(0)` |  |  |  |
| 22 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 23 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `manual_journals_code_unique` UNIQUE (journal_code)

Indexes: `idx_mj_branch_date` (branch_id, journal_date); `idx_mj_journal` (journal_entry_id); `idx_mj_status` (status); `idx_mj_submitted` (branch_id, submitted_at) WHERE status = 'submitted'; `idx_mj_journal_date_brin` (journal_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_manual_journals`

#### `manual_journal_lines` — 11 columns  `02_accounting.sql:338`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `manual_journal_id` | `integer` | ND |  | FK → manual_journals(id) ON DELETE CASCADE |
| 3 | `ledger_id` | `integer` | ND |  |  |
| 4 | `dimension_value_id` | `integer` |  |  | FK → dimension_values(id) ON DELETE SET NULL |
| 5 | `debit` | `numeric(15,2)` | ND | `0` |  |
| 6 | `credit` | `numeric(15,2)` | ND | `0` |  |
| 7 | `description` | `varchar(500)` |  |  |  |
| 8 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','posted'))` |
| 9 | `journal_line_id` | `integer` |  |  |  |
| 10 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 11 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `fk_mjl_dim_value` FK (dimension_value_id) → `dimension_values`; `mjl_debit_non_negative` CHECK  `debit >= 0`; `mjl_credit_non_negative` CHECK  `credit >= 0`; `mjl_not_both_zero` CHECK  `debit > 0 OR credit > 0`

Indexes: `idx_mjl_journal` (manual_journal_id); `idx_mjl_journal_status` (manual_journal_id, status); `idx_mjl_ledger` (ledger_id); `idx_mjl_dim_value` (dimension_value_id)

Triggers: `trg_audit_manual_journal_lines`

#### `other_incomes` — 16 columns · RLS ENABLE+FORCE  `06_payment_and_misc.sql:112`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `income_code` | `varchar(30)` | ND |  | U |
| 3 | `income_date` | `date` | ND |  |  |
| 4 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 5 | `bank_id` | `integer` |  |  | FK → banks(id) |
| 6 | `income_type` | `varchar(50)` |  |  |  |
| 7 | `amount` | `numeric(14,2)` | ND | `0` |  |
| 8 | `description` | `text` |  |  |  |
| 9 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 10 | `is_reversed` | `boolean` | ND | `false` |  |
| 11 | `reversed_at` | `timestamp(0)` |  |  |  |
| 12 | `reversed_by` | `integer` |  |  |  |
| 13 | `reverse_reason` | `text` |  |  |  |
| 14 | `created_by` | `integer` |  |  |  |
| 15 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 16 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `other_incomes_code_unique` UNIQUE (income_code)

Indexes: `idx_oi_journal` (journal_entry_id); `idx_oi_income_date_brin` (income_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_other_incomes`

#### `other_expenses` — 16 columns · RLS ENABLE+FORCE  `06_payment_and_misc.sql:134`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `expense_code` | `varchar(30)` | ND |  | U |
| 3 | `expense_date` | `date` | ND |  |  |
| 4 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 5 | `bank_id` | `integer` |  |  | FK → banks(id) |
| 6 | `expense_type` | `varchar(50)` |  |  |  |
| 7 | `amount` | `numeric(14,2)` | ND | `0` |  |
| 8 | `description` | `text` |  |  |  |
| 9 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 10 | `is_reversed` | `boolean` | ND | `false` |  |
| 11 | `reversed_at` | `timestamp(0)` |  |  |  |
| 12 | `reversed_by` | `integer` |  |  |  |
| 13 | `reverse_reason` | `text` |  |  |  |
| 14 | `created_by` | `integer` |  |  |  |
| 15 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 16 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `other_expenses_code_unique` UNIQUE (expense_code)

Indexes: `idx_oe_journal` (journal_entry_id); `idx_oe_expense_date_brin` (expense_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_other_expenses`

#### `employee_transactions` — 16 columns · RLS ENABLE+FORCE  `06_payment_and_misc.sql:155`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `transaction_code` | `varchar(30)` | ND |  | U |
| 3 | `transaction_date` | `date` | ND |  |  |
| 4 | `employee_id` | `integer` | ND |  | FK → employees(id) |
| 5 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `transaction_type` | `varchar(20)` | ND |  | CHECK `(transaction_type IN ('advance','loan','repayment','salary','deduction','adjustment'))` |
| 7 | `amount` | `numeric(14,2)` | ND | `0` |  |
| 8 | `description` | `text` |  |  |  |
| 9 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 10 | `is_reversed` | `boolean` | ND | `false` |  |
| 11 | `reversed_at` | `timestamp(0)` |  |  |  |
| 12 | `reversed_by` | `integer` |  |  |  |
| 13 | `reverse_reason` | `text` |  |  |  |
| 14 | `created_by` | `integer` |  |  |  |
| 15 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 16 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `employee_transactions_code_unique` UNIQUE (transaction_code)

Indexes: `idx_et_employee` (employee_id); `idx_et_journal` (journal_entry_id); `idx_et_transaction_date_brin` (transaction_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_employee_transactions`

#### `investigation_activators` — 6 columns  `06_payment_and_misc.sql:222`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `user_id` | `integer` | ND |  | U |
| 3 | `label` | `varchar(100)` |  |  |  |
| 4 | `is_active` | `boolean` | ND | `false` |  |
| 5 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 6 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `uk_inv_activator_user` UNIQUE (user_id)

#### `dimensions` — 10 columns  `08_budgeting_and_dimensions.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `name` | `varchar(100)` | ND |  |  |
| 3 | `type` | `varchar(30)` | ND |  | CHECK `(type IN ('cost_center','profit_center','department','project','location'))` |
| 4 | `code` | `varchar(20)` | ND |  |  |
| 5 | `description` | `text` |  |  |  |
| 6 | `is_active` | `boolean` | ND | `true` |  |
| 7 | `created_by` | `integer` |  |  |  |
| 8 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 9 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 10 | `deleted_at` | `timestamp(0)` |  |  |  |

Indexes: `uq_dim_code_active` UNIQUE (code) WHERE deleted_at IS NULL; `idx_dim_type` (type); `idx_dim_active` (is_active) WHERE deleted_at IS NULL

#### `dimension_values` — 10 columns · RLS ENABLE+FORCE  `08_budgeting_and_dimensions.sql:43`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `dimension_id` | `integer` | ND |  | FK → dimensions(id) ON DELETE CASCADE |
| 3 | `code` | `varchar(30)` | ND |  |  |
| 4 | `name` | `varchar(150)` | ND |  |  |
| 5 | `branch_id` | `integer` |  |  |  |
| 6 | `is_active` | `boolean` | ND | `true` |  |
| 7 | `created_by` | `integer` |  |  |  |
| 8 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 9 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 10 | `deleted_at` | `timestamp(0)` |  |  |  |

Indexes: `uq_dv_dim_code_active` UNIQUE (dimension_id, code) WHERE deleted_at IS NULL; `idx_dv_dimension` (dimension_id); `idx_dv_branch` (branch_id) WHERE branch_id IS NOT NULL

RLS policies: 1× ALL

#### `budgets` — 16 columns · RLS ENABLE+FORCE  `08_budgeting_and_dimensions.sql:93`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `name` | `varchar(150)` | ND |  |  |
| 3 | `fiscal_year` | `varchar(9)` | ND |  |  |
| 4 | `branch_id` | `integer` |  |  |  |
| 5 | `period_type` | `varchar(10)` | ND | `'monthly'` | CHECK `(period_type IN ('monthly','quarterly','yearly'))` |
| 6 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','active','cancelled'))` |
| 7 | `total_amount` | `numeric(15,2)` | ND | `0` |  |
| 8 | `approved_by` | `integer` |  |  |  |
| 9 | `approved_at` | `timestamp(0)` |  |  |  |
| 10 | `cancelled_by` | `integer` |  |  |  |
| 11 | `cancelled_at` | `timestamp(0)` |  |  |  |
| 12 | `cancel_reason` | `text` |  |  |  |
| 13 | `created_by` | `integer` |  |  |  |
| 14 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 15 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 16 | `deleted_at` | `timestamp(0)` |  |  |  |

Indexes: `idx_budget_fiscal_year` (fiscal_year); `idx_budget_branch` (branch_id) WHERE branch_id IS NOT NULL; `idx_budget_status` (status) WHERE deleted_at IS NULL

RLS policies: 1× ALL

#### `budget_lines` — 7 columns  `08_budgeting_and_dimensions.sql:119`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `budget_id` | `integer` | ND |  | FK → budgets(id) ON DELETE CASCADE |
| 3 | `ledger_id` | `integer` | ND |  |  |
| 4 | `period` | `smallint` | ND |  | CHECK `(period BETWEEN 1 AND 12)` |
| 5 | `amount` | `numeric(15,2)` | ND | `0` |  |
| 6 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 7 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `uq_bl_budget_ledger_period` UNIQUE (budget_id, ledger_id, period)

Indexes: `idx_bl_budget` (budget_id); `idx_bl_ledger` (ledger_id)

#### `companies` — 18 columns  `08_consolidation.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `bigint` | ND |  | PK · I |
| 2 | `company_code` | `varchar(20)` | ND |  | U |
| 3 | `company_name` | `varchar(100)` | ND |  |  |
| 4 | `legal_name` | `varchar(150)` |  |  |  |
| 5 | `tax_id` | `varchar(50)` |  |  |  |
| 6 | `registration_no` | `varchar(50)` |  |  |  |
| 7 | `address` | `text` |  |  |  |
| 8 | `phone` | `varchar(30)` |  |  |  |
| 9 | `email` | `varchar(100)` |  |  |  |
| 10 | `currency` | `varchar(3)` | ND | `'BDT'` |  |
| 11 | `is_consolidation_parent` | `boolean` | ND | `false` |  |
| 12 | `ownership_pct` | `numeric(5,2)` | ND | `100.00` |  |
| 13 | `status` | `varchar(20)` | ND | `'active'` | CHECK `(status IN ('active','inactive','dormant'))` |
| 14 | `description` | `text` |  |  |  |
| 15 | `created_by` | `bigint` |  |  |  |
| 16 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 17 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 18 | `deleted_at` | `timestamp(0)` |  |  |  |

Table constraints: `companies_company_code_unique` UNIQUE (company_code)

Indexes: `idx_co_status_parent` (status, is_consolidation_parent); `idx_companies_company_code_index` (company_code)

#### `consolidation_runs` — 19 columns  `08_consolidation.sql:59`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `bigint` | ND |  | PK · I |
| 2 | `run_code` | `varchar(30)` | ND |  | U |
| 3 | `name` | `varchar(100)` | ND |  |  |
| 4 | `period_from` | `date` | ND |  |  |
| 5 | `period_to` | `date` | ND |  |  |
| 6 | `status` | `varchar(20)` | ND | `'draft'` | CHECK `(status IN ('draft','posted','reversed'))` |
| 7 | `fiscal_year_id` | `bigint` |  |  |  |
| 8 | `company_ids` | `jsonb` |  |  |  |
| 9 | `elimination_summary` | `jsonb` |  |  |  |
| 10 | `notes` | `text` |  |  |  |
| 11 | `created_by` | `bigint` | ND |  |  |
| 12 | `posted_by` | `bigint` |  |  |  |
| 13 | `posted_at` | `timestamp(0)` |  |  |  |
| 14 | `reversed_by` | `bigint` |  |  |  |
| 15 | `reversed_at` | `timestamp(0)` |  |  |  |
| 16 | `reverse_reason` | `text` |  |  |  |
| 17 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 18 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 19 | `deleted_at` | `timestamp(0)` |  |  |  |

Table constraints: `consolidation_runs_run_code_unique` UNIQUE (run_code)

Indexes: `idx_cr_status_period` (status, period_from, period_to); `idx_consolidation_runs_period_from_index` (period_from); `idx_consolidation_runs_period_to_index` (period_to); `idx_consolidation_runs_fiscal_year_id_index` (fiscal_year_id)

#### `elimination_rules` — 15 columns  `08_consolidation.sql:88`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `bigint` | ND |  | PK · I |
| 2 | `rule_code` | `varchar(30)` | ND |  | U |
| 3 | `rule_name` | `varchar(100)` | ND |  |  |
| 4 | `rule_type` | `varchar(30)` | ND | `'balance'` | CHECK `(rule_type IN ('balance','revenue','investment','dividend','custom'))` |
| 5 | `description` | `varchar(255)` |  |  |  |
| 6 | `debit_ledger_id` | `bigint` | ND |  | FK → ledgers(id) ON DELETE RESTRICT |
| 7 | `credit_ledger_id` | `bigint` | ND |  | FK → ledgers(id) ON DELETE RESTRICT |
| 8 | `elimination_debit_ledger_id` | `bigint` |  |  | FK → ledgers(id) |
| 9 | `elimination_credit_ledger_id` | `bigint` |  |  | FK → ledgers(id) |
| 10 | `is_active` | `boolean` | ND | `true` |  |
| 11 | `sort_order` | `integer` | ND | `0` |  |
| 12 | `created_by` | `bigint` |  |  |  |
| 13 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 14 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 15 | `deleted_at` | `timestamp(0)` |  |  |  |

Table constraints: `elimination_rules_rule_code_unique` UNIQUE (rule_code)

Indexes: `idx_er_type_active` (rule_type, is_active); `idx_elimination_rules_is_active_index` (is_active)

#### `elimination_entries` — 12 columns  `08_consolidation.sql:111`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `bigint` | ND |  | PK · I |
| 2 | `consolidation_run_id` | `bigint` | ND |  | FK → consolidation_runs(id) ON DELETE CASCADE |
| 3 | `elimination_rule_id` | `bigint` | ND |  | FK → elimination_rules(id) ON DELETE RESTRICT |
| 4 | `journal_entry_id` | `bigint` |  |  | FK → journal_entries(id) |
| 5 | `from_branch_id` | `bigint` |  |  | FK → branches(id) |
| 6 | `to_branch_id` | `bigint` |  |  | FK → branches(id) |
| 7 | `debit_ledger_id` | `bigint` | ND |  | FK → ledgers(id) ON DELETE RESTRICT |
| 8 | `credit_ledger_id` | `bigint` | ND |  | FK → ledgers(id) ON DELETE RESTRICT |
| 9 | `elimination_amount` | `numeric(15,2)` | ND | `0` |  |
| 10 | `description` | `text` |  |  |  |
| 11 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 12 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_ee_run_rule` (consolidation_run_id, elimination_rule_id); `idx_elimination_entries_journal_entry_id_index` (journal_entry_id); `idx_ee_branch_pair` (from_branch_id, to_branch_id)

### 2.6 Approvals


#### `approval_workflows` — 11 columns  `11_approval_workflow.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `name` | `varchar(100)` | ND |  |  |
| 3 | `entity_type` | `varchar(50)` | ND |  |  |
| 4 | `min_amount` | `numeric(15,2)` | ND | `0` |  |
| 5 | `is_active` | `boolean` | ND | `true` |  |
| 6 | `requires_approval_levels` | `integer` | ND | `1` |  |
| 7 | `branch_id` | `integer` |  |  | FK → branches(id) ON DELETE CASCADE |
| 8 | `description` | `text` |  |  |  |
| 9 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 10 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 11 | `deleted_at` | `timestamp(0)` |  |  |  |

Table constraints: `uq_workflow_entity_branch` UNIQUE (entity_type, branch_id, deleted_at)

Indexes: `idx_aw_entity_active` (entity_type, is_active)

Triggers: `trg_audit_approval_workflows`

#### `approval_steps` — 8 columns  `11_approval_workflow.sql:37`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `approval_workflow_id` | `integer` | ND |  | FK → approval_workflows(id) ON DELETE CASCADE |
| 3 | `level` | `integer` | ND |  |  |
| 4 | `role` | `varchar(50)` | ND |  |  |
| 5 | `is_parallel` | `boolean` | ND | `false` |  |
| 6 | `description` | `text` |  |  |  |
| 7 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 8 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `uq_step_workflow_level` UNIQUE (approval_workflow_id, level)

Triggers: `trg_audit_approval_steps`

#### `approval_requests` — 15 columns  `11_approval_workflow.sql:55`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `entity_type` | `varchar(50)` | ND |  |  |
| 3 | `entity_id` | `integer` | ND |  |  |
| 4 | `approval_workflow_id` | `integer` | ND |  | FK → approval_workflows(id) ON DELETE CASCADE |
| 5 | `current_level` | `integer` | ND | `1` |  |
| 6 | `status` | `varchar(20)` | ND | `'pending'` | CHECK `(status IN ('pending','approved','rejected','cancelled'))` |
| 7 | `requested_by` | `integer` | ND |  |  |
| 8 | `requested_at` | `timestamp(0)` | ND | `CURRENT_TIMESTAMP` |  |
| 9 | `approved_by` | `integer` |  |  |  |
| 10 | `approved_at` | `timestamp(0)` |  |  |  |
| 11 | `rejected_by` | `integer` |  |  |  |
| 12 | `rejected_at` | `timestamp(0)` |  |  |  |
| 13 | `rejection_reason` | `text` |  |  |  |
| 14 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 15 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_ar_entity` (entity_type, entity_id); `idx_ar_status_level` (status, current_level); `idx_ar_requested_by` (requested_by); `idx_ar_manual_journal_pending` (entity_id, current_level) WHERE entity_type = 'manual_journal' AND status = 'pendi; `idx_ar_stock_adjustment_pending` (entity_id, current_level) WHERE entity_type = 'stock_adjustment' AND status = 'pen; `idx_ar_damage_invoice_pending` (entity_id, current_level) WHERE entity_type = 'damage_invoice' AND status = 'pendi; `idx_ar_purchase_order_pending` (entity_id, current_level) WHERE entity_type = 'purchase_order' AND status = 'pendi; `idx_ar_stock_take_session_pending` (entity_id, current_level) WHERE entity_type = 'stock_take_session' AND status = 'p

Triggers: `trg_audit_approval_requests`

#### `approval_actions` — 8 columns  `11_approval_workflow.sql:96`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `approval_request_id` | `integer` | ND |  | FK → approval_requests(id) ON DELETE CASCADE |
| 3 | `level` | `integer` | ND |  |  |
| 4 | `action` | `varchar(20)` | ND |  |  |
| 5 | `acted_by` | `integer` | ND |  |  |
| 6 | `acted_at` | `timestamp(0)` | ND | `CURRENT_TIMESTAMP` |  |
| 7 | `comments` | `text` |  |  |  |
| 8 | `role_at_time` | `varchar(50)` |  |  |  |

Indexes: `idx_aa_request_level` (approval_request_id, level); `idx_aa_acted_by` (acted_by)

Triggers: `trg_audit_approval_actions`

### 2.7 Organization / master


#### `branches` — 12 columns  `01_auth_and_master.sql:1`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `branch_code` | `varchar(20)` | ND |  | U |
| 3 | `branch_name` | `varchar(100)` | ND |  |  |
| 4 | `address` | `text` |  |  |  |
| 5 | `phone` | `varchar(30)` |  |  |  |
| 6 | `email` | `varchar(100)` |  |  |  |
| 7 | `is_active` | `boolean` | ND | `true` |  |
| 8 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 9 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 10 | `deleted_at` | `timestamp(0)` |  |  |  |
| 11 | `deleted_by` | `integer` |  |  |  |
| 12 | `company_id` | `bigint` |  |  |  |

Table constraints: `branches_branch_code_unique` UNIQUE (branch_code)

Indexes: `idx_branches_company` (company_id)

#### `employees` — 16 columns · RLS ENABLE+FORCE  `01_auth_and_master.sql:33`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `employee_code` | `varchar(30)` | ND |  | U |
| 3 | `name` | `varchar(100)` | ND |  |  |
| 4 | `role` | `varchar(30)` | ND |  | CHECK `(role IN ('admin','salesman','warehouse_manager','dispatcher','accountant','hr','manager','other','superadmin'))` |
| 5 | `branch_id` | `integer` | ND |  | FK → branches(id) |
| 6 | `phone` | `varchar(30)` |  |  |  |
| 7 | `email` | `varchar(100)` |  |  |  |
| 8 | `photo` | `varchar(255)` |  |  |  |
| 9 | `address` | `text` |  |  |  |
| 10 | `salary` | `numeric(12,2)` |  | `0` |  |
| 11 | `joining_date` | `date` |  |  |  |
| 12 | `is_active` | `boolean` | ND | `true` |  |
| 13 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 14 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 15 | `deleted_at` | `timestamp(0)` |  |  |  |
| 16 | `deleted_by` | `integer` |  |  |  |

Table constraints: `employees_employee_code_unique` UNIQUE (employee_code)

Indexes: `idx_employees_branch` (branch_id)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `users` — 15 columns  `01_auth_and_master.sql:54`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `employee_id` | `integer` | ND |  | FK → employees(id) · U |
| 3 | `username` | `varchar(50)` | ND |  | U |
| 4 | `password_hash` | `varchar(255)` | ND |  |  |
| 5 | `is_active` | `boolean` | ND | `true` |  |
| 6 | `last_login` | `timestamp(0)` |  |  |  |
| 7 | `last_login_ip` | `varchar(45)` |  |  |  |
| 8 | `failed_login_count` | `integer` | ND | `0` |  |
| 9 | `locked_until` | `timestamp(0)` |  |  |  |
| 10 | `credential_version` | `integer` | ND | `1` |  |
| 11 | `created_by` | `integer` |  |  |  |
| 12 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 13 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 14 | `deleted_at` | `timestamp(0)` |  |  |  |
| 15 | `deleted_by` | `integer` |  |  |  |

Table constraints: `users_username_unique` UNIQUE (username); `users_employee_id_unique` UNIQUE (employee_id)

Indexes: `idx_users_employee` (employee_id)

#### `menus` — 10 columns  `01_auth_and_master.sql:76`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `parent_id` | `integer` |  | `0` |  |
| 3 | `menu_label` | `varchar(100)` | ND |  |  |
| 4 | `controller` | `varchar(100)` |  |  |  |
| 5 | `action` | `varchar(50)` |  |  |  |
| 6 | `icon` | `varchar(50)` |  |  |  |
| 7 | `sort_order` | `integer` |  | `0` |  |
| 8 | `is_active` | `boolean` | ND | `true` |  |
| 9 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 10 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `idx_menus_parent` (parent_id); `idx_menus_sort` (sort_order)

#### `user_menu_permissions` — 7 columns  `01_auth_and_master.sql:91`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `user_id` | `integer` | ND |  | FK → users(id) ON DELETE CASCADE |
| 3 | `menu_id` | `integer` | ND |  | FK → menus(id) ON DELETE CASCADE |
| 4 | `can_view` | `boolean` | ND | `false` |  |
| 5 | `can_edit` | `boolean` | ND | `false` |  |
| 6 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |
| 7 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `user_menu_unique` UNIQUE (user_id, menu_id)

Indexes: `idx_ump_user` (user_id); `idx_ump_menu` (menu_id)

#### `document_sequences` — 6 columns · RLS ENABLE+FORCE  `02_accounting.sql:142`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `doc_type` | `varchar(30)` | ND |  |  |
| 3 | `branch_id` | `integer` | ND | `0` |  |
| 4 | `period_key` | `varchar(10)` | ND | `''` |  |
| 5 | `last_number` | `integer` | ND | `0` |  |
| 6 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `uk_doc_sequence` UNIQUE (doc_type, branch_id, period_key)

Indexes: `idx_doc_seq_covering` (doc_type, branch_id, period_key)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× ALL

#### `employee_ledger` — 17 columns · RLS ENABLE+FORCE  `02_accounting.sql:200`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `employee_id` | `integer` | ND |  | FK → employees(id) ON DELETE CASCADE |
| 3 | `branch_id` | `integer` |  |  |  |
| 4 | `transaction_date` | `date` | ND |  |  |
| 5 | `transaction_type` | `varchar(30)` | ND |  | CHECK `(transaction_type IN ('advance','loan','repayment','salary','deduction','adjustment'))` |
| 6 | `reference_type` | `varchar(30)` |  |  |  |
| 7 | `reference_id` | `integer` |  |  |  |
| 8 | `debit` | `numeric(14,2)` |  | `0` |  |
| 9 | `credit` | `numeric(14,2)` |  | `0` |  |
| 10 | `balance` | `numeric(14,2)` |  | `0` |  |
| 11 | `description` | `text` |  |  |  |
| 12 | `journal_entry_id` | `integer` |  |  | FK → journal_entries(id) |
| 13 | `created_by` | `integer` |  |  |  |
| 14 | `is_reversed` | `boolean` | ND | `false` |  |
| 15 | `reversed_at` | `timestamp(0)` |  |  |  |
| 16 | `reversed_by` | `integer` |  |  |  |
| 17 | `created_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

Table constraints: `fk_el_employee` FK (employee_id) → `employees`

Indexes: `idx_el_employee_date` (employee_id, transaction_date); `idx_el_transaction_date_brin` (transaction_date) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `schema_migrations` — 2 columns  `02_accounting.sql:519`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `filename` | `varchar(255)` | ND |  | PK |
| 2 | `applied_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

#### `notifications` — 8 columns · RLS ENABLE+FORCE  `06_payment_and_misc.sql:195`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `uuid` | ND |  | PK |
| 2 | `notifiable_id` | `bigint` | ND |  |  |
| 3 | `notifiable_type` | `varchar(255)` | ND |  |  |
| 4 | `type` | `varchar(255)` | ND |  |  |
| 5 | `data` | `jsonb` | ND |  |  |
| 6 | `read_at` | `timestamp(0) WITHOUT TIME ZONE` |  |  |  |
| 7 | `created_at` | `timestamp(0) WITHOUT TIME ZONE` |  |  |  |
| 8 | `updated_at` | `timestamp(0) WITHOUT TIME ZONE` |  |  |  |

Indexes: `notifications_notifiable_type_notifiable_id_index` (notifiable_type, notifiable_id); `idx_notif_is_read` (read_at) WHERE read_at IS NULL; `idx_notif_created_at_brin` (created_at) [brin]

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

#### `login_rate_limits` — 4 columns  `06_payment_and_misc.sql:235`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `bucket_key` | `varchar(255)` | ND |  | PK |
| 2 | `attempt_count` | `integer` | ND | `0` |  |
| 3 | `reset_at` | `timestamp(0)` | ND |  |  |
| 4 | `updated_at` | `timestamp(0)` |  | `CURRENT_TIMESTAMP` |  |

#### `user_audit_log` — 10 columns · PARTITION BY RANGE (created_at)  `06_payment_and_misc.sql:243`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `user_id` | `integer` |  |  |  |
| 3 | `action` | `varchar(50)` | ND |  |  |
| 4 | `target_user_id` | `integer` |  |  |  |
| 5 | `branch_id` | `integer` |  |  |  |
| 6 | `record_id` | `integer` |  |  |  |
| 7 | `details` | `jsonb` |  |  |  |
| 8 | `ip_address` | `varchar(45)` |  |  |  |
| 9 | `user_agent` | `text` |  |  |  |
| 10 | `created_at` | `timestamp(0)` | ND | `CURRENT_TIMESTAMP` | PK |

Indexes: `idx_ual_user` (user_id); `idx_ual_action` (action); `idx_ual_created_at_brin` (created_at) [brin]; `idx_ual_created_at_brin` (created_at) [brin]

#### `notification_rules` — 11 columns · RLS ENABLE+FORCE  `06_payment_and_misc.sql:285`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `name` | `varchar(255)` | ND |  |  |
| 3 | `event` | `varchar(255)` | ND |  |  |
| 4 | `channel` | `varchar(255)` | ND | `'database'` |  |
| 5 | `is_active` | `boolean` | ND | `true` |  |
| 6 | `times_fired` | `integer` | ND | `0` |  |
| 7 | `description` | `text` |  |  |  |
| 8 | `created_by` | `bigint` |  |  |  |
| 9 | `created_at` | `timestamp(0) WITHOUT TIME ZONE` |  |  |  |
| 10 | `updated_at` | `timestamp(0) WITHOUT TIME ZONE` |  |  |  |
| 11 | `deleted_at` | `timestamp(0) WITHOUT TIME ZONE` |  |  |  |

Indexes: `notification_rules_event_index` (event); `notification_rules_is_active_index` (is_active)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_notification_rules`

#### `notification_rule_recipients` — 6 columns · RLS ENABLE+FORCE  `06_payment_and_misc.sql:318`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `integer` | ND |  | PK · I |
| 2 | `notification_rule_id` | `bigint` | ND |  | FK → notification_rules(id) ON DELETE CASCADE |
| 3 | `recipient_type` | `varchar(255)` | ND |  |  |
| 4 | `recipient_user_id` | `integer` |  |  |  |
| 5 | `created_at` | `timestamp(0) WITHOUT TIME ZONE` |  |  |  |
| 6 | `updated_at` | `timestamp(0) WITHOUT TIME ZONE` |  |  |  |

Indexes: `notification_rule_recipients_notification_rule_id_recipient_type_index` (notification_rule_id, recipient_type); `notification_rule_recipients_recipient_type_index` (recipient_type)

RLS policies: 1× SELECT, 1× INSERT, 1× UPDATE, 1× DELETE, 1× ALL

Triggers: `trg_audit_notification_rule_recipients`

#### `system_policies` — 15 columns  `06_payment_and_misc.sql:345`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `bigint (serial)` | ND |  | PK |
| 2 | `mode` | `VARCHAR(30)` | ND | `'NORMAL'` |  |
| 3 | `is_active` | `BOOLEAN` | ND | `FALSE` |  |
| 4 | `activated_by` | `BIGINT` |  |  |  |
| 5 | `activated_at` | `TIMESTAMP(0) WITHOUT TIME ZONE` |  |  |  |
| 6 | `deactivated_by` | `BIGINT` |  |  |  |
| 7 | `deactivated_at` | `TIMESTAMP(0) WITHOUT TIME ZONE` |  |  |  |
| 8 | `reason` | `TEXT` |  |  |  |
| 9 | `expires_at` | `TIMESTAMP(0) WITHOUT TIME ZONE` |  |  |  |
| 10 | `metadata` | `JSONB` |  |  |  |
| 11 | `activation_source` | `VARCHAR(30)` | ND | `'admin_panel'` |  |
| 12 | `ip_address` | `VARCHAR(45)` |  |  |  |
| 13 | `user_agent` | `VARCHAR(255)` |  |  |  |
| 14 | `created_at` | `TIMESTAMP(0) WITHOUT TIME ZONE` |  | `CURRENT_TIMESTAMP` |  |
| 15 | `updated_at` | `TIMESTAMP(0) WITHOUT TIME ZONE` |  | `CURRENT_TIMESTAMP` |  |

Indexes: `system_policies_mode_index` (mode); `system_policies_is_active_index` (is_active); `system_policies_one_active` UNIQUE (is_active) WHERE is_active = true

Triggers: `trg_audit_system_policies`, `trg_notify_system_policies`

#### `export_audit_log` — 10 columns  `06_payment_and_misc.sql:418`

| # | Column | Type | Null | Default | Notes |
|---|---|---|---|---|---|
| 1 | `id` | `bigint (serial)` | ND |  | PK |
| 2 | `user_id` | `BIGINT` | ND |  | FK → users(id) ON DELETE CASCADE |
| 3 | `route` | `VARCHAR(255)` | ND |  |  |
| 4 | `module` | `VARCHAR(100)` | ND |  |  |
| 5 | `filters_json` | `JSONB` |  |  |  |
| 6 | `row_count` | `INTEGER` |  |  |  |
| 7 | `byte_size` | `BIGINT` |  |  |  |
| 8 | `ip_address` | `INET` |  |  |  |
| 9 | `user_agent` | `TEXT` |  |  |  |
| 10 | `exported_at` | `TIMESTAMPTZ` | ND | `now()` |  |

Indexes: `idx_export_audit_log_user` (user_id, exported_at DESC); `idx_export_audit_log_module` (module, exported_at DESC)
