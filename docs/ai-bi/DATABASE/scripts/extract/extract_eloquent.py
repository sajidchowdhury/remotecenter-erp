#!/usr/bin/env python3
"""
extract_eloquent.py — map Eloquent models and relationships for RC_ERP.

Pure-stdlib parser over laravel/app/Models/**/*.php. Never executes PHP.
Extracts per model: table, global scopes/traits, relationships (type, target
model, foreign key / pivot), and resolves target model -> table name.

Usage: python3 -I extract_eloquent.py <models_dir> <out.json>
"""
import json
import os
import re
import sys
from collections import OrderedDict

REL = re.compile(
    r'function\s+(\w+)\s*\(\s*\)\s*:\s*\\?Illuminate\\Database\\Eloquent\\(?:Relations\\)?(?:[A-Za-z]+\\)*?(HasMany|HasOne|BelongsTo|'
    r'BelongsToMany|HasManyThrough|HasOneThrough|MorphMany|MorphOne|MorphTo|MorphToMany|MorphedByMany|'
    r'HasManyDeep|HasOneDeep)\b[^{]*\{(.*?)\n    \}', re.S)
REL_CALL = re.compile(
    r'\$this->(belongsTo|belongsToMany|hasMany|hasOne|hasManyThrough|hasOneThrough|morphMany|morphOne|morphTo|'
    r'morphToMany|morphedByMany|hasManyDeep|hasOneDeep)\s*\((.*?)\)\s*(?:->[^;]*)?;', re.S)
METHOD = re.compile(r'function\s+(\w+)\s*\([^)]*\)\s*(?::\s*[^{;]+?)?\{(.*?)\n    \}', re.S)
CLASS_REF = re.compile(r'(?:\\?App\\Models\\)?\\?([A-Z][A-Za-z0-9_]*)::class')


def strip_comments(src):
    src = re.sub(r'/\*.*?\*/', '', src, flags=re.S)
    src = re.sub(r'(^|[^:\'"\\])//[^\n]*', r'\1', src)
    return src


def split_args(s):
    out, buf, depth, i, q = [], [], 0, 0, None
    while i < len(s):
        c = s[i]
        if q:
            buf.append(c)
            if c == q:
                q = None
        elif c in '\'"':
            q = c
            buf.append(c)
        elif c == '(':
            depth += 1
            buf.append(c)
        elif c == ')':
            depth -= 1
            buf.append(c)
        elif c == ',' and depth == 0:
            out.append(''.join(buf).strip())
            buf = []
        else:
            buf.append(c)
        i += 1
    if ''.join(buf).strip():
        out.append(''.join(buf).strip())
    return out


def unq(s):
    s = s.strip()
    if len(s) >= 2 and s[0] in '\'"' and s[-1] == s[0]:
        return s[1:-1]
    return s


def snake(s):
    return re.sub(r'(?<!^)(?=[A-Z])', '_', s).lower()


def main():
    models_dir, out_path = sys.argv[1], sys.argv[2]
    models = OrderedDict()
    for root, _, files in os.walk(models_dir):
        for f in sorted(files):
            if not f.endswith('.php'):
                continue
            path = os.path.join(root, f)
            raw = open(path, encoding='utf-8', errors='replace').read()
            src = strip_comments(raw)
            cm = re.search(r'class\s+(\w+)\s+extends\s+Model\b', src)
            if not cm:
                continue
            cls = cm.group(1)
            ns = re.search(r'namespace\s+([^;]+);', src)
            tm = re.search(r"protected\s+\$table\s*=\s*['\"]([^'\"]+)['\"]", src)
            table = tm.group(1) if tm else snake(cls) + ('s' if not snake(cls).endswith('s') else '')
            uses = re.findall(r'^\s*use\s+([^;]+);', src, re.M)
            traits = sorted({t.strip().split('\\')[-1] for u in uses for t in u.split(',') if t.strip()})
            pk = re.search(r"protected\s+\$primaryKey\s*=\s*(['\"]?[\w'\"]+)", src)
            scopes = re.findall(r'addGlobalScope\(\s*(?:new\s+\\?([\w\\]+)|([\w]+)::class)', src)
            rels = []
            for mm in METHOD.finditer(src):
                body = mm.group(2)
                for call in REL_CALL.finditer(body):
                    kind, args = call.group(1), split_args(call.group(2))
                    if not args:
                        continue
                    tgt = CLASS_REF.search(args[0])
                    target = tgt.group(1) if tgt else args[0][:30]
                    rel = OrderedDict(method=mm.group(1), type=kind, target=target, raw_args=[unq(a)[:60] for a in args])
                    fk = pivot = None
                    if kind == 'belongsTo' and len(args) >= 2:
                        fk = unq(args[1])
                    elif kind in ('hasMany', 'hasOne', 'morphMany', 'morphOne') and len(args) >= 2:
                        fk = unq(args[1])
                    elif kind == 'belongsToMany':
                        pivot = unq(args[1]) if len(args) >= 2 else None
                        fk = unq(args[2]) if len(args) >= 3 else None
                    elif kind in ('hasManyThrough', 'hasOneDeep', 'hasManyDeep'):
                        fk = ' / '.join(unq(a) for a in args[1:4])
                    rel['foreign_key'], rel['pivot'] = fk, pivot
                    rels.append(rel)
            soft_deletes = 'SoftDeletes' in traits
            models[ns.group(1) + '\\' + cls if ns else cls] = OrderedDict(
                class_name=cls, file=os.path.relpath(path, models_dir), table=table,
                primary_key=pk.group(1).strip("'\"") if pk else None, traits=traits,
                global_scopes=[s for s in scopes if s], soft_deletes=soft_deletes, relationships=rels,
                has_branch_id_in_fillable=bool(re.search(r"['\"]branch_id['\"]\s*,", src)))
    # resolve target class -> table
    by_cls = {m['class_name']: m['table'] for m in models.values()}
    for m in models.values():
        for r in m['relationships']:
            r['target_table'] = by_cls.get(r['target'])
    with open(out_path, 'w', encoding='utf-8') as fh:
        json.dump(OrderedDict(models=models), fh, indent=1, ensure_ascii=False)
    n_rel = sum(len(m['relationships']) for m in models.values())
    unresolved = sorted({r['target'] for m in models.values() for r in m['relationships'] if not r['target_table']})
    print(f"models={len(models)} relationships={n_rel} unresolved_targets={unresolved}")
    from collections import Counter
    print('by type:', Counter(r['type'] for m in models.values() for r in m['relationships']))
    print('branch-scoped models:', sum(1 for m in models.values() if any('BranchScope' in s or 'Branch' in s for s in m['global_scopes'])))
    print('policy-scoped models:', sum(1 for m in models.values() if 'ApplySystemPolicyScope' in m['traits']))


def target_exists(models_dir, cls):
    for root, _, files in os.walk(models_dir):
        for f in files:
            if f.endswith('.php') and re.search(r'class\s+' + cls + r'\b', open(os.path.join(root, f), encoding='utf-8', errors='replace').read()):
                return True
    return False


if __name__ == '__main__':
    main()
