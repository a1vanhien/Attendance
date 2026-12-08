<?php

namespace App\Services\Attendance;

use App\Models\AttendanceSession;
use App\Models\OrganizationMember;
use App\Models\QrToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Phát hành & xác thực mã QR ĐỘNG cho phiên điểm danh.
 *
 * ## Mô hình "1 mã cho nhiều người, hết hạn khi xoay"
 *
 * Mỗi lần giảng viên làm mới màn hình, hệ thống phát hành MỘT mã mới:
 *
 *   - Token có chữ ký HMAC-SHA256 (APP_KEY) → chống chế tác.
 *   - Nonce ngẫu nhiên 16 byte → định danh duy nhất mã.
 *   - TTL ngắn (mặc định 30s, giảng viên tuỳ chỉnh 10–300s).
 *   - Khi phát hành mã mới, các mã cũ của cùng phiên **bị thu hồi**
 *     (đánh dấu hết hạn) → mã cũ không quét được nữa.
 *   - Trong lúc còn hiệu lực, **AI cũng quét được** (không giới hạn số
 *     người) — mỗi thành viên quét mã sẽ được điểm danh riêng.
 *
 * ## Định dạng token
 *
 *   `SAP1.{nonce}.{payload}.{signature}`
 *
 * Mọi phần đều base64url (không có `+`, `/`, `=`) nên an toàn khi nhúng vào QR.
 *
 * ## Nội dung hiển thị trên màn hình
 *
 * Mã QR in ra là **URL điểm danh** chứa token:
 *   `/organization/attendance/check-in/{session}?t={token}`
 *
 * Thành viên quét → mở URL → server xác thực token → dựng trang điểm danh
 * của đúng phiên (GPS / khuôn mặt theo yêu cầu của phiên).
 */
class QrTokenService
{
    public const PREFIX = 'SAP1';

    /**
     * Phát hành token QR mới cho phiên.
     *
     * Mọi token cũ của phiên sẽ bị thu hồi trước khi token mới được tạo.
     *
     * @return array{token: string, nonce: string, issued_at: Carbon, expires_at: Carbon, ttl: int}
     */
    public function issue(AttendanceSession $session): array
    {
        $ttl = $this->resolveTtl($session);

        $nonce = $this->randomNonce();
        $issuedAt = now();
        $expiresAt = $issuedAt->copy()->addSeconds($ttl);

        $payload = [
            'sid' => (int) $session->getKey(),
            'org' => (int) $session->organization_id,
            'code' => $session->session_code,
            'iat' => $issuedAt->getTimestamp(),
            'exp' => $expiresAt->getTimestamp(),
        ];

        $payloadEncoded = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = $this->sign($nonce.'.'.$payloadEncoded);

        $token = self::PREFIX.'.'.$nonce.'.'.$payloadEncoded.'.'.$signature;

        // Thu hồi mã cũ TRƯỚC khi phát hành mã mới → mã cũ không vào được.
        $this->revokePrevious($session);

        QrToken::query()->create([
            'organization_id' => $session->organization_id,
            'session_id' => $session->getKey(),
            'nonce' => $nonce,
            'payload' => $payloadEncoded,
            'signature' => $signature,
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
        ]);

        // Lưu nonce đã phát hành (dùng để tra cứu/đối soát, TTL = hạn token).
        $this->rememberNonce($nonce, $ttl);

        return [
            'token' => $token,
            'nonce' => $nonce,
            'issued_at' => $issuedAt,
            'expires_at' => $expiresAt,
            'ttl' => $ttl,
        ];
    }

    /**
     * Thu hồi toàn bộ mã QR còn hiệu lực của phiên.
     *
     * Khi giảng viên làm mới màn hình, mã cũ phải **hết hạn ngay lập tức** —
     * nếu không, thành viên có thể dùng mã cũ (đã chụp ảnh) để vào phiên.
     */
    public function revokePrevious(AttendanceSession $session): int
    {
        // KHÔNG lọc theo `used_at`: mã đã có người quét nhưng chưa hết hạn vẫn
        // phải chết khi giảng viên xoay sang mã mới — nếu không, ảnh chụp mã cũ
        // vẫn dùng được để điểm danh.
        return QrToken::query()
            ->where('session_id', $session->getKey())
            ->where('expires_at', '>', now())
            ->update(['expires_at' => now()]);
    }

