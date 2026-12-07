<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\FaceApproval;
use App\Models\FaceTemplate;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Biometric\FaceApprovalPolicy;
use App\Services\Biometric\FaceApprovalService;
use App\Services\Biometric\FaceEnrollmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Quản lý DUYỆT KHUÔN MẶT (phía tổ chức).
 *
 * Vai trò:
 *   - Quản trị tổ chức (`biometric.face.manage`): xem TOÀN BỘ danh sách,
 *     cấu hình chính sách duyệt, duyệt / từ chối / thu hồi mọi khuôn mặt.
 *   - Giảng viên (`biometric.face.review`): duyệt / từ chối / thu hồi khuôn
 *     mặt của SINH VIÊN MÌNH PHỤ TRÁCH (lớp mình dạy).
 *
 * Lưu ý bảo mật:
 *   - Sinh viên KHÔNG tự xoá được khuôn mặt đã đăng ký (mặc định).
 *   - Mọi thao tác duyệt / thu hồi đều được ghi vào `face_approvals`.
 */
class FaceApprovalController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected FaceApprovalService $approvals,
        protected FaceApprovalPolicy $policy,
        protected FaceEnrollmentService $enrollments,
        protected \App\Services\Organization\MemberScope $scope,
    ) {}

    /**
     * Danh sách khuôn mặt cần quản lý.
     */
    public function index(Request $request): View
    {
        $organization = $this->organization($request);
        $user = $request->user();

        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('search', ''));

        $isUnrestricted = $user?->can('biometric.face.manage') ?? false;

        $query = FaceTemplate::query()
            ->where('organization_id', $organization->getKey())
            ->with(['member.classes'])
            ->withCount(['approvals as approvals_count' => fn ($q) => $q->where('result', FaceApproval::RESULT_APPROVED)]);

        if (! $isUnrestricted) {
            // Giảng viên chỉ thấy khuôn mặt của sinh viên trong lớp mình phụ trách.
            $classIds = $this->teacherClassIds($request, $organization);

            $query->whereHas('member.classes', function ($inner) use ($classIds): void {
                $inner->whereIn('classes.id', $classIds);
            });
        }

        if (in_array($status, [
            FaceTemplate::APPROVAL_NONE,
            FaceTemplate::APPROVAL_AUTO,
            FaceTemplate::APPROVAL_PENDING,
            FaceTemplate::APPROVAL_APPROVED,
            FaceTemplate::APPROVAL_REJECTED,
        ], true)) {
            $query->where('approval_status', $status);
        }

        if ($search !== '') {
            $query->whereHas('member', function ($inner) use ($search): void {
                // GĐ9 (C-01): `full_name` đã bị xoá → tìm trong `users`.
                $inner->where('member_code', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($userQuery) => $userQuery
                        ->where('name', 'like', "%{$search}%"));
            });
        }

        $templates = $query
            ->orderByRaw("CASE approval_status
                WHEN 'pending' THEN 0
                WHEN 'approved' THEN 1
                WHEN 'auto' THEN 2
                WHEN 'rejected' THEN 3
                ELSE 4 END")
            ->orderByDesc('id');

        $templates = $this->listResults($templates);

        // Thống kê nhanh theo trạng thái.
        $counts = FaceTemplate::query()
            ->where('organization_id', $organization->getKey())
            ->selectRaw('approval_status, COUNT(*) as total')
            ->groupBy('approval_status')
            ->pluck('total', 'approval_status')
            ->all();

        return view('organization.biometric.face.manage', [
            'organization' => $organization,
            'templates' => $templates,
            'counts' => $counts,
            'status' => $status,
            'search' => $search,
            'isUnrestricted' => $isUnrestricted,
            'policy' => $this->policy,
            'mode' => $this->policy->mode($organization),
        ]);
    }

    /**
     * Lịch sử duyệt khuôn mặt.
     */
    public function history(Request $request): View
    {
        $organization = $this->organization($request);
        $user = $request->user();

        $isUnrestricted = $user?->can('biometric.face.manage') ?? false;

        $query = FaceApproval::query()
            ->where('organization_id', $organization->getKey())
            ->with(['member.classes']);

        if (! $isUnrestricted) {
            $classIds = $this->teacherClassIds($request, $organization);

            $query->whereHas('member.classes', function ($inner) use ($classIds): void {
                $inner->whereIn('classes.id', $classIds);
            });
        }

        $approvals = $query
            ->orderByDesc('id');

        $approvals = $this->listResults($approvals);

        return view('organization.biometric.face.history', [
            'organization' => $organization,
            'approvals' => $approvals,
            'isUnrestricted' => $isUnrestricted,
        ]);
    }

    /**
     * Giảng viên / quản trị XÁC MINH (duyệt) khuôn mặt.
     */
    public function approve(Request $request, int $faceTemplate): RedirectResponse
    {
        $organization = $this->organization($request);
        $template = $this->findTemplate($organization, $faceTemplate);

        $this->assertCanManage($request, $organization, $template);

        $result = $this->approvals->review(
            $organization,
            $template,
            $request->user(),
            true,
            trim((string) $request->input('reason', '')) ?: null,
        );

        return redirect()
            ->route('organization.biometric.face.manage')
            ->with('status', $result['message']);
    }

    /**
     * Giảng viên / quản trị TỪ CHỐI khuôn mặt.
     */
    public function reject(Request $request, int $faceTemplate): RedirectResponse
    {
        $organization = $this->organization($request);
        $template = $this->findTemplate($organization, $faceTemplate);

        $this->assertCanManage($request, $organization, $template);

        $result = $this->approvals->review(
            $organization,
            $template,
            $request->user(),
            false,
            trim((string) $request->input('reason', '')) ?: null,
        );

        return redirect()
            ->route('organization.biometric.face.manage')
            ->with('status', $result['message']);
    }

    /**
     * Thu hồi khuôn mặt — bắt sinh viên đăng ký lại.
     */
    public function revoke(Request $request, int $faceTemplate): RedirectResponse
    {
        $organization = $this->organization($request);
        $template = $this->findTemplate($organization, $faceTemplate);

        $this->assertCanManage($request, $organization, $template);

        $member = $template->member;

        if ($member === null) {
            return redirect()
                ->route('organization.biometric.face.manage')
                ->with('error', 'Không tìm thấy thành viên của khuôn mặt.');
        }

        // Ghi lịch sử thu hồi TRƯỚC (template còn active + có trạng thái duyệt),
        // sau đó mới xoá template & avatar.
        $this->approvals->revoke(
            $organization,
            $member,
            $request->user(),
            trim((string) $request->input('reason', '')) ?: null,
        );

        // Thu hồi = xoá template + xoá avatar chụp từ mặt + reset replay cache.
        $this->enrollments->revoke($organization, $member);

        return redirect()
            ->route('organization.biometric.face.manage')
            ->with('status', 'Đã xoá dữ liệu khuôn mặt. Sinh viên phải đăng ký lại.');
    }

    /**
     * Tìm template thuộc đúng tổ chức.
     */
    protected function findTemplate(Organization $organization, int $id): FaceTemplate
    {
        $template = FaceTemplate::query()
            ->where('organization_id', $organization->getKey())
            ->find($id);

        abort_if($template === null, 404);

        return $template;
    }

    /**
     * Xem ẢNH KHUÔN MẶT ĐÃ CẮT CHUẨN ArcFace.
     *
     * Ảnh nằm trên disk `local` (private) nên phải qua route có kiểm tra
     * quyền — không thể mở trực tiếp bằng đường dẫn file.
     *
     * Ai xem được?
     *   - Quản trị tổ chức / giảng viên có quyền duyệt → xem mọi ảnh.
     *   - Thành viên → chỉ xem ảnh của CHÍNH MÌNH.
     *
     * Giảng viên cần nhìn ảnh THẬT (đã cắt sát mặt) để xác minh người đăng
     * ký đúng là ai — ảnh toàn khung hình camera quá nhỏ để đánh giá.
     */
    public function preview(Request $request, int $faceTemplate): BinaryFileResponse
    {
        $organization = $this->organization($request);
        $template = $this->findTemplate($organization, $faceTemplate);

        $user = $request->user();

        abort_if($user === null, 401);

        // Chính chủ thành viên → xem được ảnh của mình.
        $isSelf = OrganizationMember::query()
            ->where('user_id', $user->getKey())
            ->where('organization_id', $organization->getKey())
            ->where('id', $template->member_id)
            ->exists();

        // Người có quyền duyệt xem được mọi ảnh trong tổ chức.
        $canReview = $user->can('biometric.face.review') || $user->can('biometric.face.manage');

        abort_unless($isSelf || $canReview, 403);

        $path = $template->preview_path;

        // Ảnh cũ (đăng ký trước khi có tính năng crop) → dùng `image_ref`.
        if (! is_string($path) || $path === '') {
            $path = $template->image_ref;
        }

        abort_if(! is_string($path) || $path === '', 404);

        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'Content-Disposition' => 'inline; filename="face-'.$template->getKey().'.jpg"',
        ]);
    }

    /**
     * Cấu hình chính sách duyệt khuôn mặt của tổ chức.
     */
    public function updatePolicy(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'face_approval_mode' => ['required', 'string', 'in:'.implode(',', FaceApprovalPolicy::modes())],
            'face_auto_quality_min' => ['required', 'numeric', 'min:0', 'max:1'],
            'face_require_liveness' => ['nullable', 'boolean'],
            'face_allow_student_revoke' => ['nullable', 'boolean'],
        ], [
            'face_approval_mode.in' => 'Chế độ duyệt không hợp lệ.',
            'face_auto_quality_min.min' => 'Ngưỡng chất lượng phải từ 0 đến 1.',
            'face_auto_quality_min.max' => 'Ngưỡng chất lượng phải từ 0 đến 1.',
        ]);

        $this->policy->save($organization, [
            'face_approval_mode' => $data['face_approval_mode'],
            'face_auto_quality_min' => round((float) $data['face_auto_quality_min'], 4),
            'face_require_liveness' => (bool) ($data['face_require_liveness'] ?? false),
            'face_allow_student_revoke' => (bool) ($data['face_allow_student_revoke'] ?? false),
        ]);

        return redirect()
            ->route('organization.biometric.face.manage')
            ->with('status', 'Đã lưu chính sách duyệt khuôn mặt.');
    }

    /**
     * Kiểm tra quyền quản lý khuôn mặt của người dùng với template này.
     */
    protected function assertCanManage(Request $request, Organization $organization, FaceTemplate $template): void
    {
        $user = $request->user();

        abort_if($user === null, 401);

        // Quản trị tổ chức → toàn quyền.
        if ($user->can('biometric.face.manage')) {
            return;
        }

        // Giảng viên → chỉ khuôn mặt sinh viên trong lớp mình phụ trách.
        abort_unless($user->can('biometric.face.review'), 403);

        $classIds = $this->teacherClassIds($request, $organization);

        $memberId = (int) $template->member_id;

        $allowed = OrganizationMember::query()
            ->whereKey($memberId)
            ->whereHas('classes', function ($inner) use ($classIds): void {
                $inner->whereIn('classes.id', $classIds);
            })
            ->exists();

        abort_unless($allowed, 403);
    }

    /**
     * Danh sách lớp mà người dùng phụ trách.
     *
     * @return array<int, int>
     */
    protected function teacherClassIds(Request $request, Organization $organization): array
    {
        $user = $request->user();

        if ($user === null) {
            return [];
        }

        return $this->scope->classIds($user, $organization);
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
