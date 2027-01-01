#!/usr/bin/env python3
"""
reconcile_live.py — Session 1.2 part B: reconcile the LIVE catalog (parsed JSON from
parse_catalog.py) against the repository-derived baseline (schema_repo.json +
migrations_repo.json from the vendored extractors), and render Markdown.

Usage:
  python3 -I reconcile_live.py <catalog.json> <schema_repo.json> <migrations_repo.json> \
          <migrations_status.txt> <git_commit.txt> <repo_laravel_dir> <out_dir>

Outputs (in out_dir):
  recon.json                      — all computed facts (machine-readable)
  LIVE_VS_REPO_RECONCILIATION.md   — evidence appendix: table/column/object diffs
  SCHEMA_CATALOG_PRODUCTION.md     — column-level catalog of the live database

Pure stdlib. Reads untrusted text only. Schema metadata only — never copies row data
(the catalog contains none by construction).
"""
import collections
import json
import os
import re
import sys

CORE = [
    'branches', 'warehouses', 'products', 'product_categories', 'product_groups',
    'product_uom_conversions', 'units_of_measure', 'customers', 'customer_ledger',
    'customer_payments', 'invoice_payment_allocations', 'sales_draft_carts', 'sales_invoices',
    'sales_invoice_items', 'sales_invoice_dispatches', 'sales_invoice_dispatchers', 'sales_challans',
    'sales_challan_items', 'sales_returns', 'sales_return_items', 'stock_transactions',
    'warehouse_stock', 'stock_adjustments', 'stock_adjustment_items', 'stock_take_sessions',
    'stock_take_items', 'stock_take_warehouses', 'warehouse_transfers', 'warehouse_transfer_items',
    'damage_invoices', 'damage_invoice_items', 'purchase_orders', 'purchase_order_items',
    'purchase_receives', 'purchase_receive_items', 'purchase_returns', 'purchase_return_items',
    'branch_demands', 'branch_demand_items', 'journal_entries', 'journal_lines', 'employees',
    'users', 'fiscal_years', 'fiscal_periods',
]


