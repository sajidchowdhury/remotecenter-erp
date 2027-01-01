#!/usr/bin/env python3
"""
extract_schema.py — repository-derived schema extractor for RC_ERP baseline SQL.

Pure-stdlib, read-only text parser for laravel/database/sql/*.sql. It does NOT
connect to any database. Output is a JSON model of:
  tables (columns, PK, FK, unique, check, partition key, RLS flags, source refs),
  indexes, views, materialized views, functions, triggers, policies, extensions,
  dynamic (DO $$ / EXECUTE) DDL, seed-data INSERT census, other DDL.

Usage:  python3 -I extract_schema.py <sql_dir> <out.json>
"""
import json
import os
import re
import sys
from collections import OrderedDict, defaultdict

IDENT = r'(?:[a-z_][a-z0-9_]*|"[^"]+")'
DOLLAR = re.compile(r'\$[A-Za-z_]*\$')
SQ = r'(?:' + IDENT + r'\s*\.\s*)?(' + IDENT + r')'   # optional schema-qualified identifier


# ----------------------------------------------------------------------------
# Low-level scanner
# ----------------------------------------------------------------------------
def split_statements(text, first_line=1):
    """Split SQL text into statements at top-level ';', respecting quotes,
    dollar-quoting, comments and parenthesis depth. Yields (stmt, line)."""
    stmts, buf = [], []
    i, n = 0, len(text)
    line, stmt_line, depth = first_line, first_line, 0
    state, dq_tag = 'code', ''
    while i < n:
        ch = text[i]
        nxt = text[i + 1] if i + 1 < n else ''
        if ch == '\n':
            line += 1
            if state == 'line_comment':
                state = 'code'
            buf.append(ch)
            i += 1
            continue
        if state == 'code':
            if ch == '-' and nxt == '-':
                state = 'line_comment'
                i += 2
                continue
            if ch == '/' and nxt == '*':
                state = 'block_comment'
                i += 2
                continue
            if ch == "'":
                state = 'squote'
                buf.append(ch)
                i += 1
                continue
            if ch == '"':
                state = 'dquote'
                buf.append(ch)
                i += 1
                continue
            m = DOLLAR.match(text, i)
            if m:
                state = 'dollar'
                dq_tag = m.group(0)
                buf.append(dq_tag)
                i += len(dq_tag)
                continue
            if ch == '(':
                depth += 1
            elif ch == ')':
                depth -= 1
            if ch == ';' and depth == 0:
                s = ''.join(buf).strip()
                if s:
                    stmts.append((s, stmt_line))
                buf = []
                stmt_line = line
                i += 1
                continue
            buf.append(ch)
            i += 1
            continue
        if state == 'line_comment':
            i += 1
            continue
        if state == 'block_comment':
            if ch == '*' and nxt == '/':
                state = 'code'
                i += 2
            else:
                i += 1
            continue
        if state == 'squote':
            buf.append(ch)
            if ch == "'":
                if nxt == "'":
                    buf.append("'")
                    i += 1
                else:
                    state = 'code'
            i += 1
            continue
        if state == 'dquote':
            buf.append(ch)
            if ch == '"':
                state = 'code'
            i += 1
            continue
        if state == 'dollar':
            if text.startswith(dq_tag, i):
                buf.append(dq_tag)
                i += len(dq_tag)
                state = 'code'
                continue
            buf.append(ch)
            i += 1
            continue
    s = ''.join(buf).strip()
    if s:
        stmts.append((s, stmt_line))
    return stmts


def split_top_level(s, sep=','):
    """Split on sep at parenthesis depth 0, respecting quotes."""
    parts, buf, depth, i, n, state = [], [], 0, 0, len(s), 'code'
    while i < n:
        ch = s[i]
        if state == 'squote':
            buf.append(ch)
            if ch == "'":
                if i + 1 < n and s[i + 1] == "'":
                    buf.append("'")
                    i += 1
                else:
                    state = 'code'
            i += 1
            continue
        if state == 'dquote':
            buf.append(ch)
            if ch == '"':
                state = 'code'
            i += 1
            continue
        if ch == "'":
            state = 'squote'
        elif ch == '"':
            state = 'dquote'
        elif ch == '(':
            depth += 1
        elif ch == ')':
            depth -= 1
        if ch == sep and depth == 0:
            parts.append(''.join(buf).strip())
            buf = []
            i += 1
            continue
        buf.append(ch)
        i += 1
    if ''.join(buf).strip():
        parts.append(''.join(buf).strip())
    return parts


