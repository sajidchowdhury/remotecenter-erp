#!/usr/bin/env python3
"""
index_migrations.py — index Laravel migrations (PHP) for RC_ERP.

Pure-stdlib text parser; never executes PHP. For each migration it extracts:
  Schema::create / table / drop / rename targets, column operations, index/FK ops,
  raw SQL issued via DB::statement/unprepared/select (heredoc or quoted), and
  classifies raw DDL (trigger, function, policy, index, RLS, partition ops).

Usage: python3 -I index_migrations.py <migrations_dir> <out.json>
"""
import json
import os
import re
import sys
from collections import OrderedDict, defaultdict

COL_METHODS = ('string', 'char', 'text', 'mediumText', 'longText', 'integer', 'tinyInteger', 'smallInteger',
               'mediumInteger', 'bigInteger', 'unsignedInteger', 'unsignedTinyInteger', 'unsignedSmallInteger',
               'unsignedMediumInteger', 'unsignedBigInteger', 'id', 'foreignId', 'foreignIdFor', 'decimal',
               'float', 'double', 'boolean', 'date', 'dateTime', 'dateTimeTz', 'timestamp', 'timestampTz',
               'time', 'year', 'json', 'jsonb', 'uuid', 'binary', 'enum', 'set', 'point', 'geography',
               'computed', 'rememberToken', 'softDeletes', 'softDeletesTz', 'timestamps', 'timestampsTz',
               'nullableTimestamps', 'ipAddress', 'macAddress', 'ulid', 'tinyText', 'vector')
COL_RE = re.compile(r'->(' + '|'.join(COL_METHODS) + r')\(\s*["\']?([A-Za-z_][A-Za-z0-9_]*)?', re.I)
OP_RE = re.compile(r'->(dropColumn|renameColumn|dropForeign|foreign|dropUnique|unique|dropIndex|index|primary|'
                   r'dropPrimary|dropConstrainedForeignId|dropMorphs|renameIndex|fullText|spatialIndex|'
                   r'dropFullText|dropSpatialIndex|change|dropConstrainedForeignIdFor)\(\s*([^;]*?)\)', re.S)
SCHEMA_RE = re.compile(r'Schema::(create|table|drop|dropIfExists|rename|hasTable|hasColumn|getColumnType)\(\s*'
                       r'["\']([A-Za-z0-9_]+)["\']', re.I)
