<?php

namespace App\Services\Attendance;

use App\Models\AttendanceSession;
use Illuminate\Support\Carbon;

/**
 * Sinh đường dẫn điểm danh của phiên (mã QR trên màn hình giảng viên).
 *
 * ## Mã QR ĐỘNG
 *
 * Mỗi lần làm mới màn hình, giảng viên nhận một **mã QR mới**. Mã in ra
 * trên màn hình là URL đầy đủ chứa token QR:
 *
 *   /organization/attendance/check-in/{session}?t={token}
 *
 * Thành viên quét mã bằng camera → mở URL → hệ thống xác thực token →
 * nếu hợp lệ thì dựng trang điểm danh của đúng phiên (GPS / khuôn mặt
 * theo yêu cầu của phiên).
 *
 * Trang điểm danh **bắt buộc đăng nhập** (middleware `auth`) → người quét
 * phải có tài khoản thành viên trong tổ chức mới điểm danh được.
 *
 * ## Vòng đời mã
 *
 * - Token do `QrTokenService` phát hành: chữ ký HMAC + nonce + TTL ngắn.
 * - Khi giảng viên làm mới, mã cũ bị thu hồi → hết hạn ngay.
 * - Mã còn hạn: ai cũng quét được (không giới hạn số người).
 */
class SessionCheckInLinkService
{
    /**
     * Thời gian tối đa một link điểm danh còn hiệu lực (phút).
     */
    public const MAX_TTL_MINUTES = 30;

    public function __construct(
        protected QrTokenService $qrTokens,
    ) {}

    /**
     * Phát hành đường dẫn điểm danh (mã QR) cho phiên.
     *
     * @return array{url: string, token: string, signature: string, expires_at: Carbon}
     */
    public function issue(AttendanceSession $session): array
    {
        $issued = $this->qrTokens->issue($session);

        /** @var Carbon $expiresAt */
        $expiresAt = $issued['expires_at'];

        return [
            'url' => $this->buildUrl($session, $issued['token']),
            'token' => $issued['token'],
            // Chữ ký HMAC của token — tiện cho đối soát / hiển thị.
            'signature' => $issued['token'],
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Xác thực mã QR (token) có thuộc phiên này và còn hiệu lực không.
     *
     * @return bool
     */
    public function verify(AttendanceSession $session, ?string $token): bool
    {
        if ($token === null || trim($token) === '') {
            return false;
        }

        return $this->qrTokens->verify($token, $session)['ok'];
    }

    /**
     * Dựng URL đầy đủ tới trang điểm danh của phiên (kèm token QR).
     */
    public function buildUrl(AttendanceSession $session, string $token): string
    {
        return route('organization.attendance.member.checkin.session', $session)
            .'?t='.urlencode($token);
    }
}