def match_paren(text, open_idx):
    """Return index of the ')' matching the '(' at open_idx (-1 if unbalanced)."""
    depth, i, n, state = 0, open_idx, len(text), 'code'
    while i < n:
        ch = text[i]
        if state == 'squote':
            if ch == "'":
                if i + 1 < n and text[i + 1] == "'":
                    i += 1
                else:
                    state = 'code'
        elif state == 'dquote':
            if ch == '"':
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


def one_space(s):
    return re.sub(r'\s+', ' ', s or '').strip()


def norm_ident(s):
    s = (s or '').strip()
    if s.startswith('"') and s.endswith('"'):
        return s[1:-1]
    return s.lower()


def parse_cols(s):
    return [norm_ident(c) for c in split_top_level(s) if c]


def extract_paren(s):
    p = s.find('(')
    if p < 0:
        return ''
    e = match_paren(s, p)
    return s[p + 1:e].strip() if e > 0 else s[p + 1:]


# ----------------------------------------------------------------------------
# Column / constraint parsing
# ----------------------------------------------------------------------------
COL_KW = re.compile(
    r'\b(GENERATED|NOT\s+NULL|NULL|DEFAULT|PRIMARY\s+KEY|REFERENCES|CHECK|UNIQUE|COLLATE|CONSTRAINT)\b', re.I)
NEXT_KW = r'\b(NOT\s+NULL|NULL|DEFAULT|PRIMARY\s+KEY|REFERENCES|CHECK|UNIQUE|CONSTRAINT|GENERATED|COLLATE)\b'


def parse_column(item):
    m = re.match(r'(' + IDENT + r')\s*(.*)$', item, re.S)
    if not m:
        return None
    col = OrderedDict(name=norm_ident(m.group(1)), type='', nullable=True, default=None, generated=None,
                      pk=False, unique=False, fk=None, checks=[])
    rest = one_space(m.group(2))
    km = COL_KW.search(rest)
    if km:
        col['type'] = rest[:km.start()].strip()
        tail = rest[km.start():]
    else:
        col['type'] = rest
        tail = ''
    tl = col['type'].lower()
    if tl in ('serial', 'bigserial', 'smallserial'):
        col['type'] = {'serial': 'integer', 'bigserial': 'bigint', 'smallserial': 'smallint'}[tl] + ' (serial)'
    while tail:
        low = tail.lower()
        if low.startswith('generated'):
            gm = re.match(r'generated\s+(always|by\s+default)\s+as\s+', tail, re.I)
            if gm:
                after = tail[gm.end():]
                if after.lower().startswith('identity'):
                    col['generated'] = {'mode': one_space(gm.group(1)), 'kind': 'identity'}
                    tail = after[8:]
                elif after.startswith('('):
                    e = match_paren(after, 0)
                    col['generated'] = {'mode': one_space(gm.group(1)), 'kind': one_space(after[1:e])}
                    tail = re.sub(r'^\s*stored\s*', '', after[e + 1:], flags=re.I)
                else:
                    tail = after
                continue
            tail = tail.split(' ', 1)[1] if ' ' in tail else ''
            continue
        if low.startswith('not null'):
            col['nullable'] = False
            tail = tail[8:]
            continue
        if low.startswith('null'):
            col['nullable'] = True
            tail = tail[4:]
            continue
        if low.startswith('default'):
            body = tail[7:]
            km2 = re.search(NEXT_KW, body, re.I)
            expr = body[:km2.start()].strip() if km2 else body.strip()
            if expr and expr.upper() != 'NULL':
                col['default'] = one_space(expr)
            tail = body[len(expr):] if km2 else ''
            continue
        if low.startswith('primary key'):
            col['pk'] = True
            tail = tail[11:]
            continue
        if low.startswith('unique'):
            col['unique'] = True
            tail = tail[6:]
            continue
        if low.startswith('references'):
            body = tail[10:]
            km2 = re.search(NEXT_KW, body, re.I)
            expr = body[:km2.start()].strip() if km2 else body.strip()
            col['fk'] = parse_fk_expr(expr)
            tail = body[len(expr):] if km2 else ''
            continue
        if low.startswith('check'):
            p = tail.find('(')
            if p < 0:
                break
            e = match_paren(tail, p)
            col['checks'].append(one_space(tail[p:e + 1]))
            tail = tail[e + 1:]
            continue
        if low.startswith('constraint'):
            cm = re.match(r'constraint\s+' + IDENT + r'\s*(.*)$', tail, re.I | re.S)
            tail = cm.group(1) if cm else ''
            continue
        if low.startswith('collate'):
            tail = re.sub(r'^collate\s+\S+\s*', '', tail, flags=re.I)
            continue
        tail = tail.split(' ', 1)[1] if ' ' in tail else ''
    if col['pk']:
        col['nullable'] = False
    return col


