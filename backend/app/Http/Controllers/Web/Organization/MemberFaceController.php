<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Ai\AiServiceClient;
use App\Services\Biometric\FaceApprovalPolicy;
use App\Services\Biometric\FaceApprovalService;
use App\Services\Biometric\FaceEnrollmentService;
use App\Services\Biometric\FaceVerificationService;
use App\Services\Organization\AvatarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Cổng thành viên — đăng ký khuôn mặt & điểm danh bằng khuôn mặt
 * (Giai đoạn 4 — hạng mục 4.7 & 4.8).
 *
 * Luồng đăng ký (3 bước) được điều khiển hoàn toàn bằng JavaScript phía
 * client: chụp ảnh → chụp chuỗi liveness → gửi lên server.
*/
class MemberFaceController extends Controller
{
    /**
     * Số khung hình kiểm tra sống tối thiểu phải gửi kèm.
     *
     * Liveness là BẮT BUỘC trong mọi luồng khuôn mặt: không có nó thì ảnh in
     * / video phát lại sẽ khớp similarity rất cao và hệ thống sẽ chấp nhận
     * nhầm. 20 frame @ 250ms ≈ 5 giây — đủ để bắt được cú chớm mắt.
    */
    public const MIN_LIVENESS_FRAMES = 20;

    public function __construct(
        protected FaceEnrollmentService $enrollments,
        protected FaceVerificationService $verifications,
        protected AvatarService $avatars,
        protected FaceApprovalService $approvals,
        protected FaceApprovalPolicy $policy,
        protected AiServiceClient $ai,
    ) {}

    /**
     * Trang đăng ký khuôn mặt.
    */
    public function index(Request $request)
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $template = $this->verifications->activeTemplate($member);

        // Template đang chờ giảng viên xác minh (chế độ duyệt 2 bước).
        $pendingTemplate = $this->approvals->pendingTemplate($member);

        // `?renew=1` — chế độ "Đăng ký lại": hiện form đăng ký dù member
        // đang có template. Template cũ CHƯA bị xoá, chỉ bị thay thế khi
        // đăng ký mới thành công (xem FaceEnrollmentService::enrollFromGesture).
        $renew = $request->boolean('renew');

