# Eloquent Relationships — Repository (Session 1.2, part A)

| | |
|---|---|
| **Source** | `laravel/app/Models/**/*.php` at commit `d92b5cf` |
| **Method** | `scripts/extract_eloquent.py` — static parse of `$this->belongsTo/hasMany/…` calls |
| **Coverage** | 97 model classes; 360 relation methods parsed (grep cross-check: 290 `belongsTo`, 66 `hasMany`, 4 `hasOne`, 2 `belongsToMany` — 2 `belongsTo` not captured by the parser) |
| **Evidence level** | **[Verified: repository]** |

## 1. Models

| Model | Table | PK | Traits (selected) | Global scope | Relations |
|---|---|---|---|---|---|
| `ApprovalAction` | `approval_actions` | id | — | — | 2 |
| `ApprovalRequest` | `approval_requests` | id | — | — | 5 |
| `ApprovalStep` | `approval_steps` | id | — | — | 1 |
| `ApprovalWorkflow` | `approval_workflows` | id | SoftDeletes | — | 2 |
| `AssetDepreciationSchedule` | `asset_depreciation_schedules` | id | — | — | 2 |
| `AssetDisposal` | `asset_disposals` | id | — | — | 5 |
| `BankLedgerMapping` | `bank_ledger_mappings` | id | — | — | 2 |
| `BankReconciliationItem` | `bank_reconciliation_items` | id | — | — | 5 |
| `BankReconciliation` | `bank_reconciliations` | id | SoftDeletes | — | 7 |
| `BankStatementLine` | `bank_statement_lines` | id | — | — | 2 |
| `Bank` | `banks` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 3 |
| `BranchDemandCustomerPaymentSettlement` | `branch_demand_customer_payment_settlements` | id | — | — | 2 |
| `BranchDemandItem` | `branch_demand_items` | id | BelongsToFiscalYear | — | 4 |
| `BranchDemandMoneyTransferSettlement` | `branch_demand_money_transfer_settlements` | id | — | — | 2 |
| `BranchDemandRepricing` | `branch_demand_repricing` | id | BelongsToFiscalYear | — | 5 |
| `BranchDemand` | `branch_demands` | id | AuditableMasterData, BelongsToFiscalYear | — | 12 |
| `Branch` | `branches` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 4 |
| `BudgetLine` | `budget_lines` | id | — | — | 2 |
| `Budget` | `budgets` | id | SoftDeletes | BranchScope | 4 |
| `CommissionEntry` | `commission_entries` | id | AuditableMasterData, HasFactory, SoftDeletes | BranchScope | 8 |
| `CommissionRuleProductGroup` | `commission_rule_product_groups` | id | — | — | 2 |
| `CommissionRuleTarget` | `commission_rule_targets` | id | — | — | 1 |
| `CommissionRuleTier` | `commission_rule_tiers` | id | — | — | 1 |
| `CommissionRule` | `commission_rules` | id | AuditableMasterData, HasFactory, SoftDeletes | BranchScope | 6 |
| `Company` | `companies` | id | SoftDeletes | — | 2 |
| `ConsolidationRun` | `consolidation_runs` | id | SoftDeletes | — | 5 |
| `CustomerLedger` | `customer_ledger` | id | BelongsToFiscalYear | — | 3 |
| `CustomerPayment` | `customer_payments` | id | ApplySystemPolicyScope, AuditableMasterData, BelongsToFiscalYear, SoftDeletes | BranchScope | 7 |
| `Customer` | `customers` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 6 |
| `DamageAttachment` | `damage_attachments` | id | — | — | 2 |
| `DamageInvoiceItem` | `damage_invoice_items` | id | BelongsToFiscalYear | — | 2 |
| `DamageInvoice` | `damage_invoices` | id | AuditableMasterData, BelongsToFiscalYear, SoftDeletes | — | 13 |
| `DamageReason` | `damage_reasons` | id | SoftDeletes | — | 0 |
| `DatabaseBackup` | `database_backups` | id | — | — | 2 |
| `DimensionValue` | `dimension_values` | id | SoftDeletes | DimensionValueBranchScope | 3 |
| `Dimension` | `dimensions` | id | SoftDeletes | — | 2 |
| `EliminationEntry` | `elimination_entries` | id | SoftDeletes | — | 7 |
| `EliminationRule` | `elimination_rules` | id | SoftDeletes | — | 6 |
| `EmployeeLedger` | `employee_ledger` | id | — | — | 3 |
| `EmployeeTransaction` | `employee_transactions` | id | AuditableMasterData, BelongsToFiscalYear | BranchScope | 6 |
| `Employee` | `employees` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 6 |
| `ExportAuditLog` | `export_audit_log` | id | — | — | 1 |
| `FiscalPeriod` | `fiscal_periods` | id | — | — | 3 |
| `FiscalYear` | `fiscal_years` | id | SoftDeletes | BranchScope | 5 |
| `FixedAsset` | `fixed_assets` | id | SoftDeletes | BranchScope | 7 |
| `InvoicePaymentAllocation` | `invoice_payment_allocations` | id | — | — | 2 |
| `JournalEntry` | `journal_entries` | id | BelongsToFiscalYear | — | 1 |
| `JournalLine` | `journal_lines` | id | BelongsToFiscalYear | — | 4 |
| `Ledger` | `ledgers` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 3 |
| `ManualJournalLine` | `manual_journal_lines` | id | — | — | 4 |
| `ManualJournal` | `manual_journals` | id | BelongsToFiscalYear, SoftDeletes | BranchScope | 4 |
| `Menu` | `menus` | id | — | — | 3 |
| `MoneyTransfer` | `money_transfers` | id | AuditableMasterData, BelongsToFiscalYear | MoneyTransferBranchScope | 6 |
| `NotificationRuleRecipient` | `notification_rule_recipients` | id | — | — | 2 |
| `NotificationRule` | `notification_rules` | id | SoftDeletes | — | 2 |
| `OtherExpense` | `other_expenses` | id | AuditableMasterData, BelongsToFiscalYear | BranchScope | 3 |
| `OtherIncome` | `other_incomes` | id | AuditableMasterData, BelongsToFiscalYear | BranchScope | 3 |
| `PeriodCloseLog` | `period_close_log` | id | — | — | 4 |
| `ProductCategory` | `product_categories` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 1 |
| `ProductGroup` | `product_groups` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 1 |
| `ProductPriceHistory` | `product_price_history` | id | — | — | 1 |
| `ProductUomConversion` | `product_uom_conversions` | id | — | — | 3 |
| `Product` | `products` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 5 |
| `PurchaseOrderItem` | `purchase_order_items` | id | BelongsToFiscalYear | — | 2 |
| `PurchaseOrder` | `purchase_orders` | id | AuditableMasterData, BelongsToFiscalYear, SoftDeletes | BranchScope | 5 |
| `PurchaseReceiveItem` | `purchase_receive_items` | id | BelongsToFiscalYear | — | 3 |
| `PurchaseReceive` | `purchase_receives` | id | ApplySystemPolicyScope, AuditableMasterData, BelongsToFiscalYear, SoftDeletes | BranchScope | 6 |
| `PurchaseReturnItem` | `purchase_return_items` | id | BelongsToFiscalYear | — | 3 |
| `PurchaseReturn` | `purchase_returns` | id | ApplySystemPolicyScope, AuditableMasterData, BelongsToFiscalYear, SoftDeletes | BranchScope | 7 |
| `RoleMenuPermission` | `role_menu_permissions` | id | — | — | 1 |
| `SalesChallanItem` | `sales_challan_items` | id | BelongsToFiscalYear | — | 3 |
| `SalesChallan` | `sales_challans` | id | AuditableMasterData, BelongsToFiscalYear, SoftDeletes | BranchScope | 5 |
| `SalesDraftCart` | `sales_draft_carts` | id | — | — | 3 |
| `SalesInvoiceDispatch` | `sales_invoice_dispatches` | id | — | — | 2 |
| `SalesInvoiceItem` | `sales_invoice_items` | id | BelongsToFiscalYear | — | 3 |
| `SalesInvoice` | `sales_invoices` | id | ApplySystemPolicyScope, AuditableMasterData, BelongsToFiscalYear, HasFactory, SoftDeletes | BranchScope | 10 |
| `SalesReturnItem` | `sales_return_items` | id | BelongsToFiscalYear | — | 4 |
| `SalesReturn` | `sales_returns` | id | ApplySystemPolicyScope, AuditableMasterData, BelongsToFiscalYear, SoftDeletes | BranchScope | 6 |
| `StockAdjustmentAuditLog` | `stock_adjustment_audit_log` | id | — | — | 3 |
| `StockAdjustmentItem` | `stock_adjustment_items` | id | BelongsToFiscalYear | — | 4 |
| `StockAdjustment` | `stock_adjustments` | id | AuditableMasterData, BelongsToFiscalYear, SoftDeletes | — | 9 |
| `StockTakeAuditLog` | `stock_take_audit_log` | id | — | — | 3 |
| `StockTakeItem` | `stock_take_items` | id | HasFactory | — | 3 |
| `StockTakeSession` | `stock_take_sessions` | id | AuditableMasterData, BelongsToFiscalYear, HasFactory, SoftDeletes | — | 4 |
| `StockTakeWarehouse` | `stock_take_warehouses` | id | BelongsToFiscalYear, HasFactory | — | 3 |
| `StockTransaction` | `stock_transactions` | id | BelongsToFiscalYear | — | 3 |
| `SupplierLedger` | `supplier_ledger` | id | BelongsToFiscalYear | — | 3 |
| `SupplierPaymentSettlement` | `supplier_payment_settlements` | id | — | — | 2 |
| `SupplierPayment` | `supplier_payments` | id | ApplySystemPolicyScope, AuditableMasterData, BelongsToFiscalYear, SoftDeletes | BranchScope | 7 |
| `Supplier` | `suppliers` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 1 |
| `SystemPolicy` | `system_policies` | id | — | — | 2 |
| `UnitOfMeasure` | `units_of_measure` | id | — | — | 2 |
| `UserMenuPermission` | `user_menu_permissions` | id | — | — | 2 |
| `WarehouseStock` | `warehouse_stock` | null | — | — | 2 |
| `WarehouseTransferItem` | `warehouse_transfer_items` | id | BelongsToFiscalYear | — | 2 |
| `WarehouseTransfer` | `warehouse_transfers` | id | AuditableMasterData, BelongsToFiscalYear, SoftDeletes | WarehouseTransferBranchScope | 9 |
| `Warehouse` | `warehouses` | id | AuditableMasterData, HasFactory, SoftDeletes | — | 1 |