def parse_fk_expr(expr):
    expr = one_space(expr)
    m = re.match(SQ + r'\s*(?:\(([^)]*)\))?\s*(.*)$', expr, re.S)
    if not m:
        return None
    fk = OrderedDict(table=norm_ident(m.group(1)),
                     columns=parse_cols(m.group(2)) if m.group(2) else None,
                     on_delete=None, on_update=None)
    rest = m.group(3) or ''
    d = re.search(r'on\s+delete\s+(cascade|restrict|no\s+action|set\s+null|set\s+default)', rest, re.I)
    u = re.search(r'on\s+update\s+(cascade|restrict|no\s+action|set\s+null|set\s+default)', rest, re.I)
    if d:
        fk['on_delete'] = one_space(d.group(1).lower())
    if u:
        fk['on_update'] = one_space(u.group(1).lower())
    return fk


def parse_table_constraint(item):
    name, s = None, one_space(item)
    m = re.match(r'constraint\s+(' + IDENT + r')\s+(.*)$', s, re.I | re.S)
    if m:
        name, s = norm_ident(m.group(1)), m.group(2)
    low = s.lower()
    con = OrderedDict(name=name, type='other', columns=[], ref=None, expr=None, dropped_by=None)
    if low.startswith('primary key'):
        con['type'], con['columns'] = 'pk', parse_cols(extract_paren(s))
    elif low.startswith('unique'):
        con['type'], con['columns'] = 'unique', parse_cols(extract_paren(s))
        con['expr'] = one_space(s[len('unique'):len('unique') + 12]) if 'using' in low[:30] else None
    elif low.startswith('foreign key'):
        con['type'] = 'fk'
        con['columns'] = parse_cols(extract_paren(s))
        rm = re.search(r'references\s+(.*)$', s, re.I | re.S)
        con['ref'] = parse_fk_expr(rm.group(1)) if rm else None
    elif low.startswith('check'):
        con['type'], con['expr'] = 'check', extract_paren(s)
    else:
        con['expr'] = s
    return con



def find_executes(s):
    """Linear scan for EXECUTE '<literal>' / EXECUTE format(...) inside DO blocks."""
    out, i, n = [], 0, len(s)
    pat = re.compile(r'\bexecute\s+', re.I)
    while True:
        m = pat.search(s, i)
        if not m:
            return out
        j = m.end()
        if j < n and s[j] == "'":
            k = j + 1
            while k < n:
                if s[k] == "'":
                    if k + 1 < n and s[k + 1] == "'":
                        k += 2
                        continue
                    break
                k += 1
            out.append(s[j:k + 1])
            i = k + 1
        elif s[j:j + 7].lower() == 'format(':
            e = match_paren(s, j + 6)
            out.append(s[j:e + 1] if e > 0 else s[j:j + 300])
            i = (e + 1) if e > 0 else j + 7
        else:
            i = j


# ----------------------------------------------------------------------------
# Statement parsers
# ----------------------------------------------------------------------------
def new_table(name, file, line):
    return OrderedDict(name=name, columns=[], pk=[], uniques=[], fks=[], checks=[], partition_key=None,
                       partition_of=None, partition_spec=None, inherits=None, rls_enabled=False, rls_forced=False,
                       indexes=[], triggers=[], policies=[], source=[f'{file}:{line}'], notes=[], with_options=None)


def add_constraint(table, con):
    if con['type'] == 'pk':
        table['pk'] = con['columns']
        for c in table['columns']:
            if c['name'] in con['columns']:
                c['pk'], c['nullable'] = True, False
    elif con['type'] == 'fk':
        table['fks'].append(con)
        if len(con['columns']) == 1 and con['ref']:
            c = next((c for c in table['columns'] if c['name'] == con['columns'][0]), None)
            if c is not None and c['fk'] is None:
                c['fk'] = con['ref']
    elif con['type'] == 'unique':
        table['uniques'].append(con)
        if len(con['columns']) == 1:
            c = next((c for c in table['columns'] if c['name'] == con['columns'][0]), None)
            if c is not None:
                c['unique'] = True
    elif con['type'] == 'check':
        table['checks'].append(con)
    else:
        table['notes'].append(f"other constraint: {con.get('expr')}")


