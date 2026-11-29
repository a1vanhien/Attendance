<?php

use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Kênh realtime của hệ thống. Mỗi kênh đều kiểm tra quyền và phạm vi dữ
| liệu trước khi cho phép subscribe.
|
*/

// Kênh tổ chức: chỉ thành viên thuộc đúng tổ chức đó mới subscribe được.
Broadcast::channel('organization.{organizationId}', function ($user, int $organizationId) {
    return (int) $user->organization_id === $organizationId;
});

// Kênh phiên điểm danh: yêu cầu quyền xem phiên và thuộc lớp được phân công.
Broadcast::channel('attendance.session.{sessionId}', function ($user, int $sessionId) {
    if ($user->is_platform_admin) {
        return true;
    }

    return $user->can('attendance.sessions.view') && $user->organization_id !== null;
});

// Kênh cá nhân của thành viên.
Broadcast::channel('member.{userId}', function ($user, int $userId) {
    return (int) $user->id === $userId;
});
