<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\AttendanceCheckInService;
use App\Services\Attendance\AttendanceSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Điểm danh thủ công & ghi đè trạng thái (Giai đoạn 3 — hạng mục 3.7).
 * /
 */
class AttendanceRecordController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected AttendanceCheckInService $checkIn,
        protected AttendanceSessionService $sessions,
    ) {}

    /**
     * Danh sách kết quả điểm danh của một phiên.
     * /
     */
    public function index(Request $request, AttendanceSession $session)
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $records = $session->records()
            ->with('member')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->input('status')))
            ->when($request->filled('search'), function ($query) use ($request): void {
                $search = trim((string) $request->input('search'));
                $query->whereHas('member', fn ($inner) => $inner->where('full_name', 'like', "%{$search}%"));
            })
            ->orderBy('status')
            ->orderBy('checked_in_at');

        $records = $this->listResults($records);

        return view('organization.attendance.records.index', [
            'organization' => $organization,
            'session' => $session,
            'records' => $records,
            'statistics' => $this->sessions->statistics($session),
        ]);
    }

    /**
     * Điểm danh thủ công — bắt buộc có lý do.
     * /
     */
    public function markManually(Request $request, AttendanceSession $session): RedirectResponse|JsonResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $data = $request->validate([
            'member_id' => ['required', 'integer'],
            'status' => ['required', Rule::in(['present', 'late', 'absent', 'excused'])],
            'reason' => [
                // Lý do là bắt buộc khi tổ chức bật chế độ bắt buộc lý do.
                Rule::requiredIf((bool) config('attendance.manual.require_reason', true)),
                'nullable',
                'string',
                'max:'.config('attendance.manual.max_reason_length', 500),
            ],
        ], [
            'reason.required' => 'Vui lòng nhập lý do khi điểm danh thủ công.',
            'reason.max' => 'Lý do quá dài (tối đa '.config('attendance.manual.max_reason_length', 500).' ký tự).',
        ]);

        $member = $this->member($organization, (int) $data['member_id']);

        $result = $this->checkIn->markManually(
            $session,
            $member,
            $data['status'],
            $data['reason'] ?? null,
            $request->user(),
        );

        // AJAX (lưới điểm danh) → trả JSON, không tải lại trang.
        if ($request->expectsJson()) {
            if (! $result['ok']) {
                return response()->json([
                    'success' => false,
                    'message' => $result['message'],
                ], 422);
            }

            $record = $result['record'] ?? null;

            return response()->json([
                'success' => true,
                'message' => $result['message'],
                'data' => $record === null ? null : [
                    'record_id' => $record->getKey(),
                    'session_id' => $record->session_id,
                    'organization_id' => $record->organization_id,
                    'member_id' => $record->member_id,
                    'member_name' => $record->member?->full_name,
                    'member_code' => $record->member?->member_code,
                    'status' => $record->status,
                    'method' => $record->method,
                    'source' => $record->source,
                    'note' => $record->note,
                    'checked_in_at' => $record->checked_in_at?->toIso8601String(),
                ],
            ]);
        }

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('status', $result['message']);
    }

    /**
     * Ghi đè trạng thái của một kết quả đã có.
     * /
     */
    public function override(Request $request, AttendanceSession $session, AttendanceRecord $record): RedirectResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);
        abort_unless((int) $record->organization_id === (int) $organization->getKey(), 404);
        abort_unless((int) $record->session_id === (int) $session->getKey(), 404);

        $data = $request->validate([
            'status' => ['required', Rule::in(['present', 'late', 'absent', 'excused'])],
            'reason' => ['required', 'string', 'max:500'],
        ], [
            'reason.required' => 'Vui lòng nhập lý do khi ghi đè trạng thái.',
        ]);

        $member = $record->member;

        if ($member === null) {
            return back()->with('error', 'Không tìm thấy thành viên của bản ghi.');
        }

        $result = $this->checkIn->override(
            $session,
            $member,
            $data['status'],
            $data['reason'],
            $request->user(),
        );

        if (! $result['ok']) {
            return back()->with('error', $result['message']);
        }

        return back()->with('status', $result['message']);
    }

    /**
     * Endpoint polling fallback cho realtime (GĐ5 — hạng mục 5.7).
     *
     * Trả về các bản ghi điểm danh được tạo sau mốc thời gian `since`
     * (Unix timestamp, milliseconds). Client dùng endpoint này khi WebSocket
     * không khả dụng.
     * /
     */
    public function recent(Request $request, AttendanceSession $session): JsonResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $since = (int) $request->query('since', 0);

        $query = $session->records()->with('member');

        if ($since > 0) {
            $query->where('created_at', '>=', now()->setTimestamp((int) ($since / 1000))->subSecond());
        }

        $records = $query
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (AttendanceRecord $record): array => [
                'record_id' => $record->getKey(),
                'session_id' => $record->session_id,
                'organization_id' => $record->organization_id,
                'member_id' => $record->member_id,
                'member_name' => $record->member?->full_name,
                'member_code' => $record->member?->member_code,
                'status' => $record->status,
                'method' => $record->method,
                'source' => $record->source,
                'note' => $record->note,
                'checked_in_at' => $record->checked_in_at?->toIso8601String(),
                'created_at' => $record->created_at?->toIso8601String(),
            ]);

        return response()->json([
            'success' => true,
            'data' => $records,
        ]);
    }

    protected function member(Organization $organization, int $memberId): OrganizationMember
    {
        $member = OrganizationMember::query()
            ->where('organization_id', $organization->getKey())
            ->find($memberId);

        abort_if($member === null, 404);

        return $member;
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