def apply_alter(table, stmt, file, line):
    s = one_space(stmt)
    ref = f'{file}:{line}'
    m = re.match(r'alter\s+table\s+(?:only\s+)?(?:if\s+exists\s+)?' + SQ + r'\s*(.*)$', s, re.I | re.S)
    if not m:
        return
    for action in split_top_level(m.group(2)):
        al = action.lower()
        if al.startswith('add'):
            is_col = al.startswith('add column')
            body = action[10 if is_col else 4:].strip()
            body = re.sub(r'^if\s+not\s+exists\s+', '', body, flags=re.I)
            if not is_col and re.match(r'(constraint\s+' + IDENT + r'\s+)?(primary\s+key|unique\b|foreign\s+key|check\b|exclude\b)',
                                       body, re.I):
                con = parse_table_constraint(body)
                con['source'] = ref
                add_constraint(table, con)
                continue
            if not is_col and not re.match(r'(constraint\s+)?' + IDENT + r'\s+\S', body, re.I):
                table['notes'].append(f'add (other) @ {ref}: {body[:80]}')
                continue
            if not is_col:
                body = re.sub(r'^constraint\s+' + IDENT + r'\s+', '', body, flags=re.I)
                if re.match(r'(primary\s+key|unique\b|foreign\s+key|check\b)', body, re.I):
                    con = parse_table_constraint(body)
                    con['source'] = ref
                    add_constraint(table, con)
                    continue
            col = parse_column(body)
            if not col:
                continue
            col['source'] = ref
            ex = next((c for c in table['columns'] if c['name'] == col['name']), None)
            if ex is None:
                table['columns'].append(col)
            else:
                if col['type'] and col['type'] != ex['type']:
                    ex['type'] = col['type']
                if col['default'] is not None:
                    ex['default'] = col['default']
                if not col['nullable']:
                    ex['nullable'] = False
                if col['fk']:
                    ex['fk'] = col['fk']
                ex.setdefault('altered', []).append(f'{ref}: add/merge')
            continue
        if al.startswith('drop constraint'):
            cm = re.match(r'drop\s+constraint\s+(?:if\s+exists\s+)?(' + IDENT + r')', action, re.I)
            if cm:
                cname = norm_ident(cm.group(1))
                hit = False
                for key in ('fks', 'uniques', 'checks'):
                    for con in table[key]:
                        if con['name'] == cname:
                            con['dropped_by'], hit = ref, True
                for c in table['columns']:
                    if c['fk'] and cname.startswith(table['name'] + '_' + c['name'] + '_fkey'):
                        c['fk_dropped_by'] = ref
                        hit = True
                table['notes'].append(f'drop constraint {cname} @ {ref}' + ('' if hit else ' (no parsed match)'))
            continue
        if al.startswith('alter column'):
            cm = re.match(r'alter\s+column\s+(' + IDENT + r')\s+(.*)$', action, re.I | re.S)
            if not cm:
                continue
            cname, what = norm_ident(cm.group(1)), one_space(cm.group(2))
            wl = what.lower()
            col = next((c for c in table['columns'] if c['name'] == cname), None)
            if col is None:
                col = OrderedDict(name=cname, type='?', nullable=True, default=None, generated=None, pk=False,
                                  unique=False, fk=None, checks=[], source=ref)
                table['columns'].append(col)
            col.setdefault('altered', []).append(f'{ref}: {what[:70]}')
            if wl.startswith('set not null'):
                col['nullable'] = False
            elif wl.startswith('drop not null'):
                col['nullable'] = True
            elif wl.startswith('set default'):
                col['default'] = re.sub(r'^set\s+default\s+', '', what, flags=re.I)
            elif wl.startswith('drop default'):
                col['default'] = None
            elif wl.startswith('type ') or wl.startswith('set data type '):
                col['type'] = re.sub(r'^(type|set\s+data\s+type)\s+', '', what, flags=re.I)
            elif wl.startswith('add generated'):
                col['generated'] = {'mode': 'always', 'kind': extract_paren(what)}
            elif wl.startswith('drop expression'):
                col['generated'] = None
            continue
        if al.startswith('drop column'):
            dm = re.match(r'drop\s+column\s+(?:if\s+exists\s+)?(.*)$', action, re.I | re.S)
            if dm:
                for nm in parse_cols(dm.group(1)):
                    col = next((cc for cc in table['columns'] if cc['name'] == nm), None)
                    if col is None:
                        table['notes'].append(f'drop column {nm} (not in parsed columns) @ {ref}')
                    else:
                        col['dropped_by'] = ref
            continue
        if al.startswith('rename column'):
            rm = re.match(r'rename\s+column\s+(' + IDENT + r')\s+to\s+(' + IDENT + r')', action, re.I)
            if rm:
                for c in table['columns']:
                    if c['name'] == norm_ident(rm.group(1)):
                        c['name'] = norm_ident(rm.group(2))
                        c.setdefault('altered', []).append(f'{ref}: renamed from {rm.group(1)}')
            continue
        if al.startswith('enable row level security'):
            table['rls_enabled'] = True
            continue
        if al.startswith('disable row level security'):
            table['rls_enabled'] = False
            continue
        if al.startswith('force row level security'):
            table['rls_forced'] = True
            continue
        if al.startswith('no force row level security'):
            table['rls_forced'] = False
            continue
        if al.startswith('inherits'):
            table['inherits'] = norm_ident(re.sub(r'^inherits\s+', '', action, flags=re.I))
            continue
        table['notes'].append(f'alter (other) @ {ref}: {action[:80]}')


