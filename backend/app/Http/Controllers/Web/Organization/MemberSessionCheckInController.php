<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceMethod;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\AttendanceCheckInService;
use App\Services\Attendance\CheckInReviewService;
use App\Services\Attendance\GpsVerificationService;
use App\Services\Attendance\QrTokenService;
use App\Services\Biometric\FaceApprovalService;
use App\Services\Biometric\FaceVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cổng điểm danh hợp nhất của thành viên (GĐ5 — luồng điểm danh theo phiên).
 *
 * Trước đây mỗi phương thức nằm ở một trang riêng (GPS / khuôn mặt),
 * khiến thành viên phải tự biết phiên đó dùng phương thức nào.
 *
 * Nay chỉ còn **một** trang điểm danh:
 * `/organization/attendance/check-in/{session}`
 *
 * ## Truy cập CHỈ qua mã QR
 *
 * Trang này được mở bằng URL có token QR (`?t=...`):
 *
 *   - Thiếu token / token sai / token hết hạn → báo lỗi, KHÔNG vào được.
 *   - Token hợp lệ → dựng trang điểm danh của đúng phiên.
 *
 * ## Hạn QR CHỈ có tác dụng lúc MỞ TRANG
 *
 * Thành viên đã mở được trang → được cấp "vé điểm danh" (riêng cho từng
 * người) → từ đó mã QR xoay hay hết hạn vẫn điểm danh được bình thường.
 * Nói cách khác: hạn QR chặn việc *quét mã mới*, không chặn việc *điểm danh
 * của người đã vào được trang*.
 *
 * Ngoài ra route nằm trong nhóm middleware `['auth', 'tenant', ...]` nên
 * người quét **phải đăng nhập** trước khi vào được trang điểm danh.
 *
 * Trang dựng theo yêu cầu của phiên:
 * - Phiên cần GPS      → hiện bản đồ + nút lấy vị trí.
 * - Phiên cần khuôn mặt → hiện camera + nút chụp & xác minh.
 * - Phiên cần nhiều thứ → hiện tất cả, thành viên bấm nút "Điểm danh" một
 * lần, hệ thống tự chạy đúng chuỗi kiểm tra theo thứ
 * tự ưu tiên: GPS → khuôn mặt.
*/
class MemberSessionCheckInController extends Controller
{
    public function __construct(
        protected AttendanceCheckInService $checkIn,
        protected GpsVerificationService $gps,
        protected FaceVerificationService $faces,
        protected FaceApprovalService $faceApprovals,
        protected CheckInReviewService $reviews,
        protected QrTokenService $qrTokens,
    ) {}

    /**
     * Trang điểm danh của một phiên cụ thể.
     *
     * Mở được bằng mã QR hợp lệ (`?t=...`): token phải còn hiệu lực
     * và thuộc đúng phiên này.
     *
     * ## Hạn QR chỉ áp dụng lúc MỞ TRANG
     *
     * Thành viên đã mở được trang sẽ được cấp "vé điểm danh" → từ đó mã
     * QR xoay hay hết hạn vẫn vào được & điểm danh được bình thường.
     */
    public function show(Request $request, AttendanceSession $session)
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $member = $this->member($request);

        // ---- Xác thực mã QR ----
        //
        // Hạn của mã QR chỉ có tác dụng lúc MỞ TRANG (quét mã). Người đã
        // mở được trang rồi thì có "vé điểm danh" → mã xoay/hết hạn vẫn
        // vào được & điểm danh được bình thường.
        $token = (string) $request->query('t', '');

        $verification = ['ok' => false, 'reason' => null, 'record' => null];

        if ($token !== '') {
            $verification = $this->qrTokens->verify($token, $session);
        }

        if (! $verification['ok']) {
            // Mã hết hạn / sai / thiếu → thử vé điểm danh đã cấp trước đó.
            if ($this->qrTokens->hasCheckInGrant($session, $member)) {
                $verification = ['ok' => true, 'reason' => null, 'record' => null];
            } else {
                $reason = $token === ''
                    ? 'Thiếu mã QR. Vui lòng quét mã QR trên màn hình giảng viên.'
                    : ($verification['reason'] ?? 'Mã QR không hợp lệ.');

                return $this->invalidQr($reason);
            }
        }

        // ---- Cấp vé điểm danh cho người vừa mở được trang ----
        //
        // Từ đây trở đi, mã QR hết hạn không ảnh hưởng tới việc điểm danh
        // của riêng thành viên này.
        $this->qrTokens->issueCheckInGrant($session, $member, $token);

        $methods = $session->allowed_methods;

        // Chuỗi kiểm tra theo thứ tự ưu tiên của phiên.
        $steps = $this->buildSteps($session, $methods);

        // Vùng điểm danh LUÔN lấy từ toạ độ riêng của phiên (chọn khi tạo
        // phiên). Phiên không có toạ độ -> không có vùng để so sánh.
        $target = null;

