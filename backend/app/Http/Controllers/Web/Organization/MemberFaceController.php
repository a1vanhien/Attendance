<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Biometric\FaceEnrollmentService;
use App\Services\Biometric\FaceVerificationService;
use App\Services\Organization\AvatarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
    public function __construct(
        protected FaceEnrollmentService $enrollments,
        protected FaceVerificationService $verifications,
        protected AvatarService $avatars,
    ) {}

    /**
     * Trang đăng ký khuôn mặt.
     */
    public function index(Request $request)
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $template = $this->verifications->activeTemplate($member);

        return view('organization.biometric.face.index', [
            'organization' => $organization,
            'member' => $member,
            'template' => $template,
            'minSamples' => (int) config('ai_service.enroll.min_samples', 3),
            'maxSamples' => (int) config('ai_service.enroll.max_samples', 5),
            'threshold' => (float) config('ai_service.default_threshold', 0.55),
            'avatarAutoFromFace' => $this->avatars->autoFromFaceEnabled($organization),
        ]);
    }

    /**
     * Trang điểm danh bằng khuôn mặt.
     */
    public function checkInPage(Request $request)
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $openSessions = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'open')
            ->where('class_id', $member->classes()->pluck('classes.id'))
            ->orderBy('session_date')
            ->get();

        $hasFaceTemplate = $this->verifications->activeTemplate($member) !== null;

        return view('organization.biometric.face.checkin', [
            'organization' => $organization,
            'member' => $member,
            'openSessions' => $openSessions,
            'hasFaceTemplate' => $hasFaceTemplate,
            'threshold' => (float) config('ai_service.default_threshold', 0.55),
        ]);
    }

    /**
     * Nhận ảnh mẫu & đăng ký khuôn mặt.
     */
    public function enroll(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $data = $request->validate([
            'samples' => ['required', 'array', 'min:'.(int) config('ai_service.enroll.min_samples', 3)],
            'samples.*' => ['required', 'string', 'max:8000000'],
            'liveness_frames' => ['nullable', 'array', 'max:30'],
            'liveness_frames.*' => ['required', 'string', 'max:8000000'],
        ], [
            'samples.required' => 'Vui lòng chụp đủ ảnh để đăng ký khuôn mặt.',
            'samples.min' => 'Cần ít nhất '.(int) config('ai_service.enroll.min_samples', 3).' ảnh để đăng ký khuôn mặt.',
            'samples.*.max' => 'Ảnh vượt quá dung lượng cho phép (tối đa 8MB mỗi ảnh).',
        ]);

        $result = $this->enrollments->enroll(
            $organization,
            $member,
            $data['samples'],
            $data['liveness_frames'] ?? [],
        );

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'quality_score' => $result['template']?->quality_score,
                'model' => $result['template']?->model_name,
                'enrolled_at' => $member->fresh()?->face_enrolled_at?->toIso8601String(),
            ],
        ], $result['ok'] ? 200 : 422);
    }

    /**
     * Xoá template khuôn mặt của bản thân (thu hồi sinh trắc học).
     */
    public function destroy(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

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
            'liveness_frames' => ['nullable', 'array', 'max:30'],
            'liveness_frames.*' => ['required', 'string', 'max:8000000'],
        ]);

        $result = $this->verifications->verify(
            $organization,
            $member,
            $data['image'],
            $data['liveness_frames'] ?? [],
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
     * Điểm danh bằng khuôn mặt.
     */
    public function checkIn(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $data = $request->validate([
            'session_id' => ['required', 'integer'],
            'image' => ['required', 'string', 'max:8000000'],
            'liveness_frames' => ['nullable', 'array', 'max:30'],
            'liveness_frames.*' => ['required', 'string', 'max:8000000'],
        ]);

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

        $result = $this->verifications->checkIn(
            $organization,
            $session,
            $member,
            $data['image'],
            $data['liveness_frames'] ?? [],
        );

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'session' => $session->title,
                'session_code' => $session->session_code,
                'status' => $result['record']?->status,
                'similarity' => $result['similarity'],
                'liveness_passed' => $result['liveness_passed'],
                'checked_in_at' => $result['record']?->checked_in_at?->toIso8601String(),
            ],
        ], $result['ok'] ? 200 : 422);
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
            ->where('status', 'active')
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