def parse_create_table(stmt, file, line):
    s = one_space(stmt)
    m = re.match(r'create\s+table\s+(?:if\s+not\s+exists\s+)?' + SQ + r'\s*(.*)$', s, re.I | re.S)
    if not m:
        return None, None
    name, rest = norm_ident(m.group(1)), m.group(2)
    if rest.lower().startswith('partition of'):
        t = new_table(name, file, line)
        pm = re.match(r'partition\s+of\s+' + SQ + r'\s*(.*)$', rest, re.I | re.S)
        t['partition_of'], t['partition_spec'] = norm_ident(pm.group(1)), one_space(pm.group(2))
        return name, t
    t = new_table(name, file, line)
    if not rest.startswith('('):
        t['notes'].append('create table without column list: ' + rest[:80])
        return name, t
    e = match_paren(rest, 0)
    body, tail = rest[1:e], rest[e + 1:]
    for item in split_top_level(body):
        if re.match(r'(constraint|primary\s+key|foreign\s+key|unique\b|check\b|exclude\b)', item, re.I):
            con = parse_table_constraint(item)
            con['source'] = f'{file}:{line}'
            add_constraint(t, con)
        elif re.match(r'like\b', item, re.I):
            t['notes'].append('LIKE clause: ' + item[:60])
        else:
            col = parse_column(item)
            if col and col['type']:
                col['source'] = f'{file}:{line}'
                t['columns'].append(col)
            else:
                t['notes'].append('unparsed column item: ' + item[:80])
    if not t['pk']:
        inline_pk = [c['name'] for c in t['columns'] if c['pk']]
        if inline_pk:
            t['pk'] = inline_pk
    for c in t['columns']:
        if c['unique'] and c['name'] not in [u['columns'][0] for u in t['uniques'] if len(u['columns']) == 1]:
            t['uniques'].append(OrderedDict(name=None, type='unique', columns=[c['name']], ref=None, expr=None,
                                            dropped_by=None, source=f'{file}:{line}'))
    tm = re.search(r'partition\s+by\s+range\s*\(([^)]*)\)', tail, re.I)
    if tm:
        t['partition_key'] = parse_cols(tm.group(1))
    wm = re.search(r'with\s*\((.*?)\)\s*$', tail, re.I | re.S)
    if wm:
        t['with_options'] = one_space(wm.group(1))
    return name, t