## 2. Relationship edges (child → parent, `belongsTo`)

| Child table | FK column | → Parent table | Parent PK | Declarative FK in baseline | Child model method |
|---|---|---|---|---|---|
This is the authoritative join list for the AI BI relationship catalogue. Of 234 distinct `belongsTo` edges, **156 have a declarative FK in the baseline and 78 are enforced only by application code** (or by trigger functions created in migrations — see `DATABASE_RELATIONSHIPS.md`).

| `approval_actions` | `approval_request_id` | `approval_requests` | `id` | YES | ApprovalAction::request |
| `approval_requests` | `approval_workflow_id` | `approval_workflows` | `id` | YES | ApprovalRequest::workflow |
| `approval_steps` | `approval_workflow_id` | `approval_workflows` | `id` | YES | ApprovalStep::workflow |
| `asset_depreciation_schedules` | `fixed_asset_id` | `fixed_assets` | `id` | — | AssetDepreciationSchedule::fixedAsset |
| `asset_depreciation_schedules` | `journal_entry_id` | `journal_entries` | `id` | — | AssetDepreciationSchedule::journalEntry |
| `asset_disposals` | `fixed_asset_id` | `fixed_assets` | `id` | — | AssetDisposal::fixedAsset |
| `asset_disposals` | `gain_loss_ledger_id` | `ledgers` | `id` | — | AssetDisposal::gainLossLedger |
| `asset_disposals` | `journal_entry_id` | `journal_entries` | `id` | — | AssetDisposal::journalEntry |
| `asset_disposals` | `proceeds_ledger_id` | `ledgers` | `id` | — | AssetDisposal::proceedsLedger |
| `bank_ledger_mappings` | `bank_id` | `banks` | `id` | — | BankLedgerMapping::bank |
| `bank_ledger_mappings` | `ledger_id` | `ledgers` | `id` | — | BankLedgerMapping::ledger |
| `bank_reconciliation_items` | `bank_reconciliation_id` | `bank_reconciliations` | `id` | — | BankReconciliationItem::reconciliation |
| `bank_reconciliation_items` | `bank_statement_line_id` | `bank_statement_lines` | `id` | — | BankReconciliationItem::statementLine |
| `bank_reconciliation_items` | `journal_entry_id` | `journal_entries` | `id` | — | BankReconciliationItem::journalEntry |
| `bank_reconciliation_items` | `journal_line_id` | `journal_lines` | `id` | — | BankReconciliationItem::journalLine |
| `bank_reconciliations` | `adjustment_journal_entry_id` | `journal_entries` | `id` | — | BankReconciliation::adjustmentJournalEntry |
| `bank_reconciliations` | `bank_id` | `banks` | `id` | — | BankReconciliation::bank |
| `bank_statement_lines` | `bank_reconciliation_id` | `bank_reconciliations` | `id` | — | BankStatementLine::reconciliation |
| `banks` | `branch_id` | `branches` | `id` | — | Bank::branch |
| `banks` | `ledger_id` | `ledgers` | `id` | — | Bank::ledger |
| `branch_demand_customer_payment_settlements` | `demand_id` | `branch_demands` | `id` | YES | BranchDemandCustomerPaymentSettlement::demand |
| `branch_demand_customer_payment_settlements` | `payment_id` | `customer_payments` | `id` | YES | BranchDemandCustomerPaymentSettlement::payment |
| `branch_demand_items` | `branch_demand_id` | `branch_demands` | `id` | YES | BranchDemandItem::demand |
| `branch_demand_items` | `from_warehouse_id` | `warehouses` | `id` | YES | BranchDemandItem::fromWarehouse |
| `branch_demand_items` | `product_id` | `products` | `id` | YES | BranchDemandItem::product |
| `branch_demand_items` | `to_warehouse_id` | `warehouses` | `id` | YES | BranchDemandItem::toWarehouse |
| `branch_demand_money_transfer_settlements` | `demand_id` | `branch_demands` | `id` | YES | BranchDemandMoneyTransferSettlement::demand |
| `branch_demand_money_transfer_settlements` | `transfer_id` | `money_transfers` | `id` | YES | BranchDemandMoneyTransferSettlement::transfer |
| `branch_demand_repricing` | `branch_demand_id` | `branch_demands` | `id` | YES | BranchDemandRepricing::demand |
| `branch_demand_repricing` | `journal_entry_id` | `journal_entries` | `id` | YES | BranchDemandRepricing::journalEntry |
| `branch_demand_repricing` | `journal_entry_id_debtor` | `journal_entries` | `id` | YES | BranchDemandRepricing::debtorJournalEntry |
| `branch_demands` | `from_branch_id` | `branches` | `id` | YES | BranchDemand::fromBranch |
| `branch_demands` | `journal_entry_id` | `journal_entries` | `id` | YES | BranchDemand::journalEntry |
| `branch_demands` | `journal_entry_id_debtor` | `journal_entries` | `id` | YES | BranchDemand::debtorJournalEntry |
| `branch_demands` | `to_branch_id` | `branches` | `id` | YES | BranchDemand::toBranch |
| `branch_demands` | `warehouse_transfer_id` | `warehouse_transfers` | `id` | YES | BranchDemand::warehouseTransfer |
| `branches` | `company_id` | `companies` | `id` | — | Branch::company |
| `budget_lines` | `budget_id` | `budgets` | `id` | YES | BudgetLine::budget |
| `budget_lines` | `ledger_id` | `ledgers` | `id` | — | BudgetLine::ledger |
| `commission_entries` | `allocation_id` | `invoice_payment_allocations` | `id` | — | CommissionEntry::allocation |
| `commission_entries` | `branch_id` | `branches` | `id` | — | CommissionEntry::branch |
| `commission_entries` | `commission_rule_id` | `commission_rules` | `id` | — | CommissionEntry::commissionRule |
| `commission_entries` | `journal_entry_id` | `journal_entries` | `id` | — | CommissionEntry::journalEntry |
| `commission_entries` | `reversed_by_entry_id` | `commission_entries` | `id` | — | CommissionEntry::reversedByEntry |
| `commission_entries` | `sales_invoice_id` | `sales_invoices` | `id, invoice_date` | — | CommissionEntry::salesInvoice |
| `commission_entries` | `sales_return_id` | `sales_returns` | `id` | — | CommissionEntry::salesReturn |
| `commission_entries` | `salesman_id` | `employees` | `id` | — | CommissionEntry::salesman |
| `commission_rule_product_groups` | `commission_rule_id` | `commission_rules` | `id` | — | CommissionRuleProductGroup::rule |
| `commission_rule_product_groups` | `product_group_id` | `product_groups` | `id` | — | CommissionRuleProductGroup::productGroup |
| `commission_rule_targets` | `commission_rule_id` | `commission_rules` | `id` | — | CommissionRuleTarget::rule |
| `commission_rule_tiers` | `commission_rule_id` | `commission_rules` | `id` | — | CommissionRuleTier::rule |
| `commission_rules` | `branch_id` | `branches` | `id` | — | CommissionRule::branch |
| `commission_rules` | `salesman_id` | `employees` | `id` | — | CommissionRule::salesman |
| `consolidation_runs` | `fiscal_year_id` | `fiscal_years` | `id` | — | ConsolidationRun::fiscalYear |
| `customer_ledger` | `branch_id` | `branches` | `id` | — | CustomerLedger::branch |
| `customer_ledger` | `customer_id` | `customers` | `id` | YES | CustomerLedger::customer |
| `customer_ledger` | `journal_entry_id` | `journal_entries` | `id` | YES | CustomerLedger::journalEntry |
| `customer_payments` | `bank_id` | `banks` | `id` | YES | CustomerPayment::bank |
| `customer_payments` | `branch_id` | `branches` | `id` | YES | CustomerPayment::branch |
| `customer_payments` | `collected_by` | `employees` | `id` | — | CustomerPayment::collectedBy |
| `customer_payments` | `customer_id` | `customers` | `id` | — | CustomerPayment::customer |
| `customer_payments` | `intercompany_journal_entry_id` | `journal_entries` | `id` | YES | CustomerPayment::intercompanyJournalEntry |
| `customer_payments` | `journal_entry_id` | `journal_entries` | `id` | YES | CustomerPayment::journalEntry |
| `customers` | `branch_id` | `branches` | `id` | YES | Customer::branch |
| `customers` | `sales_person_id` | `employees` | `id` | — | Customer::salesPerson |
| `damage_attachments` | `damage_invoice_id` | `damage_invoices` | `id` | — | DamageAttachment::damageInvoice |
| `damage_invoice_items` | `damage_invoice_id` | `damage_invoices` | `id` | YES | DamageInvoiceItem::damage |
| `damage_invoice_items` | `product_id` | `products` | `id` | YES | DamageInvoiceItem::product |
| `damage_invoices` | `accountable_employee_id` | `employees` | `id` | — | DamageInvoice::accountableEmployee |
| `damage_invoices` | `branch_id` | `branches` | `id` | YES | DamageInvoice::branch |
| `damage_invoices` | `employee_ledger_entry_id` | `employee_ledger` | `id` | — | DamageInvoice::employeeLedgerEntry |
| `damage_invoices` | `journal_entry_id` | `journal_entries` | `id` | YES | DamageInvoice::journalEntry |
| `damage_invoices` | `reason_code` | `damage_reasons` | `id` | — | DamageInvoice::reasonTaxonomy |
| `damage_invoices` | `recovery_journal_entry_id` | `journal_entries` | `id` | — | DamageInvoice::recoveryJournalEntry |
| `damage_invoices` | `warehouse_id` | `warehouses` | `id` | YES | DamageInvoice::warehouse |
| `damage_invoices` | `witness_employee_id` | `employees` | `id` | — | DamageInvoice::witnessEmployee |
| `dimension_values` | `dimension_id` | `dimensions` | `id` | YES | DimensionValue::dimension |
| `elimination_entries` | `consolidation_run_id` | `consolidation_runs` | `id` | YES | EliminationEntry::consolidationRun |
| `elimination_entries` | `credit_ledger_id` | `ledgers` | `id` | YES | EliminationEntry::creditLedger |
| `elimination_entries` | `debit_ledger_id` | `ledgers` | `id` | YES | EliminationEntry::debitLedger |
| `elimination_entries` | `elimination_rule_id` | `elimination_rules` | `id` | YES | EliminationEntry::eliminationRule |
| `elimination_entries` | `from_branch_id` | `branches` | `id` | YES | EliminationEntry::fromBranch |
| `elimination_entries` | `journal_entry_id` | `journal_entries` | `id` | YES | EliminationEntry::journalEntry |
| `elimination_entries` | `to_branch_id` | `branches` | `id` | YES | EliminationEntry::toBranch |
| `elimination_rules` | `credit_ledger_id` | `ledgers` | `id` | YES | EliminationRule::creditLedger |
| `elimination_rules` | `debit_ledger_id` | `ledgers` | `id` | YES | EliminationRule::debitLedger |
| `elimination_rules` | `elimination_credit_ledger_id` | `ledgers` | `id` | YES | EliminationRule::eliminationCreditLedger |
| `elimination_rules` | `elimination_debit_ledger_id` | `ledgers` | `id` | YES | EliminationRule::eliminationDebitLedger |
| `employee_ledger` | `branch_id` | `branches` | `id` | — | EmployeeLedger::branch |
| `employee_ledger` | `employee_id` | `employees` | `id` | YES | EmployeeLedger::employee |
| `employee_ledger` | `journal_entry_id` | `journal_entries` | `id` | YES | EmployeeLedger::journalEntry |
| `employee_transactions` | `bank_id` | `banks` | `id` | — | EmployeeTransaction::bank |
| `employee_transactions` | `branch_id` | `branches` | `id` | YES | EmployeeTransaction::branch |
| `employee_transactions` | `collected_by` | `employees` | `id` | — | EmployeeTransaction::collectedBy |
| `employee_transactions` | `employee_id` | `employees` | `id` | YES | EmployeeTransaction::employee |
| `employee_transactions` | `intercompany_journal_entry_id` | `journal_entries` | `id` | — | EmployeeTransaction::intercompanyJournalEntry |
| `employee_transactions` | `journal_entry_id` | `journal_entries` | `id` | YES | EmployeeTransaction::journalEntry |
| `employees` | `branch_id` | `branches` | `id` | YES | Employee::branch |
| `fiscal_periods` | `fiscal_year_id` | `fiscal_years` | `id` | — | FiscalPeriod::fiscalYear |
| `fixed_assets` | `asset_ledger_id` | `ledgers` | `id` | — | FixedAsset::assetLedger |
| `fixed_assets` | `branch_id` | `branches` | `id` | — | FixedAsset::branch |
| `fixed_assets` | `dep_expense_ledger_id` | `ledgers` | `id` | — | FixedAsset::depExpenseLedger |
| `fixed_assets` | `dep_ledger_id` | `ledgers` | `id` | — | FixedAsset::depLedger |
| `invoice_payment_allocations` | `invoice_id` | `sales_invoices` | `id, invoice_date` | — | InvoicePaymentAllocation::invoice |
| `invoice_payment_allocations` | `payment_id` | `customer_payments` | `id` | — | InvoicePaymentAllocation::payment |
| `journal_lines` | `bank_reconciliation_id` | `bank_reconciliations` | `id` | — | JournalLine::bankReconciliation |
| `journal_lines` | `dimension_value_id` | `dimension_values` | `id` | YES | JournalLine::dimensionValue |
| `journal_lines` | `journal_entry_id` | `journal_entries` | `id` | YES | JournalLine::journalEntry |
| `journal_lines` | `ledger_id` | `ledgers` | `id` | — | JournalLine::ledger |
| `ledgers` | `parent_id` | `ledgers` | `id` | — | Ledger::parent |
| `manual_journal_lines` | `dimension_value_id` | `dimension_values` | `id` | YES | ManualJournalLine::dimensionValue |
| `manual_journal_lines` | `journal_line_id` | `journal_lines` | `id` | — | ManualJournalLine::journalLine |
| `manual_journal_lines` | `ledger_id` | `ledgers` | `id` | — | ManualJournalLine::ledger |
| `manual_journal_lines` | `manual_journal_id` | `manual_journals` | `id` | YES | ManualJournalLine::manualJournal |
| `manual_journals` | `branch_id` | `branches` | `id` | — | ManualJournal::branch |
| `manual_journals` | `journal_entry_id` | `journal_entries` | `id` | YES | ManualJournal::journalEntry |
| `menus` | `parent_id` | `menus` | `id` | — | Menu::parent |
| `money_transfers` | `from_bank_id` | `banks` | `id` | YES | MoneyTransfer::fromBank |
| `money_transfers` | `from_branch_id` | `branches` | `id` | YES | MoneyTransfer::fromBranch |
| `money_transfers` | `intercompany_journal_entry_id` | `journal_entries` | `id` | YES | MoneyTransfer::intercompanyJournalEntry |
| `money_transfers` | `journal_entry_id` | `journal_entries` | `id` | YES | MoneyTransfer::journalEntry |
| `money_transfers` | `to_bank_id` | `banks` | `id` | YES | MoneyTransfer::toBank |
| `money_transfers` | `to_branch_id` | `branches` | `id` | YES | MoneyTransfer::toBranch |
| `notification_rule_recipients` | `notification_rule_id` | `notification_rules` | `id` | YES | NotificationRuleRecipient::rule |
| `other_expenses` | `bank_id` | `banks` | `id` | YES | OtherExpense::bank |
| `other_expenses` | `branch_id` | `branches` | `id` | YES | OtherExpense::branch |
| `other_expenses` | `journal_entry_id` | `journal_entries` | `id` | YES | OtherExpense::journalEntry |
| `other_incomes` | `bank_id` | `banks` | `id` | YES | OtherIncome::bank |
| `other_incomes` | `branch_id` | `branches` | `id` | YES | OtherIncome::branch |
| `other_incomes` | `journal_entry_id` | `journal_entries` | `id` | YES | OtherIncome::journalEntry |
| `period_close_log` | `fiscal_period_id` | `fiscal_periods` | `id` | — | PeriodCloseLog::fiscalPeriod |
| `period_close_log` | `fiscal_year_id` | `fiscal_years` | `id` | — | PeriodCloseLog::fiscalYear |
| `product_price_history` | `product_id` | `products` | `id` | YES | ProductPriceHistory::product |
| `product_uom_conversions` | `from_uom_id` | `units_of_measure` | `id` | YES | ProductUomConversion::fromUom |
| `product_uom_conversions` | `product_id` | `products` | `id` | YES | ProductUomConversion::product |
| `product_uom_conversions` | `to_uom_id` | `units_of_measure` | `id` | YES | ProductUomConversion::toUom |
| `products` | `category_id` | `product_categories` | `id` | YES | Product::category |
| `products` | `group_id` | `product_groups` | `id` | YES | Product::group |
| `products` | `unit` | `units_of_measure` | `id` | — | Product::baseUnit |
| `purchase_order_items` | `product_id` | `products` | `id` | YES | PurchaseOrderItem::product |
| `purchase_order_items` | `purchase_order_id` | `purchase_orders` | `id` | YES | PurchaseOrderItem::purchaseOrder |
| `purchase_orders` | `branch_id` | `branches` | `id` | YES | PurchaseOrder::branch |
| `purchase_orders` | `supplier_id` | `suppliers` | `id` | YES | PurchaseOrder::supplier |
| `purchase_orders` | `warehouse_id` | `warehouses` | `id` | YES | PurchaseOrder::warehouse |
| `purchase_receive_items` | `product_id` | `products` | `id` | YES | PurchaseReceiveItem::product |
| `purchase_receive_items` | `purchase_receive_id` | `purchase_receives` | `id` | YES | PurchaseReceiveItem::receive |
| `purchase_receive_items` | `warehouse_id` | `warehouses` | `id` | YES | PurchaseReceiveItem::warehouse |
| `purchase_receives` | `branch_id` | `branches` | `id` | YES | PurchaseReceive::branch |
| `purchase_receives` | `journal_entry_id` | `journal_entries` | `id` | YES | PurchaseReceive::journalEntry |
| `purchase_receives` | `purchase_order_id` | `purchase_orders` | `id` | YES | PurchaseReceive::purchaseOrder |
| `purchase_receives` | `supplier_id` | `suppliers` | `id` | YES | PurchaseReceive::supplier |
| `purchase_receives` | `warehouse_id` | `warehouses` | `id` | YES | PurchaseReceive::warehouse |
| `purchase_return_items` | `product_id` | `products` | `id` | YES | PurchaseReturnItem::product |
| `purchase_return_items` | `purchase_return_id` | `purchase_returns` | `id` | YES | PurchaseReturnItem::return |
| `purchase_return_items` | `warehouse_id` | `warehouses` | `id` | YES | PurchaseReturnItem::warehouse |
| `purchase_returns` | `branch_id` | `branches` | `id` | YES | PurchaseReturn::branch |
| `purchase_returns` | `journal_entry_id` | `journal_entries` | `id` | YES | PurchaseReturn::journalEntry |
| `purchase_returns` | `purchase_receive_id` | `purchase_receives` | `id` | YES | PurchaseReturn::purchaseReceive |
| `purchase_returns` | `supplier_id` | `suppliers` | `id` | YES | PurchaseReturn::supplier |
| `purchase_returns` | `warehouse_id` | `warehouses` | `id` | YES | PurchaseReturn::warehouse |
| `role_menu_permissions` | `menu_id` | `menus` | `id` | — | RoleMenuPermission::menu |
| `sales_challan_items` | `product_id` | `products` | `id` | YES | SalesChallanItem::product |
| `sales_challan_items` | `sales_challan_id` | `sales_challans` | `id` | YES | SalesChallanItem::challan |
| `sales_challan_items` | `warehouse_id` | `warehouses` | `id` | YES | SalesChallanItem::warehouse |
| `sales_challans` | `adjustment_journal_entry_id` | `journal_entries` | `id` | YES | SalesChallan::adjustmentJournalEntry |
| `sales_challans` | `branch_id` | `branches` | `id` | YES | SalesChallan::branch |
| `sales_challans` | `journal_entry_id` | `journal_entries` | `id` | YES | SalesChallan::journalEntry |
| `sales_challans` | `sales_invoice_id` | `sales_invoices` | `id, invoice_date` | — | SalesChallan::salesInvoice |
| `sales_draft_carts` | `branch_id` | `branches` | `id` | — | SalesDraftCart::branch |
| `sales_draft_carts` | `customer_id` | `customers` | `id` | — | SalesDraftCart::customer |
| `sales_invoice_dispatches` | `product_id` | `products` | `id` | YES | SalesInvoiceDispatch::product |
| `sales_invoice_dispatches` | `sales_invoice_id` | `sales_invoices` | `id, invoice_date` | — | SalesInvoiceDispatch::invoice |
| `sales_invoice_items` | `product_id` | `products` | `id` | YES | SalesInvoiceItem::product |
| `sales_invoice_items` | `sales_invoice_id` | `sales_invoices` | `id, invoice_date` | — | SalesInvoiceItem::invoice |
| `sales_invoice_items` | `warehouse_id` | `warehouses` | `id` | YES | SalesInvoiceItem::warehouse |
| `sales_invoices` | `branch_id` | `branches` | `id` | YES | SalesInvoice::branch |
| `sales_invoices` | `customer_id` | `customers` | `id` | YES | SalesInvoice::customer |
| `sales_invoices` | `journal_entry_id` | `journal_entries` | `id` | YES | SalesInvoice::journalEntry |
| `sales_invoices` | `salesman_id` | `employees` | `id` | YES | SalesInvoice::salesman |
| `sales_return_items` | `damage_invoice_id` | `damage_invoices` | `id` | YES | SalesReturnItem::damageInvoice |
| `sales_return_items` | `product_id` | `products` | `id` | YES | SalesReturnItem::product |
| `sales_return_items` | `sales_return_id` | `sales_returns` | `id` | YES | SalesReturnItem::salesReturn |
| `sales_return_items` | `warehouse_id` | `warehouses` | `id` | YES | SalesReturnItem::warehouse |
| `sales_returns` | `branch_id` | `branches` | `id` | YES | SalesReturn::branch |
| `sales_returns` | `cogs_journal_entry_id` | `journal_entries` | `id` | YES | SalesReturn::cogsJournalEntry |
| `sales_returns` | `customer_id` | `customers` | `id` | — | SalesReturn::customer |
| `sales_returns` | `journal_entry_id` | `journal_entries` | `id` | YES | SalesReturn::journalEntry |
| `sales_returns` | `sales_invoice_id` | `sales_invoices` | `id, invoice_date` | — | SalesReturn::salesInvoice |
| `stock_adjustment_audit_log` | `branch_id` | `branches` | `id` | YES | StockAdjustmentAuditLog::branch |
| `stock_adjustment_audit_log` | `stock_adjustment_id` | `stock_adjustments` | `id` | YES | StockAdjustmentAuditLog::adjustment |
| `stock_adjustment_items` | `product_id` | `products` | `id` | YES | StockAdjustmentItem::product |
| `stock_adjustment_items` | `stock_adjustment_id` | `stock_adjustments` | `id` | YES | StockAdjustmentItem::adjustment |
| `stock_adjustment_items` | `stock_transaction_id` | `stock_transactions` | `id, transaction_date` | — | StockAdjustmentItem::stockTransaction |
| `stock_adjustment_items` | `uom_id` | `units_of_measure` | `id` | YES | StockAdjustmentItem::uom |
| `stock_adjustments` | `branch_id` | `branches` | `id` | YES | StockAdjustment::branch |
| `stock_adjustments` | `journal_entry_id` | `journal_entries` | `id` | YES | StockAdjustment::journalEntry |
| `stock_adjustments` | `warehouse_id` | `warehouses` | `id` | YES | StockAdjustment::warehouse |
| `stock_take_audit_log` | `stock_take_session_id` | `stock_take_sessions` | `id` | YES | StockTakeAuditLog::session |
| `stock_take_audit_log` | `stock_take_warehouse_id` | `warehouses` | `id` | YES | StockTakeAuditLog::warehouse |
| `stock_take_items` | `product_id` | `products` | `id` | YES | StockTakeItem::product |
| `stock_take_items` | `stock_take_session_id` | `stock_take_sessions` | `id` | YES | StockTakeItem::session |
| `stock_take_items` | `warehouse_id` | `warehouses` | `id` | YES | StockTakeItem::warehouse |
| `stock_take_sessions` | `branch_id` | `branches` | `id` | YES | StockTakeSession::branch |
| `stock_take_sessions` | `journal_entry_id` | `journal_entries` | `id` | YES | StockTakeSession::journalEntry |
| `stock_take_warehouses` | `stock_take_session_id` | `stock_take_sessions` | `id` | YES | StockTakeWarehouse::session |
| `stock_take_warehouses` | `warehouse_id` | `warehouses` | `id` | YES | StockTakeWarehouse::warehouse |
| `stock_transactions` | `product_id` | `products` | `id` | YES | StockTransaction::product |
| `stock_transactions` | `reversal_of_transaction_id` | `stock_transactions` | `id, transaction_date` | — | StockTransaction::reversalOf |
| `stock_transactions` | `warehouse_id` | `warehouses` | `id` | YES | StockTransaction::warehouse |
| `supplier_ledger` | `branch_id` | `branches` | `id` | — | SupplierLedger::branch |
| `supplier_ledger` | `journal_entry_id` | `journal_entries` | `id` | YES | SupplierLedger::journalEntry |
| `supplier_ledger` | `supplier_id` | `suppliers` | `id` | YES | SupplierLedger::supplier |
| `supplier_payment_settlements` | `payment_id` | `supplier_payments` | `id` | YES | SupplierPaymentSettlement::payment |
| `supplier_payment_settlements` | `purchase_receive_id` | `purchase_receives` | `id` | YES | SupplierPaymentSettlement::purchaseReceive |
| `supplier_payments` | `bank_id` | `banks` | `id` | YES | SupplierPayment::bank |
| `supplier_payments` | `branch_id` | `branches` | `id` | YES | SupplierPayment::branch |
| `supplier_payments` | `collected_by` | `employees` | `id` | YES | SupplierPayment::collectedBy |
| `supplier_payments` | `intercompany_journal_entry_id` | `journal_entries` | `id` | — | SupplierPayment::intercompanyJournalEntry |
| `supplier_payments` | `journal_entry_id` | `journal_entries` | `id` | YES | SupplierPayment::journalEntry |
| `supplier_payments` | `supplier_id` | `suppliers` | `id` | YES | SupplierPayment::supplier |
| `suppliers` | `branch_id` | `branches` | `id` | YES | Supplier::branch |
| `user_menu_permissions` | `menu_id` | `menus` | `id` | YES | UserMenuPermission::menu |
| `warehouse_stock` | `product_id` | `products` | `id` | YES | WarehouseStock::product |
| `warehouse_stock` | `warehouse_id` | `warehouses` | `id` | YES | WarehouseStock::warehouse |
| `warehouse_transfer_items` | `product_id` | `products` | `id` | YES | WarehouseTransferItem::product |
| `warehouse_transfer_items` | `warehouse_transfer_id` | `warehouse_transfers` | `id` | YES | WarehouseTransferItem::transfer |
| `warehouse_transfers` | `branch_demand_id` | `branch_demands` | `id` | — | WarehouseTransfer::branchDemand |
| `warehouse_transfers` | `from_branch_id` | `branches` | `id` | YES | WarehouseTransfer::fromBranch |
| `warehouse_transfers` | `from_warehouse_id` | `warehouses` | `id` | YES | WarehouseTransfer::fromWarehouse |
| `warehouse_transfers` | `journal_entry_id` | `journal_entries` | `id` | YES | WarehouseTransfer::journalEntry |
| `warehouse_transfers` | `journal_entry_id_debtor` | `journal_entries` | `id` | YES | WarehouseTransfer::debtorJournalEntry |
| `warehouse_transfers` | `to_branch_id` | `branches` | `id` | YES | WarehouseTransfer::toBranch |
| `warehouse_transfers` | `to_warehouse_id` | `warehouses` | `id` | YES | WarehouseTransfer::toWarehouse |
| `warehouses` | `branch_id` | `branches` | `id` | YES | Warehouse::branch |