def main():
    (cat_path, base_path, mig_path, status_path, git_path, laravel_dir, out_dir) = sys.argv[1:8]
    cat = json.load(open(cat_path, encoding='utf-8'))
    base = json.load(open(base_path, encoding='utf-8'))
    mig = json.load(open(mig_path, encoding='utf-8'))
    status_txt = open(status_path, encoding='utf-8').read()
    git_commit = open(git_path, encoding='utf-8').read().strip()
    os.makedirs(out_dir, exist_ok=True)

    def T(sid, ti=0):
        t = cat[sid]['tables'][ti]
        return [dict(zip(t['columns'], r)) for r in t['rows']], t['columns']

    R = {}  # recon facts

    # ---------------------------------------------------------------- U1 deploy
    ran = re.findall(r"^\s*(\S+)\s+\.+\s+\[(\d+)\]\s+Ran\s*$", status_txt, re.M)
    pending = re.findall(r"^\s*(\S+)\s+\.+\s+\[(\d+)\]\s+Pending\s*$", status_txt, re.M)
    repo_migs = sorted(f[:-4] for f in os.listdir(os.path.join(laravel_dir, 'database', 'migrations')) if f.endswith('.php'))
    ran_names = [r[0] for r in ran]
    R['u1'] = {
        'deployed_commit': git_commit,
        'migrations_ran': len(ran_names), 'migrations_pending': [p[0] for p in pending],
        'batches': dict(collections.Counter(r[1] for r in ran)),
        'repo_migration_files': len(repo_migs),
        'ran_not_in_repo': sorted(set(ran_names) - set(repo_migs)),
        'in_repo_not_ran': sorted(set(repo_migs) - set(ran_names)),
    }

    # ---------------------------------------------------------------- server / roles
    ident, _ = T('00')
    R['server'] = {k: ident[0][k] for k in ('server_version', 'inspection_role', 'database', 'transaction_read_only', 'server_started_at', 'inspected_at', 'server_timezone', 'search_path')}
    ext, _ = T('01')
    R['extensions'] = [e['extname'] for e in ext]
    roles, _ = T('02a')
    R['rcerp_app'] = next({k: r[k] for k in ('super', 'login', 'bypass_rls', 'create_db', 'member_of')} for r in roles if r['rolname'] == 'rcerp_app')
    R['role_count_total'] = len(roles)
    R['other_login_roles'] = len([r for r in roles if r['rolname'] not in ('postgres', 'rcerp_app')])  # count only — other apps' names not published
    dbset, _ = T('02c')
    R['db_role_settings'] = dbset
    paracl, _ = T('02d')
    R['parameter_acl_rows'] = len(paracl)
    schemas, _ = T('03')
    R['schemas'] = schemas
    grants, _ = T('04a')
    R['rcerp_app_grants'] = [(g['privilege_type'], g['objects']) for g in grants if g['grantee'] == 'rcerp_app']
    R['grantees'] = sorted(set(g['grantee'] for g in grants))
    defacl, _ = T('04c')
    R['default_acl_rows'] = len(defacl)
    settings, _ = T('05b')
    R['settings'] = {s['name']: (s['setting'], s['source']) for s in settings}

    # ---------------------------------------------------------------- relations
    rel, _ = T('06')
    R['relation_kinds'] = dict(collections.Counter(r['kind'] for r in rel))
    tables_live = sorted(r['name'] for r in rel if r['kind'] in ('table', 'partitioned'))
    R['tables_live'] = {'plain': sorted(r['name'] for r in rel if r['kind'] == 'table'),
                        'partitioned': sorted(r['name'] for r in rel if r['kind'] == 'partitioned')}
    R['table_owners'] = dict(collections.Counter(r['owner'] for r in rel if r['kind'] in ('table', 'partitioned')))
    R['matviews_live'] = sorted(r['name'] for r in rel if r['kind'] == 'matview')
    R['views_live'] = sorted(r['name'] for r in rel if r['kind'] == 'view')
    rel_by = {r['name']: r for r in rel}

    # ---------------------------------------------------------------- U4 partitions
    parents, _ = T('07a')
    children, _ = T('07b')
    pt = {}
    for p in parents:
        pt[p['parent']] = {'key': p['partition_key'], 'children': [], 'rls': p['rls']}
    for c in children:
        pt.setdefault(c['parent'], {'key': '', 'children': [], 'rls': ''})['children'].append(c)
    def year_set(chs):
        ys = set()
        for c in chs:
            m = re.search(r"FROM \('(\d{4})-(\d{2})", c['bound'])
            if m:
                ys.add(m.group(1))
        return ys
    psum = {}
    for pname, v in pt.items():
        chs = v['children']
        psum[pname] = {
            'key': v['key'], 'n_children': len(chs), 'rls': v['rls'],
            'has_default': any(c['bound'] == 'DEFAULT' for c in chs),
            'years': sorted(year_set(chs)),
            'n_2027': len([c for c in chs if "FROM ('2027-" in c['bound']]),
            'child_est_rows_sum': sum(int(c['est_rows']) for c in chs if c['est_rows'] not in ('', None)),
            'child_size_total': sum(parse_size(c['size']) for c in chs),
            'last_analyze_max': max((c['last_analyze'] for c in chs if c['last_analyze']), default=''),
        }
    R['partitions'] = psum
    R['partitions_without_2027'] = sorted(p for p, v in psum.items() if v['n_2027'] == 0)
    R['partitions_without_default'] = sorted(p for p, v in psum.items() if not v['has_default'])

    # ---------------------------------------------------------------- columns
    cols, _ = T('08')
    live_cols = collections.defaultdict(list)
    for c in cols:
        live_cols[c['table_name']].append(c)
    R['n_column_rows'] = len(cols)

    # ---------------------------------------------------------------- constraints / FKs (U6, U17)
    cons, cons_cols = T('10a')
    R['constraint_counts'] = dict(collections.Counter(c['contype'] for c in cons))
    fks_live = collections.defaultdict(list)
    for c in cons:
        if c['contype'] == 'f':
            m = re.match(r"FOREIGN KEY \(([^)]*)\) REFERENCES ([a-z_]+)\(([^)]*)\)", c['definition'].replace('\n', ' '))
            fks_live[c['table_name']].append({'name': c['conname'], 'def': c['definition'].replace('\n', ' '),
                                               'columns': m.group(1) if m else '?', 'ref': m.group(2) if m else '?'})
    R['fk_count_live'] = sum(len(v) for v in fks_live.values())
    R['fk_tables_live'] = len(fks_live)
    R['declarative_fk_targets_partitioned'] = sorted(set(f['ref'] for v in fks_live.values() for f in v if f['ref'] in R['tables_live']['partitioned']))
    ct = [c for c in cons if c['contype'] == 't']
    R['constraint_triggers'] = [{'table': c['table_name'], 'name': c['conname'], 'def': c['definition'].replace('\n', ' ')} for c in ct]
    tgt, _ = T('10b')
    R['fk_by_target_partitioned'] = [t for t in tgt if t['referenced_table'] in R['tables_live']['partitioned']]
    checks_core = collections.defaultdict(list)
    for c in cons:
        if c['contype'] == 'c' and c['table_name'] in CORE:
            checks_core[c['table_name']].append({'name': c['conname'], 'def': re.sub(r"::character varying|::text", "", c['definition'].replace('\n', ' '))})
    R['checks_core'] = checks_core

    # ---------------------------------------------------------------- indexes
    idx, _ = T('11a')
    R['index_count_live'] = len(idx)
    idx_core, _ = T('11b')
    R['index_core'] = idx_core

    # ---------------------------------------------------------------- RLS (U3, U5)
    pol, _ = T('12')
    R['policy_count_live'] = len(pol)
    R['policy_tables_live'] = sorted(set(p['tablename'] for p in pol))
    shapes = collections.Counter()
    for p in pol:
        q = (p['qual'] + ' ' + p['with_check']).replace('\n', ' ')
        if 'app.is_admin' in q and 'app.branch_id' in q: shapes['admin OR branch_id'] += 1
        elif 'app.is_admin' in q and 'OR false' in q: shapes['admin OR false (admin-only table)'] += 1
        elif 'app.is_admin' in q and 'EXISTS' in q: shapes['admin OR EXISTS(subquery)'] += 1
        elif 'app.is_admin' in q: shapes['admin OR other'] += 1
        else: shapes['other'] += 1
    R['policy_shapes'] = dict(shapes)
    rls, _ = T('12b')
    R['rls_tables_live'] = len(rls)
    R['rls_enabled_not_forced'] = [t['table_name'] for t in rls if t['enabled'] == 't' and t['forced'] != 't']
    R['rls_tables_no_policy'] = [t['table_name'] for t in rls if int(t['policies']) == 0]
    R['rls_tables_without_branch_id'] = sorted(t['table_name'] for t in rls if t['has_branch_id'] != 't')
    R['rls_policy_count_by_table'] = {t['table_name']: int(t['policies']) for t in rls}
    # branch_id presence for all tables (U5)
    R['core_tables_with_branch_id'] = [t for t in CORE if any(c['column'] == 'branch_id' for c in live_cols.get(t, []))]
    R['core_tables_without_branch_id'] = [t for t in CORE if t not in R['core_tables_with_branch_id']]
    R['core_tables_rls'] = [t for t in CORE if t in set(R['policy_tables_live'])]

    # ---------------------------------------------------------------- triggers / functions (U6, U7)
    trg, _ = T('13')
    R['trigger_count_live'] = len(trg)
    R['trigger_disabled'] = [(t['table_name'], t['tgname']) for t in trg if t['enabled'] not in ('O', 'A')]
    fn, _ = T('14a')
    fn_own = [f for f in fn if f['owner'] == 'rcerp_app']
    R['function_count_live_app'] = len(fn_own)
    R['function_count_live_total'] = len(fn)
    R['functions_cte_reports'] = sorted(f['proname'] for f in fn_own if f['proname'].startswith('rcerp_'))
    R['functions_fk_triggers'] = sorted(set(f['proname'] for f in fn_own if re.match(r'^fn_(fk|st_|je_|si_)', f['proname'])))
    R['functions_security_definer'] = sorted(set(f['proname'] for f in fn_own if f['security_definer'] == 't'))
    trig_fn = collections.defaultdict(set)
    for t in trg:
        trig_fn[t['function']].add(t['table_name'])
    R['fk_trigger_functions_used'] = {k: sorted(v) for k, v in trig_fn.items() if re.match(r'^fn_', k)}
    # constraint trigger -> function (from §13 rows with matching tgname)
    ct_fn = {}
    for t in trg:
        if t['tgname'] in set(c['name'] for c in R['constraint_triggers']):
            ct_fn.setdefault(t['tgname'], t['function'])
    R['constraint_trigger_function'] = ct_fn

    # ---------------------------------------------------------------- views / MVs (U12)
    views, vcols = T('15')
    R['view_defs'] = {v['name']: v['definition'] for v in views}
    mvstate, _ = T('15b')
    R['mv_state'] = {m['matview']: m for m in mvstate}

    # ---------------------------------------------------------------- stats (U14)
    st, _ = T('17')
    R['stats'] = {s['table_name']: s for s in st}
    R['stats_top'] = sorted(((int(s['est_live_rows']), s['table_name'], s['n_tup_ins']) for s in st), reverse=True)[:25]
    # children stats not in §17; use child sizes as proxy
    R['core_volume'] = {t: {'parent_live_rows': R['stats'].get(t, {}).get('est_live_rows', ''),
                            'n_tup_ins': R['stats'].get(t, {}).get('n_tup_ins', ''),
                            'partitioned': t in pt, 'child_size_total_kb': psum.get(t, {}).get('child_size_total', 0),
                            'years': psum.get(t, {}).get('years', [])} for t in CORE}

    # ---------------------------------------------------------------- vocab (18a/18b)
    vocab, _ = T('18b')
    R['vocab'] = vocab
    colstat, _ = T('18a')
    R['colstat_tables'] = sorted(set(c['tablename'] for c in colstat))

    # ---------------------------------------------------------------- connections (19)
    conn, _ = T('19')
    R['connections_total'] = sum(int(c['connections']) for c in conn)
    R['connections_rcerp'] = [(c['usename'], c['application_name'], c['state'], c['connections']) for c in conn if c['datname'] == 'rcerp']

    # ================================================================ REPO SIDE
    btables = base['tables']
    bnames = set(btables)
    bparents = set(t for t, v in btables.items() if v.get('partition_key') and not v.get('partition_of'))
    bplain = set(t for t, v in btables.items() if not v.get('partition_of'))
    created_mig = set(mig['created_in_migrations'])
    repo_tables = bplain | created_mig
    R['tables_only_live'] = sorted(set(tables_live) - repo_tables)
    ARTIFACTS = {'if', 'so', 'if_not_exists'}  # parser artefacts from "CREATE TABLE IF NOT EXISTS" variants
    R['tables_only_repo'] = sorted(t for t in (repo_tables - set(tables_live)) if t not in ARTIFACTS)
    R['tables_only_repo_dropped_by_migration'] = {
        'customer_payment_settlements': '2025_01_09_000001_drop_customer_payment_settlements_table.php (intentional drop)',
    }
    R['tables_created_by_migrations_present_live'] = sorted(created_mig & set(tables_live))
    # attribute only-live tables to migrations if possible
    attr = {}
    for t in R['tables_only_live']:
        hits = [mm['file'] for mm in mig['migrations'] if re.search(r"\b" + re.escape(t) + r"\b", json.dumps(mm))]
        attr[t] = hits[:3]
    R['tables_only_live_attributed'] = attr

    # column diff
    coldiff = {}
    for t in sorted(set(tables_live) & repo_tables):
        lc = {c['column']: c for c in live_cols.get(t, [])}
        bc = {c['name']: c for c in btables.get(t, {}).get('columns', [])}
        if not bc:
            continue
        only_live = sorted(set(lc) - set(bc))
        only_repo = sorted(set(bc) - set(lc))
        type_mis = sorted((c, bc[c]['type'], lc[c]['data_type']) for c in set(lc) & set(bc)
                          if not types_equal(bc[c]['type'], lc[c]['data_type']))
        if only_live or only_repo or type_mis:
            coldiff[t] = {'only_live': only_live, 'only_repo': only_repo, 'type_mismatch': type_mis}
    R['column_diff_tables'] = len(coldiff)
    R['column_diff'] = coldiff
    R['column_diff_core'] = {t: v for t, v in coldiff.items() if t in CORE}
    # attribute core-table only-live columns to migrations
    colattr = {}
    for t, v in R['column_diff_core'].items():
        for c in v['only_live']:
            hits = [mm['file'] for mm in mig['migrations'] if re.search(r"\b" + re.escape(c) + r"\b", json.dumps(mm)) and re.search(r"\b" + re.escape(t) + r"\b", json.dumps(mm))]
            colattr[f'{t}.{c}'] = hits[:2]
    # columns added by loop-based migrations carry {$table} placeholders in the source, so the
    # text search misses them — attribute them from the migration sources read during 1.2B
    MANUAL_ATTR = {
        'fiscal_year_id': '2026_10_16_000001_add_fiscal_year_id_to_operational_tables.php (loop over tables)',
        'deleted_at': '2025_01_23_000002_add_soft_deletes_to_transactional_tables.php (loop over tables)',
        'consumed_qty': '2026_10_18_000007_add_consumed_qty_to_branch_demand_items.php',
        'consumed_qty_updated_at': '2026_10_18_000007_add_consumed_qty_to_branch_demand_items.php',
        'receiving_branch_id': '2026_10_18_000008_backfill_branch_demand_item_id.php / 2026_10_18_000009 (align branch_demand_items)',
        'below_min_override_id': '2026_10_17_000004_add_price_classification_to_sales_invoice_items.php',
        'remember_token': '2025_01_02_000001_create_auth_support_tables.php (Laravel auth support)',
        'updated_at': '2026_10_23_000003_add_updated_at_to_stock_take_warehouses.php',
        'stock_value': '2025_01_20_000000_add_generated_columns.php (GENERATED qty × avg_cost)',
    }
    for k, v in colattr.items():
        if not v:
            col = k.split('.')[-1]
            colattr[k] = [MANUAL_ATTR[col]] if col in MANUAL_ATTR else []
    R['core_only_live_columns_attributed'] = colattr

    # baseline vs live FK sets for partitioned tables (U17)
    fk_cmp = {}
    for t in sorted(set(R['tables_live']['partitioned'])):
        bl = {(f['name'], tuple(f['columns']), f['ref']['table']) for f in btables.get(t, {}).get('fks', []) if not f.get('dropped_by')}
        lv = {(f['name'], tuple(x.strip() for x in f['columns'].split(',')), f['ref']) for f in fks_live.get(t, [])}
        fk_cmp[t] = {'baseline_fks': len(bl), 'live_fks': len(lv),
                     'baseline_only': sorted(f[0] for f in bl - lv), 'live_only': sorted(f[0] for f in lv - bl)}
    R['fk_compare_partitioned'] = fk_cmp
    R['baseline_fk_edges'] = sum(len(v.get('fks', [])) for v in btables.values())
    R['baseline_policies'] = len(base['policies'])
    R['baseline_rls_tables'] = sorted(t for t, v in btables.items() if v.get('rls_enabled'))
    R['baseline_functions'] = sorted(f['name'] if isinstance(f, dict) else f for f in base['functions'])
    R['baseline_views'] = sorted(v['name'] if isinstance(v, dict) else v for v in base['views'])
    R['baseline_indexes'] = len(base['indexes'])
    R['rls_added_live_vs_baseline'] = sorted(set(R['policy_tables_live']) - set(R['baseline_rls_tables']))
    R['rls_in_baseline_not_live'] = sorted(set(R['baseline_rls_tables']) - set(R['policy_tables_live']))
    live_app_fn = set(f['proname'] for f in fn_own)
    R['functions_baseline_not_live'] = sorted(set(R['baseline_functions']) - live_app_fn)
    R['views_only_live'] = sorted(set(R['views_live']) - set(R['baseline_views']))
    R['views_baseline_not_live'] = sorted(set(R['baseline_views']) - set(R['views_live'] + R['matviews_live']))

    # sequences (U13)
    seqs, _ = T('16')
    R['sequence_count'] = len(seqs)
    R['seq_owned_by_partitioned_parent'] = [(s['sequence'], s['owned_by_table'], s['owned_by_column']) for s in seqs if s['owned_by_table'] in R['tables_live']['partitioned']]
    si_id = next((c for c in live_cols['sales_invoices'] if c['column'] == 'id'), None)
    st_id = next((c for c in live_cols['stock_transactions'] if c['column'] == 'id'), None)
    R['sales_invoices_id'] = si_id
    R['stock_transactions_id'] = st_id

    # ---------------------------------------------------------------- write
    json.dump(R, open(os.path.join(out_dir, 'recon.json'), 'w', encoding='utf-8'), indent=1, default=str)
    write_reconciliation_md(R, os.path.join(out_dir, 'LIVE_VS_REPO_RECONCILIATION.md'))
    write_catalog_md(R, live_cols, cons, idx, trg, pt, rel_by, os.path.join(out_dir, 'SCHEMA_CATALOG_PRODUCTION.md'))
    # console summary
    def p(k, v=None):
        print(f"{k}: {json.dumps(v if v is not None else R[k], default=str)}")
    p('u1'); p('extensions'); p('rcerp_app'); p('db_role_settings'); p('relation_kinds')
    p('tables_only_live'); p('tables_only_repo'); p('column_diff_tables'); p('column_diff_core')
    p('fk_count_live'); p('fk_tables_live'); p('declarative_fk_targets_partitioned'); p('n_constraint_triggers', len(R['constraint_triggers']))
    p('fk_compare_partitioned'); p('policy_count_live'); p('rls_tables_live'); p('policy_shapes')
    p('rls_tables_without_branch_id'); p('rls_added_live_vs_baseline'); p('rls_in_baseline_not_live')
    p('partitions_without_2027'); p('partitions_without_default'); p('index_count_live'); p('baseline_indexes')
    p('function_count_live_app'); p('functions_fk_triggers'); p('fk_trigger_functions_used'); p('constraint_trigger_function')
    p('functions_baseline_not_live'); p('views_only_live'); p('views_baseline_not_live')
    p('core_tables_without_branch_id'); p('core_tables_rls'); p('seq_owned_by_partitioned_parent'); p('sales_invoices_id')
    p('core_volume'); p('stats_top'); p('vocab'); p('colstat_tables'); p('connections_total'); p('connections_rcerp')


