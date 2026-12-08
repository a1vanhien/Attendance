<?php

namespace App\Services\Attendance;

use App\Models\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRecordLog;
use App\Models\AttendanceSession;
use App\Models\AttendanceSessionMethod;
use App\Models\ClassRoom;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\TeachingCourseMember;
use App\Services\Subscription\QuotaService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Quản lý vòng đời phiên điểm danh (Giai đoạn 3).
 *
 * Trách nhiệm:
 * - Tạo phiên với mã ngắn duy nhất trong tổ chức.
 * - Mở / đóng / huỷ phiên.
 * - Khi đóng phiên: đánh dấu `absent` cho thành viên chưa điểm danh.
 * - Đảm bảo danh sách thành viên dự kiến của phiên được ghi vào
 * `attendance_records` (trạng thái `pending`).
*/
class AttendanceSessionService
{
    /**
     * Tạo phiên điểm danh mới.
     *
     * @param  array<string, mixed>  $data
    */
    public function create(Organization $organization, array $data, ?int $createdBy = null): AttendanceSession
    {
        $allowedMethods = $this->normalizeMethods(
            $data['allowed_methods'] ?? $this->defaultMethods($organization)
        );

        return DB::transaction(function () use ($organization, $data, $createdBy, $allowedMethods): AttendanceSession {
            $session = AttendanceSession::query()->create([
                'organization_id' => $organization->getKey(),
                'teaching_course_id' => $data['teaching_course_id'] ?? null,
                'session_code' => $this->uniqueSessionCode($organization),
                'title' => $data['title'],
                'session_date' => $data['session_date'] ?? now()->toDateString(),
                'start_time' => $data['start_time'] ?? now(),
                'end_time' => $data['end_time'] ?? null,
                'late_after_minutes' => $data['late_after_minutes'] ?? config('attendance.session.default_late_after_minutes'),
                'require_face' => (bool) ($data['require_face'] ?? false),
                'require_gps' => (bool) ($data['require_gps'] ?? false),
                'gps_radius_m' => $data['gps_radius_m'] ?? config('attendance.geofence.default_radius_m'),
                'gps_latitude' => $data['gps_latitude'] ?? null,
                'gps_longitude' => $data['gps_longitude'] ?? null,
                // TTL của mã QR (giảng viên tuỳ chỉnh theo phiên).
                'qr_ttl_seconds' => $data['qr_ttl_seconds'] ?? config('attendance.qr.ttl_seconds', 30),
                'status' => 'scheduled',
                'created_by' => $createdBy,
            ]);

            // GĐ9 (C-04): phương thức điểm danh được phép lưu ở bảng con
            // `attendance_session_methods` (thay cho cột CSV đã bị xoá).
            $this->syncMethods($session, $allowedMethods);

            $this->syncParticipants($session, $data['participant_ids'] ?? null);

            return $session->fresh();
        });

        // GĐ8 (8.3): cộng bộ đếm phiên điểm danh của kỳ hiện tại.
        app(QuotaService::class)->increment($organization, 'sessions');
    }

    /**
     * Mở phiên điểm danh.
    */
    public function open(AttendanceSession $session): AttendanceSession
    {
        abort_if($session->status === 'closed', 422, 'Phiên điểm danh đã đóng.');
        abort_if($session->status === 'cancelled', 422, 'Phiên điểm danh đã bị huỷ.');

        $session->forceFill([
            'status' => 'open',
            'start_time' => $session->start_time ?: now(),
        ])->save();

        // Đảm bảo mọi thành viên dự kiến có record pending.
        $this->ensurePendingRecords($session);

        return $session->fresh();
    }

    /**
     * Đóng phiên và đánh dấu vắng mặt cho thành viên chưa điểm danh.
    */
    public function close(AttendanceSession $session, ?int $closedBy = null): AttendanceSession
    {
        abort_if($session->status === 'cancelled', 422, 'Phiên điểm danh đã bị huỷ.');

        $session->forceFill([
            'status' => 'closed',
            'closed_at' => now(),
        ])->save();

        $this->markAbsentForPending($session, $closedBy);

        return $session->fresh();
    }

    /**
     * Huỷ phiên — không đánh dấu vắng mặt.
    */
    public function cancel(AttendanceSession $session): AttendanceSession
    {
        abort_if($session->status === 'closed', 422, 'Phiên điểm danh đã đóng, không thể huỷ.');

        $session->forceFill([
            'status' => 'cancelled',
            'closed_at' => now(),
        ])->save();

        return $session->fresh();
    }

