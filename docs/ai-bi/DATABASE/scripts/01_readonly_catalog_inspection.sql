-- ============================================================================
-- RC_ERP — AI BI, Phase 1, Session 1.2 (part B)
-- 01_readonly_catalog_inspection.sql  —  READ-ONLY PostgreSQL catalog inspection
-- ============================================================================
-- PURPOSE   : Capture the LIVE production schema metadata needed to reconcile
--             against the repository-derived catalog
--             (docs/ai-bi/DATABASE/SCHEMA_CATALOG_REPO_BASELINE.md).
-- SAFETY    : • Reads ONLY PostgreSQL system catalogs and statistics views.
--             • No business table is read or scanned. Row counts come from the
--               planner's estimates (pg_class.reltuples) — no COUNT(*).
--             • Runs inside default_transaction_read_only = on.
--             • statement_timeout / lock_timeout guard against any long wait.
--             • Contains NO passwords (pg_roles never exposes them), NO tokens,
--               NO customer/employee data. Only ONE kind of value is listed:
--               the distinct values of status/vocabulary columns (§18b).
-- OUTPUT    : Plain text. Redirect stdout to a file and share that file.
--
-- HOW TO RUN (on the production server, as a PostgreSQL superuser or rcerp_app):
--   psql -X -v ON_ERROR_STOP=1 -d rcerp \
--        -f 01_readonly_catalog_inspection.sql \
--        > rcerp_catalog_$(date +%F).txt 2>&1
--
--   Then review rcerp_catalog_<date>.txt before sharing (it is schema metadata).
--
-- Duration  : seconds. If any statement exceeds statement_timeout the script
--             stops (ON_ERROR_STOP) — send the partial file anyway.
-- ============================================================================

\set ON_ERROR_STOP on
\pset pager off
\pset format aligned
\pset border 1
\pset footer on
\timing off

SET default_transaction_read_only = on;
SET statement_timeout = '30s';
SET lock_timeout = '3s';
SET idle_in_transaction_session_timeout = '2min';
SET application_name = 'ai-bi-readonly-inspection';

\echo
\echo '################ SESSION 1.2 — LIVE CATALOG INSPECTION ################'
\echo '=== 00. SERVER IDENTITY ==='
SELECT version() AS server_version,
       current_user AS inspection_role,
       current_database() AS database,
       current_setting('server_version_num')::int AS version_num,
       current_setting('transaction_read_only') AS transaction_read_only,
       pg_postmaster_start_time() AS server_started_at,
       now() AS inspected_at,
       current_setting('TimeZone') AS server_timezone,
       current_setting('DateStyle') AS datestyle,
       current_setting('search_path') AS search_path;

\echo
\echo '=== 01. EXTENSIONS ==='
SELECT extname, extversion, nspname AS schema
FROM pg_extension e JOIN pg_namespace n ON n.oid = e.extnamespace
ORDER BY 1;

\echo
\echo '=== 02a. ROLES (no password data exists in pg_roles) ==='
SELECT r.rolname, r.rolsuper AS super, r.rolinherit AS inherit, r.rolcreaterole AS create_role,
       r.rolcreatedb AS create_db, r.rolcanlogin AS login, r.rolreplication AS replication,
       r.rolbypassrls AS bypass_rls,
       ARRAY(SELECT b.rolname FROM pg_auth_members m JOIN pg_roles b ON b.oid = m.roleid
             WHERE m.member = r.oid ORDER BY 1) AS member_of
FROM pg_roles r
WHERE r.rolname NOT LIKE 'pg\_%' ESCAPE '\'
ORDER BY 1;

\echo
\echo '=== 02b. ROLE MEMBERS (who is member of whom) ==='
SELECT r.rolname AS granted_role, m.rolname AS member, am.admin_option
FROM pg_auth_members am JOIN pg_roles r ON r.oid = am.roleid JOIN pg_roles m ON m.oid = am.member
WHERE r.rolname NOT LIKE 'pg\_%' ESCAPE '\' AND m.rolname NOT LIKE 'pg\_%' ESCAPE '\'
ORDER BY 1, 2;

\echo
\echo '=== 02c. DATABASE- / ROLE-LEVEL DEFAULT SETTINGS (pg_db_role_setting) ==='
SELECT d.datname AS database, COALESCE(r.rolname, '(all roles)') AS role, s.setconfig
FROM pg_db_role_setting s
LEFT JOIN pg_database d ON d.oid = s.setdatabase
LEFT JOIN pg_roles r ON r.oid = s.setrole
ORDER BY 1, 2;