def parse_size(s):
    s = s.strip()
    m = re.match(r"([\d.]+)\s*(bytes|kB|MB|GB)", s)
    if not m:
        return 0
    v = float(m.group(1)); u = m.group(2)
    return int(v * {'bytes': 1 / 1024, 'kB': 1, 'MB': 1024, 'GB': 1024 * 1024}[u])


def types_equal(bt, lt):
    bt = re.sub(r"\s+", "", bt).lower().replace('charactervarying', 'varchar')
    lt = re.sub(r"\s+", "", lt).lower().replace('charactervarying', 'varchar')
    if bt == lt:
        return True
    # "double precision" vs "float8", timestamp precision
    bt = bt.replace('timestampwithouttimezone', 'timestamp').replace('timestamptz', 'timestamp with time zone')
    lt = lt.replace('timestampwithouttimezone', 'timestamp')
    return bt == lt or bt.startswith(lt) or lt.startswith(bt)


def md_table(headers, rows):
    out = ["| " + " | ".join(headers) + " |", "|" + "---|" * len(headers)]
    for r in rows:
        out.append("| " + " | ".join(str(x).replace("|", "\\|").replace("\n", " ") for x in r) + " |")
    return "\n".join(out)


def write_reconciliation_md(R, path):
    L = []
    L.append("# Live vs Repository — Reconciliation (Session 1.2 part B)\n")
    L.append("Generated by `scripts/extract/reconcile_live.py` from the owner-run read-only catalog inspection (2027-01-01 21:41 UTC) and the repository-derived baseline at the deployed commit. Schema metadata only.\n")
    L.append("## 1. Deployment identity (U1)\n")
    L.append(md_table(["Item", "Value"], [
        ["Deployed commit", f"`{R['u1']['deployed_commit'][:7]}`"],
        ["Migrations ran", R['u1']['migrations_ran']], ["Migrations pending", len(R['u1']['migrations_pending'])],
        ["Migration batches", json.dumps(R['u1']['batches'])],
        ["Repo migration files", R['u1']['repo_migration_files']],
        ["Ran but not in repo", R['u1']['ran_not_in_repo'] or "none"],
        ["In repo but not ran", R['u1']['in_repo_not_ran'] or "none"],
        ["Server", R['server']['server_version'].split(',')[0]], ["Inspection role", R['server']['inspection_role']],
        ["Server started", R['server']['server_started_at'][:19] + " UTC"], ["Inspected at", R['server']['inspected_at'][:19] + " UTC"],
        ["Extensions", ", ".join(R['extensions'])],
    ]))
    L.append("\n## 2. Relation inventory\n")
    L.append(md_table(["Kind", "Live"], [[k, v] for k, v in sorted(R['relation_kinds'].items())]))
    L.append("\n### Tables only live (not in baseline SQL nor created by a migration)\n")
    L.append(md_table(["Table", "Migrations mentioning it"], [[t, ", ".join(v) or "—"] for t, v in R['tables_only_live_attributed'].items()]) or "none")
    L.append("\n### Tables only in repository (baseline/migration) — absent live\n")
    L.append("\n".join(f"- `{t}`" for t in R['tables_only_repo']) or "none")
    L.append("\n## 3. Column-level differences (baseline vs live, per table)\n")
    L.append(f"Tables with differences: **{R['column_diff_tables']}**. Only columns absent from the baseline SQL are listed (most were added by later migrations); type mismatches are listed separately.\n")
    rows = []
    for t, v in sorted(R['column_diff'].items()):
        rows.append([f"`{t}`" + (" ★" if t in CORE else ""), ", ".join(f"`{c}`" for c in v['only_live']) or "—",
                     ", ".join(f"`{c}`" for c in v['only_repo']) or "—",
                     "; ".join(f"`{c}`: {a} → {b}" for c, a, b in v['type_mismatch']) or "—"])
    L.append(md_table(["Table (★ = core)", "Live-only columns", "Baseline-only columns (absent live)", "Type mismatch (baseline → live)"], rows))
    L.append("\n### Attribution of core-table live-only columns to migrations\n")
    L.append(md_table(["Column", "Migration(s)"], [[f"`{k}`", ", ".join(v) or "not found in indexed migrations (raw SQL or manual)"] for k, v in sorted(R['core_only_live_columns_attributed'].items())]))
    L.append("\n## 4. Foreign keys — baseline vs live\n")
    L.append(md_table(["Metric", "Baseline (SQL)", "Live"], [
        ["Declarative FK edges", R['baseline_fk_edges'], R['fk_count_live']],
        ["Tables with FKs", "74", R['fk_tables_live']],
        ["Constraint triggers (trigger-enforced)", "n/a", len(R['constraint_triggers'])],
        ["Declarative FK targets that are partitioned", "0", R['declarative_fk_targets_partitioned'] or "none"],
    ]))
    L.append("\n### Outgoing FKs of partitioned tables (U17)\n")
    L.append(md_table(["Partitioned table", "Baseline FKs", "Live FKs", "In baseline, absent live", "Live only"],
                      [[f"`{t}`", v['baseline_fks'], v['live_fks'], ", ".join(v['baseline_only']) or "—", ", ".join(v['live_only']) or "—"] for t, v in R['fk_compare_partitioned'].items()]))
    L.append("\n### Constraint triggers = trigger-enforced relationships (U6)\n")
    L.append(md_table(["Table", "Trigger", "Function", "Definition"], [[f"`{c['table']}`", f"`{c['name']}`", f"`{R['constraint_trigger_function'].get(c['name'], '?')}`", f"`{c['def']}`"] for c in R['constraint_triggers']]))
    L.append("\n### Declarative FKs referencing partitioned tables\n")
    L.append(md_table(["Referenced (partitioned)", "FK count", "Referencing tables"], [[f"`{t['referenced_table']}`", t['fk_constraints'], t['referencing_tables']] for t in R['fk_by_target_partitioned']]))
    L.append("\n## 5. Row-level security — baseline vs live (U3, U5)\n")
    L.append(md_table(["Metric", "Baseline", "Live"], [
        ["Tables with RLS", len(R['baseline_rls_tables']), R['rls_tables_live']],
        ["Policies", R['baseline_policies'], R['policy_count_live']],
        ["RLS enabled but NOT forced", "0", R['rls_enabled_not_forced'] or "none"],
        ["RLS tables without any policy", "0", R['rls_tables_no_policy'] or "none"],
    ]))
    L.append("\nPolicy shapes (live): " + json.dumps(R['policy_shapes']) + "\n")
    L.append("RLS added live vs baseline (" + str(len(R['rls_added_live_vs_baseline'])) + "): " + ", ".join(f"`{t}`" for t in R['rls_added_live_vs_baseline']) + "\n")
    L.append("RLS in baseline but not live: " + (", ".join(f"`{t}`" for t in R['rls_in_baseline_not_live']) or "none") + "\n")
    L.append("RLS tables **without** a `branch_id` column (" + str(len(R['rls_tables_without_branch_id'])) + "): " + ", ".join(f"`{t}`" for t in R['rls_tables_without_branch_id']) + "\n")
    L.append("\nDatabase-level GUC defaults (`pg_db_role_setting`): `" + json.dumps(R['db_role_settings']) + "`  · parameter-level ACLs: " + str(R['parameter_acl_rows']) + "\n")
    L.append("\n## 6. Partitions (U4, U15)\n")
    L.append(md_table(["Parent", "Key", "Children", "Default", "Years", "2027 children", "RLS", "Child size (kB)", "Last ANALYZE (max)"],
                      [[f"`{p}`", v['key'], v['n_children'], "yes" if v['has_default'] else "**NO**", ", ".join(v['years']), v['n_2027'], v['rls'], v['child_size_total'], v['last_analyze_max'][:10]] for p, v in sorted(R['partitions'].items())]))
    L.append(f"\nParents without 2027 partitions ({len(R['partitions_without_2027'])}): " + ", ".join(f"`{p}`" for p in R['partitions_without_2027']) + "\n")
    L.append("Schemas live: " + ", ".join(f"`{s['schema']}` ({s['tables']} tables)" for s in R['schemas']) + " — no `archive` schema; pg_partman/pg_cron not installed (§01).\n")
    L.append("\n## 7. Indexes (core tables)\n")
    L.append(f"Live indexes on non-partition relations: **{R['index_count_live']}** (baseline SQL: {R['baseline_indexes']}).\n")
    L.append(md_table(R['index_core'][0].keys() if R['index_core'] and isinstance(R['index_core'][0], dict) else ["table"], [[v for v in r.values()] for r in R['index_core']]) if R['index_core'] else "")
    L.append("\n## 8. Functions, views, materialized views (U7, U12)\n")
    L.append(md_table(["Metric", "Value"], [
        ["Functions owned by rcerp_app (live)", R['function_count_live_app']],
        ["Baseline SQL functions", len(R['baseline_functions'])],
        ["Baseline functions absent live", ", ".join(f"`{f}`" for f in R['functions_baseline_not_live']) or "none"],
        ["CTE report functions (`rcerp_*`)", ", ".join(f"`{f}`" for f in R['functions_cte_reports'])],
        ["FK / trigger helper functions (`fn_*`)", ", ".join(f"`{f}`" for f in R['functions_fk_triggers'])],
        ["SECURITY DEFINER functions", ", ".join(f"`{f}`" for f in R['functions_security_definer'])],
        ["Live materialized views", ", ".join(f"`{m}`" for m in R['matviews_live'])],
        ["Live views", ", ".join(f"`{v}`" for v in R['views_live'])],
        ["Views only live (not in baseline)", ", ".join(f"`{v}`" for v in R['views_only_live']) or "none"],
        ["Baseline views absent live", ", ".join(f"`{v}`" for v in R['views_baseline_not_live']) or "none"],
        ["Triggers (non-internal, non-partition)", R['trigger_count_live']],
        ["Disabled triggers", R['trigger_disabled'] or "none"],
    ]))
    L.append("\n### Materialized view state\n")
    L.append(md_table(["Matview", "Populated", "Indexes", "Size", "Est. rows", "Last ANALYZE", "Last autoANALYZE"],
                      [[f"`{m['matview']}`", m['ispopulated'], m['indexes'], m['size'], m['est_rows'], m['last_analyze'][:19], m['last_autoanalyze'][:19]] for m in R['mv_state'].values()]))
    L.append("\n## 9. Privileges and connection settings (U8)\n")
    L.append(md_table(["Item", "Value"], [
        ["`rcerp_app` super / login / bypass_rls / create_db", f"{R['rcerp_app']['super']} / {R['rcerp_app']['login']} / {R['rcerp_app']['bypass_rls']} / {R['rcerp_app']['create_db']}"],
        ["`rcerp_app` grants", "; ".join(f"{p} on {n} objects" for p, n in R['rcerp_app_grants'])],
        ["Roles holding table grants", ", ".join(f"`{g}`" for g in R['grantees'])],
        ["Default privileges (pg_default_acl rows)", R['default_acl_rows']],
        ["Table owners", json.dumps(R['table_owners'])],
        ["Roles on the cluster", f"{R['role_count_total']} total ({R['other_login_roles']} belong to other applications — names withheld)"],
        ["max_connections", R['settings'].get('max_connections', ('?',))[0]],
        ["Connections at inspection", f"{R['connections_total']} (rcerp: {json.dumps(R['connections_rcerp'])})"],
        ["enable_partitionwise_join / aggregate", f"{R['settings'].get('enable_partitionwise_join', ('?',))[0]} / {R['settings'].get('enable_partitionwise_aggregate', ('?',))[0]}"],
        ["max_locks_per_transaction", R['settings'].get('max_locks_per_transaction', ('?',))[0]],
        ["shared_buffers / effective_cache_size / work_mem", f"{R['settings'].get('shared_buffers', ('?',))[0]}×8kB / {R['settings'].get('effective_cache_size', ('?',))[0]}×8kB / {R['settings'].get('work_mem', ('?',))[0]}kB"],
        ["server_timezone / datestyle", f"{R['server']['server_timezone']}"],
    ]))
    L.append("\n## 10. Volume indicators (U14) — `pg_stat_all_tables`, cumulative since 2026-08-20\n")
    L.append(md_table(["Table", "Live rows (est.)", "Inserts (cumulative)", "Updates", "Deletes", "Seq scans", "Idx scans", "Last autoANALYZE"],
                      [[f"`{n}`", r, s['n_tup_ins'], s['n_tup_upd'], s['n_tup_del'], s['seq_scan'], s['idx_scan'], s['last_autoanalyze'][:19]] for r, n, _ in R['stats_top'] for s in [R['stats'][n]]]))
    L.append("\nPartitioned parents show 0 in `pg_stat_all_tables` (counters live on children); child sizes from §07b:\n")
    L.append(md_table(["Core table", "Parent live rows", "Partitioned", "Partition years", "Total child size (kB)"],
                      [[f"`{t}`", v['parent_live_rows'], "yes" if v['partitioned'] else "no", ", ".join(v['years']) or "—", v['child_size_total_kb'] or "—"] for t, v in R['core_volume'].items()]))
    L.append("\n## 11. CHECK-constraint vocabularies on core tables (live)\n")
    for t, cs in sorted(R['checks_core'].items()):
        for c in cs:
            L.append(f"- `{t}` · `{c['name']}`: `{c['def']}`")
    L.append("\n## 12. Planner vocabulary in use (§18b — `pg_stats.most_common_vals`)\n")
    L.append(md_table(["Table", "Column", "Values in use", "Frequencies"], [[f"`{v['tablename']}`", f"`{v['attname']}`", f"`{v['values_in_use']}`", v['frequencies']] for v in R['vocab']]))
    L.append("\nTables with planner column statistics (§18a): " + ", ".join(f"`{t}`" for t in R['colstat_tables']) + "\n")
    L.append("\n## 13. Sequences owned by partitioned parents (U13)\n")
    L.append(md_table(["Sequence", "Table", "Column"], [[f"`{s}`", f"`{t}`", f"`{c}`"] for s, t, c in R['seq_owned_by_partitioned_parent']]))
    L.append(f"\n- `sales_invoices.id`: `{json.dumps(R['sales_invoices_id'])}`")
    L.append(f"- `stock_transactions.id`: `{json.dumps(R['stock_transactions_id'])}`\n")
    open(path, 'w', encoding='utf-8').write("\n".join(L).rstrip("\n") + "\n")


