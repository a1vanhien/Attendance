<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\AdjustmentRequest;
use App\Models\Organization;
use App\Services\Attendance\AdjustmentRequestService;
use App\Services\Organization\AdjustmentReviewScope;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Duyệt / từ chối yêu cầu điều chỉnh (GĐ6 — hạng mục 6.5).
 *
 * Phía tổ chức: giáo viên, trưởng đơn vị và quản trị viên xem và xử lý
 * các yêu cầu điều chỉnh của thành viên trong tổ chức.
 *
 * Phạm vi: giáo viên chỉ thấy yêu cầu của các lớp mình phụ trách
 * (`teaching_assignments`); quản trị tổ chức có `adjustment.request.view-all`
 * thì xem được toàn bộ.
 * /
 */
class AdjustmentReviewController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected AdjustmentRequestService $adjustments,
        protected AdjustmentReviewScope $scope,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);

        $user = $request->user();

        $requests = AdjustmentRequest::query()
            ->with(['member', 'member.classes', 'record.session', 'reviewer'])
            ->where('organization_id', $organization->getKey())
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('member_id'), fn ($query) => $query->where('member_id', $request->input('member_id')))
            ->tap(fn ($query) => $this->scope->apply($query, $user, $organization))
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at');

        $requests = $this->listResults($requests);

        $counts = AdjustmentRequest::query()
            ->where('organization_id', $organization->getKey())
            ->tap(fn ($query) => $this->scope->apply($query, $user, $organization))
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        return view('organization.adjustments.index', [
            'organization' => $organization,
            'requests' => $requests,
            'counts' => [
                'pending' => (int) ($counts['pending'] ?? 0),
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
                'cancelled' => (int) ($counts['cancelled'] ?? 0),
            ],
            'isUnrestricted' => $this->scope->isUnrestricted($user),
        ]);
    }

    /**
     * Chi tiết yêu cầu.
     * /
     */
    public function show(Request $request, AdjustmentRequest $adjustmentRequest): View
    {
        $organization = $this->organization($request);

        abort_unless((int) $adjustmentRequest->organization_id === (int) $organization->getKey(), 404);

        // Ngoài phạm vi → 404 (không rò rỉ sự tồn tại của bản ghi).
        abort_unless($this->scope->canReview($adjustmentRequest, $request->user()), 404);

        $adjustmentRequest->load(['member', 'member.classes', 'record.session', 'attachments', 'reviewer']);

        return view('organization.adjustments.show', [
            'organization' => $organization,
            'request' => $adjustmentRequest,
            'allowedStatuses' => AdjustmentRequestService::ALLOWED_STATUSES,
        ]);
    }

    /**
     * Duyệt yêu cầu — cập nhật trạng thái bản ghi điểm danh.
     *
     * Có thể duyệt đúng đề xuất, hoặc điều chỉnh sang trạng thái khác
     * bằng cách gửi `final_status`.
     * /
     */
    public function approve(Request $request, AdjustmentRequest $adjustmentRequest): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $adjustmentRequest->organization_id === (int) $organization->getKey(), 404);
        abort_unless($this->scope->canReview($adjustmentRequest, $request->user()), 404);

        $data = $request->validate([
            'review_note' => ['nullable', 'string', 'max:1000'],
            'approve_mode' => ['nullable', 'string', 'in:approve,adjust'],
            'final_status' => ['nullable', 'string', 'in:present,late,absent,excused'],
        ], [
            'final_status.in' => 'Trạng thái điều chỉnh không hợp lệ.',
            'approve_mode.in' => 'Chế độ xét duyệt không hợp lệ.',
        ]);

        // Chế độ "duyệt đúng đề xuất" → giữ trạng thái học sinh đề xuất.
        $finalStatus = ($data['approve_mode'] ?? 'approve') === 'adjust'
            ? ($data['final_status'] ?? null)
            : null;

        $result = $this->adjustments->approve(
            $adjustmentRequest,
            $request->user(),
            $data['review_note'] ?? null,
            $finalStatus,
        );

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('status', $result['message']);
    }

    /**
     * Từ chối yêu cầu.
     * /
     */
    public function reject(Request $request, AdjustmentRequest $adjustmentRequest): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $adjustmentRequest->organization_id === (int) $organization->getKey(), 404);
        abort_unless($this->scope->canReview($adjustmentRequest, $request->user()), 404);

        $data = $request->validate([
            'review_note' => ['required', 'string', 'max:1000'],
        ], [
            'review_note.required' => 'Vui lòng nhập lý do từ chối.',
        ]);

        $result = $this->adjustments->reject(
            $adjustmentRequest,
            $request->user(),
            $data['review_note'],
        );

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('status', $result['message']);
    }

    /**
     * Tổ chức hiện tại của request.
     * /
     */
    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
