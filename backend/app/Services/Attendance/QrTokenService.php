<?php

namespace App\Services\Attendance;

use App\Models\AttendanceSession;
use App\Models\QrToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Phát hành & xác thực token QR động cho phiên điểm danh.
 *
 * Cơ chế bảo mật (3 lớp):
 *  1. Chữ ký HMAC-SHA256 bằng APP_KEY — chống chế tác payload.
 *  2. Nonce ngẫu nhiên 16 byte — mỗi token chỉ dùng được 1 lần.
 *  3. TTL ngắn (mặc định 30s) + cache chống phát lại (Redis nếu có).
 *
 * Định dạng token: `SAP1.{nonce}.{payload}.{signature}` — mọi phần đều
 * base64url (không có ký tự `+`, `/`, `=` nên an toàn khi nhúng vào QR).
 */
class QrTokenService
{
    public const PREFIX = 'SAP1';

    /**
     * Phát hành token QR mới cho phiên.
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
            'sid' => $session->getKey(),
            'org' => (int) $session->organization_id,
            'code' => $session->session_code,
            'iat' => $issuedAt->getTimestamp(),
            'exp' => $expiresAt->getTimestamp(),
        ];

        $payloadEncoded = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = $this->sign($nonce.'.'.$payloadEncoded);

        $token = self::PREFIX.'.'.$nonce.'.'.$payloadEncoded.'.'.$signature;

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

        if ($record->used_at !== null) {
            return $this->fail('Mã QR đã được sử dụng.');
        }

        if ($record->isExpired()) {
            return $this->fail('Mã QR đã hết hạn, vui lòng quét lại mã mới.');
        }

        if ($session !== null && (int) $record->session_id !== (int) $session->getKey()) {
            return $this->fail('Mã QR không thuộc phiên điểm danh hiện tại.');
        }

        // Chống phát lại: nonce đã được "consume" trong cache.
        if ($this->nonceConsumed($nonce)) {
            return $this->fail('Mã QR đã được sử dụng.');
        }

        return [
            'ok' => true,
            'reason' => null,
            'payload' => $payload,
            'record' => $record,
        ];
    }

    /**
     * Đánh dấu nonce đã sử dụng — gọi sau khi check-in thành công.
     *
     * Dùng thao tác nguyên tử (`add`) để chống race condition khi hai
     * request cùng lúc quét một mã.
     */
    public function consume(QrToken $record): bool
    {
        $ttl = max(1, now()->diffInSeconds($record->expires_at, false));

        $stored = $this->cache()->add($this->consumedKey($record->nonce), '1', $ttl);

        if (! $stored) {
            return false;
        }

        $record->forceFill([
            'used_at' => now(),
        ])->save();

        return true;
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
     * TTL của token: lấy theo phiên, giới hạn trong khoảng cho phép.
     */
    protected function resolveTtl(AttendanceSession $session): int
    {
        $ttl = (int) ($session->qr_ttl_seconds ?: config('attendance.qr.ttl_seconds'));
        $min = (int) config('attendance.qr.min_ttl_seconds');
        $max = (int) config('attendance.qr.max_ttl_seconds');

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