\echo
\echo '=== 02d. PARAMETER-LEVEL PRIVILEGES (pg_parameter_acl, PG10+ for app.* GUCs) ==='
SELECT parname, paracl
FROM pg_parameter_acl
ORDER BY 1;

\echo
\echo '=== 03. SCHEMAS AND OWNERS ==='
SELECT n.nspname AS schema, pg_get_userbyid(n.nspowner) AS owner,
       (SELECT count(*) FROM pg_class c WHERE c.relnamespace = n.oid AND c.relkind IN ('r','p')) AS tables,
       (SELECT count(*) FROM pg_class c WHERE c.relnamespace = n.oid AND c.relkind IN ('v','m')) AS views_and_mvs
FROM pg_namespace n
WHERE n.nspname NOT LIKE 'pg\_%' ESCAPE '\' AND n.nspname <> 'information_schema'
ORDER BY 1;

\echo
\echo '=== 04a. TABLE PRIVILEGES BY ROLE (information_schema.role_table_grants) ==='
SELECT grantee, privilege_type, count(*) AS objects,
       count(*) FILTER (WHERE table_name IN ('sales_invoices','stock_transactions','warehouse_stock','customers','products')) AS core_objects
FROM information_schema.role_table_grants
WHERE table_schema NOT IN ('pg_catalog','information_schema')
GROUP BY 1, 2
ORDER BY 1, 2;

\echo
\echo '=== 04b. EXPLICIT GRANTS ON CORE SALES / INVENTORY TABLES ==='
SELECT table_name, grantee, string_agg(privilege_type, ',' ORDER BY privilege_type) AS privileges
FROM information_schema.role_table_grants
WHERE table_schema = 'public'
  AND table_name IN ('sales_invoices','sales_invoice_items','sales_challans','sales_challan_items','sales_returns',
                     'sales_return_items','customer_payments','customer_ledger','customers','invoice_payment_allocations',
                     'products','warehouses','warehouse_stock','stock_transactions','branches','employees','journal_entries')
  AND grantee NOT LIKE 'pg\_%' ESCAPE '\'
GROUP BY 1, 2
ORDER BY 1, 2;

\echo
\echo '=== 04c. DEFAULT PRIVILEGES (pg_default_acl) ==='
SELECT pg_get_userbyid(defaclrole) AS granting_role, defaclnamespace::regnamespace AS schema,
       defaclobjtype AS object_type, defaclacl AS acl
FROM pg_default_acl
ORDER BY 1, 2, 3;

\echo
\echo '=== 05a. APPLICATION GUCs (app.*) — current session view ==='
SELECT name, setting, source, sourcefile, sourceline
FROM pg_settings
WHERE name LIKE 'app.%'
ORDER BY 1;

\echo
\echo '=== 05b. SETTINGS RELEVANT TO A READ-ONLY BI CONNECTION ==='
SELECT name, setting, unit, source, boot_val, reset_val
FROM pg_settings
WHERE name IN ('statement_timeout','lock_timeout','idle_in_transaction_session_timeout','default_transaction_read_only',
               'transaction_read_only','max_connections','superuser_reserved_connections','work_mem','shared_buffers',
               'effective_cache_size','maintenance_work_mem','random_page_cost','enable_partitionwise_join',
               'enable_partitionwise_aggregate','enable_partition_pruning','max_locks_per_transaction',
               'default_statistics_target','jit','tcp_keepalives_idle','tcp_keepalives_interval','idle_session_timeout')
ORDER BY 1;

\echo
\echo '=== 06. RELATIONS OVERVIEW (sizes from relation metadata; rows are planner estimates) ==='
SELECT n.nspname AS schema,
       CASE c.relkind WHEN 'r' THEN 'table' WHEN 'p' THEN 'partitioned' WHEN 'v' THEN 'view'
                      WHEN 'm' THEN 'matview' WHEN 'f' THEN 'foreign' WHEN 'S' THEN 'sequence' END AS kind,
       c.relname AS name,
       pg_get_userbyid(c.relowner) AS owner,
       CASE WHEN c.relkind IN ('r','p','m') THEN c.reltuples::bigint END AS est_rows,
       pg_size_pretty(pg_total_relation_size(c.oid)) AS total_size,
       c.relrowsecurity AS rls, c.relforcerowsecurity AS rls_forced,
       c.relispartition AS is_partition,
       c.relhasindex AS has_pk_or_idx, c.relhasrules AS has_rules, c.relhastriggers AS has_triggers
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname NOT IN ('pg_catalog','information_schema') AND n.nspname NOT LIKE 'pg\_%' ESCAPE '\'
  AND c.relkind IN ('r','p','v','m','f','S')
  AND NOT c.relispartition
