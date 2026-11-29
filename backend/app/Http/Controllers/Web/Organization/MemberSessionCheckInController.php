<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceMethod;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\AttendanceCheckInService;
use App\Services\Attendance\GeoFenceService;
use App\Services\Attendance\SessionCheckInLinkService;
use App\Services\Biometric\FaceVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cổng điểm danh hợp nhất của thành viên (GĐ5 — luồng điểm danh theo phiên).
 *
 * Trước đây mỗi phương thức nằm ở một trang riêng (QR / GPS / khuôn mặt),
 * khiến thành viên phải tự biết phiên đó dùng phương thức nào.
 *
 * Nay chỉ còn **một** trang điểm danh:
 *   `/organization/attendance/check-in/{session}`
 *
 * Trang này dựng theo yêu cầu của phiên:
 *  - Phiên cần GPS      → hiện bản đồ + nút lấy vị trí.
 *  - Phiên cần khuôn mặt → hiện camera + nút chụp & xác minh.
 *  - Phiên cần nhiều thứ → hiện tất cả, thành viên bấm nút "Điểm danh" một
 *                          lần, hệ thống tự chạy đúng chuỗi kiểm tra theo thứ
 *                          tự ưu tiên: GPS → khuôn mặt.
 *
 * Mã QR KHÔNG phải là một bước kiểm tra: QR là **link** dẫn tới trang này,
 * có thời gian hiệu lực (chữ ký HMAC + mốc hết hạn). Thành viên quét bằng
 * camera điện thoại là vào đúng luồng điểm danh của phiên đó. Nếu phiên bật
 * QR, link phải hợp lệ thì mới điểm danh được.
 *
 * Mã QR trên màn hình giảng viên giờ chứa **đường dẫn** tới trang này, nên
 * thành viên chỉ cần quét là vào đúng luồng điểm danh của phiên đó.
 */
class MemberSessionCheckInController extends Controller
{
    public function __construct(
        protected SessionCheckInLinkService $links,
        protected AttendanceCheckInService $checkIn,
        protected GeoFenceService $geoFences,
        protected FaceVerificationService $faces,
    ) {}

    /**
     * Trang điểm danh của một phiên cụ thể.
     */
    public function show(Request $request, AttendanceSession $session)
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $member = $this->member($request);

        // Link hợp lệ khi đến từ mã QR của giảng viên; nếu tới trực tiếp
        // từ cổng thành viên thì vẫn cho xem (đã đăng nhập & đúng tổ chức).
        $signature = $request->query('sig');
        $fromQr = $signature !== null;

        if ($fromQr && ! $this->links->verify($session, $signature)) {
            return response()->view('organization.attendance.checkin-invalid', [
                'organization' => $organization,
                'session' => $session,
            ], 403);
        }

        $methods = $session->allowed_methods;

        // Chuỗi kiểm tra theo thứ tự ưu tiên của phiên.
        $steps = $this->buildSteps($session, $methods);

        $fences = $this->geoFences->activeFences((int) $organization->getKey());

        $target = null;

        if ($session->gps_latitude !== null && $session->gps_longitude !== null) {
            $target = [
                'name' => $session->title,
                'latitude' => (float) $session->gps_latitude,
                'longitude' => (float) $session->gps_longitude,
                'radius_m' => (int) $session->gps_radius_m,
                'is_default' => true,
            ];
        } else {
            $target = $fences->first();
            $target = $target === null ? null : [
                'name' => $target->name,
                'latitude' => (float) $target->latitude,
                'longitude' => (float) $target->longitude,
                'radius_m' => (int) $target->radius_m,
                'is_default' => (bool) $target->is_default,
            ];
        }

        $record = $session->records()
            ->where('member_id', $member->getKey())
            ->first();

        // Đã điểm danh phiên này rồi -> không mở camera, hiển thị màn hình
        // xác nhận "Đã điểm danh" kèm nút quay về cổng thành viên.
        $alreadyCheckedIn = $record !== null
            && in_array($record->status, ['present', 'late', 'excused'], true);