        if ($session->gps_latitude !== null && $session->gps_longitude !== null) {
            $target = [
                'name' => $session->title,
                'latitude' => (float) $session->gps_latitude,
                'longitude' => (float) $session->gps_longitude,
                'radius_m' => (int) $session->gps_radius_m,
                'is_default' => true,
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
            'record' => $record,
            'alreadyCheckedIn' => $alreadyCheckedIn,
            'checkedInAt' => $alreadyCheckedIn ? $record->checked_in_at : null,
            'redirectUrl' => route('member.portal.index'),
            'hasFaceTemplate' => $this->faces->activeTemplate($member) !== null,
            // Đang chờ giảng viên xác minh → hiện thông báo riêng.
            'pendingFaceTemplate' => $this->faceApprovals->pendingTemplate($member),
            // Số lần tự động nhận diện lại khuôn mặt (cấu hình của tổ chức).
            'faceMaxRetries' => AttendanceMethod::faceMaxRetries((int) $organization->getKey()),
            // Số lần nhận diện thất bại tối đa trước khi hỏi thành viên gửi
            // yêu cầu cho giảng viên xác nhận (0 = không hỏi).
            'faceReviewThreshold' => AttendanceMethod::faceReviewThreshold((int) $organization->getKey()),
            // Token QR hiện tại — client gửi kèm khi POST điểm danh để server
            // xác thực lần nữa (mã có thể đã xoay sang mã mới giữa chừng).
            'qrToken' => $token,
        ]);
    }

    /**
     * Thực hiện điểm danh theo đúng yêu cầu của phiên.
     *
     * Client gửi kèm những gì nó đã thu thập được (vị trí GPS, ảnh khuôn mặt).
     * Backend tự quyết định bước nào cần thiết theo cấu hình phiên và chạy
     * theo đúng thứ tự ưu tiên.
    */
    public function store(Request $request, AttendanceSession $session): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        // ---- Mã QR: phải còn hiệu lực HOẶC người dùng đã vào được trang ----
        //
        // Hạn QR chỉ áp dụng lúc MỞ trang. Đã vào được trang rồi → có "vé
        // điểm danh" → vẫn điểm danh được dù mã đã hết hạn/đã bị thu hồi.
        $token = (string) $request->input('qr_token', '');

        $verification = ['ok' => false, 'reason' => null, 'record' => null];

        if ($token !== '') {
            $verification = $this->qrTokens->verify($token, $session);
        }

        if (! $verification['ok']) {
            // Không có mã hợp lệ → thử vé điểm danh (đã vào được trang).
            if ($this->qrTokens->hasCheckInGrant($session, $member)) {
                $verification = ['ok' => true, 'reason' => null, 'record' => null];
            } else {
                $reason = $token === ''
                    ? 'Thiếu mã QR. Vui lòng quét lại mã QR trên màn hình giảng viên.'
                    : ($verification['reason'] ?? 'Mã QR không hợp lệ.');

                return response()->json([
                    'success' => false,
                    'message' => $reason,
                    'code' => $token === '' ? 'QR_MISSING' : 'QR_INVALID',
                ], 403);
            }
        }

        $data = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'timestamp' => ['nullable'],
            'is_mocked' => ['nullable', 'boolean'],
            'is_emulator' => ['nullable', 'boolean'],
            'image' => ['nullable', 'string', 'max:8000000'],
            // Chuỗi frame liveness. Mỗi phần tử có THỂ là:
            //   - object `{"image": "<base64>", "t": 1234567890}` (định dạng
            //     mới — có timestamp để chống bơm ảnh từ đĩa), hoặc
            //   - chuỗi base64 thuần (định dạng cũ — vẫn tương thích).
            //
            // Vì vậy KHÔNG dùng `required_with` cho `*.image`: rule đó bắt
            // buộc mọi phần tử phải có khoá `image`, khiến chuỗi base64
            // thuần bị từ chối 422.
            'liveness_frames' => ['nullable', 'array', 'max:30'],
            'liveness_frames.*' => ['nullable'],
            'liveness_frames.*.image' => ['nullable', 'string', 'max:8000000'],
            'liveness_frames.*.t' => ['nullable', 'integer'],
            'liveness_nonce' => ['nullable', 'string', 'max:128'],
            // --- Lớp thử thách QUAY HƯỚNG ---
            // Chuỗi hướng server cấp + ảnh chụp riêng cho từng hướng.
            // Tuỳ chọn — thiết bị không hỗ trợ sẽ không gửi.
            'directions' => ['nullable', 'array', 'max:5'],
            'directions.*' => ['nullable', 'string', 'in:up,down,left,right,center'],
            'direction_frames' => ['nullable', 'array', 'max:24'],
            'direction_frames.*' => ['nullable'],
            'direction_frames.*.image' => ['nullable', 'string', 'max:8000000'],
            'direction_frames.*.t' => ['nullable', 'integer'],
            'direction_frames.*.direction' => ['nullable', 'string', 'in:up,down,left,right,center'],
            // Tư thế trung tính (số đo khi nhìn thẳng) — mốc so sánh góc quay.
            'neutral_pose' => ['nullable', 'array'],
            'neutral_pose.yaw_ratio' => ['nullable', 'numeric', 'between:0.2,3'],
            'neutral_pose.pitch_ratio' => ['nullable', 'numeric', 'between:-1,1'],
        ]);

        $methods = $session->allowed_methods;

        // Luồng hợp nhất: chạy TẤT CẢ bước kiểm tra mà phiên yêu cầu
        // (khuôn mặt → GPS), rồi mới ghi một bản ghi điểm danh duy nhất.
        //
        // Thứ tự MẶT trước GPS: khi hỏi thành viên "vị trí chưa đạt" thì đã
        // biết khuôn mặt có khớp hay chưa -> popup hiển thị đúng tình hình.
        $result = $this->checkIn->checkInComposite($organization, $session, $member, $data);

        // Ghi vết: thành viên này đã quét mã này (KHÔNG khoá mã — mã còn hạn
        // thì nhiều người vẫn quét được).
        //
        // Khi điểm danh bằng VÉ (mã đã hết hạn) thì không có record token để
        // ghi vết → bỏ qua, không lỗi.
        if ($verification['record'] !== null) {
            $this->qrTokens->markUsed($verification['record'], (int) $member->getKey());
        }

        if (! $result['ok']) {
            return $this->reject($result['message'], $result['code'], $result);
        }

        return $this->success($session, $result, $result['methods'][count($result['methods']) - 1] ?? 'manual');
    }

    /**
     * Thành viên đồng ý điểm danh dù điều kiện tự động KHÔNG đạt.
     *
     * Hai trường hợp được hỗ trợ:
     * - `gps` : vị trí không chính xác / ngoài vùng điểm danh.
     * - `face`: khuôn mặt không khớp quá N lần -> gửi ảnh chụp cho giảng viên.
     *
     * Yêu cầu được gửi tới giảng viên để xác nhận thủ công.
    */
    public function requestReview(Request $request, AttendanceSession $session): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $data = $request->validate([
            'reason_type' => ['required', 'in:gps,face'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'distance_m' => ['nullable', 'integer', 'min:0'],
            'gps_code' => ['nullable', 'string', 'max:40'],
            'image' => ['nullable', 'string', 'max:8000000'],
            'similarity' => ['nullable', 'numeric'],
            'attempts' => ['nullable', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        if ($data['reason_type'] === 'gps') {
            $result = $this->reviews->requestGpsReview(
                $organization,
                $session,
                $member,
                $data,
                [
                    'code' => $data['gps_code'] ?? null,
                    'distance_m' => $data['distance_m'] ?? null,
                ],
                $data['note'] ?? null,
            );
        } else {
            $result = $this->reviews->requestFaceReview(
                $organization,
                $session,
                $member,
                $data['image'] ?? null,
                isset($data['similarity']) ? (float) $data['similarity'] : null,
                (int) ($data['attempts'] ?? 0),
                $data['note'] ?? null,
            );
        }

        return response()->json([
            'success' => true,
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'review_id' => $result['review']?->getKey(),
                'redirect_url' => route('member.portal.index'),
            ],
        ]);
    }

    /**
     * Kiểm tra vị trí (không ghi điểm danh) — dùng để hiển thị bản đồ & cảnh báo.
    */
    public function verifyPosition(Request $request, AttendanceSession $session): JsonResponse
    {        $organization = $this->organization($request);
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

        $result = $this->gps->verifyPosition(
            $data,
            $this->sessionTarget($session),
        );

        $this->gps->logCheck(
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
     * Vùng điểm danh của phiên (toạ độ chọn khi tạo phiên).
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
                // Khuôn mặt đã khớp hay chưa — client hiển thị trong popup
                // hỏi "vị trí chưa đạt" để thành viên biết chính xác tình hình.
                'face_matched' => (bool) ($extra['face_matched'] ?? false),
                'similarity' => $extra['similarity'] ?? null,
                'liveness_passed' => $extra['liveness_passed'] ?? null,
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
            ->whereIn('status', OrganizationMember::accessibleStatuses())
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

    /**
     * Trả về trang báo lỗi khi mã QR không hợp lệ / hết hạn.
     *
     * Dùng HTTP 403 để trình duyệt không cache nhầm trang điểm danh.
     */
    protected function invalidQr(string $reason)
    {
        return response()->view('organization.attendance.checkin-invalid', [
            'reason' => $reason,
            'sessionCode' => request()->route('session')?->session_code,
        ], 403);
    }
}
