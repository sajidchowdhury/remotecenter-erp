#!/usr/bin/env python3
"""
render_schema_md.py — render Markdown catalogs from the extracted JSON models.

Usage: python3 -I render_schema_md.py <schema_repo.json> <eloquent_repo.json> <migrations_repo.json> <out_dir>
Produces:
  SCHEMA_CATALOG_REPO_BASELINE.md   per-table column-level catalog (repository-derived)
  ELOQUENT_RELATIONSHIPS_REPO.md    full Eloquent relationship edge list (repository-derived)
"""
import json
import sys
from collections import OrderedDict, defaultdict

DOMAIN = [
    ('Sales', ('sales_', 'customer', 'commission', 'invoice_payment')),
    ('Inventory & stock', ('stock', 'warehouse', 'damage', 'product', 'units_of_measure', 'daily_warehouse')),
    ('Purchasing', ('purchase_', 'supplier')),
    ('Branch demand / inter-branch', ('branch_demand', 'shadow_', 'branch_ledger', 'branch_cash', 'branch_expenses',
                                      'branch_product_cost', 'money_transfer')),
    ('Accounting & finance', ('journal', 'ledger', 'accounting_', 'fiscal', 'period_close', 'budget', 'dimension',
                              'manual_journal', 'other_', 'employee_transaction', 'fixed_asset', 'asset_', 'bank',
                              'cash_ledger', 'reconciliation', 'elimination', 'consolidation', 'companies', 'investigation')),
    ('Approvals', ('approval_',)),
    ('Organization / master', ('branch', 'employee', 'user', 'menu', 'role_menu', 'system_polic', 'notification',
                               'login_rate', 'export_audit', 'password_reset', 'remember_token', 'fcm', 'database_backup',
                               'document_sequence', 'schema_migrations', 'archive', 'partition_export')),
]


def domain_of(name):
    for d, prefixes in DOMAIN:
        if any(name.startswith(p) for p in prefixes):
            return d
    return 'Other'


