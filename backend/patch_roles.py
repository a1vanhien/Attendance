import re, pathlib

OLD = re.compile(
    r"Role::(?:query\(\)->)?create\(\[\s*"
    r"'organization_id' => (?P<org>[^,]+),\s*"
    r"'name' => \$definition\['name'\],\s*"
    r"'slug' => \$roleSlug,\s*"
    r"'is_system' => true,\s*"
    r"'hierarchy_level' => \$definition\['level'\],\s*"
    r"\]\);"
)

NEW = """Role::updateOrCreate(
            [
                'organization_id' => {org},
                'slug' => $roleSlug,
            ],
            [
                'name' => $definition['name'],
                'is_system' => true,
                'hierarchy_level' => $definition['level'],
                'scope_level' => $definition['scope'],
                'member_kind' => $definition['kind'],
                'is_owner' => $definition['owner'],
            ]
        );"""

root = pathlib.Path('tests')
count = 0
for path in root.rglob('*.php'):
    text = path.read_text(encoding='utf-8')
    new_text, n = OLD.subn(lambda m: NEW.format(org=m.group('org')), text)
    if n:
        path.write_text(new_text, encoding='utf-8')
        count += n
        print(f"patched {path} ({n})")
print("total", count)
