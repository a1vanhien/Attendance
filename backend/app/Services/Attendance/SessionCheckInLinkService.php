<?php

namespace App\Services\Attendance;

use App\Models\AttendanceSession;
use Illuminate\Support\Carbon;

/**
 * Sinh & xác thực link điểm danh của phiên (GĐ5 — luồng điểm danh hợp nhất).
 *
 * Mã QR trên màn hình giảng viên giờ **không chứa token điểm danh** mà chứa
 * *đường dẫn* tới trang điểm danh của phiên:
 *
 *   /organization/attendance/check-in/{session}?sig={payload}.{signature}
 *
 * Thành viên quét mã → mở đường dẫn → hệ thống dựng trang điểm danh đúng
 * theo yêu cầu của phiên (GPS / khuôn mặt / QR) → thành viên bấm nút
 * "Điểm danh" một lần duy nhất.
 *
 * Cơ chế bảo mật:
 *  - Chữ ký HMAC-SHA256 bằng APP_KEY — chống chế tác phiên.
 *  - Payload base64url chứa `sid`, `org` và mốc hết hạn.
 *  - Thời gian hiệu lực: theo thời gian còn lại của phiên, nếu không thì theo
 *    `attendance.qr.link_ttl_seconds` (mặc định 5 phút), tối đa 30 phút.
 */
class SessionCheckInLinkService
{
    /**
     * Thời gian tối đa một link điểm danh còn hiệu lực (phút).
     */
    public const MAX_TTL_MINUTES = 30;

    /**
     * Phát hành link điểm danh cho phiên.
     *
     * @return array{url: string, signature: string, expires_at: Carbon}
     */
    public function issue(AttendanceSession $session): array
    {
        $expiresAt = $this->resolveExpiry($session);

        $payload = [
            'sid' => (int) $session->getKey(),
            'org' => (int) $session->organization_id,
            'exp' => $expiresAt->getTimestamp(),
        ];

        $encoded = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = $this->sign($encoded);

        return [
            'url' => $this->buildUrl($session, $encoded.'.'.$signature),
            'signature' => $encoded.'.'.$signature,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Xác thực chữ ký của link điểm danh.
     *
     * @param  string|null  $signature  Chuỗi `payload.signature` lấy từ query string.
     */
    public function verify(AttendanceSession $session, ?string $signature): bool
    {
        if ($signature === null || trim($signature) === '') {
            return false;
        }

        $parts = explode('.', trim($signature));

        if (count($parts) !== 2) {
            return false;
        }

        [$encoded, $providedSignature] = $parts;

        if (! hash_equals($this->sign($encoded), $providedSignature)) {
            return false;
        }

        $payload = json_decode($this->base64UrlDecode($encoded), true);

        if (! is_array($payload)) {
            return false;
        }

        if ((int) ($payload['sid'] ?? 0) !== (int) $session->getKey()) {
            return false;
        }

        if ((int) ($payload['org'] ?? 0) !== (int) $session->organization_id) {
            return false;
        }

        if (isset($payload['exp']) && (int) $payload['exp'] < now()->getTimestamp()) {
            return false;
        }

        return true;
    }

    /**
     * Mốc hết hạn của link điểm danh (mã QR).
     *
     * Thứ tự ưu tiên:
     *  1. Thời gian còn lại của phiên (khi phiên có giờ kết thúc trong tương lai).
     *  2. `attendance.qr.link_ttl_seconds` (mặc định 5 phút) — thời gian hiệu
     *     lực của đường dẫn trong mã QR.
     *  3. Trần tối đa `attendance.qr.link_max_ttl_minutes` (30 phút).
     *
     * Link luôn bị chặn bởi thời điểm kết thúc phiên.
     */
    protected function resolveExpiry(AttendanceSession $session): Carbon
    {
        $maxMinutes = (int) config('attendance.qr.link_max_ttl_minutes', self::MAX_TTL_MINUTES);
        $cap = now()->addMinutes(max(1, $maxMinutes));

        $endsAt = null;

        if ($session->end_time !== null) {
            $endsAt = $session->end_time instanceof Carbon
                ? $session->end_time->copy()
                : Carbon::parse($session->end_time);
        }

        // 1) Còn lại thời gian của phiên.
        if ($endsAt !== null && $endsAt->greaterThan(now())) {
            $expiry = $endsAt->greaterThan($cap) ? $cap : $endsAt;
        } else {
            // 2) TTL mặc định của link.
            $ttl = (int) config('attendance.qr.link_ttl_seconds', 300);
            $expiry = now()->addSeconds(max(30, $ttl));
        }

        // Không bao giờ vượt trần.
        return $expiry->greaterThan($cap) ? $cap : $expiry;
    }

    /**
     * Dựng URL đầy đủ tới trang điểm danh của phiên.
     */
    protected function buildUrl(AttendanceSession $session, string $signature): string
    {
        return route('organization.attendance.member.checkin.session', $session).'?sig='.urlencode($signature);
    }

    /**
     * Khoá bí mật dùng để ký — suy ra từ APP_KEY.
     */
    protected function secret(): string
    {
        $key = (string) config('app.key');

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            if ($decoded !== false && $decoded !== '') {
                return $decoded;
            }
        }

        return $key;
    }

    protected function sign(string $data): string
    {
        return hash_hmac('sha256', $data, $this->secret());
    }

    protected function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    protected function base64UrlDecode(string $value): string
    {
        $padded = strtr($value, '-_', '+/');
        $remainder = strlen($padded) % 4;

        if ($remainder > 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        return (string) base64_decode($padded, true);
    }
}