ORDER BY 1, 3, 2;

\echo
\echo '=== 07a. PARTITIONED TABLES (parents) ==='
SELECT pt.partrelid::regclass AS parent,
       pg_get_partkeydef(pt.partrelid) AS partition_key,
       pt.partstrat AS strategy,
       pt.partnatts AS key_columns,
       (SELECT count(*) FROM pg_inherits i WHERE i.inhparent = pt.partrelid) AS attached_children,
       c.relrowsecurity AS rls
FROM pg_partitioned_table pt JOIN pg_class c ON c.oid = pt.partrelid
ORDER BY 1;

\echo
\echo '=== 07b. PARTITION CHILDREN (bounds, estimate rows, size) ==='
SELECT p.relname AS parent, ch.relname AS child,
       pg_get_expr(ch.relpartbound, ch.oid) AS bound,
       ch.reltuples::bigint AS est_rows,
       pg_size_pretty(pg_total_relation_size(ch.oid)) AS size,
       (SELECT max(an.last_analyze) FROM pg_stat_all_tables an WHERE an.relid = ch.oid) AS last_analyze
FROM pg_inherits i
JOIN pg_class p ON p.oid = i.inhparent AND p.relkind = 'p'
JOIN pg_class ch ON ch.oid = i.inhrelid
ORDER BY 1, 2;

\echo
\echo '=== 08. COLUMNS (non-partition relations; includes partitioned parents) ==='
SELECT c.relname AS table_name, a.attnum AS pos, a.attname AS column,
       format_type(a.atttypid, a.atttypmod) AS data_type,
       a.attnotnull AS not_null,
       pg_get_expr(d.adbin, d.adrelid) AS default_value,
       CASE a.attidentity WHEN '' THEN '' ELSE a.attidentity END AS identity,
       CASE WHEN g.attgenerated = 's' THEN 'STORED' END AS generated,
       pg_get_expr(g.attexpr, g.attrelid) AS generation_expression
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
LEFT JOIN pg_attrdef d ON d.adrelid = c.oid AND d.adnum = a.attnum
LEFT JOIN pg_attribute g ON g.attrelid = c.oid AND g.attnum = a.attnum AND g.attgenerated <> ''
WHERE n.nspname NOT IN ('pg_catalog','information_schema') AND n.nspname NOT LIKE 'pg\_%' ESCAPE '\'
  AND c.relkind IN ('r','p','v','m') AND NOT c.relispartition
ORDER BY 1, 2;

\echo
\echo '=== 09. TABLE / COLUMN COMMENTS ==='
SELECT 'table' AS level, c.relname AS object, '' AS column, obj_description(c.oid, 'pg_class') AS comment
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relkind IN ('r','p') AND obj_description(c.oid, 'pg_class') IS NOT NULL
UNION ALL
SELECT 'column', c.relname, a.attname, col_description(c.oid, a.attnum)
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
JOIN pg_attribute a ON a.attrelid = c.oid AND a.attnum > 0 AND NOT a.attisdropped
WHERE n.nspname = 'public' AND col_description(c.oid, a.attnum) IS NOT NULL
ORDER BY 2, 1, 3;

\echo
\echo '=== 10a. CONSTRAINTS (parents + non-partitioned tables) ==='
SELECT conrelid::regclass AS table_name, conname, contype,
       pg_get_constraintdef(oid) AS definition,
       convalidated AS validated
FROM pg_constraint
WHERE connamespace::regnamespace::text = 'public' AND NOT (SELECT relispartition FROM pg_class WHERE oid = conrelid)
ORDER BY 1, contype, 2;

\echo
\echo '=== 10b. FOREIGN KEYS BY TARGET TABLE (which tables reference what) ==='
SELECT confrelid::regclass AS referenced_table, count(*) AS fk_constraints,
       string_agg(DISTINCT conrelid::regclass::text, ', ' ORDER BY conrelid::regclass::text) AS referencing_tables
FROM pg_constraint
WHERE contype = 'f' AND connamespace::regnamespace::text = 'public'
  AND NOT (SELECT relispartition FROM pg_class WHERE oid = conrelid)
GROUP BY 1
ORDER BY 1;

\echo
\echo '=== 10c. FK / UNIQUE CONSTRAINT COUNTS ON PARTITION CHILDREN (should mirror the parent) ==='
SELECT p.relname AS parent, contype, count(*) AS constraints_on_children
FROM pg_constraint k JOIN pg_class ch ON ch.oid = k.conrelid AND ch.relispartition
JOIN pg_inherits i ON i.inhrelid = ch.oid JOIN pg_class p ON p.oid = i.inhparent
WHERE k.connamespace::regnamespace::text = 'public'
GROUP BY 1, 2 ORDER BY 1, 2;