## 3. Reverse edges (parent → children, `hasMany` / `hasOne` / `belongsToMany`)

| Parent table | Child table | FK / pivot | Type | Method |
|---|---|---|---|---|
| `approval_requests` | `approval_actions` | `approval_request_id` | hasMany | `ApprovalRequest::actions` |
| `approval_workflows` | `approval_steps` | `approval_workflow_id` | hasMany | `ApprovalWorkflow::steps` |
| `approval_workflows` | `approval_requests` | `approval_workflow_id` | hasMany | `ApprovalWorkflow::requests` |
| `bank_reconciliations` | `bank_statement_lines` | `bank_reconciliation_id` | hasMany | `BankReconciliation::statementLines` |
| `bank_reconciliations` | `bank_reconciliation_items` | `bank_reconciliation_id` | hasMany | `BankReconciliation::reconciliationItems` |
| `bank_statement_lines` | `bank_reconciliation_items` | `bank_statement_line_id` | hasMany | `BankStatementLine::reconciliationItems` |
| `banks` | `bank_ledger_mappings` | `bank_id` | hasOne | `Bank::ledgerMapping` |
| `branch_demands` | `branch_demand_items` | `branch_demand_id` | hasMany | `BranchDemand::items` |
| `branch_demands` | `branch_demand_repricing` | `branch_demand_id` | hasMany | `BranchDemand::repricingAdjustments` |
| `branch_demands` | `branch_demand_money_transfer_settlements` | `demand_id` | hasMany | `BranchDemand::moneyTransferSettlements` |
| `branch_demands` | `branch_demand_customer_payment_settlements` | `demand_id` | hasMany | `BranchDemand::customerPaymentSettlements` |
| `branches` | `employees` | `branch_id` | hasMany | `Branch::employees` |
| `branches` | `warehouses` | `branch_id` | hasMany | `Branch::warehouses` |
| `branches` | `dimension_values` | `branch_id` | hasMany | `Branch::dimensionValues` |
| `budgets` | `budget_lines` | `budget_id` | hasMany | `Budget::lines` |
| `commission_rules` | `commission_rule_tiers` | `commission_rule_id` | hasMany | `CommissionRule::tiers` |
| `commission_rules` | `commission_rule_product_groups` | `commission_rule_id` | hasMany | `CommissionRule::productGroups` |
| `commission_rules` | `commission_rule_targets` | `commission_rule_id` | hasMany | `CommissionRule::targets` |
| `commission_rules` | `commission_entries` | `commission_rule_id` | hasMany | `CommissionRule::entries` |
| `companies` | `branches` | `company_id` | hasMany | `Company::branches` |
| `consolidation_runs` | `elimination_entries` | `consolidation_run_id` | hasMany | `ConsolidationRun::eliminationEntries` |
| `customer_payments` | `invoice_payment_allocations` | `payment_id` | hasMany | `CustomerPayment::allocations` |
| `customers` | `sales_invoices` | `customer_id` | hasMany | `Customer::salesInvoices` |
| `customers` | `customer_payments` | `customer_id` | hasMany | `Customer::payments` |
| `customers` | `customer_ledger` | `customer_id` | hasMany | `Customer::ledgerEntries` |
| `customers` | `sales_returns` | `customer_id` | hasMany | `Customer::salesReturns` |
| `damage_invoices` | `damage_invoice_items` | `damage_invoice_id` | hasMany | `DamageInvoice::items` |
| `damage_invoices` | `damage_attachments` | `damage_invoice_id` | hasMany | `DamageInvoice::attachments` |
| `dimension_values` | `journal_lines` | `dimension_value_id` | hasMany | `DimensionValue::journalLines` |
| `dimensions` | `dimension_values` | `dimension_id` | hasMany | `Dimension::values` |
| `elimination_rules` | `elimination_entries` | `elimination_rule_id` | hasMany | `EliminationRule::eliminationEntries` |
| `employees` | `User` | `employee_id` | hasOne | `Employee::user` |
| `employees` | `sales_invoices` | pivot `sales_invoice_dispatchers` / `employee_id` | belongsToMany | `Employee::dispatchedInvoices` |
| `employees` | `commission_rules` | `salesman_id` | hasOne | `Employee::commissionRule` |
| `employees` | `commission_rules` | `salesman_id` | hasMany | `Employee::commissionRules` |
| `employees` | `commission_entries` | `salesman_id` | hasMany | `Employee::commissionEntries` |
| `fiscal_periods` | `period_close_log` | `fiscal_period_id` | hasMany | `FiscalPeriod::closeLogs` |
| `fiscal_years` | `fiscal_periods` | `fiscal_year_id` | hasMany | `FiscalYear::periods` |
| `fiscal_years` | `period_close_log` | `fiscal_year_id` | hasMany | `FiscalYear::closeLogs` |
| `fixed_assets` | `asset_depreciation_schedules` | `fixed_asset_id` | hasMany | `FixedAsset::depreciationSchedules` |
| `fixed_assets` | `asset_disposals` | `fixed_asset_id` | hasMany | `FixedAsset::disposals` |
| `journal_entries` | `journal_lines` | `journal_entry_id` | hasMany | `JournalEntry::lines` |
| `ledgers` | `ledgers` | `parent_id` | hasMany | `Ledger::children` |
| `ledgers` | `journal_lines` | `ledger_id` | hasMany | `Ledger::journalLines` |
| `manual_journals` | `manual_journal_lines` | `manual_journal_id` | hasMany | `ManualJournal::lines` |
| `menus` | `menus` | `parent_id` | hasMany | `Menu::children` |
| `menus` | `user_menu_permissions` | `menu_id` | hasMany | `Menu::permissions` |
| `notification_rules` | `notification_rule_recipients` | `notification_rule_id` | hasMany | `NotificationRule::recipientTypes` |
| `product_categories` | `products` | `category_id` | hasMany | `ProductCategory::products` |
| `product_groups` | `products` | `group_id` | hasMany | `ProductGroup::products` |
| `products` | `product_price_history` | `product_id` | hasMany | `Product::priceHistory` |
| `products` | `product_uom_conversions` | `product_id` | hasMany | `Product::uomConversions` |
| `purchase_orders` | `purchase_order_items` | `purchase_order_id` | hasMany | `PurchaseOrder::items` |
| `purchase_orders` | `purchase_receives` | `purchase_order_id` | hasMany | `PurchaseOrder::receives` |
| `purchase_receives` | `purchase_receive_items` | `purchase_receive_id` | hasMany | `PurchaseReceive::items` |
| `purchase_returns` | `purchase_return_items` | `purchase_return_id` | hasMany | `PurchaseReturn::items` |
| `sales_challans` | `sales_challan_items` | `sales_challan_id` | hasMany | `SalesChallan::items` |
| `sales_invoices` | `sales_invoice_items` | `sales_invoice_id` | hasMany | `SalesInvoice::items` |
| `sales_invoices` | `sales_invoice_dispatches` | `sales_invoice_id` | hasMany | `SalesInvoice::dispatches` |
| `sales_invoices` | `invoice_payment_allocations` | `invoice_id` | hasMany | `SalesInvoice::allocations` |
| `sales_invoices` | `employees` | pivot `sales_invoice_dispatchers` / `sales_invoice_id` | belongsToMany | `SalesInvoice::dispatchers` |
| `sales_invoices` | `sales_challans` | `sales_invoice_id` | hasOne | `SalesInvoice::challan` |
| `sales_returns` | `sales_return_items` | `sales_return_id` | hasMany | `SalesReturn::items` |
| `stock_adjustments` | `stock_adjustment_items` | `stock_adjustment_id` | hasMany | `StockAdjustment::items` |
| `stock_adjustments` | `stock_adjustment_audit_log` | `stock_adjustment_id` | hasMany | `StockAdjustment::auditLogs` |
| `stock_take_sessions` | `stock_take_warehouses` | `stock_take_session_id` | hasMany | `StockTakeSession::warehouses` |
| `stock_take_sessions` | `stock_take_items` | `stock_take_session_id` | hasMany | `StockTakeSession::items` |
| `stock_take_warehouses` | `stock_take_items` | `stock_take_session_id` | hasMany | `StockTakeWarehouse::items` |
| `supplier_payments` | `supplier_payment_settlements` | `payment_id` | hasMany | `SupplierPayment::settlements` |
| `units_of_measure` | `product_uom_conversions` | `from_uom_id` | hasMany | `UnitOfMeasure::conversionsFrom` |
| `units_of_measure` | `product_uom_conversions` | `to_uom_id` | hasMany | `UnitOfMeasure::conversionsTo` |
| `warehouse_transfers` | `warehouse_transfer_items` | `warehouse_transfer_id` | hasMany | `WarehouseTransfer::items` |