        return view('organization.biometric.face.index', [
            'organization' => $organization,
            'member' => $member,
            'template' => $template,
            'pendingTemplate' => $pendingTemplate,
            'renew' => $renew,
            // Khi đăng ký lại, form đăng ký là màn hình chính -> ẩn card
            // "khuôn mặt đã đăng ký" để tránh hai màn hình cạnh tranh nhau.
            'showEnrollForm' => $renew || $template === null,
            'approvalMode' => $this->policy->mode($organization),
            'canSelfRevoke' => $this->policy->allowStudentRevoke($organization),
            'minSamples' => (int) config('ai_service.enroll.min_samples', 3),
            'maxSamples' => (int) config('ai_service.enroll.max_samples', 5),
            'threshold' => (float) config('ai_service.default_threshold', 0.55),
            'avatarAutoFromFace' => $this->avatars->autoFromFaceEnabled($organization),
        ]);
    }

    /**
     * Nhận ảnh mẫu & đăng ký khuôn mặt.
     *
     * Yêu cầu liveness BẮT BUỘC: ảnh chỉ được gửi lên sau khi kiểm tra sống
     * đạt. Điều này chặn việc đăng ký bằng ảnh in / video phát lại — chỉ có
     * người thật ngồi trước camera mới chớm mắt được.
    */
    /**
     * Đăng ký khuôn mặt bằng thử thách QUAY HƯỚNG (gesture challenge).
     *
     * Luồng đăng ký CHÍNH — chỉ MỘT bước:
     * 1. Client xin `/face-session` → nhận nonce + chuỗi hướng ngẫu nhiên.
     * 2. Client hiển thị từng hướng (tiếng Việt + mũi tên), chờ người
     * dùng quay đúng rồi chụp ảnh riêng cho hướng đó.
     * 3. Client gửi toàn bộ ảnh (kèm nhãn hướng) lên đây.
     *
     * Ảnh dùng để đăng ký CHÍNH LÀ các ảnh quay hướng đó — không cần chụp
     * ảnh riêng, không cần đếm chớm mắt. Nhờ vậy client nhẹ & nhanh.
     *
     * Phía server siết chặt: thử thách quay hướng phải đạt (server tự đo
     * góc quay từ 5 mốc SCRFD), mỗi ảnh phải rõ khuôn mặt, các ảnh phải
     * nhất quán với nhau.
    */
    public function enroll(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $data = $request->validate([
            // Chuỗi hướng server đã cấp — bắt buộc.
            'directions' => ['required', 'array', 'min:2', 'max:5'],
            'directions.*' => ['required', 'string', 'in:up,down,left,right,center'],
            // Ảnh chụp riêng cho từng hướng, kèm nhãn hướng.
            'direction_frames' => ['required', 'array', 'min:2', 'max:24'],
            'direction_frames.*' => ['nullable'],
            'direction_frames.*.image' => ['nullable', 'string', 'max:8000000'],
            'direction_frames.*.t' => ['nullable', 'integer'],
            'direction_frames.*.direction' => ['nullable', 'string', 'in:up,down,left,right,center'],
            'liveness_nonce' => ['required', 'string', 'max:128'],
            // Tư thế trung tính (số đo khi nhìn thẳng) — mốc so sánh góc quay.
            'neutral_pose' => ['nullable', 'array'],
            'neutral_pose.yaw_ratio' => ['nullable', 'numeric', 'between:0.2,3'],
            'neutral_pose.pitch_ratio' => ['nullable', 'numeric', 'between:-1,1'],
        ], [
            'directions.required' => 'Thiếu chuỗi hướng thử thách — vui lòng tải lại trang.',
            'directions.min' => 'Chuỗi hướng thử thách không hợp lệ — vui lòng tải lại trang.',
            'directions.*.in' => 'Hướng quay không hợp lệ — vui lòng tải lại trang.',
            'direction_frames.required' => 'Không nhận được ảnh quay hướng — vui lòng thử lại.',
            'direction_frames.min' => 'Không đủ ảnh quay hướng — vui lòng thử lại.',
            'direction_frames.max' => 'Quá nhiều ảnh quay hướng — vui lòng tải lại trang và thử lại.',
            'direction_frames.*.image.max' => 'Ảnh vượt quá dung lượng cho phép (tối đa 8MB).',
            'direction_frames.*.direction.in' => 'Nhãn hướng không hợp lệ — vui lòng tải lại trang.',
            'liveness_nonce.required' => 'Phiên kiểm tra sống không hợp lệ — vui lòng tải lại trang.',
        ]);

        $result = $this->enrollments->enrollFromGesture(
            $organization,
            $member,
            $data['direction_frames'],
            $data['directions'],
            $data['liveness_nonce'],
            $data['neutral_pose'] ?? null,
        );

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'quality_score' => $result['template']?->quality_score,
                'model' => $result['template']?->model_name,
                'approval_status' => $result['approval_status'] ?? null,
                'auto_approved' => $result['auto_approved'] ?? false,
                'enrolled_at' => $member->fresh()?->face_enrolled_at?->toIso8601String(),
            ],
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * Xoá template khuôn mặt của bản thân (thu hồi sinh trắc học).
     *
     * Mặc định sinh viên KHÔNG được tự xoá khuôn mặt đã đăng ký — chỉ quản trị
     * tổ chức hoặc giảng viên phụ trách mới thu hồi được (xem trang
     * "Quản lý duyệt khuôn mặt").
    */
    public function destroy(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        if (! $this->policy->allowStudentRevoke($organization)) {
            return response()->json([
                'success' => false,
                'message' => 'Bạn không thể tự xoá khuôn mặt đã đăng ký. '
                    .'Vui lòng liên hệ quản trị viên hoặc giảng viên phụ trách để được hỗ trợ.',
                'code' => 'REVOKE_FORBIDDEN',
            ], 403);
        }

        $result = $this->enrollments->revoke($organization, $member);

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * Xác minh khuôn mặt (không ghi điểm danh) — dùng để kiểm tra trước.
    */
    public function verify(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $data = $request->validate([
            'image' => ['required', 'string', 'max:8000000'],
            // Chuỗi frame kiểm tra sống cũ — KHÔNG bắt buộc nữa. Thử thách
            // quay hướng đã thay thế hoàn toàn: chính các ảnh quay hướng là
            // nguồn kiểm tra sống.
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

        $result = $this->verifications->verify(
            $organization,
            $member,
            $data['image'],
            $data['liveness_frames'] ?? [],
            $data['liveness_nonce'] ?? null,
            $data['direction_frames'] ?? [],
            $data['directions'] ?? [],
            $data['neutral_pose'] ?? null,
        );

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'similarity' => $result['similarity'],
                'liveness_passed' => $result['liveness_passed'],
            ],
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * Định vị khuôn mặt trong ảnh — chỉ trả về hộp bao, KHÔNG so khớp.
     *
     * MỤC ĐÍCH
     * ─────────
     * Frontend cần biết chính xác vị trí khuôn mặt để hướng dẫn người dùng
     * "hãy đưa mặt vào giữa khung hình". Bộ dò da (YCbCr) chạy hoàn toàn ở
     * trình duyệt nhưng SAI LỆCH lớn khi nền có tông màu da (tường ấm, gỗ,
     * ánh sáng vàng) — lúc đó vùng "da" phủ gần hết khung hình và hộp bao
     * ước lượng lệch hàng trăm pixel, khiến hệ thống báo nhầm rằng mặt chưa
     * nằm giữa khung dù người dùng đã đặt đúng.
     *
     * Endpoint này gọi detector SCRFD của AI service (chỉ chạy detector, bỏ
     * qua bước trích xuất embedding) nên rất nhanh — đủ để trình duyệt gọi
     * liên tục mỗi 200-300ms.
     *
     * KHÔNG trả về embedding hay kết quả so khớp — việc xác minh 1-1 vẫn
     * nằm trong `/authenticate` (có liveness + kiểm tra hạn mức).
    */
    public function detect(Request $request): JsonResponse
    {
        $data = $request->validate([
            'image' => ['required', 'string', 'max:8000000'],
        ], [
            'image.required' => 'Thiếu ảnh để định vị khuôn mặt.',
            'image.max' => 'Ảnh vượt quá dung lượng cho phép (tối đa 8MB).',
        ]);

        try {
            // `AiServiceClient::post()` đã bóc sẵn phần `data` của response.
            $payload = $this->ai->detect(['image' => $data['image']]);
        } catch (\Throwable $e) {
            Log::warning('Không định vị được khuôn mặt.', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Không định vị được khuôn mặt.',
                'code' => 'DETECT_FAILED',
                'data' => ['detected' => false, 'faces' => []],
            ], 503);
        }

        return response()->json([
            'success' => true,
            'message' => '',
            'code' => '',
            'data' => [
                'detected' => (bool) ($payload['detected'] ?? false),
                'faces' => $payload['faces'] ?? [],
                'image_width' => $payload['image_width'] ?? null,
                'image_height' => $payload['image_height'] ?? null,
            ],
        ]);
    }

    /**
     * Cấp phiên kiểm tra sống (nonce) cho client.
     *
     * Client PHẢI gọi endpoint này TRƯỚC khi bắt đầu quay, rồi gửi kèm
     * `liveness_nonce` khi xác minh / đăng ký / điểm danh.
     *
     * Nonce chỉ dùng được một lần. Nhờ vậy, kẻ tấn công ghi lại được một
     * chuỗi frame hợp lệ thì cũng không phát lại được lần thứ hai — mỗi
     * lần phát lại đều cần nonce mới từ server.
    */
    public function session(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        // Phạm vi phiên:
        //   - 'enroll'  → luồng ĐĂNG KÝ: thêm hướng 'center' (nhìn thẳng) để
        //     có ảnh chính diện làm ảnh đại diện + mẫu chuẩn so khớp.
        //   - 'checkin' → luồng ĐIỂM DANH: chỉ 3 hướng quay ngẫu nhiên →
        //     nhanh hơn.
        $scope = $request->input('scope') === 'enroll' ? 'enroll' : 'checkin';

        try {
            $payload = $this->ai->livenessSession([
                'organization_id' => $organization->getKey(),
                'member_id' => $member->getKey(),
                'scope' => $scope,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Không cấp được phiên kiểm tra sống.', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Không khởi tạo được phiên kiểm tra sống.',
                'code' => 'SESSION_FAILED',
                'data' => [],
            ], 503);
        }

        return response()->json([
            'success' => true,
            'message' => '',
            'code' => '',
            'data' => [
                'nonce' => $payload['nonce'] ?? null,
                'expires_in' => $payload['expires_in'] ?? null,
                'max_frame_interval_ms' => $payload['max_frame_interval_ms'] ?? null,
                // Thử thách QUAY HƯỚNG — chuỗi hướng server cấp.
                //
                // Rỗng nghĩa là thiết bị/không cấu hình lớp này → client bỏ
                // qua bước quay hướng, liveness chạy theo luồng cũ.
                'directions' => $payload['directions'] ?? [],
                'gesture_duration_ms' => $payload['gesture_duration_ms'] ?? null,
            ],
        ]);
    }

    /**
     * Thành viên gắn với tài khoản đang đăng nhập.
    */
    protected function member(Request $request): OrganizationMember
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $organization = $this->organization($request);

        // Lọc theo tổ chức hiện tại — tài khoản có thể thuộc nhiều tổ chức.
        $member = OrganizationMember::query()
            ->where('user_id', $user->getKey())
            ->where('organization_id', $organization->getKey())
            ->whereIn('status', OrganizationMember::accessibleStatuses())
            ->first();

        if ($member === null) {
            throw ValidationException::withMessages([
                'member' => 'Tài khoản của bạn chưa được liên kết với thành viên nào.',
            ]);
        }

        return $member;
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