DB_RE = re.compile(r'DB::(statement|unprepared|select|selectOne|affectingStatement|insert|update|delete|raw)\s*\(')
HEREDOC_RE = re.compile(r'<<<\s*["\']?([A-Za-z_][A-Za-z0-9_]*)["\']?\r?\n(.*?)\r?\n\1\s*[,);]', re.S)
RAW_KINDS = [
    (r'^\s*create\s+(?:or\s+replace\s+)?(?:constraint\s+)?trigger\s+("?[a-z_0-9]+"?)\s+(before|after|instead\s+of)\s+(.*?)\s+on\s+("?([a-z_0-9]+)"?)',
     'trigger'),
    (r'^\s*create\s+(?:or\s+replace\s+)?function\s+("?([a-z_0-9]+)"?)', 'function'),
    (r'^\s*create\s+policy\s+("?([a-z_0-9]+)"?)\s+on\s+("?([a-z_0-9]+)"?)', 'policy'),
    (r'^\s*create\s+(unique\s+)?index\s+(?:concurrently\s+)?(?:if\s+not\s+exists\s+)?("?([a-z_0-9]+)"?)\s+on\s+(?:only\s+)?("?([a-z_0-9]+)"?)', 'index'),
    (r'^\s*create\s+(?:or\s+replace\s+)?(?:materialized\s+)?view\s+("?([a-z_0-9]+)"?)', 'view'),
    (r'^\s*create\s+table\s+(?:if\s+not\s+exists\s+)?("?([a-z_0-9]+)"?)', 'create_table'),
    (r'^\s*alter\s+table\s+(?:only\s+)?("?([a-z_0-9]+)"?)\s+(.*)', 'alter_table'),
    (r'^\s*drop\s+trigger\s+(?:if\s+exists\s+)?("?([a-z_0-9]+)"?)', 'drop_trigger'),
    (r'^\s*drop\s+function\s+(?:if\s+exists\s+)?("?([a-z_0-9]+)"?)', 'drop_function'),
    (r'^\s*drop\s+policy\s+(?:if\s+exists\s+)?("?([a-z_0-9]+)"?)', 'drop_policy'),
    (r'^\s*drop\s+index\s+(?:if\s+exists\s+)?("?([a-z_0-9]+)"?)', 'drop_index'),
    (r'^\s*drop\s+(?:materialized\s+)?view\s+(?:if\s+exists\s+)?("?([a-z_0-9]+)"?)', 'drop_view'),
    (r'^\s*drop\s+table\s+(?:if\s+exists\s+)?("?([a-z_0-9]+)"?)', 'drop_table'),
    (r'^\s*refresh\s+materialized\s+view\s+(concurrently\s+)?("?([a-z_0-9]+)"?)', 'refresh_mv'),
    (r'^\s*create\s+extension\s+(?:if\s+not\s+exists\s+)?(\w+)', 'extension'),
    (r'^\s*create\s+schema\s+(?:if\s+not\s+exists\s+)?(\w+)', 'schema'),
    (r'^\s*create\s+role\s+(\w+)|^\s*grant\s+|^\s*revoke\s+|^\s*alter\s+role\s+', 'role_grant'),
    (r'^\s*alter\s+database\s+', 'alter_database'),
    (r'^\s*alter\s+system\s+', 'alter_system'),
    (r'^\s*comment\s+on\s+', 'comment'),
    (r'^\s*(update|delete\s+from|insert\s+into)\s+("?([a-z_0-9]+)"?)', 'dml'),
    (r'^\s*(with|select)\b', 'query'),
    (r'^\s*do\s+\$', 'do_block'),
    (r'^\s*(truncate|lock|set|analyze|vacuum|reindex|cluster)\b', 'misc'),
]


def match_paren(text, open_idx):
    depth, i, n, state = 0, open_idx, len(text), 'code'
    while i < n:
        ch = text[i]
        if state == 'squote':
            if ch == '\\':
                i += 1
            elif ch == "'":
                state = 'code'
        elif state == 'dquote':
            if ch == '\\':
                i += 1
            elif ch == '"':
                state = 'code'
        else:
            if ch == "'":
                state = 'squote'
            elif ch == '"':
                state = 'dquote'
            elif ch == '(':
                depth += 1
            elif ch == ')':
                depth -= 1
                if depth == 0:
                    return i
        i += 1
    return -1


def unquote(arg):
    arg = arg.strip()
    if arg.startswith(("'", '"')):
        q = arg[0]
        out, i = [], 1
        while i < len(arg):
            c = arg[i]
            if c == '\\' and i + 1 < len(arg):
                out.append(arg[i + 1])
                i += 2
                continue
            if c == q:
                break
            out.append(c)
            i += 1
        return ''.join(out)
    return arg


def classify_sql(sql):
    """Split a raw SQL blob into statements and classify each (best effort)."""
    out = []
    for stmt in re.split(r';\s*\n|\s;\s*$', sql.strip(), flags=re.M):
        s = re.sub(r'--[^\n]*', '', stmt).strip()
        if not s:
            continue
        # strip format() wrapper markers
        low = s.lower()
        kind, name, table, detail = 'other', None, None, s[:160]
        for pat, k in RAW_KINDS:
            m = re.match(pat, s, re.I | re.S)
            if m:
                groups = [g for g in m.groups() if g]
                kind = k
                if k == 'trigger':
                    table = groups[-1].strip('"')
                    name = groups[0].strip('"')
                elif k in ('function', 'drop_trigger', 'drop_function', 'drop_policy', 'drop_index', 'drop_view',
                           'drop_table', 'refresh_mv', 'view', 'create_table'):
                    name = groups[0].strip('"')
                    if k == 'create_table':
                        table = name
                elif k in ('policy', 'index'):
                    name, table = groups[-2].strip('"'), groups[-1].strip('"')
                elif k == 'alter_table':
                    table = groups[0].strip('"')
                    rest = groups[1].lower() if len(groups) > 1 else ''
                    if 'enable row level security' in rest:
                        kind = 'rls_enable'
                    elif 'force row level security' in rest:
                        kind = 'rls_force'
                    elif 'attach partition' in rest:
                        kind = 'attach_partition'
                    elif 'detach partition' in rest:
                        kind = 'detach_partition'
                    elif 'add constraint' in rest and 'foreign key' in rest:
                        kind = 'add_fk'
                    elif re.search(r'add\s+(column\s+)?(if\s+not\s+exists\s+)?"?[a-z_]+"?\s+(bigint|integer|numeric|text|varchar|boolean|timestamp|date|jsonb|smallint|character)', rest):
                        kind = 'add_column'
                    detail = groups[1][:160] if len(groups) > 1 else detail
                elif k == 'dml':
                    table = groups[-1].strip('"')
                break
        out.append(OrderedDict(kind=kind, name=name, table=table, detail=detail))
    return out