        return view('organization.attendance.checkin-session', [
            'organization' => $organization,
            'member' => $member,
            'session' => $session,
            'steps' => $steps,
            'methods' => $methods,
            'target' => $target,
            'fences' => $fences,
            'record' => $record,
            'alreadyCheckedIn' => $alreadyCheckedIn,
            'checkedInAt' => $alreadyCheckedIn ? $record->checked_in_at : null,
            'redirectUrl' => route('member.portal.index'),
            'hasFaceTemplate' => $this->faces->activeTemplate($member) !== null,
            'fromQr' => $fromQr,
            // Số lần tự động nhận diện lại khuôn mặt (cấu hình của tổ chức).
            'faceMaxRetries' => AttendanceMethod::faceMaxRetries((int) $organization->getKey()),
        ]);
    }

    /**
     * Thực hiện điểm danh theo đúng yêu cầu của phiên.
     *
     * Client gửi kèm những gì nó đã thu thập được (vị trí GPS, ảnh khuôn mặt,
     * token QR). Backend tự quyết định bước nào cần thiết theo cấu hình phiên
     * và chạy theo đúng thứ tự ưu tiên.
     */
    public function store(Request $request, AttendanceSession $session): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $data = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'timestamp' => ['nullable'],
            'is_mocked' => ['nullable', 'boolean'],
            'is_emulator' => ['nullable', 'boolean'],
            'image' => ['nullable', 'string', 'max:8000000'],
            'liveness_frames' => ['nullable', 'array', 'max:30'],
            'liveness_frames.*' => ['required', 'string', 'max:8000000'],
            // Chữ ký của link điểm danh (truyền kèm URL khi quét QR) — dùng làm
            // bằng chứng cho CỔNG QR (link có thời gian hiệu lực). Backend xác
            // thực lại bằng HMAC nên không thể giả mạo.
            'qr_signature' => ['nullable', 'string', 'max:500'],
        ]);

        // Nếu client không gửi body, lấy chữ ký từ query string (URL đã quét).
        if (($data['qr_signature'] ?? null) === null) {
            $data['qr_signature'] = $request->query('sig');
        }

        $methods = $session->allowed_methods;

        // Luồng hợp nhất: kiểm tra CỔNG QR (nếu phiên bật), rồi chạy TẤT CẢ
        // bước kiểm tra mà phiên yêu cầu (GPS → khuôn mặt), rồi mới ghi một
        // bản ghi điểm danh duy nhất.
        $result = $this->checkIn->checkInComposite($organization, $session, $member, $data);

        if (! $result['ok']) {
            return $this->reject($result['message'], $result['code'], $result);
        }

        return $this->success($session, $result, $result['methods'][count($result['methods']) - 1] ?? 'qr');
    }

    /**
     * Kiểm tra vị trí (không ghi điểm danh) — dùng để hiển thị bản đồ & cảnh báo.
     */
    public function verifyPosition(Request $request, AttendanceSession $session): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'timestamp' => ['nullable'],
            'is_mocked' => ['nullable', 'boolean'],
            'is_emulator' => ['nullable', 'boolean'],
        ]);

        $result = $this->geoFences->verifyPosition(
            $data,
            (int) $organization->getKey(),
            $this->sessionTarget($session),
        );

        $this->geoFences->logCheck(
            (int) $organization->getKey(),
            (int) $session->getKey(),
            (int) $member->getKey(),
            $data,
            $result,
        );

        // Đây là kết quả kiểm tra vị trí, không phải lỗi hệ thống -> luôn
        // trả 200 với `success` = kết quả. Nếu trả 422, client sẽ coi là
        // exception và không hiển thị được thông báo "ngoài vùng điểm danh".
        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'distance_m' => $result['distance_m'],
                'accuracy_m' => $result['accuracy_m'],
                'is_mocked' => $result['is_mocked'],
            ],
        ]);
    }

    /**
     * Các bước kiểm tra mà thành viên phải hoàn thành cho phiên này.
     *
     * @param  array<int, string>  $methods
     * @return array<int, array{key: string, label: string, icon: string, required: bool}>
     */
    protected function buildSteps(AttendanceSession $session, array $methods): array
    {
        $steps = [];

        if (in_array('gps', $methods, true)) {
            $steps[] = [
                'key' => 'gps',
                'label' => 'Xác minh vị trí',
                'icon' => 'bi-geo-alt-fill',
                'required' => true,
            ];
        }

        if (in_array('face', $methods, true)) {
            $steps[] = [
                'key' => 'face',
                'label' => 'Xác minh khuôn mặt',
                'icon' => 'bi-person-bounding-box',
                'required' => true,
            ];
        }

        if ($steps === [] && in_array('manual', $methods, true)) {
            $steps[] = [
                'key' => 'manual',
                'label' => 'Điểm danh thủ công bởi giảng viên',
                'icon' => 'bi-person-check',
                'required' => true,
            ];
        }

        return $steps;
    }

    /**
     * Vùng điểm danh của phiên (ưu tiên toạ độ riêng, fallback geo fence).
     *
     * @return array{latitude:float, longitude:float, radius_m:int, name:string, max_accuracy_m:int}|null
     */
    protected function sessionTarget(AttendanceSession $session): ?array
    {
        if ($session->gps_latitude === null || $session->gps_longitude === null) {
            return null;
        }

        return [
            'latitude' => (float) $session->gps_latitude,
            'longitude' => (float) $session->gps_longitude,
            'radius_m' => (int) $session->gps_radius_m,
            'name' => (string) $session->title,
            // Ngưỡng độ chính xác cho vùng riêng của phiên: cho phép tới bằng
            // bán kính (vì vị trí có thể nằm ở rìa vùng) nhưng không vượt quá
            // 250m. Nếu không, GPS điện thoại trong nhà (accuracy ~100-200m) sẽ
            // bị từ chối dù người dùng đang đúng vị trí.
            'max_accuracy_m' => (int) min(
                max(
                    (int) config('attendance.geofence.max_accuracy_m', 50),
                    (int) $session->gps_radius_m,
                ),
                250,
            ),
        ];
    }

    /**
     * @return array{ok: bool, message: string, code: string, record: null}
     */
    protected function success(AttendanceSession $session, array $result, string $method): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'code' => 'OK',
            'data' => [
                'session' => $session->title,
                'session_code' => $session->session_code,
                'method' => $method,
                'methods' => $result['methods'] ?? [$method],
                'status' => $result['record']?->status,
                'distance_m' => $result['distance_m'] ?? null,
                'accuracy_m' => $result['accuracy_m'] ?? null,
                'similarity' => $result['similarity'] ?? null,
                'liveness_passed' => $result['liveness_passed'] ?? null,
                'checked_in_at' => $result['record']?->checked_in_at?->toIso8601String(),
                // Sau khi điểm danh xong, client chuyển về cổng thành viên
                // (không reload lại trang điểm danh để tránh điểm danh lại).
                'redirect_url' => route('member.portal.index'),
            ],
        ]);
    }

    protected function reject(string $message, string $code, array $extra = []): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $message,
            'code' => $code,
            'data' => [
                'methods' => $extra['methods'] ?? [],
                'failed_step' => $extra['failed_step'] ?? null,
                'distance_m' => $extra['distance_m'] ?? null,
                'accuracy_m' => $extra['accuracy_m'] ?? null,
                'already_checked_in' => $code === 'ALREADY_CHECKED_IN',
                'redirect_url' => route('member.portal.index'),
            ],
        ], 422);
    }

    /**
     * Thành viên gắn với tài khoản đang đăng nhập.
     */
    protected function member(Request $request): OrganizationMember
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $organization = $this->organization($request);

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