    /**
     * Xác thực token QR.
     *
     * @return array{ok: bool, reason: ?string, payload: ?array<string, mixed>, record: ?QrToken}
     */
    public function verify(string $token, ?AttendanceSession $session = null): array
    {
        $parts = explode('.', trim($token));

        if (count($parts) !== 4 || $parts[0] !== self::PREFIX) {
            return $this->fail('Mã QR không hợp lệ.');
        }

        [$prefix, $nonce, $payloadEncoded, $signature] = $parts;

        $expected = $this->sign($nonce.'.'.$payloadEncoded);

        if (! hash_equals($expected, $signature)) {
            return $this->fail('Chữ ký mã QR không hợp lệ.');
        }

        $payload = json_decode($this->base64UrlDecode($payloadEncoded), true);

        if (! is_array($payload)) {
            return $this->fail('Nội dung mã QR không hợp lệ.');
        }

        if (isset($payload['exp']) && (int) $payload['exp'] < now()->getTimestamp()) {
            return $this->fail('Mã QR đã hết hạn, vui lòng quét lại mã mới.');
        }

        $record = QrToken::query()
            ->where('nonce', $nonce)
            ->first();

        if ($record === null) {
            return $this->fail('Mã QR không tồn tại hoặc đã bị thu hồi.');
        }

        // Hết hạn (bao gồm cả mã bị thu hồi khi xoay sang mã mới).
        // Mã còn hạn → AI cũng quét được, không giới hạn số người.
        if ($record->isExpired()) {
            return $this->fail('Mã QR đã hết hạn, vui lòng quét lại mã mới.');
        }

        if ($session !== null && (int) $record->session_id !== (int) $session->getKey()) {
            return $this->fail('Mã QR không thuộc phiên điểm danh hiện tại.');
        }

        return [
            'ok' => true,
            'reason' => null,
            'payload' => $payload,
            'record' => $record,
        ];
    }

    /**
     * Ghi nhận thành viên đã dùng mã QR này.
     *
     * KHÔNG chặn mã: một mã có thể được NHIỀU thành viên quét trong lúc
     * còn hiệu lực. Hàm này chỉ lưu vết để đối soát ai đã quét mã nào.
     */
    public function markUsed(QrToken $record, ?int $memberId = null): void
    {
        $record->forceFill(array_filter([
            'used_at' => $record->used_at ?? now(),
            'used_by_member' => $memberId ?? $record->used_by_member,
        ], fn ($value) => $value !== null))->save();
    }

    /**
     * Dọn token QR đã hết hạn (chạy định kỳ).
     */
    public function purgeExpired(): int
    {
        return QrToken::query()
            ->where('expires_at', '<', now()->subDay())
            ->delete();
    }

    /**
     * Cấp "VÉ ĐIỂM DANH" cho thành viên đã mở được trang điểm danh.
     *
     * ## Mục đích
     *
     * Hạn của mã QR chỉ áp dụng cho lúc MỞ TRANG điểm danh (quét mã):
     * hết hạn hoặc bị thu hồi khi giảng viên xoay mã → không vào được
     * trang. Nhưng nếu thành viên ĐÃ vào được trang rồi thì vẫn phải điểm
     * danh được bình thường — không tính đến hạn của mã nữa.
     *
     * Vé lưu trong cache (Redis) với khoá theo (phiên, thành viên) → mỗi
     * người có vé riêng, không dùng chung được. Hạn vé bị chặn bởi thời điểm
     * kết thúc phiên.
     */
    public function issueCheckInGrant(AttendanceSession $session, OrganizationMember $member, ?string $token = null): void
    {
        $ttl = $this->resolveGrantTtl($session);

        if ($ttl <= 0) {
            return;
        }

        try {
            $this->cache()->put(
                $this->grantKey($session, $member),
                $token !== null && $token !== '' ? $token : '1',
                $ttl
            );
        } catch (\Throwable) {
            // Không có cache → vé không được lưu. Trường hợp này người dùng
            // phải quét lại mã QR (hành vi an toàn, không nới lỏng).
        }
    }