def main():
    mig_dir, out_path = sys.argv[1], sys.argv[2]
    files = sorted(f for f in os.listdir(mig_dir) if f.endswith('.php'))
    result = OrderedDict(migrations=[])
    for f in files:
        path = os.path.join(mig_dir, f)
        with open(path, encoding='utf-8', errors='replace') as fh:
            php = fh.read()
        date = '_'.join(f.split('_')[:2]) if re.match(r'\d{4}_\d{2}_\d{2}', f) else None
        rec = OrderedDict(file=f, date=date, schema_ops=[], column_ops=[], constraint_ops=[], raw=[], raw_sql_count=0)
        for m in SCHEMA_RE.finditer(php):
            rec['schema_ops'].append(OrderedDict(op=m.group(1).lower(), table=m.group(2)))
        for m in COL_RE.finditer(php):
            rec['column_ops'].append(OrderedDict(method=m.group(1), column=m.group(2)))
        for m in OP_RE.finditer(php):
            rec['constraint_ops'].append(OrderedDict(op=m.group(1), args=unquote(m.group(2))[:120]))
        # heredoc SQL
        for hm in HEREDOC_RE.finditer(php):
            rec['raw'].extend(classify_sql(hm.group(2)))
            rec['raw_sql_count'] += 1
        # quoted SQL in DB:: calls
        for dm in DB_RE.finditer(php):
            p = php.find('(', dm.end() - 1)
            e = match_paren(php, p)
            if e < 0:
                continue
            arg = php[p + 1:e]
            if '<<<' in arg:
                continue   # already captured by heredoc pass
            sql = unquote(arg)
            if re.match(r'\s*(create|alter|drop|refresh|grant|revoke|comment|do|with|select|insert|update|delete|set)\b',
                        sql, re.I):
                rec['raw'].extend(classify_sql(sql))
                rec['raw_sql_count'] += 1
        result['migrations'].append(rec)
    with open(out_path, 'w', encoding='utf-8') as fh:
        json.dump(result, fh, indent=1, ensure_ascii=False)

    # aggregates
    created = OrderedDict()
    touched = defaultdict(list)
    raw_by_kind = defaultdict(list)
    for r in result['migrations']:
        for so in r['schema_ops']:
            if so['op'] in ('create', 'table', 'rename', 'drop', 'dropIfExists'):
                touched[so['table']].append(f"{r['file']}:{so['op']}")
            if so['op'] == 'create':
                created[so['table']] = r['file']
        for x in r['raw']:
            raw_by_kind[x['kind']].append(dict(migration=r['file'], name=x['name'], table=x['table'], detail=x['detail'][:120]))
    result['created_in_migrations'] = created
    result['raw_by_kind'] = {k: v for k, v in raw_by_kind.items()}
    result['tables_touched'] = {k: v for k, v in sorted(touched.items())}
    with open(out_path, 'w', encoding='utf-8') as fh:
        json.dump(result, fh, indent=1, ensure_ascii=False)
    print(f"migrations={len(files)} created_via_Schema_create={len(created)} tables_touched={len(touched)} "
          f"raw_statements={sum(len(v) for v in raw_by_kind.values())}")
    print('raw kinds:', {k: len(v) for k, v in sorted(raw_by_kind.items())})
    print('other samples:', [x['detail'][:100] for x in raw_by_kind.get('other', [])][:12])


if __name__ == '__main__':
    main()
