"""
Phan tich 3NF chinh xac: tim DENORMALIZATION that su
(A) cot con trung nghia voi bang cha
(B) partial dependency tren composite PK
(C) FK thieu constraint
(D) repeating group / list column
(E) FK chua co index
"""
import json
import re
from collections import defaultdict

PATH = r'c:\xampp\htdocs\Attendance\backend\scripts\_schema.json'
with open(PATH, encoding='utf-8') as f:
    S = json.load(f)

cols, fks, idx = S['columns'], S['fks'], S['indexes']


def uk_map(t):
    return {n: [e['col'] for e in v] for n, v in idx.get(t, {}).items() if all(e['unique'] for e in v)}


def fk_map(t):
    return {f['col']: f for f in fks.get(t, [])}


def col(t, name):
    for c in cols.get(t, []):
        if c['name'] == name:
            return c
    return None


def pk(t):
    for n, cs in uk_map(t).items():
        if all(not col(t, c)['null'] for c in cs):
            return cs
    return None


def norm(s):
    return re.sub(r'[^a-z0-9]', '', (s or '').lower())


print('=' * 80)
print('A. DENORMALIZATION - cot con trung nghia voi bang cha')
print('=' * 80)
hits = []
for t in sorted(cols):
    for cname, f in fk_map(t).items():
        rt = f['ref_table']
        for pc in cols.get(rt, []):
            if norm(pc['name']) == norm(cname):
                continue
            if norm(cname) in ('id', 'uuid', 'code', 'slug', 'key') and norm(pc['name']) == norm(cname):
                hits.append((t, cname, rt, pc['name']))
            elif norm(pc['name']) not in ('id', 'uuid', 'createdat', 'updatedat', 'deletedat') \
                    and norm(pc['name']) == norm(cname):
                hits.append((t, cname, rt, pc['name']))
for t, c, rt, pc in hits:
    print(f'  {t}.{c} == {rt}.{pc}')
print(f'  -> {len(hits)} truong hop')

print()
print('=' * 80)
print('B. PARTIAL DEPENDENCY tren COMPOSITE PK')
print('=' * 80)
for t in sorted(cols):
    p = pk(t)
    if not p or len(p) < 2:
        continue
    fm = fk_map(t)
    pkfks = {c: f for c, f in fm.items() if c in p}
    if not pkfks:
        continue
    print(f'  {t}: PK=({",".join(p)})')
    for cname, f in pkfks.items():
        for c in cols[t]:
            if c['name'] in p:
                continue
            for pc in cols.get(f['ref_table'], []):
                if norm(pc['name']) == norm(c['name']) and norm(pc['name']) != 'id':
                    print(f'      VI PHAM 2NF: {t}.{c["name"]}  <- FK {cname} -> {f["ref_table"]}.{pc["name"]}')

print()
print('=' * 80)
print('C. FK THIEU CONSTRAINT')
print('=' * 80)
for t in sorted(cols):
    fm, p = fk_map(t), pk(t) or []
    for c in cols[t]:
        n = c['name']
        if n in fm or n in p:
            continue
        if not n.endswith('_id'):
            continue
        base = norm(n[:-3])
        cand = [x for x in cols if norm(x) == base or norm(x.rstrip('s')) == base.rstrip('s')]
        if cand:
            print(f'  {t}.{n:<32} -> {cand}  (KHONG co FK constraint)')

print()
print('=' * 80)
print('D. REPEATING GROUP / LIST COLUMN')
print('=' * 80)
for t in sorted(cols):
    for c in cols[t]:
        if c['type'].lower() in ('longtext', 'text') and re.search(r'(_ids|_list|failed_job_ids)$', c['name']):
            print(f'  {t}.{c["name"]} ({c["type"]}) - {c["comment"] or "danh sach ID luu trong text"}')

print()
print('=' * 80)
print('E. FK CHUA CO INDEX')
print('=' * 80)
missing = []
for t in sorted(cols):
    for cname in fk_map(t):
        covered = any(cname in [e['col'] for e in v] for v in idx.get(t, {}).values())
        if not covered:
            missing.append(f'{t}.{cname}')
print(f'  FK chua co index: {len(missing)}')
for m in missing:
    print('   -', m)

print()
print('=' * 80)
print('F. BANG KHONG CO PRIMARY KEY / KHONG CO INDEX')
print('=' * 80)
for t in sorted(cols):
    p = pk(t)
    if not p:
        print(f'  {t}: KHONG tim thay PK (unique index co NOT NULL)')
    if not idx.get(t):
        print(f'  {t}: KHONG co index nao')

print()
print('=' * 80)
print('G. BANG CHUA DUOC TEN TRONG MODEL / KHONG CO FK NAO (orphan tables)')
print('=' * 80)
for t in sorted(cols):
    if not fks.get(t) and t not in ('users', 'organizations', 'plans', 'permissions', 'roles',
                                    'landing_banners', 'landing_posts', 'cache', 'jobs', 'sessions',
                                    'job_batches', 'failed_jobs', 'password_reset_tokens',
                                    'personal_access_tokens', 'migrations', 'notification_templates',
                                    'platform_notifications', 'payment_gateway_configs'):
        print(f'  {t}')