    /**
     * Thành viên này đã mở được trang điểm danh của phiên chưa?
     *
     * Nếu có → được phép điểm danh dù mã QR đã hết hạn.
     */
    public function hasCheckInGrant(AttendanceSession $session, OrganizationMember $member): bool
    {
        try {
            return $this->cache()->has($this->grantKey($session, $member));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Hạn của vé: mặc định 30 phút, nhưng KHÔNG vượt quá thời điểm kết
     * thúc phiên (sau đó phiên đã đóng thì không có gì để điểm danh).
     */
    protected function resolveGrantTtl(AttendanceSession $session): int
    {
        $ttl = (int) config('attendance.qr.checkin_grant_seconds', 1800);

        if ($session->end_time !== null) {
            $remaining = now()->diffInSeconds($session->end_time, false);

            // Cho thêm 5 phút để người dùng kịp hoàn tất thao tác.
            $remaining += 300;

            $ttl = min($ttl, $remaining);
        }

        return (int) max(0, $ttl);
    }

    /**
     * Khoá cache của vé điểm danh — theo (phiên, thành viên).
     */
    protected function grantKey(AttendanceSession $session, OrganizationMember $member): string
    {
        return (string) config('attendance.qr.redis_prefix', 'attendance:qr:nonce:')
            .'grant:'.$session->getKey().':'.$member->getKey();
    }

    /**
     * TTL của token: lấy theo phiên (giảng viên tuỳ chỉnh), giới hạn trong
     * khoảng cho phép.
     */
    protected function resolveTtl(AttendanceSession $session): int
    {
        $ttl = (int) ($session->qr_ttl_seconds ?: config('attendance.qr.ttl_seconds', 30));
        $min = (int) config('attendance.qr.min_ttl_seconds', 10);
        $max = (int) config('attendance.qr.max_ttl_seconds', 300);

        return (int) max($min, min($max, $ttl));
    }

    protected function randomNonce(): string
    {
        return substr(
            $this->base64UrlEncode(random_bytes((int) config('attendance.qr.nonce_bytes', 16))),
            0,
            32
        );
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

    protected function nonceKey(string $nonce): string
    {
        return (string) config('attendance.qr.redis_prefix', 'attendance:qr:nonce:').'issued:'.$nonce;
    }

    /**
     * Khoá cache đánh dấu nonce đã bị "tiêu thụ" (chống phát lại).
     */
    protected function consumedKey(string $nonce): string
    {
        return (string) config('attendance.qr.redis_prefix', 'attendance:qr:nonce:').'used:'.$nonce;
    }

    /**
     * Cache chống phát lại: ưu tiên Redis, tự động lùi về store mặc định.
     */
    protected function cache()
    {
        $store = (string) config('attendance.qr.nonce_store', 'redis');

        try {
            $repository = Cache::store($store);

            // Xác nhận store dùng được (Redis có thể chưa chạy).
            $repository->put('attendance:qr:probe', '1', 5);

            return $repository;
        } catch (\Throwable) {
            return Cache::store();
        }
    }

    protected function rememberNonce(string $nonce, int $ttl): void
    {
        try {
            $this->cache()->put($this->nonceKey($nonce), '1', $ttl);
        } catch (\Throwable) {
            // Không có cache -> chống phát lại vẫn được bảo đảm bởi cột
            // `used_at` trong DB.
        }
    }

    protected function nonceConsumed(string $nonce): bool
    {
        try {
            return $this->cache()->has($this->consumedKey($nonce));
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array{ok: bool, reason: ?string, payload: null, record: null}
     */
    protected function fail(string $reason): array
    {
        return ['ok' => false, 'reason' => $reason, 'payload' => null, 'record' => null];
    }
}