def parse_index(stmt, file, line):
    s = one_space(stmt)
    m = re.match(r'create\s+(unique\s+)?index\s+(?:concurrently\s+)?(?:if\s+not\s+exists\s+)?' + SQ +
                 r'\s+on\s+(?:only\s+)?' + SQ + r'\s*(.*)$', s, re.I | re.S)
    if not m:
        return None
    rest = m.group(4)
    method = 'btree'
    mm = re.match(r'using\s+(\w+)\s*', rest, re.I)
    if mm:
        method, rest = mm.group(1).lower(), rest[mm.end():]
    cols, tail = [], rest
    if rest.startswith('('):
        e = match_paren(rest, 0)
        cols = [one_space(c) for c in split_top_level(rest[1:e])]
        tail = rest[e + 1:]
    inc = re.search(r'include\s*\(([^)]*)\)', tail, re.I)
    wh = re.search(r'where\s+(.*)$', tail, re.I | re.S)
    return OrderedDict(name=norm_ident(m.group(2)), table=norm_ident(m.group(3)), unique=bool(m.group(1)),
                       method=method, columns=cols, include=parse_cols(inc.group(1)) if inc else [],
                       where=one_space(wh.group(1)) if wh else None, source=f'{file}:{line}')


def parse_view(stmt, file, line, materialized):
    s = one_space(stmt)
    kw = r'create\s+(?:or\s+replace\s+)?' + (r'materialized\s+' if materialized else r'') + r'view\s+'
    m = re.match(kw + r'(?:if\s+not\s+exists\s+)?' + SQ + r'\s*(.*)$', s, re.I | re.S)
    if not m:
        return None
    name, rest = norm_ident(m.group(1)), m.group(2)
    cols = None
    cm = re.match(r'\s*\(([^()]*)\)\s*(as\b|with\b)', rest, re.I)
    if cm:
        cols = parse_cols(cm.group(1))
        rest = rest[cm.end(1):]
    am = re.search(r'\bas\s+(select|with)\b', rest, re.I)
    query = rest[am.start():] if am else rest
    refs = sorted({norm_ident(t.split('.')[-1]) for t in re.findall(
        r'\b(?:from|join)\s+((?!select\b|lateral\b)(?:' + IDENT + r'\s*\.\s*)?' + IDENT + r')', query, re.I)})
    return OrderedDict(name=name, kind='materialized_view' if materialized else 'view', columns=cols,
                       query=query, query_lines=stmt.count('\n') + 1, ref_tables=refs, source=f'{file}:{line}')


def _returns_type(rest):
    """rest starts right after RETURNS; return (type_text, remainder)."""
    depth, i, n, state = 0, 0, len(rest), 'code'
    while i < n:
        ch = rest[i]
        if state == 'squote':
            if ch == "'":
                state = 'code'
        elif ch == "'":
            state = 'squote'
        elif ch == '(':
            depth += 1
        elif ch == ')':
            depth -= 1
        elif depth == 0 and re.match(r'\s+(as|language|window|return)\b', rest[i:], re.I):
            return rest[:i].strip(), rest[i:]
        i += 1
    return rest.strip(), ''


def parse_function(stmt, file, line):
    s = one_space(stmt)
    m = re.match(r'create\s+(?:or\s+replace\s+)?function\s+' + SQ + r'\s*\(', s, re.I)
    if not m:
        return None
    p = m.end() - 1
    e = match_paren(s, p)
    args, rest = one_space(s[p + 1:e]), s[e + 1:]
    rm = re.search(r'\breturns\s+', rest, re.I)
    returns, tail = ('', rest)
    if rm:
        returns, tail = _returns_type(rest[rm.end():])
    body = ''
    bm = re.search(r'\bas\s+(\$[A-Za-z_]*\$)(.*?)\1', tail, re.I | re.S)
    if bm:
        body = bm.group(2).strip()
    lang = re.search(r'language\s+[\'"]?(\w+)', tail, re.I)
    raises = [one_space(x) for x in re.findall(r"raise\s+exception\s+'((?:[^']|'')*)'", body, re.I)]
    writes = sorted({norm_ident(t) for t in re.findall(
        r'\b(?:insert\s+into|update|delete\s+from)\s+(' + IDENT + r')', body, re.I)})
    reads = sorted({norm_ident(t) for t in re.findall(
        r'\b(?:from|join)\s+((?!select\b|lateral\b)' + IDENT + r')', body, re.I)} - {'values', 'set', 'where', 'dual'})
    return OrderedDict(name=norm_ident(m.group(1)), args=args, returns=one_space(returns),
                       language=lang.group(1).lower() if lang else None,
                       security_definer=bool(re.search(r'security\s+definer', tail, re.I)),
                       is_trigger=returns.lower().startswith('trigger'),
                       raises=raises, writes=writes, reads=reads, body=body, source=f'{file}:{line}')


