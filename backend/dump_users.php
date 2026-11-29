<?php

use App\Models\AttendanceSession;
use App\Models\ClassRoom;
use App\Models\OrganizationMember;
use App\Services\Attendance\AttendanceSessionService;

$member = OrganizationMember::query()->where('member_code', 'TV-261106')->first();

if ($member === null) {
    echo "member not found\n";

    return;
}

$classroom = ClassRoom::query()->firstOrCreate(
    ['organization_id' => $member->organization_id, 'code' => 'LOP-QR-TEST'],
    ['name' => 'Lớp kiểm thử QR', 'status' => 'active']
);

$classroom->members()->syncWithoutDetaching([
    $member->getKey() => ['role' => 'student', 'joined_at' => now()],
]);

$service = app(AttendanceSessionService::class);

$session = $service->create($member->organization_id ? \App\Models\Organization::find($member->organization_id) : null, [
    'title' => 'Buổi học kiểm thử QR',
    'class_id' => $classroom->getKey(),
    'session_date' => now()->toDateString(),
    'start_time' => now()->subMinutes(5),
    'allowed_methods' => ['qr', 'gps', 'face', 'manual'],
], 1);

$service->open($session);

echo 'class: '.$classroom->getKey().' | session: '.$session->getKey().' ('.$session->session_code.') status: '.$session->status.PHP_EOL;
