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
 * MÀN HÌNH MÃ QR ĐIỂM DANH cho giảng viên — kèm MÃ QR ĐỘNG.
 *
 * Trang này CHỈ có một việc: chiếu mã QR cho thành viên quét bằng camera
 * điện thoại. Điểm danh thủ công + thống kê tức thì đã có chỗ riêng.
 *
 * ## Mã QR động
 *
 * Mỗi lần gọi endpoint `qr` (hoặc khi hết hạn) server phát hành MỘT mã mới:
 *
 *   - Nội dung mã = URL tới trang điểm danh, kèm token QR.
 *   - Mã cũ của cùng phiên bị **thu hồi** (hết hạn ngay) → ảnh chụp mã cũ
 *     cũng không quét được nữa.
 *   - Trong lúc còn hạn, ai cũng quét được mã đó.
 *   - Trang điểm danh **bắt buộc đăng nhập** (middleware `auth`).
 *
 * Giảng viên có thể tuỳ chỉnh chu kỳ đổi mã ngay trên màn hình
 * (`updateTtl`), khoảng 5–300 giây.
 *
 * ## Toàn màn hình
 *
 * Mở trang với `?fullscreen=1` → tự bật chế độ toàn màn hình (nút "Màn hình
 * QR" ở trang phiên dùng link này). Trong trang cũng có nút + phím `F`.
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

        $session->load(['teachingCourse']);

        return view('organization.attendance.live', [
            'organization' => $organization,
            'session' => $session,
            'qrEndpoint' => route('organization.attendance.live.qr', $session),
            'qrTtlEndpoint' => route('organization.attendance.live.qr.ttl', $session),
            // `?fullscreen=1` → màn hình QR tự bật chế độ toàn màn hình ngay
            // khi mở (dùng khi bấm nút "Màn hình QR" ở trang phiên).
            'autoFullscreen' => $request->boolean('fullscreen'),
        ]);
    }

    /**
     * Phát hành mã QR mới cho phiên.
     *
     * Mỗi lần gọi → mã mới; các mã cũ của phiên bị thu hồi ngay lập tức.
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

        // `issue()` tự thu hồi các mã cũ của phiên trước khi phát hành mã mới.
        $link = $this->links->issue($session);

        return response()->json([
            'success' => true,
            'data' => [
                // Nội dung mã QR hiển thị trên màn hình giảng viên -> dẫn tới
                // trang điểm danh của phiên (luồng hợp nhất, yêu cầu đăng nhập).
                'qr_content' => $link['url'],
                'check_in_url' => $link['url'],
                'token' => $link['token'],
                'expires_at' => $link['expires_at']->toIso8601String(),
                'ttl' => (int) now()->diffInSeconds($link['expires_at'], false),
                'session_code' => $session->session_code,
            ],
        ]);
    }

    /**
     * Tuỳ chỉnh chu kỳ đổi mã QR của phiên (giây).
     */
    public function updateTtl(Request $request, AttendanceSession $session): JsonResponse
    {
        $organization = $this->organization($request);

        abort_unless((int) $session->organization_id === (int) $organization->getKey(), 404);

        $min = (int) config('attendance.qr.min_ttl_seconds', 5);
        $max = (int) config('attendance.qr.max_ttl_seconds', 300);

        $data = $request->validate([
            'qr_ttl_seconds' => ['required', 'integer', 'min:'.$min, 'max:'.$max],
        ], [
            'qr_ttl_seconds.required' => 'Vui lòng chọn thời gian hiệu lực của mã QR.',
            'qr_ttl_seconds.min' => "Thời gian hiệu lực tối thiểu là {$min} giây.",
            'qr_ttl_seconds.max' => "Thời gian hiệu lực tối đa là {$max} giây.",
        ]);

        $session->forceFill([
            'qr_ttl_seconds' => (int) $data['qr_ttl_seconds'],
        ])->save();

        // Mã đang hiện trên màn hình thuộc TTL cũ → thu hồi để mã mới được
        // phát hành ngay với TTL mới.
        $this->qrTokens->revokePrevious($session);

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật thời gian hiệu lực của mã QR.',
            'data' => [
                'qr_ttl_seconds' => (int) $session->qr_ttl_seconds,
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
