<?php

namespace App\Http\Controllers\Web\Member;

use App\Http\Controllers\Controller;
use App\Models\AdjustmentRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\AdjustmentRequestService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Yêu cầu điều chỉnh của thành viên (GĐ6 — hạng mục 6.4).
 *
 * Thành viên gửi yêu cầu kèm lý do + bằng chứng và theo dõi trạng thái.
 */
class MemberAdjustmentController extends Controller
{
    public function __construct(
        protected AdjustmentRequestService $adjustments,
    ) {}

    /**
     * Danh sách yêu cầu của thành viên + form gửi mới.
     */
    public function index(Request $request): View
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $requests = AdjustmentRequest::query()
            ->with(['record.session', 'reviewer'])
            ->where('organization_id', $organization->getKey())
            ->where('member_id', $member->getKey())
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        // Các bản ghi chưa có yêu cầu đang chờ -> có thể gửi yêu cầu mới.
        $pendingRecordIds = AdjustmentRequest::query()
            ->where('member_id', $member->getKey())
            ->where('status', AdjustmentRequest::STATUS_PENDING)
            ->pluck('record_id')
            ->all();

        $adjustableRecords = AttendanceRecord::query()
            ->with('session')
            ->where('organization_id', $organization->getKey())
            ->where('member_id', $member->getKey())
            ->whereNotIn('id', $pendingRecordIds === [] ? [0] : $pendingRecordIds)
            ->whereIn('status', ['present', 'late', 'absent', 'excused'])
            ->orderBySessionDateDesc()
            ->orderByDesc('checked_in_at')
            ->limit(50)
            ->get();

        // Phiên đã đóng mà học sinh CHƯA có bản ghi — cho phép gửi yêu cầu
        // ngay tại cổng (hệ thống tự tạo bản ghi `absent`).
        $closedSessionsWithoutRecord = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->whereIn('class_id', $member->classes()->pluck('classes.id'))
            ->where('status', '!=', 'open')
            ->whereDoesntHave('records', function ($query) use ($member): void {
                $query->where('member_id', $member->getKey());
            })
            ->orderByDesc('session_date')
            ->limit(20)
            ->get();

        return view('member.adjustments.index', [
            'organization' => $organization,
            'member' => $member,
            'requests' => $requests,
            'adjustableRecords' => $adjustableRecords,
            'closedSessions' => $closedSessionsWithoutRecord,
            'statuses' => AdjustmentRequestService::ALLOWED_STATUSES,
        ]);
    }

    /**
     * Gửi yêu cầu điều chỉnh.
     *
     * Có hai cách gửi:
     *  - chọn một kết quả điểm danh có sẵn (`record_id`);
     *  - chọn một phiên đã đóng mà học sinh chưa có bản ghi (`session_id`) —
     *    hệ thống tự tạo bản ghi `absent` trước rồi gửi yêu cầu.
     */
    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        $data = $request->validate([
            'record_id' => ['nullable', 'integer'],
            'session_id' => ['nullable', 'integer'],
            'requested_status' => ['required', Rule::in(AdjustmentRequestService::ALLOWED_STATUSES)],
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => [
                'file',
                'mimes:jpg,jpeg,png,pdf,webp',
                'max:'.(int) config('attendance.adjustment.max_upload_kb', 5120),
            ],
        ], [
            'record_id.required' => 'Vui lòng chọn kết quả điểm danh cần điều chỉnh.',
            'requested_status.in' => 'Trạng thái đề xuất không hợp lệ.',
            'reason.min' => 'Lý do phải có ít nhất 10 ký tự để có thể xét duyệt.',
            'reason.max' => 'Lý do quá dài (tối đa 1000 ký tự).',
            'attachments.max' => 'Chỉ được tải lên tối đa 5 bằng chứng.',
            'attachments.*.mimes' => 'Bằng chứng phải là ảnh (JPG, PNG, WEBP) hoặc tệp PDF.',
            'attachments.*.max' => 'Mỗi bằng chứng tối đa '.config('attendance.adjustment.max_upload_kb', 5120).' KB.',
        ]);

        if (blank($data['record_id'] ?? null) && blank($data['session_id'] ?? null)) {
            throw ValidationException::withMessages([
                'record_id' => 'Vui lòng chọn kết quả điểm danh cần điều chỉnh.',
            ]);
        }

        // Gửi theo phiên: tự tạo bản ghi `absent` nếu học sinh chưa có.
        if (blank($data['record_id'] ?? null)) {
            $recordId = $this->ensureAbsentRecord($organization, $member, (int) $data['session_id']);

            if ($recordId === null) {
                return back()->with('error', 'Không tìm thấy phiên điểm danh đã đóng để gửi yêu cầu.');
            }

            $data['record_id'] = $recordId;
        }

        $result = $this->adjustments->submit(
            $member,
            $data,
            (array) ($data['attachments'] ?? []),
        );

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return redirect()
            ->route('member.adjustments.index')
            ->with('status', $result['message']);
    }

    /**
     * Bảo đảm có bản ghi `absent` cho phiên đã đóng — trả về id bản ghi.
     */
    protected function ensureAbsentRecord(
        Organization $organization,
        OrganizationMember $member,
        int $sessionId,
    ): ?int {
        $session = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->where('id', $sessionId)
            ->first();

        if ($session === null) {
            return null;
        }

        // Phiên còn đang mở thì học sinh điểm danh trực tiếp, không cần yêu cầu.
        if ($session->status === 'open') {
            return null;
        }

        $record = AttendanceRecord::query()
            ->where('organization_id', $organization->getKey())
            ->where('session_id', $session->getKey())
            ->where('member_id', $member->getKey())
            ->first();

        if ($record !== null) {
            return $record->getKey();
        }

        $record = AttendanceRecord::query()->create([
            'organization_id' => $organization->getKey(),
            'session_id' => $session->getKey(),
            'member_id' => $member->getKey(),
            'status' => 'absent',
            'source' => 'auto',
            'note' => 'Tự động tạo khi học sinh gửi yêu cầu điều chỉnh.',
        ]);

        return $record->getKey();
    }

    /**
     * Xem chi tiết một yêu cầu của chính mình.
     */
    public function show(Request $request, AdjustmentRequest $adjustmentRequest): View
    {
        $organization = $this->organization($request);
        $member = $this->member($request);

        abort_unless((int) $adjustmentRequest->organization_id === (int) $organization->getKey(), 404);
        abort_unless((int) $adjustmentRequest->member_id === (int) $member->getKey(), 404);

        $adjustmentRequest->load(['record.session', 'attachments', 'reviewer']);

        return view('member.adjustments.show', [
            'organization' => $organization,
            'member' => $member,
            'request' => $adjustmentRequest,
        ]);
    }

    /**
     * Thành viên huỷ yêu cầu đang chờ.
     */
    public function cancel(Request $request, AdjustmentRequest $adjustmentRequest): RedirectResponse
    {
        $this->organization($request);
        $member = $this->member($request);

        $result = $this->adjustments->cancel($adjustmentRequest, $member);

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('status', $result['message']);
    }

    protected function member(Request $request): OrganizationMember
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $member = OrganizationMember::query()
            ->where('user_id', $user->getKey())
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