    /**
     * Đánh dấu vắng mặt cho các record còn `pending`.
    */
    public function markAbsentForPending(AttendanceSession $session, ?int $changedBy = null): int
    {
        $records = AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->where('status', 'pending')
            ->get();

        foreach ($records as $record) {
            $record->forceFill([
                'status' => 'absent',
                'method' => $record->method ?? 'manual',
                'source' => 'auto',
                'note' => 'Tự động đánh vắng mặt khi đóng phiên.',
            ])->save();

            AttendanceRecordLog::query()->create([
                'organization_id' => $session->organization_id,
                'record_id' => $record->getKey(),
                'from_status' => 'pending',
                'to_status' => 'absent',
                'changed_by_type' => $changedBy === null ? 'system' : 'user',
                'changed_by' => $changedBy,
                'reason' => 'Tự động đánh vắng mặt khi đóng phiên điểm danh.',
                'metadata_json' => ['session_id' => $session->getKey()],
            ]);
        }

        return $records->count();
    }

    /**
     * Đồng bộ danh sách thành viên dự kiến của phiên.
     *
     * @param  array<int, int>|null  $participantIds
    */
    public function syncParticipants(AttendanceSession $session, ?array $participantIds): void
    {
        $memberIds = $this->resolveParticipantIds($session, $participantIds);

        // Xoá các record pending của thành viên không còn trong danh sách.
        AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->where('status', 'pending')
            ->whereNotIn('member_id', $memberIds === [] ? [0] : $memberIds)
            ->delete();

        foreach ($memberIds as $memberId) {
            AttendanceRecord::query()->firstOrCreate([
                'session_id' => $session->getKey(),
                'member_id' => $memberId,
            ], [
                'organization_id' => $session->organization_id,
                'status' => 'pending',
                'source' => 'self',
            ]);
        }
    }

