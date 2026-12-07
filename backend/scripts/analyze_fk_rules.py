import json
from collections import Counter

S = json.load(open(r'c:\xampp\htdocs\Attendance\backend\scripts\_schema.json', encoding='utf-8'))

c = Counter()
for t, fl in S['fks'].items():
    for f in fl:
        c[(f['on_delete'], f['on_update'])] += 1
print('ON DELETE / ON UPDATE distribution:')
for k, v in c.most_common():
    print('  ', k, v)

print()
print('--- NON-RESTRICT (cascade / set null) ---')
for t in sorted(S['fks']):
    for f in S['fks'][t]:
        if f['on_delete'] != 'RESTRICT':
            print(f"  {t}.{f['col']} -> {f['ref_table']}.{f['ref_col']}   ON DELETE {f['on_delete']}")

print()
print('--- UNIQUE INDEXES (UK) per table ---')
for t in sorted(S['indexes']):
    for n, v in S['indexes'][t].items():
        if n == 'PRIMARY':
            continue
        if all(e['unique'] for e in v):
            cols = ','.join(e['col'] for e in v)
            print(f'  {t}: {n} ({cols})')

print()
print('--- composite unique (UK nhieu cot) ---')
for t in sorted(S['indexes']):
    for n, v in S['indexes'][t].items():
        if n != 'PRIMARY' and len(v) > 1 and all(e['unique'] for e in v):
            cols = ','.join(e['col'] for e in v)
            print(f'  {t}: {n} ({cols})')
