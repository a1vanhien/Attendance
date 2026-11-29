<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Services\Attendance\AttendanceCheckInService;
use App\Services\Attendance\QrTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cổng điểm danh bằng QR dành cho thành viên (Giai đoạn 3 — hạng mục 3.6).
 *
 * Thành viên quét mã QR trên màn hình của giảng viên; frontend web component
 * `qr-scanner` đọc mã rồi gửi lên endpoint này.
 *
 * Lưu ý (GĐ5): mã QR mới chứa *đường dẫn* tới trang điểm danh của phiên
 * nên luồng chính dùng `MemberSessionCheckInController`. Endpoint này được
 * giữ lại để tương thích với mã QR cũ (`SAP1....`).
 */
class MemberCheckInController extends Controller
{
    public function __construct(
        protected QrTokenService $qrTokens,
        protected AttendanceCheckInService $checkIn,
    ) {}

    /**
     * Trang điểm danh: quét mã QR của giảng viên hoặc chọn phiên đang mở.
     *
     * Mã QR hiện chứa *đường dẫn* tới trang điểm danh riêng của phiên
     * (`attendance.member.checkin.session`), nên quét xong sẽ được dẫn thẳng
     * tới đúng luồng điểm danh theo yêu cầu của phiên.
     */
    public function index(Request $request)
    {
        $organization = $this->organization($request);

        $member = $this->member($request);

        // Các phiên đang mở mà thành viên có thể tham gia.
        $openSessions = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->where('status', 'open')
            ->where('class_id', $member->classes()->pluck('classes.id'))
            ->orderBy('session_date')
            ->get();

        return view('organization.attendance.checkin', [
            'organization' => $organization,
            'member' => $member,
            'openSessions' => $openSessions,
        ]);
    }

    /**
     * Xác thực mã QR & điểm danh.
     *
     * Hỗ trợ hai dạng:
     *  - Token kiểu cũ `SAP1....` (chữ ký HMAC + nonce chống phát lại).
     *  - Đường dẫn điểm danh của phiên (mã QR mới) — trường hợp này chuyển
     *    hướng về trang điểm danh hợp nhất thay vì ghi thẳng bản ghi.
     */
    public function store(Request $request): JsonResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'token' => ['required', 'string', 'max:1000'],
        ]);

        $member = $this->member($request);

        // Mã QR mới chứa URL — trả về đường dẫn để client mở trang điểm danh.
        if (str_starts_with($data['token'], 'http://') || str_starts_with($data['token'], 'https://')) {
            return response()->json([
                'success' => true,
                'message' => 'Mã QR dẫn tới trang điểm danh của phiên.',
                'code' => 'REDIRECT',
                'data' => [
                    'check_in_url' => $data['token'],
                ],
            ]);
        }

        // Xác thực chữ ký + hạn + chống phát lại trước khi tìm phiên.
        $verification = $this->qrTokens->verify($data['token']);

        if (! $verification['ok']) {
            $reason = $verification['reason'] ?? 'Mã QR không hợp lệ.';

            return response()->json([
                'success' => false,
                'message' => $reason,
                'code' => str_contains($reason, 'đã được sử dụng') ? 'QR_REPLAY' : 'QR_INVALID',
            ], 422);
        }

        $session = AttendanceSession::query()
            ->where('organization_id', $organization->getKey())
            ->find((int) $verification['payload']['sid']);

        if ($session === null) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy phiên điểm danh tương ứng.',
                'code' => 'SESSION_NOT_FOUND',
            ], 404);
        }

        $result = $this->checkIn->checkInWithQr($session, $data['token'], $member, [
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            'code' => $result['code'],
            'data' => [
                'session' => $session->title,
                'session_code' => $session->session_code,
                'status' => $result['record']?->status,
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