def main():
    schema_path, eloquent_path, migrations_path, out_dir = sys.argv[1:5]
    S = json.load(open(schema_path))
    E = json.load(open(eloquent_path))['models']
    M = json.load(open(migrations_path))
    T = S['tables']
    mig_created = set(M.get('created_in_migrations', {}).keys())
    mig_raw_tables = {x['name'] for x in M['raw_by_kind'].get('create_table', [])}
    real = OrderedDict((k, t) for k, t in T.items() if t['columns'] and not t['partition_of'] and k != 'if')
    children = [t for t in T.values() if t['partition_of']]

    # ---------------- SCHEMA CATALOG ----------------
    out = []
    out.append('# Schema Catalog — Repository Baseline (Session 1.2, part A)\n')
    out.append('| | |\n|---|---|\n| **Source** | `laravel/database/sql/*.sql` (14 files) parsed statically at commit `d92b5cf` |\n'
               '| **Method** | `scripts/extract_schema.py` (stdlib text parser; no DB connection) |\n'
               '| **Evidence level** | **[Verified: repository]** — what the baseline SQL defines. NOT the live database. |\n'
               '| **Live verification** | Run `DATABASE/scripts/01_readonly_catalog_inspection.sql` on the server; reconcile against this catalog (Session 1.2, part B) |\n')
    out.append('How to read: every table below is created by the baseline SQL. Tables created only by migrations are listed in '
               '§1.3. Columns added/altered only by migrations are **not** in the per-column tables (see `DATABASE_SCHEMA.md` §6 for the migration delta index).\n')
    out.append('## 1. Inventory\n')
    out.append('### 1.1 Tables defined in baseline SQL — %d real tables, %d partition children\n' % (len(real), len(children)))
    by_dom = defaultdict(list)
    for k, t in real.items():
        by_dom[domain_of(k)].append(k)
    for d, _ in DOMAIN:
        names = by_dom.get(d, [])
        if not names:
            continue
        out.append(f'\n**{d}** ({len(names)})\n')
        out.append('| Table | Cols | PK | FKs | Idx | branch_id | RLS | Partition key | Soft-delete col |')
        out.append('|---|---|---|---|---|---|---|---|---|')
        for k in names:
            t = real[k]
            cols = [c for c in t['columns'] if not c.get('dropped_by')]
            sd = 'deleted_at' if any(c['name'] == 'deleted_at' for c in cols) else ''
            out.append(f"| `{k}` | {len(cols)} | {', '.join(t['pk']) or '—'} | {len([f for f in t['fks'] if not f['dropped_by']])} | "
                       f"{len(t['indexes'])} | {'Y' if any(c['name']=='branch_id' for c in cols) else '—'} | "
                       f"{'ENABLE+FORCE' if t['rls_forced'] else ('ENABLE' if t['rls_enabled'] else '—')} | "
                       f"{', '.join(t['partition_key']) if t['partition_key'] else '—'} | {sd} |")
    other = by_dom.get('Other', [])
    if other:
        out.append(f'\n**Unclassified** ({len(other)}): ' + ', '.join(f'`{k}`' for k in other))
    out.append('\n### 1.2 Partition children created by the baseline (monthly, 2026 only, plus `pre2026` and `default`)\n')
    parents = defaultdict(list)
    for t in children:
        parents[t['partition_of']].append(t['name'])
    for p, ch in parents.items():
        out.append(f"- `{p}` ({len(ch)}): " + ', '.join(f'`{c}`' for c in ch))
    out.append('\n> **[Unknown]** Partitions for 2027 and later are not created by the baseline. pg_partman maintenance exists '
               '(migration `2026_08_15_000004_…`); whether it has created 2027 partitions on production must be verified live.\n')
    out.append('\n### 1.3 Tables created only by migrations (not in baseline SQL)\n')
    out.append('| Table | Created by | Also created via raw SQL in migration |\n|---|---|---|')
    for k in sorted(mig_created | mig_raw_tables):
        if k in real or k.endswith('_default'):
            continue
        f = M['created_in_migrations'].get(k) or next((x['migration'] for x in M['raw_by_kind']['create_table'] if x['name'] == k), '—')
        out.append(f'| `{k}` | `{f}` | {"Y" if k in mig_raw_tables else ""} |')
    out.append('\n### 1.4 Views and materialized views (baseline)\n')
    out.append('| Name | Kind | Lines | Reads from | Source |\n|---|---|---|---|---|')
    for v in S['views']:
        out.append(f"| `{v['name']}` | {v['kind']} | {v['query_lines']} | {', '.join('`'+r+'`' for r in v['ref_tables'][:8])} | `{v['source']}` |")
    out.append('\n### 1.5 Functions (baseline) and triggers\n')
    out.append('| Function | Returns | Trigger fn | Language | SECURITY DEFINER | Writes | Raises | Source |\n|---|---|---|---|---|---|---|---|')
    for f in S['functions']:
        out.append(f"| `{f['name']}` | `{f['returns'][:40]}` | {'Y' if f['is_trigger'] else ''} | {f['language'] or ''} | "
                   f"{'Y' if f['security_definer'] else ''} | {', '.join(f['writes']) or '—'} | {len(f['raises'])} | `{f['source']}` |")
    out.append('\n| Trigger | Timing / events | Table | For | Function | Source |\n|---|---|---|---|---|---|')
    for t in S['triggers']:
        out.append(f"| `{t['name']}` | {t['timing']} {t['events']} | `{t['table']}` | {t['for_each'] or ''} | `{t['function']}` | `{t['source']}` |")
    out.append('\n### 1.6 Extensions and other DDL\n')
    out.append(f"- Extensions in baseline SQL: {', '.join(e['name'] for e in S['extensions'])} (plus `pg_trgm` from `postgres/init/01-init-database.sql`; `pg_cron`/`pg_partman` referenced by migrations — all to be confirmed live)")
    out.append('- Dynamic `DO $$ … $$` blocks: ' + '; '.join(f"`{d['source']}` ({d['exec_count']} EXECUTE)" for d in S['dynamic']))
    out.append('- `admin_employee.sql` is **MySQL** syntax (legacy app) — not PostgreSQL; ignore for the PostgreSQL schema.')
    out.append('\n### 1.7 Seed data shipped in the repository (counts only)\n')
    out.append('`basic_data_snapshot.sql` (generated 2026-07-30) inserts master/config rows. **Counts only are listed here — the file contains personal data and credential hashes (see the session security note).**\n')
    out.append('| Table | Rows (snapshot) |\n|---|---|')
    for k, v in sorted(S['seed_census'].items(), key=lambda kv: -kv[1]['count']):
        out.append(f'| `{k}` | {v["count"]} |')
    out.append('\n## 2. Column-level catalog\n')
    out.append('Conventions: `PK` primary key · `FK → table` declarative foreign key (the only ones in the baseline) · '
               '`G` generated stored column · `I` identity · `U` unique · `D` default · `ND` not null.\n')
    for d, _ in DOMAIN:
        names = by_dom.get(d, [])
        if not names:
            continue
        out.append(f'\n### 2.{[x[0] for x in DOMAIN].index(d)+1} {d}\n')
        for k in names:
            t = real[k]
            cols = [c for c in t['columns'] if not c.get('dropped_by')]
            flags = []
            if t['partition_key']:
                flags.append('PARTITION BY RANGE (' + ', '.join(t['partition_key']) + ')')
            if t['rls_forced']:
                flags.append('RLS ENABLE+FORCE')
            elif t['rls_enabled']:
                flags.append('RLS ENABLE')
            if t['with_options']:
                flags.append('WITH ' + t['with_options'])
            out.append(f"\n#### `{k}` — {len(cols)} columns{' · ' + ' · '.join(flags) if flags else ''}  `{t['source'][0]}`\n")
            out.append('| # | Column | Type | Null | Default | Notes |')
            out.append('|---|---|---|---|---|---|')
            for i, c in enumerate(cols, 1):
                notes = []
                if c['pk']:
                    notes.append('PK')
                if c['fk']:
                    fk = c['fk']
                    notes.append('FK → ' + fk['table'] + ('(' + ','.join(fk['columns']) + ')' if fk['columns'] else '') +
                                 (' ON DELETE ' + fk['on_delete'].upper() if fk['on_delete'] else ''))
                if c.get('fk_dropped_by'):
                    notes.append('FK dropped by migration')
                if c.get('generated') and c['generated'].get('kind') != 'identity':
                    notes.append('G = `' + c['generated']['kind'] + '`')
                if c.get('generated') and c['generated'].get('kind') == 'identity':
                    notes.append('I')
                if c['unique']:
                    notes.append('U')
                for ck in c['checks']:
                    notes.append('CHECK `' + ck + '`')
                if c.get('dropped_by'):
                    notes.append('DROPPED')
                if c.get('altered'):
                    notes.append(f"altered ×{len(c['altered'])}")
                typ = c['type'].replace('|', '\\|')
                dflt = (f"`{c['default']}`" if c['default'] else '').replace('|', '\\|')
                out.append(f"| {i} | `{c['name']}` | `{typ}` | {'ND' if not c['nullable'] else ''} | {dflt} | {' · '.join(notes)} |")
            cons = [c for c in t['fks'] + t['uniques'] + t['checks'] if not c['dropped_by']]
            if cons:
                out.append('\nTable constraints: ' + '; '.join(
                    f"`{c['name'] or '(auto)'}` {c['type'].upper()} " + (f"({', '.join(c['columns'])})" if c['columns'] else '') +
                    (f" → `{c['ref']['table']}`" if c['ref'] else '') + (f" `{c['expr']}`" if c['expr'] and c['type']=='check' else '')
                    for c in cons))
            if t['indexes']:
                idx = [i for i in S['indexes'] if i['table'] == k]
                out.append('\nIndexes: ' + '; '.join(
                    f"`{i['name']}`{' UNIQUE' if i['unique'] else ''} ({', '.join(i['columns'])[:70]})"
                    + (f" [{i['method']}]" if i['method'] != 'btree' else '') + (f" WHERE {i['where'][:50]}" if i['where'] else '')
                    for i in idx))
            if t['policies']:
                cmds = defaultdict(int)
                for p in S['policies']:
                    if p['table'] == k:
                        cmds[p['cmd']] += 1
                out.append('\nRLS policies: ' + ', '.join(f"{v}× {c_}" for c_, v in cmds.items()))
            if t['triggers']:
                out.append('\nTriggers: ' + ', '.join(f"`{n}`" for n in t['triggers']))
            if t['notes']:
                out.append('\nParser notes: ' + ' | '.join(n[:100] for n in t['notes'][:6]))
    with open(f'{out_dir}/SCHEMA_CATALOG_REPO_BASELINE.md', 'w', encoding='utf-8') as fh:
        fh.write('\n'.join(out) + '\n')

    # ---------------- ELOQUENT RELATIONSHIPS ----------------
    by_cls = {m['class_name']: m['table'] for m in E.values()}
    # resolve User
    by_cls.setdefault('User', 'users')
    out = []
    out.append('# Eloquent Relationships — Repository (Session 1.2, part A)\n')
    out.append('| | |\n|---|---|\n| **Source** | `laravel/app/Models/**/*.php` at commit `d92b5cf` |\n'
               '| **Method** | `scripts/extract_eloquent.py` — static parse of `$this->belongsTo/hasMany/…` calls |\n'
               '| **Coverage** | 97 model classes; 360 relation methods parsed (grep cross-check: 290 `belongsTo`, 66 `hasMany`, 4 `hasOne`, 2 `belongsToMany` — 2 `belongsTo` not captured by the parser) |\n'
               '| **Evidence level** | **[Verified: repository]** |\n')
    out.append('## 1. Models\n')
    out.append('| Model | Table | PK | Traits (selected) | Global scope | Relations |\n|---|---|---|---|---|---|')
    for m in sorted(E.values(), key=lambda m: m['table']):
        tr = [t for t in m['traits'] if t in ('SoftDeletes', 'AuditableMasterData', 'ApplySystemPolicyScope', 'BelongsToFiscalYear', 'HasFactory')]
        out.append(f"| `{m['class_name']}` | `{m['table']}` | {m['primary_key'] or 'id'} | {', '.join(tr) or '—'} | "
                   f"{', '.join(s[0] for s in m['global_scopes'] if s and s[0]) or '—'} | {len(m['relationships'])} |")
    out.append('\n## 2. Relationship edges (child → parent, `belongsTo`)\n')
    out.append('| Child table | FK column | → Parent table | Parent PK | Declarative FK in baseline | Child model method |\n|---|---|---|---|---|---|')
    edges = {}
    for m in E.values():
        for r in m['relationships']:
            if r['type'] == 'belongsTo' and r['foreign_key'] and r['target_table']:
                key = (m['table'], r['foreign_key'], by_cls.get(r['target'], r['target_table']))
                edges.setdefault(key, []).append(f"{m['class_name']}::{r['method']}")
    decl = set()
    for t in T.values():
        for fk in t['fks']:
            if fk['ref'] and not fk['dropped_by'] and len(fk['columns']) == 1:
                decl.add((t['name'], fk['columns'][0], fk['ref']['table']))
        for c in t['columns']:
            if c.get('fk') and not c.get('dropped_by') and not c.get('fk_dropped_by'):
                decl.add((t['name'], c['name'], c['fk']['table']))
    pk_of = {k: (', '.join(v['pk']) or 'id') for k, v in real.items()}
    out.append('This is the authoritative join list for the AI BI relationship catalogue. Of %d distinct `belongsTo` edges, **%d have a declarative FK in the baseline and %d are enforced only by application code** (or by trigger functions created in migrations — see `DATABASE_RELATIONSHIPS.md`).\n' % (len(edges), len(set(edges) & decl), len(set(edges) - decl)))
    for (child, fk, parent), methods in sorted(edges.items()):
        out.append(f"| `{child}` | `{fk}` | `{parent}` | `{pk_of.get(parent, 'id')}` | {'YES' if (child, fk, parent) in decl else '—'} | {', '.join(methods)} |")
    out.append('\n## 3. Reverse edges (parent → children, `hasMany` / `hasOne` / `belongsToMany`)\n')
    out.append('| Parent table | Child table | FK / pivot | Type | Method |\n|---|---|---|---|---|')
    for m in sorted(E.values(), key=lambda m: m['table']):
        for r in m['relationships']:
            if r['type'] in ('hasMany', 'hasOne'):
                out.append(f"| `{m['table']}` | `{r['target_table'] or r['target']}` | `{r['foreign_key'] or ''}` | {r['type']} | `{m['class_name']}::{r['method']}` |")
            elif r['type'] == 'belongsToMany':
                out.append(f"| `{m['table']}` | `{r['target_table'] or r['target']}` | pivot `{r['pivot']}` / `{r['foreign_key']}` | {r['type']} | `{m['class_name']}::{r['method']}` |")
    with open(f'{out_dir}/ELOQUENT_RELATIONSHIPS_REPO.md', 'w', encoding='utf-8') as fh:
        fh.write('\n'.join(out) + '\n')
    print('written', len(real), 'tables;', len(edges), 'belongsTo edges')


if __name__ == '__main__':
    main()