\echo
\echo '=== 11a. INDEXES ON NON-PARTITION RELATIONS ==='
SELECT tablename, indexname, indexdef
FROM pg_indexes
WHERE schemaname = 'public'
  AND NOT (SELECT relispartition FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
           WHERE c.relname = pg_indexes.tablename AND n.nspname = 'public')
ORDER BY 1, 2;

\echo
\echo '=== 11b. INDEX / UNIQUE SUMMARY PER CORE TABLE ==='
SELECT t.relname AS table_name,
       count(i.indexrelid) AS indexes,
       count(i.indexrelid) FILTER (WHERE i.indisunique AND NOT i.indisprimary) AS unique_indexes,
       count(i.indexrelid) FILTER (WHERE i.indisprimary) AS primary_keys,
       string_agg(DISTINCT am.amname, ', ') AS index_methods,
       count(i.indexrelid) FILTER (WHERE i.indpred IS NOT NULL) AS partial_indexes,
       count(i.indexrelid) FILTER (WHERE i.indexprs IS NOT NULL) AS expression_indexes
FROM pg_class t JOIN pg_namespace n ON n.oid = t.relnamespace
LEFT JOIN pg_index i ON i.indrelid = t.oid
LEFT JOIN pg_am am ON am.oid = (SELECT rf.relam FROM pg_class rf WHERE rf.oid = i.indexrelid)
WHERE n.nspname = 'public' AND t.relkind IN ('r','p') AND NOT t.relispartition
  AND t.relname IN ('sales_invoices','sales_invoice_items','sales_invoice_dispatches','sales_challans','sales_challan_items',
                    'sales_returns','sales_return_items','customer_payments','customer_ledger','customers','invoice_payment_allocations',
                    'products','warehouses','warehouse_stock','stock_transactions','branches','employees','journal_entries','journal_lines')
GROUP BY 1 ORDER BY 1;

\echo
\echo '=== 12. ROW-LEVEL SECURITY POLICIES ==='
SELECT schemaname, tablename, policyname, permissive, roles, cmd, qual, with_check
FROM pg_policies
WHERE schemaname NOT IN ('pg_catalog','information_schema')
ORDER BY 2, cmd, 3;

\echo
\echo '=== 12b. TABLES WITH RLS ENABLED (relrowsecurity) — includes tables without policies ==='
SELECT c.relname AS table_name, c.relrowsecurity AS enabled, c.relforcerowsecurity AS forced,
       (SELECT count(*) FROM pg_policies p WHERE p.schemaname = 'public' AND p.tablename = c.relname) AS policies,
       EXISTS (SELECT 1 FROM pg_attribute a WHERE a.attrelid = c.oid AND a.attname = 'branch_id' AND NOT a.attisdropped) AS has_branch_id
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relkind IN ('r','p') AND c.relrowsecurity AND NOT c.relispartition
ORDER BY 1;

\echo
\echo '=== 13. TRIGGERS (non-internal; parent/non-partition relations) ==='
SELECT c.relname AS table_name, t.tgname, pg_get_triggerdef(t.oid) AS definition,
       t.tgenabled AS enabled, p.proname AS function
FROM pg_trigger t
JOIN pg_class c ON c.oid = t.tgrelid
JOIN pg_proc p ON p.oid = t.tgfoid
WHERE NOT t.tgisinternal AND c.relnamespace::regnamespace::text = 'public' AND NOT c.relispartition
ORDER BY 1, 2;

\echo
\echo '=== 14a. FUNCTIONS IN public (summary) ==='
SELECT p.proname, pg_get_function_identity_arguments(p.oid) AS arguments, pg_get_function_result(p.oid) AS returns,
       l.lanname AS language, p.prosecdef AS security_definer, p.provolatile AS volatility,
       p.prokind AS kind, p.proconfig, pg_get_userbyid(p.proowner) AS owner
FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace JOIN pg_language l ON l.oid = p.prolang
WHERE n.nspname = 'public'
ORDER BY 1;

\echo
\echo '=== 14b. FUNCTION DEFINITIONS (pg_get_functiondef) — needed for trigger-enforced FKs ==='
SELECT p.proname AS function_name, pg_get_functiondef(p.oid) AS definition
FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace
WHERE n.nspname = 'public'
ORDER BY 1;