def parse_trigger(stmt, file, line):
    s = one_space(stmt)
    m = re.match(r'create\s+(?:or\s+replace\s+)?(?:constraint\s+)?trigger\s+(' + IDENT + r')\s+'
                 r'(before|after|instead\s+of)\s+(.*?)\s+on\s+' + SQ + r'\s*(.*)$', s, re.I | re.S)
    if not m:
        return None
    rest = m.group(5)
    fm = re.search(r'execute\s+(?:function|procedure)\s+' + SQ + r'\s*\((.*?)\)', rest, re.I | re.S)
    row = 'row' if re.search(r'for\s+each\s+row', rest, re.I) else (
        'statement' if re.search(r'for\s+each\s+statement', rest, re.I) else None)
    when = None
    wm = re.search(r'\bwhen\s*\(', rest, re.I)
    if wm:
        e = match_paren(rest, rest.find('(', wm.start()))
        when = one_space(rest[rest.find('(', wm.start()) + 1:e])
    return OrderedDict(name=norm_ident(m.group(1)), timing=one_space(m.group(2)).upper(),
                       events=one_space(m.group(3)).upper(), table=norm_ident(m.group(4)), for_each=row,
                       function=norm_ident(fm.group(1)) if fm else None, args=one_space(fm.group(2)) if fm else '',
                       when=when, source=f'{file}:{line}')


def parse_policy(stmt, file, line):
    s = one_space(stmt)
    m = re.match(r'create\s+policy\s+(' + IDENT + r')\s+on\s+' + SQ + r'\s*(.*)$', s, re.I | re.S)
    if not m:
        return None
    rest = m.group(3)
    cmd = 'ALL'
    cm = re.search(r'\bfor\s+(all|select|insert|update|delete)\b', rest, re.I)
    if cm:
        cmd = cm.group(1).upper()
    using = check = None
    um = re.search(r'\busing\s*\(', rest, re.I)
    if um:
        p = rest.find('(', um.start())
        using = one_space(rest[p + 1:match_paren(rest, p)])
    km = re.search(r'\bwith\s+check\s*\(', rest, re.I)
    if km:
        p = rest.find('(', km.start())
        check = one_space(rest[p + 1:match_paren(rest, p)])
    return OrderedDict(name=norm_ident(m.group(1)), table=norm_ident(m.group(2)), cmd=cmd, using=using, check=check,
                       source=f'{file}:{line}')


# ----------------------------------------------------------------------------
# Main
# ----------------------------------------------------------------------------
OTHER = ('create sequence', 'create type', 'create schema', 'create role', 'grant ', 'revoke ', 'comment on',
         'create aggregate', 'create domain', 'create procedure', 'create cast', 'create operator', 'set ',
         'alter database', 'alter role', 'alter system', 'create database', 'alter sequence', 'alter type',
         'alter function', 'alter view', 'alter materialized', 'create unique', 'refresh ', 'drop ', 'create rule',
         'create event', 'alter event', 'create publication', 'create subscription', 'lock ', 'update ', 'delete ',
         'select ', 'with ', 'analyze', 'vacuum', 'reindex', 'truncate', 'alter table if', 'alter index', 'alter policy',
         'create collation', 'create text', 'create statistics', 'create procedure', 'alter default', 'alter schema')


