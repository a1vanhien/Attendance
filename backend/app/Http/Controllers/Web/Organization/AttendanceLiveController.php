<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\QrTokenService;
use App\Services\Attendance\SessionCheckInLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Màn hình QR động cho giảng viên (Giai đoạn 3 — hạng mục 3.5).
 *
 * Mã QR chứa **đường dẫn** tới trang điểm danh của phiên, không phải token
 * điểm danh trực tiếp. Nhờ vậy thành viên quét mã sẽ được dẫn tới đúng luồng
 * điểm danh của phiên (tự động theo yêu cầu: GPS / khuôn mặt / QR).
 */
class AttendanceLiveController extends Controller
{
    public function __construct(
        protected QrTokenService $qrTokens,
        protected AttendanceSessionService $sessions,
        protected SessionCheckInLinkService $links,
    ) {}

    public function show(Request $request, AttendanceSession $session)
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $session->load(['class']);

        // Thành viên chưa điểm danh — dùng cho bảng bấm 1 chạm trong panel
        // điểm danh thủ công.
        $pendingMembers = $session->records()
            ->with('member')
            ->whereIn('status', ['pending', 'absent'])
            ->get()
            ->filter(fn ($record): bool => $record->member !== null)
            ->sortBy(fn ($record): string => (string) $record->member?->full_name)
            ->values();

        return view('organization.attendance.live', [
            'organization' => $organization,
            'session' => $session,
            'statistics' => $this->sessions->statistics($session),
            'pendingMembers' => $pendingMembers,
            'qrEndpoint' => route('organization.attendance.live.qr', $session),
        ]);
    }

    /**
     * Phát hành mã QR (chứa đường dẫn điểm danh của phiên).
     */
    public function qr(Request $request, AttendanceSession $session): JsonResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        if (! $session->isOpen()) {
            return response()->json([
                'success' => false,
                'message' => 'Phiên điểm danh đang đóng.',
                'code' => 'SESSION_NOT_OPEN',
            ], 422);
        }

        if (! in_array('qr', $session->allowed_methods, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Phiên này không bật phương thức điểm danh bằng QR.',
                'code' => 'METHOD_NOT_ALLOWED',
            ], 422);
        }

        $link = $this->links->issue($session);

        // Token kiểu cũ (SAP1....) giữ lại để tương thích với client cũ.
        $issued = $this->qrTokens->issue($session);

        return response()->json([
            'success' => true,
            'data' => [
                // Token kiểu cũ — dùng cho endpoint điểm danh trực tiếp.
                'token' => $issued['token'],
                // Nội dung mã QR hiển thị trên màn hình giảng viên -> dẫn tới
                // trang điểm danh của phiên (luồng hợp nhất).
                'qr_content' => $link['url'],
                'check_in_url' => $link['url'],
                'expires_at' => $link['expires_at']->toIso8601String(),
                'ttl' => (int) now()->diffInSeconds($link['expires_at'], false),
                'session_code' => $session->session_code,
            ],
        ]);
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
