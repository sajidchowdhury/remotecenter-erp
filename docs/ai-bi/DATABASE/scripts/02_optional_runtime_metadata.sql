-- ============================================================================
-- RC_ERP — AI BI, Phase 1, Session 1.2 (part B) — OPTIONAL, READ-ONLY
-- 02_optional_runtime_metadata.sql — pg_cron jobs, pg_partman config,
-- materialized-view refresh log, high-level replication/backup settings.
-- ============================================================================
-- Run AFTER 01_readonly_catalog_inspection.sql, WITHOUT ON_ERROR_STOP, because
-- some objects (pg_cron, pg_partman, mv_refresh_log) may not exist:
--
--   psql -X -d rcerp -f 02_optional_runtime_metadata.sql \
--        > rcerp_catalog_optional_$(date +%F).txt 2>&1
--
-- Still read-only. Reads a FEW rows of operational (non-business) tables:
--   • mv_refresh_log (last 10 refreshes)   • cron.job / cron.job_run_details
-- These contain timestamps, job names and status text — no business data.
-- ============================================================================

\set ON_ERROR_STOP off
\pset pager off
\pset format aligned
\timing off

SET default_transaction_read_only = on;
SET statement_timeout = '30s';
SET lock_timeout = '3s';
SET application_name = 'ai-bi-readonly-inspection';

\echo
\echo '=== O1. pg_cron — scheduled jobs inside PostgreSQL (if installed) ==='
DO $$ BEGIN
  IF to_regclass('cron.job') IS NULL THEN RAISE NOTICE 'cron.job not found — pg_cron not installed or not visible to this role'; END IF;
END $$;
SELECT jobid, jobname, schedule, command, nodename, nodeport, database, username, active
FROM cron.job ORDER BY jobid;

\echo
\echo '=== O1b. pg_cron — last 15 job runs (status only) ==='
SELECT runid, jobid, username, status, return_message, start_time, end_time
FROM cron.job_run_details ORDER BY start_time DESC LIMIT 15;

\echo
\echo '=== O2. pg_partman — per-table partition configuration (if installed) ==='
DO $$ BEGIN
  IF to_regclass('partman.part_config') IS NULL THEN RAISE NOTICE 'partman.part_config not found — pg_partman not installed'; END IF;
END $$;
SELECT parent_table, partition_type, partition_interval, control, partition_interval::text AS interval_text,
       premake, opt_default_partition, retention, retention_keep_table, retention_keep_index,
       automatic_maintenance, infinite_time_partitions, date_trunc_interval, inherit_fk, trigger_exception_handling
FROM partman.part_config ORDER BY 1;

\echo
\echo '=== O2b. pg_partman — sub-partition configuration ==='
SELECT * FROM partman.part_config_sub ORDER BY 1;

\echo
\echo '=== O3. Materialized-view refresh log (last 10 refreshes, if the table exists) ==='
DO $$ BEGIN
  IF to_regclass('public.mv_refresh_log') IS NULL THEN RAISE NOTICE 'mv_refresh_log not found'; END IF;
END $$;
SELECT * FROM public.mv_refresh_log ORDER BY 1 DESC LIMIT 10;

\echo
\echo '=== O4. Archival / export bookkeeping (tables created by migrations, if present) ==='
DO $$ BEGIN
  IF to_regclass('public.partition_exports') IS NULL THEN RAISE NOTICE 'partition_exports not found'; END IF;
END $$;
SELECT * FROM public.partition_exports ORDER BY 1 DESC LIMIT 20;

\echo
\echo '=== O5. Replication / WAL / backup settings (server configuration only) ==='
SELECT name, setting, unit FROM pg_settings
WHERE name IN ('wal_level','max_wal_senders','archive_mode','archive_command','archive_timeout','wal_keep_size',
               'backup_max_age','restore_command','recovery_target_timeline','hot_standby','sync_replication')
ORDER BY 1;

\echo
\echo '################ END OF OPTIONAL INSPECTION ################'
