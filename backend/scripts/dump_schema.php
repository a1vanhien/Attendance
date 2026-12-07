<?php
/**
 * Dump schema hiện tại của smart_attendance ra JSON để phân tích 3NF.
 * Chạy: php scripts/dump_schema.php
 */
require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = config('database.connections.mysql.database');

$cols = DB::select("
    SELECT TABLE_NAME t, ORDINAL_POSITION pos, COLUMN_NAME c, COLUMN_TYPE ty,
           IS_NULLABLE nul, COLUMN_KEY ck, COLUMN_DEFAULT df, EXTRA ex,
           CHARACTER_MAXIMUM_LENGTH len, COLUMN_COMMENT com
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = ? AND TABLE_NAME NOT LIKE 'pma__%'
    ORDER BY TABLE_NAME, ORDINAL_POSITION", [$db]);

$fks = DB::select("
    SELECT TABLE_NAME t, CONSTRAINT_NAME cn, COLUMN_NAME c,
           REFERENCED_TABLE_NAME rt, REFERENCED_COLUMN_NAME rc, ORDINAL_POSITION pos
    FROM information_schema.KEY_COLUMN_USAGE
    WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL
    ORDER BY TABLE_NAME, CONSTRAINT_NAME, ORDINAL_POSITION", [$db]);

$rules = [];
foreach (DB::select("
    SELECT CONSTRAINT_NAME cn, TABLE_NAME t, REFERENCED_TABLE_NAME rt,
           UPDATE_RULE ur, DELETE_RULE dr
    FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = ?", [$db]) as $r) {
    $rules[$r->cn] = ['update' => $r->ur, 'delete' => $r->dr];
}

$idx = DB::select("
    SELECT TABLE_NAME t, INDEX_NAME i, NON_UNIQUE nu, SEQ_IN_INDEX seq, COLUMN_NAME c, INDEX_TYPE ty
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = ? AND TABLE_NAME NOT LIKE 'pma__%'
    ORDER BY TABLE_NAME, INDEX_NAME, SEQ_IN_INDEX", [$db]);

$views = DB::select("SELECT TABLE_NAME t, VIEW_DEFINITION d FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ?", [$db]);
$trig = DB::select("SELECT TRIGGER_NAME n, EVENT_MANIPULATION e, EVENT_OBJECT_TABLE t FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = ?", [$db]);
$rt = DB::select("SELECT ROUTINE_NAME n, ROUTINE_TYPE t FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = ?", [$db]);

$out = ['columns' => [], 'fks' => [], 'indexes' => [], 'rules' => $rules, 'views' => [], 'triggers' => [], 'routines' => []];

foreach ($cols as $c) {
    $out['columns'][$c->t][] = [
        'pos' => $c->pos, 'name' => $c->c, 'type' => $c->ty,
        'null' => $c->nul === 'YES', 'key' => $c->ck, 'default' => $c->df,
        'extra' => $c->ex, 'len' => $c->len, 'comment' => $c->com,
    ];
}
foreach ($fks as $f) {
    $out['fks'][$f->t][] = [
        'name' => $f->cn, 'col' => $f->c, 'ref_table' => $f->rt,
        'ref_col' => $f->rc,
        'on_update' => $rules[$f->cn]['update'] ?? 'NO ACTION',
        'on_delete' => $rules[$f->cn]['delete'] ?? 'NO ACTION',
    ];
}
foreach ($idx as $i) {
    $out['indexes'][$i->t][$i->i][] = ['col' => $i->c, 'unique' => !((int) $i->nu), 'seq' => $i->seq, 'type' => $i->ty];
}
foreach ($views as $v) {
    $out['views'][$v->t] = $v->d;
}
foreach ($trig as $t) {
    $out['triggers'][] = ['name' => $t->n, 'event' => $t->e, 'table' => $t->t];
}
foreach ($rt as $r) {
    $out['routines'][] = ['name' => $r->n, 'type' => $r->t];
}

file_put_contents(__DIR__.'/_schema.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

echo 'tables='.count($out['columns']).' fks='.array_sum(array_map('count', $out['fks']))."\n";