def write_catalog_md(R, live_cols, cons, idx, trg, pt, rel_by, path):
    by_t_cons = collections.defaultdict(list)
    for c in cons:
        by_t_cons[c['table_name']].append(c)
    by_t_idx = collections.defaultdict(list)
    for i in idx:
        by_t_idx[i['tablename']].append(i)
    by_t_trg = collections.defaultdict(list)
    for t in trg:
        by_t_trg[t['table_name']].append(t)
    L = ["# Schema Catalog — PRODUCTION (live, 2027-01-01 UTC)\n",
         "Generated by `scripts/extract/parse_catalog.py` + `reconcile_live.py` from the owner-run read-only inspection. Column-level catalog of the live `rcerp` database at deployed commit `" + R['u1']['deployed_commit'][:7] + "`. Schema metadata only — no row data. Compare with `SCHEMA_CATALOG_REPO_BASELINE.md`.\n",
         "Legend: PK = primary key column · NN = NOT NULL · gen = generated/identity. Partitioned parents show their children count and bounds coverage.\n"]
    order = R['tables_live']['partitioned'] + R['tables_live']['plain']
    for t in order:
        r = rel_by.get(t, {})
        L.append(f"\n## `{t}`\n")
        meta = []
        meta.append(f"kind: {r.get('kind')}")
        if t in pt:
            v = R['partitions'][t]
            meta.append(f"partition key: `{v['key']}` · children: {v['n_children']} · years: {', '.join(v['years'])} · default: {'yes' if v['has_default'] else 'NO'} · 2027 children: {v['n_2027']}")
        meta.append(f"RLS: {'enabled' if r.get('rls') == 't' else 'no'}" + (" (forced)" if r.get('rls_forced') == 't' else ""))
        s = R['stats'].get(t)
        if s and s['est_live_rows']:
            meta.append(f"rows≈{s['est_live_rows']}")
        if r.get('total_size'):
            meta.append(f"size {r['total_size']}")
        L.append("_" + " · ".join(meta) + "_\n")
        L.append(md_table(["#", "Column", "Type", "NN", "Default / identity / generated"], [[c['pos'], f"`{c['column']}`", f"`{c['data_type']}`", "NN" if c['not_null'] == 't' else "", (f"default `{c['default_value']}`" if c['default_value'] else "") + (f" identity({c['identity']})" if c['identity'] else "") + (f" generated `{c['generation_expression']}`" if c['generation_expression'] else "")] for c in live_cols.get(t, [])]))
        cs = by_t_cons.get(t, [])
        if cs:
            L.append("")
            L.append(md_table(["Constraint", "Type", "Definition"], [[f"`{c['conname']}`", {'p': 'PK', 'f': 'FK', 'u': 'UNIQUE', 'c': 'CHECK', 't': 'CONSTRAINT TRIGGER', 'x': 'EXCLUDE'}.get(c['contype'], c['contype']), f"`{c['definition']}`"] for c in cs]))
        ix = by_t_idx.get(t, [])
        if ix:
            L.append("")
            L.append("Indexes (" + str(len(ix)) + "): " + ", ".join(f"`{i['indexname']}`" for i in ix))
        tg = by_t_trg.get(t, [])
        if tg:
            L.append("")
            L.append("Triggers (" + str(len(tg)) + "): " + ", ".join(f"`{x['tgname']}`→`{x['function']}()`" for x in tg))
    open(path, 'w', encoding='utf-8').write("\n".join(L).rstrip("\n") + "\n")


if __name__ == "__main__":
    main()