    /**
     * Bảo đảm record `pending` tồn tại cho mọi thành viên dự kiến.
    */
    public function ensurePendingRecords(AttendanceSession $session): int
    {
        $memberIds = $this->resolveParticipantIds($session, null);
        $created = 0;

        foreach ($memberIds as $memberId) {
            $exists = AttendanceRecord::query()
                ->where('session_id', $session->getKey())
                ->where('member_id', $memberId)
                ->exists();

            if ($exists) {
                continue;
            }

            AttendanceRecord::query()->create([
                'organization_id' => $session->organization_id,
                'session_id' => $session->getKey(),
                'member_id' => $memberId,
                'status' => 'pending',
                'source' => 'self',
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Thống kê nhanh một phiên.
     *
     * @return array{total: int, present: int, late: int, absent: int, excused: int, pending: int}
    */
    public function statistics(AttendanceSession $session): array
    {
        $counts = AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'total' => (int) $counts->sum(),
            'present' => (int) ($counts['present'] ?? 0),
            'late' => (int) ($counts['late'] ?? 0),
            'absent' => (int) ($counts['absent'] ?? 0),
            'excused' => (int) ($counts['excused'] ?? 0),
            'pending' => (int) ($counts['pending'] ?? 0),
        ];
    }

    /**
     * Thống kê theo PHƯƠNG THỨC điểm danh của một phiên.
     *
     * Trả về danh sách dùng để hiển thị icon (khuôn mặt / GPS) kèm số lượt
     * điểm danh theo từng phương thức.
     *
     * KHÔNG hiển thị "thủ công" vì giảng viên luôn có thể điểm danh thủ công
     * từ lưới kết quả — đó là chức năng sẵn có, không phải phương thức
     * được cấu hình khi tạo phiên.
     *
     * @return array<int, array{key: string, label: string, icon: string, count: int, enabled: bool}>
    */
    public function methodStatistics(AttendanceSession $session): array
    {
        $counts = AttendanceRecord::query()
            ->where('session_id', $session->getKey())
            ->whereNotNull('method')
            ->selectRaw('method, COUNT(*) as total')
            ->groupBy('method')
            ->pluck('total', 'method');

        $allowed = $session->allowed_methods ?: [];

        // Thứ tự hiển thị cố định: khuôn mặt → GPS.
        $definitions = [
            'face' => ['label' => 'Khuôn mặt', 'icon' => 'bi-person-bounding-box'],
            'gps' => ['label' => 'GPS', 'icon' => 'bi-geo-alt-fill'],
        ];

        $result = [];

        foreach ($definitions as $key => $meta) {
            $count = (int) ($counts[$key] ?? 0);

            // Chỉ hiện phương thức đã bật cho phiên HOẶC đã có lượt điểm danh.
            $enabled = in_array($key, $allowed, true);

            if (! $enabled && $count === 0) {
                continue;
            }

            $result[] = [
                'key' => $key,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'count' => $count,
                'enabled' => $enabled,
            ];
        }

        return $result;
    }

    /**
     * Sinh mã phiên ngắn, duy nhất trong tổ chức.
    */
    public function uniqueSessionCode(Organization $organization): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $length = 6;

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $code = '';

            for ($i = 0; $i < $length; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            $exists = AttendanceSession::query()
                ->where('organization_id', $organization->getKey())
                ->where('session_code', $code)
                ->exists();

            if (! $exists) {
                return $code;
            }
        }

        return strtoupper(Str::random(8));
    }

    /**
     * Thành viên dự kiến của phiên: ưu tiên danh sách chỉ định, nếu không
     * có thì lấy thành viên của lớp học (nếu phiên gắn với lớp).
     *
     * @param  array<int, int>|null  $participantIds
     * @return array<int, int>
    */
    protected function resolveParticipantIds(AttendanceSession $session, ?array $participantIds): array
    {
        if (is_array($participantIds) && $participantIds !== []) {
            return array_values(array_unique(array_map('intval', $participantIds)));
        }

        // Phiên mở từ KHÓA HỌC — participants là sinh viên trong khóa học.
        if ($session->teaching_course_id !== null) {
            return $this->resolveTeachingCourseParticipantIds($session);
        }

        // Không có danh sách sinh viên được chọn → không có ai.
        return [];
    }

    /**
     * Sinh viên tham gia khóa học (nguồn sự thật `teaching_course_members`).
     *
     * @return array<int, int>
    */
    protected function resolveTeachingCourseParticipantIds(AttendanceSession $session): array
    {
        return TeachingCourseMember::query()
            ->where('teaching_course_id', $session->teaching_course_id)
            ->join('organization_members', 'organization_members.id', '=', 'teaching_course_members.member_id')
            ->where('organization_members.organization_id', $session->organization_id)
            ->where('organization_members.status', 'active')
            ->pluck('teaching_course_members.member_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Chuẩn hoá danh sách phương thức điểm danh được phép.
     *
     * @return array<int, string>
    */
    public function normalizeMethods(mixed $methods): array
    {
        if (is_string($methods)) {
            $methods = explode(',', $methods);
        }

        if (! is_array($methods)) {
            $methods = [];
        }

        // "manual" vẫn được chấp nhận (tương thích phiên cũ) nhưng không
        // hiển thị cho người dùng khi chọn phương thức khi tạo phiên.
        $allowed = array_merge(
            config('attendance.methods', ['face', 'gps']),
            config('attendance.internal_methods', ['manual']),
        );

        $normalized = array_values(array_unique(array_filter(
            array_map(fn ($item): string => strtolower(trim((string) $item)), $methods),
            fn (string $item): bool => in_array($item, $allowed, true)
        )));

        return $normalized === [] ? ['manual'] : $normalized;
    }

    /**
     * Phương thức mặc định của tổ chức (theo cấu hình `attendance_methods`).
     *
     * @return array<int, string>
    */
    public function defaultMethods(Organization $organization): array
    {
        $configured = AttendanceMethod::query()
            ->where('organization_id', $organization->getKey())
            ->where('is_enabled', true)
            ->pluck('method')
            ->all();

        if ($configured === []) {
            return ['manual'];
        }

        return $this->normalizeMethods($configured);
    }

    /**
     * Ghi danh sách phương thức điểm danh được phép vào bảng con.
     *
     * GĐ9 (C-04): `attendance_sessions.allowed_methods` (CSV) đã bị xoá —
     * mỗi phương thức nay nằm ở 1 dòng của bảng
     * `attendance_session_methods` (vi phạm 1NF trước đây).
     *
     * @param  array<int, string>  $methods
     */
    public function syncMethods(AttendanceSession $session, array $methods): void
    {
        $session->sessionMethods()->delete();

        $rows = [];

        foreach (array_values(array_unique($methods)) as $method) {
            $rows[] = [
                'organization_id' => $session->organization_id,
                'attendance_session_id' => $session->getKey(),
                'method' => $method,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        if ($rows !== []) {
            AttendanceSessionMethod::query()->insert($rows);
        }

        $session->unsetRelation('sessionMethods');
    }

    /**
     * Danh sách phương thức đang được bật của tổ chức.
     *
     * @return Collection<int, AttendanceMethod>
     */
    public function enabledMethods(Organization $organization): Collection
    {
        return AttendanceMethod::query()
            ->where('organization_id', $organization->getKey())
            ->orderBy('method')
            ->get();
    }

    /**
     * Thành viên hợp lệ có thể điểm danh trong phiên.
    */
    public function participant(AttendanceSession $session, int $memberId): ?OrganizationMember
    {
        $member = OrganizationMember::query()
            ->where('organization_id', $session->organization_id)
            ->whereIn('status', OrganizationMember::accessibleStatuses())
            ->find($memberId);

        if ($member === null) {
            return null;
        }

        if ($session->teaching_course_id !== null) {
            $inCourse = TeachingCourseMember::query()
                ->where('teaching_course_id', $session->teaching_course_id)
                ->where('member_id', $memberId)
                ->exists();

            if (! $inCourse) {
                return null;
            }
        }

        return $member;
    }

    /**
     * Nhãn tiếng Việt của trạng thái phiên.
    */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'scheduled' => 'Đã lên lịch',
            'open' => 'Đang mở',
            'closed' => 'Đã đóng',
            'cancelled' => 'Đã huỷ',
            default => '—',
        };
    }
}
