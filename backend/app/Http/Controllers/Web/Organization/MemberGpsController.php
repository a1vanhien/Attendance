<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\AttendanceCheckInService;
use App\Services\Attendance\GeoFenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cổng điểm danh bằng vị trí GPS (GĐ5 — hạng mục 5.3).
 *
 * Frontend `geolocation.js` lấy vị trí qua Geolocation API rồi gửi lên
 * endpoint này; server kiểm tra bán kính, độ chính xác và phát hiện GPS
 * giả lập trước khi ghi điểm danh.
 */
class MemberGpsController extends Controller
{
    public function __construct(
        protected AttendanceCheckInService $checkIn,
        protected GeoFenceService $geoFences,
    ) {}

    /**
     * Trang điểm danh bằng GPS.
     */
    public function index(Request $request)
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $openSessions = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'open')
            ->where('class_id', $member->classes()->pluck('classes.id'))
            ->orderBy('session_date')
            ->get();

        $fences = $this->geoFences->activeFences((int) $organization->getKey());

        return view('organization.attendance.gps', [
            'organization' => $organization,
            'member' => $member,
            'openSessions' => $openSessions,
            'fences' => $fences,
            'maxAccuracy' => (int) config('attendance.geofence.max_accuracy_m', 50),
        ]);
    }

    /**
     * Kiểm tra vị trí (không ghi điểm danh) — dùng để hiển thị khoảng cách
     * và cảnh báo trước khi thành viên xác nhận.
     */
    public function verify(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $data = $this->validatePayload($request);

        // Nếu thành viên đã chọn phiên, dùng vùng điểm danh riêng của phiên
        // (nếu có) để kiểm tra — khớp với điều kiện lúc thực sự điểm danh.
        $target = $this->sessionTarget($data, (int) $organization->getKey());

        $result = $this->geoFences->verifyPosition($data, (int) $organization->getKey(), $target);

        $this->geoFences->logCheck(
            (int) $organization->getKey(),
            null,
            (int) $member->getKey(),
            $data,
            $result,
        );

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'distance_m' => $result['distance_m'],
                'accuracy_m' => $result['accuracy_m'],
                'is_mocked' => $result['is_mocked'],
                'fence_name' => $result['fence']?->name ?? $target['name'] ?? null,
                'fence_address' => $result['fence']?->address,
                'radius_m' => $result['fence']?->radius_m ?? $target['radius_m'] ?? null,
                // Toạ độ vùng điểm danh để frontend vẽ đường nối trên bản đồ.
                'fence_latitude' => $result['fence'] !== null
                    ? (float) $result['fence']->latitude
                    : ($target['latitude'] ?? null),
                'fence_longitude' => $result['fence'] !== null
                    ? (float) $result['fence']->longitude
                    : ($target['longitude'] ?? null),
            ],
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * Điểm danh bằng GPS.
     */
    public function store(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $data = $this->validatePayload($request);

        $session = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->find((int) $data['session_id']);

        if ($session === null) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy phiên điểm danh.',
                'code' => 'SESSION_NOT_FOUND',
            ], 404);
        }

        $result = $this->checkIn->checkInWithGps($session, $member, $data);

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'session' => $session->title,
                'session_code' => $session->session_code,
                'status' => $result['record']?->status,
                'distance_m' => $result['distance_m'] ?? null,
                'accuracy_m' => $result['accuracy_m'] ?? null,
                'checked_in_at' => $result['record']?->checked_in_at?->toIso8601String(),
            ],
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * Vùng điểm danh riêng của phiên được chỉ định (nếu phiên có toạ độ).
     *
     * @param  array<string, mixed>  $data
     * @return array{latitude:float, longitude:float, radius_m:int, name:string}|null
     */
    protected function sessionTarget(array $data, int $organizationId): ?array
    {
        $sessionId = $data['session_id'] ?? null;

        if ($sessionId === null) {
            return null;
        }

        $session = AttendanceSession::query()
            ->where('organization_id', $organizationId)
            ->find((int) $sessionId);

        if ($session === null || $session->gps_latitude === null || $session->gps_longitude === null) {
            return null;
        }

        return [
            'latitude' => (float) $session->gps_latitude,
            'longitude' => (float) $session->gps_longitude,
            'radius_m' => (int) $session->gps_radius_m,
            'name' => (string) $session->title,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function validatePayload(Request $request): array
    {
        return $request->validate([
            'session_id' => ['nullable', 'integer'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'timestamp' => ['nullable'],
            'is_mocked' => ['nullable', 'boolean'],
            'is_emulator' => ['nullable', 'boolean'],
        ], [
            'latitude.required' => 'Thiếu vĩ độ. Vui lòng cho phép trình duyệt truy cập vị trí.',
            'longitude.required' => 'Thiếu kinh độ. Vui lòng cho phép trình duyệt truy cập vị trí.',
            'latitude.between' => 'Vĩ độ không hợp lệ.',
            'longitude.between' => 'Kinh độ không hợp lệ.',
        ]);
    }

    protected function member(Request $request): OrganizationMember
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $organization = $this->organization($request);

        // Phải lọc theo tổ chức hiện tại: một tài khoản có thể thuộc nhiều
        // tổ chức, và nếu lấy member của tổ chức khác thì khoảng cách sẽ được
        // tính so với geo fence của tổ chức không liên quan.
        $member = OrganizationMember::query()
            ->where('user_id', $user->getKey())
            ->where('organization_id', $organization->getKey())
            ->where('status', 'active')
            ->first();

        abort_if($member === null, 403, 'Tài khoản của bạn chưa được liên kết với thành viên nào.');

        return $member;
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
