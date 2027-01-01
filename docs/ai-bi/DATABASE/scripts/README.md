# Database Inspection Scripts — Session 1.2 (part B)

These scripts capture the **live production schema metadata** needed to verify the repository-derived catalog. They are the only part of Phase 1 that touches production, and they do so **read-only**.

## Safety by construction

| Property | How |
|---|---|
| Read-only | `SET default_transaction_read_only = on` — any write would be rejected by PostgreSQL itself |
| No business data | Only PostgreSQL system catalogs and statistics views are queried; no `SELECT` on a business table. Row counts come from planner estimates (`reltuples`, `n_live_tup`) — **no `COUNT(*)`** |
| No expensive scans | Catalog reads only; `statement_timeout = 30s`, `lock_timeout = 3s` |
| No secrets | `pg_roles` never exposes passwords; no tokens are read. The only *values* listed are the distinct values of status/type columns (`§18b`) — business vocabulary, not personal data |
| Identifiable | The session sets `application_name = 'ai-bi-readonly-inspection'` so it is visible in `pg_stat_activity` |
| Stops on error | `01_…` runs with `ON_ERROR_STOP`; a partial file is still useful |

Static check performed before delivery (`scripts` output, 2027-01-02): 36 `SELECT`s, 5 `SET`s, zero write/DDL statements, zero non-catalog relations referenced. The scripts could **not** be dry-run in the AI sandbox (no PostgreSQL there) — the first live run is the real test.

## How to run

On the production server, as a PostgreSQL superuser (`sudo -u postgres psql -d rcerp`) or as `rcerp_app`:

```bash
# 1 — core catalogs (stops on first error)
psql -X -v ON_ERROR_STOP=1 -d rcerp \
     -f 01_readonly_catalog_inspection.sql > rcerp_catalog_$(date +%F).txt 2>&1

# 2 — optional runtime metadata (continues on error; some objects may not exist)
psql -X -d rcerp \
     -f 02_optional_runtime_metadata.sql > rcerp_catalog_optional_$(date +%F).txt 2>&1
```

Then the three shell checks that answer the repository-vs-production questions:

```bash
# Deployed commit (U1) — run inside the deployed repository
git -C /var/www/<deploy-path> rev-parse HEAD 2>/dev/null || echo "not a git checkout (file-upload deploy)"

# Applied migrations (U1) — list should match the 222 files in laravel/database/migrations
cd /var/www/<deploy-path>/laravel && php artisan migrate:status --no-ansi > migrate_status_$(date +%F).txt

# Worker / scheduler state (context for data freshness)
supervisorctl status; sudo crontab -l -u www-data
```

## Before sharing the output

Open the files and skim them. Expected content: server version, role names, schema/table/column names, types, constraints, indexes, policy expressions, trigger and function source text, planner estimates, status values. **If anything looks like personal or business data, delete that section before sharing** — nothing in the scripts should produce it.

## Optional complement (owner decision)

`pg_dump --schema-only --no-owner --no-privileges rcerp > rcerp_schema_live.sql` produces the complete live DDL (including every partition and function) in one artifact, which makes reconciliation with `SCHEMA_CATALOG_REPO_BASELINE.md` mechanical. It reads catalogs only — no table data — but it takes an `ACCESS SHARE` lock on every table for the few seconds it runs (blocks only concurrent DDL). Run it off-peak. It does **not** include privileges, GUC defaults or statistics, which is why the catalog scripts are still needed.

## `extract/` — repository-side parsers (no database access)

`extract_schema.py`, `index_migrations.py`, `extract_eloquent.py`, `render_schema_md.py` are pure-stdlib Python 3 parsers that produced `../SCHEMA_CATALOG_REPO_BASELINE.md` and `../ELOQUENT_RELATIONSHIPS_REPO.md` from the repository at `d92b5cf`. Regenerate from the repository root:

```bash
python3 -I docs/ai-bi/DATABASE/scripts/extract/extract_schema.py   laravel/database/sql        /tmp/s.json
python3 -I docs/ai-bi/DATABASE/scripts/extract/index_migrations.py laravel/database/migrations /tmp/m.json
python3 -I docs/ai-bi/DATABASE/scripts/extract/extract_eloquent.py laravel/app/Models          /tmp/e.json
python3 -I docs/ai-bi/DATABASE/scripts/extract/render_schema_md.py  /tmp/s.json /tmp/e.json /tmp/m.json /tmp
```

After part B, the same renderers will consume the live catalog to produce `SCHEMA_CATALOG_PRODUCTION.md` and a diff against the baseline.

## What the output will be used for

| Section | Resolves |
|---|---|
| 00–05 | U3 (live RLS + GUC defaults), U8 (`rcerp_app` privileges, BYPASSRLS), connection limits for the BI role |
| 06–07 | U4 (attached partitions, 2027 coverage), table sizes, partition strategy actually in force |
| 08–11 | Column-level reconciliation vs the baseline; **trigger-enforced FKs** (U6); composite PKs; index coverage for analytical joins |
| 12–14 | Live RLS policy set (baseline 41 tables + migration additions), trigger functions `fn_fk_si_check` / `fn_st_reversal_fk_check` |
| 15–18 | MV definitions and freshness, **actual status/value vocabularies** for the business glossary, column cardinalities |
| 02_optional | pg_cron / pg_partman configuration, MV refresh history |

## Part B tooling — from inspection dump to live documents (added 2027-01-02)

The owner's `psql` output is parsed and reconciled with two pure-stdlib scripts (no database access). Keep the dump outside Git; publish only the generated documents.

```bash
# from the repository root; <dump> = rcerp_catalog_YYYY-MM-DD.txt (aligned format, as produced above)
python3 -I docs/ai-bi/DATABASE/scripts/extract/parse_catalog.py   <dump> /tmp/live/catalog.json
python3 -I docs/ai-bi/DATABASE/scripts/extract/reconcile_live.py  /tmp/live/catalog.json \
    /tmp/live/schema_repo.json /tmp/live/migrations_repo.json \
    <migrate_status.txt> <git_commit.txt> laravel /tmp/live
#   → /tmp/live/LIVE_VS_REPO_RECONCILIATION.md and /tmp/live/SCHEMA_CATALOG_PRODUCTION.md
```

`schema_repo.json` / `migrations_repo.json` are produced by `extract_schema.py` and `index_migrations.py` (above) at the deployed commit. `reconcile_live.py` closes the U1–U17 checklist, diffs tables/columns/FKs/RLS/partitions/functions/views/indexes against the repository model and reports volume indicators from `pg_stat_all_tables` (counters only). Both generated documents reproduced byte-identically on 2027-01-02 from the production dump.

Known limits: §14b (function bodies) is intentionally bounded; partition *children* are not in §17, so their row counts are inferred from item tables; the dump contains no row data by construction.
