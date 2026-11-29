<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$m = App\Models\OrganizationMember::withoutGlobalScopes()->with('user')->find(5004);

echo 'Thành viên: '.$m->full_name.' ('.$m->status.')'.PHP_EOL;
echo 'Lớp học: '.json_encode($m->classes()->pluck('classes.name')->all()).PHP_EOL;
echo 'Số bản ghi điểm danh: '.App\Models\AttendanceRecord::withoutGlobalScopes()
    ->where('member_id', $m->id)->count().PHP_EOL;

$org = App\Models\Organization::withoutGlobalScopes()->find($m->organization_id);
echo 'Tổ chức: '.$org->name.' (slug='.$org->slug.')'.PHP_EOL;

echo PHP_EOL.'Các lớp của org 9:'.PHP_EOL;
foreach (App\Models\ClassRoom::withoutGlobalScopes()->where('organization_id', 9)->get() as $c) {
    echo '- '.$c->code.' '.$c->name.' (members='.$c->members()->count().')'.PHP_EOL;
}

echo PHP_EOL.'Phiên điểm danh của org 9:'.PHP_EOL;
foreach (App\Models\AttendanceSession::withoutGlobalScopes()->where('organization_id', 9)->limit(5)->get() as $s) {
    echo '- '.$s->title.' | '.$s->status.' | class='.($s->class_id ?? '-').PHP_EOL;
}