\echo
\echo '=== 15. VIEWS AND MATERIALIZED VIEWS ==='
SELECT 'view' AS kind, viewname AS name, owner, definition
FROM pg_views WHERE schemaname = 'public'
UNION ALL
SELECT 'matview', matviewname, pg_get_userbyid((SELECT relowner FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                                                WHERE n.nspname = 'public' AND c.relname = matviewname AND c.relkind = 'm')), definition
FROM pg_matviews WHERE schemaname = 'public'
ORDER BY 1, 2;

\echo
\echo '=== 15b. MATERIALIZED VIEW STATE (populated? indexes, size, last analyze) ==='
SELECT c.relname AS matview, am.ispopulated,
       (SELECT count(*) FROM pg_index i WHERE i.indrelid = c.oid) AS indexes,
       pg_size_pretty(pg_total_relation_size(c.oid)) AS size,
       s.n_live_tup AS est_rows, s.last_analyze, s.last_autoanalyze
FROM pg_matviews am JOIN pg_class c ON c.relname = am.matviewname AND c.relnamespace = 'public'::regnamespace
LEFT JOIN pg_stat_all_tables s ON s.relid = c.oid
ORDER BY 1;

\echo
\echo '=== 16. SEQUENCES (name, owner table if any) ==='
SELECT n.nspname AS schema, c.relname AS sequence, t.relname AS owned_by_table, a.attname AS owned_by_column
FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
LEFT JOIN pg_depend d ON d.objid = c.oid AND d.deptype IN ('a','i') AND d.classid = 'pg_class'::regclass
LEFT JOIN pg_class t ON t.oid = d.refobjid
LEFT JOIN pg_attribute a ON a.attrelid = d.refobjid AND a.attnum = d.refobjsubid
WHERE c.relkind = 'S' AND n.nspname NOT IN ('pg_catalog','information_schema')
ORDER BY 1, 2;

\echo
\echo '=== 17. TABLE STATISTICS (pg_stat_all_tables — maintained counters, no scan) ==='
SELECT s.relname AS table_name, s.n_live_tup AS est_live_rows, s.n_dead_tup AS dead_rows,
       s.seq_scan, s.idx_scan, s.seq_tup_read, s.idx_tup_fetch,
       s.n_tup_ins, s.n_tup_upd, s.n_tup_del,
       s.last_vacuum, s.last_autovacuum, s.last_analyze, s.last_autoanalyze
FROM pg_stat_all_tables s JOIN pg_class c ON c.oid = s.relid JOIN pg_namespace n ON n.oid = c.relnamespace
WHERE n.nspname = 'public' AND c.relkind IN ('r','p','m') AND NOT c.relispartition
ORDER BY s.n_live_tup DESC;

\echo
\echo '=== 18a. COLUMN STATISTICS SUMMARY (no values): null fraction, distinct estimate ==='
SELECT s.tablename, s.attname, s.null_frac, s.n_distinct, s.avg_width
FROM pg_stats s
WHERE s.schemaname = 'public'
  AND s.tablename IN ('sales_invoices','sales_invoice_items','sales_challans','sales_challan_items','sales_returns','sales_return_items',
                      'customer_payments','customer_ledger','customers','invoice_payment_allocations','products','warehouses',
                      'warehouse_stock','stock_transactions','branches','employees','journal_entries','stock_adjustments',
                      'stock_adjustment_items','warehouse_transfers','damage_invoices','branch_demands','purchase_receives')
ORDER BY 1, 2;

\echo
\echo '=== 18b. VOCABULARY COLUMNS — distinct values actually in use (status / type columns only) ==='
SELECT s.tablename, s.attname, s.most_common_vals::text AS values_in_use, s.most_common_freqs::text AS frequencies
FROM pg_stats s
WHERE s.schemaname = 'public'
  AND s.attname IN ('status','reference_type','payment_mode','condition_state','role','mode','balance_type','price_classification',
                     'dispatch_role','txn_type','transaction_type','movement_type','condition','reason_code','account_type',
                     'nature','entry_type','source','priority','severity','category','adjustment_type','transfer_type',
                     'demand_type','settlement_type','lifecycle_state','document_type','uom','unit','fiscal_state','is_active')
ORDER BY 1, 2;

\echo
\echo '=== 19. CONNECTIONS (counts only — no addresses) ==='
SELECT usename, datname, application_name, state, count(*) AS connections
FROM pg_stat_activity
WHERE backend_type = 'client backend'
GROUP BY 1, 2, 3, 4
ORDER BY 5 DESC;

\echo
\echo '################ END OF INSPECTION ################'
\echo 'Next: php -r "echo PHP_VERSION, PHP_EOL;" ; cd <laravel> && php artisan migrate:status --no-ansi ; git -C <repo> rev-parse HEAD'
