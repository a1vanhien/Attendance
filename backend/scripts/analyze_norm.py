"""
Phân tích vi phạm 1NF/2NF/3NF trên schema smart_attendance.
Input: backend/scripts/_schema.json
"""
import json
import re
import sys
from collections import defaultdict

PATH = r'c:\xampp\htdocs\Attendance\backend\scripts\_schema.json'
with open(PATH, encoding='utf-8') as f:
    S = json.load(f)

cols = S['columns']
fks = S['fks']
idx = S['indexes']

def pk_of(t):
    """PK = index duy nhất có NOT NULL trên tất cả cột."""
    for name, entries in idx.get(t, {}).items():
        if all(e['unique'] for e in entries):
            cols_ = [e['col'] for e in entries]
            nullable = any(c['null'] for c in cols[t] if c['name'] in cols_)
            if not nullable:
                return cols_
    # fallback: cột tên *_id / id đơn
    for c in cols[t]:
        if c['name'] == 'id':
            return ['id']
    return None

def uk_list(t):
    return [(n, [e['col'] for e in v]) for n, v in idx.get(t, {}).items() if all(e['unique'] for e in v)]

def fk_map(t):
    return {f['col']: f for f in fks.get(t, [])}

report = []

# ---------------------------------------------------------------- 1NF
print('=' * 78)
print('1NF — DIEN TICH / REPEATING GROUPS / JSON')
print('=' * 78)
for t, cl in sorted(cols.items()):
    for c in cl:
        ty = c['type'].lower()
        nm = c['name'].lower()
        flags = []
        if 'json' in ty:
            flags.append('JSON')
        if ty.startswith(('enum', 'set')):
            flags.append(f"{ty.split('(')[0].upper()}")
        if re.search(r'(^|_)(ids|list|tags|items|values|array)$', nm):
            flags.append('LIST-NAME')
        if re.search(r'_(ids|lists|array)$', nm):
            flags.append('PLURAL-COL')
        if flags:
            print(f"  {t}.{c['name']:<38} {c['type']:<28} {','.join(flags)}")

# ---------------------------------------------------------------- 2NF
print()
print('=' * 78)
print('2NF — COMPOSITE PK & PARTIAL DEPENDENCIES')
print('=' * 78)
for t, cl in sorted(cols.items()):
    p = pk_of(t)
    if not p or len(p) < 2:
        continue
    print(f"  {t}  PK({','.join(p)})")
    pk_names = set(p)
    for c in cl:
        if c['name'] in pk_names:
            continue
        # phụ thuộc vào 1 phần của PK? -> cột FK trỏ tới bảng mà PK chứa
        fm = fk_map(t)
        for col, f in fm.items():
            if col in pk_names:
                # FK là 1 phần của PK -> các cột khác phụ thuộc vào FK đó
                # tức là phụ thuộc toàn bộ PK (OK) trừ khi cột khác chỉ dựa vào FK
                pass
        print(f"      - {c['name']:<36} {c['type']:<24} null={c['null']}")
    # các cột chỉ phụ thuộc 1 phần PK (FK nằm trong PK)
    for col, f in fk_map(t).items():
        if col in pk_names:
            for c in cl:
                if c['name'] in pk_names or c['name'] == col:
                    continue
                # cột này có phụ thuộc vào bảng cha không?
                pass

# ---------------------------------------------------------------- 3NF
print()
print('=' * 78)
print('3NF — TRANSITIVE DEPENDENCY (FK -> ID trùng tên)')
print('=' * 78)
for t, cl in sorted(cols.items()):
    fm = fk_map(t)
    for col, f in fm.items():
        rt = f['ref_table']
        rc = f['ref_col']
        # tìm trong bảng con, cột trùng tên với khóa chính/định danh của bảng cha
        for c in cl:
            if c['name'] == col:
                continue
            if c['name'].lower() == rc.lower() and rc.lower() in ('id', 'uuid', 'code', 'slug'):
                print(f"  {t}.{c['name']} == {rt}.{rc}  (transitive: {t}.{col} -> {rt}.{rc})")
        # cột *_id trùng với tên bảng cha nhưng KHÔNG phải FK
        parent_like = re.sub(r'_id$', '', col)
        for c in cl:
            if c['name'].lower() == parent_like.lower() and parent_like.lower() != rt.lower():
                print(f"  ?  {t}.{c['name']} (cùng tên với FK col {col})")

# ---------------------------------------------------------------- FK orphans
print()
print('=' * 78)
print('FK COLUMN KHONG CO CONSTRAINT (ung vien FK)')
print('=' * 78)
for t, cl in sorted(cols.items()):
    fm = fk_map(t)
    p = pk_of(t) or []
    fkcols = set(fm.keys())
    for c in cl:
        nm = c['name']
        if nm in fkcols or nm in p:
            continue
        if not nm.endswith('_id'):
            continue
        base = nm[:-3]
        # base có phải tên bảng không? đối chiếu danh sách bảng
        cand = [x for x in cols if x == base or x.rstrip('s') == base.rstrip('s')]
        if cand:
            print(f"  {t}.{nm:<34} -> có thể trỏ: {cand}")

# ---------------------------------------------------------------- N:N detection
print()
print('=' * 78)
print('N:N — COT PHAI THUOC MOT BANG, KHONG CO JUNCTION')
print('=' * 78)
for t, cl in sorted(cols.items()):
    fm = fk_map(t)
    refs = defaultdict(list)
    for col, f in fm.items():
        refs[f['ref_table']].append(col)
    for rt, cs in refs.items():
        if len(cs) >= 2:
            print(f"  {t} -> {rt} qua {cs}  (ung vien N:N)")

# ---------------------------------------------------------------- statistics
print()
print('=' * 78)
print('THONG KE')
print('=' * 78)
print(f"  tables={len(cols)}  fks={sum(len(v) for v in fks.values())}")
nopk = [t for t in cols if not pk_of(t)]
print(f"  khong tim thay PK: {nopk}")
withidx = sum(1 for t in cols if idx.get(t))
print(f"  co index: {withidx}/{len(cols)}")