def main():
    sql_dir, out_path = sys.argv[1], sys.argv[2]
    model = OrderedDict(tables=OrderedDict(), indexes=[], views=[], functions=[], triggers=[], policies=[],
                        extensions=[], dynamic=[], other_ddl=[], seed_census=OrderedDict(), files=[])
    for f in sorted(x for x in os.listdir(sql_dir) if x.endswith('.sql')):
        with open(os.path.join(sql_dir, f), encoding='utf-8', errors='replace') as fh:
            text = fh.read()
        model['files'].append(OrderedDict(name=f, lines=text.count('\n') + 1))
        for stmt, line in split_statements(text):
            s = one_space(stmt)
            low = s.lower()
            if low.startswith('create table'):
                name, t = parse_create_table(stmt, f, line)
                if name:
                    if name in model['tables']:
                        model['tables'][name]['notes'].append(f'duplicate create @ {f}:{line}')
                    else:
                        model['tables'][name] = t
            elif low.startswith('alter table'):
                m = re.match(r'alter\s+table\s+(?:only\s+)?(?:if\s+exists\s+)?' + SQ, s, re.I)
                if m:
                    name = norm_ident(m.group(1))
                    if name not in model['tables']:
                        model['tables'][name] = new_table(name, f, line)
                        model['tables'][name]['notes'].append('altered before any CREATE in file order')
                    apply_alter(model['tables'][name], stmt, f, line)
            elif low.startswith(('create index', 'create unique index', 'create concurrent')):
                idx = parse_index(stmt, f, line)
                if idx:
                    model['indexes'].append(idx)
                    if idx['table'] in model['tables']:
                        model['tables'][idx['table']]['indexes'].append(idx['name'])
            elif low.startswith('create materialized view'):
                v = parse_view(stmt, f, line, True)
                v and model['views'].append(v)
            elif low.startswith(('create view', 'create or replace view', 'create recursive view')):
                v = parse_view(stmt, f, line, False)
                v and model['views'].append(v)
            elif low.startswith(('create function', 'create or replace function')):
                fn = parse_function(stmt, f, line)
                fn and model['functions'].append(fn)
            elif low.startswith(('create trigger', 'create or replace trigger', 'create constraint trigger',
                                 'create or replace constraint trigger')):
                tr = parse_trigger(stmt, f, line)
                if tr:
                    model['triggers'].append(tr)
                    model['tables'].setdefault(tr['table'], new_table(tr['table'], f, line))
                    model['tables'][tr['table']]['triggers'].append(tr['name'])
            elif low.startswith('create policy'):
                po = parse_policy(stmt, f, line)
                if po:
                    model['policies'].append(po)
                    model['tables'].setdefault(po['table'], new_table(po['table'], f, line))
                    model['tables'][po['table']]['policies'].append(po['name'])
            elif low.startswith('create extension'):
                em = re.match(r'create\s+extension\s+(?:if\s+not\s+exists\s+)?(\w+)', s, re.I)
                model['extensions'].append(OrderedDict(name=em.group(1).lower() if em else '?', source=f'{f}:{line}'))
            elif low.startswith('do ') and '$' in s[:12]:
                ex = find_executes(s)
                tables_mentioned = sorted({norm_ident(t) for t in re.findall(
                    r'\b(?:alter\s+table\s+(?:only\s+)?|create\s+(?:unique\s+)?index\s+(?:if\s+not\s+exists\s+)?' +
                    IDENT + r'\s+on\s+(?:only\s+)?|on\s+|update\s+|insert\s+into\s+)(' + IDENT + r')', s, re.I)}
                    - {'select', 'set', 'public'})
                model['dynamic'].append(OrderedDict(source=f'{f}:{line}', summary=s[:200], exec_count=len(ex),
                                                    tables=tables_mentioned,
                                                    executes=[one_space(x)[:500] for x in ex]))
            elif low.startswith('insert into'):
                im = re.match(r'insert\s+into\s+' + SQ, s, re.I)
                if im:
                    c = model['seed_census'].setdefault(norm_ident(im.group(1)), OrderedDict(count=0, files=set()))
                    c['count'] += 1
                    c['files'].add(f)
            elif low.startswith(OTHER):
                w = low.split()
                model['other_ddl'].append(OrderedDict(kind=' '.join(w[:2]), sql=s[:220], source=f'{f}:{line}'))
            else:
                model['other_ddl'].append(OrderedDict(kind='unclassified', sql=s[:220], source=f'{f}:{line}'))
    for c in model['seed_census'].values():
        c['files'] = sorted(c['files'])
    with open(out_path, 'w', encoding='utf-8') as fh:
        json.dump(model, fh, indent=1, ensure_ascii=False)
    print(f"files={len(model['files'])} tables={len(model['tables'])} indexes={len(model['indexes'])} "
          f"views/mv={len(model['views'])} functions={len(model['functions'])} triggers={len(model['triggers'])} "
          f"policies={len(model['policies'])} dynamic_blocks={len(model['dynamic'])} other_ddl={len(model['other_ddl'])}")
    notes = [n for t in model['tables'].values() for n in t['notes']]
    print(f"table notes={len(notes)}  unparsed={sum(n.startswith('unparsed') for n in notes)}")
    for n in notes:
        if n.startswith('unparsed'):
            print('   ', n)
    kinds = defaultdict(int)
    for d in model['other_ddl']:
        kinds[d['kind']] += 1
    print('other_ddl kinds:', dict(kinds))
    for d in [d for d in model['other_ddl'] if d['kind'] == 'unclassified'][:15]:
        print('   ', d['source'], d['sql'][:120])


if __name__ == '__main__':
    main()
