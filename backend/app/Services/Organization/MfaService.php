<?php

namespace App\Services\Organization;

/**
 * Sinh & xác minh mã OTP TOTP (RFC 6238) — 6 chữ số, chu kỳ 30 giây.
 *
 * Cài đặt không cần thư viện ngoài: HMAC-SHA1 theo chuẩn RFC 4226/6238.
 *
 * Lưu ý bảo mật:
 *  - Secret được sinh bằng CSPRNG (`random_bytes`).
 *  - Chấp nhận sai lệch 1 bước (±30 giây) để bù đồng hồ lệch nhẹ.
 *  - Secret KHÔNG bao giờ hiển thị lại sau khi bật MFA.
 */
class MfaService
{
    /**
     * Số bước lệch được chấp nhận (±1 = ±30 giây).
     */
    public const WINDOW = 1;

    /**
     * Số chữ số của mã OTP.
     */
    public const DIGITS = 6;

    /**
     * Chu kỳ (giây).
     */
    public const PERIOD = 30;

    /**
     * Sinh secret ngẫu nhiên (Base32) cho người dùng.
     */
    public function generateSecret(int $length = 32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';

        for ($i = 0; $i < $length; $i++) {
            $secret .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $secret;
    }

    /**
     * Tạo `otpauth://` URI để quét bằng ứng dụng xác thực.
     */
    public function provisioningUri(string $secret, string $email, string $issuer): string
    {
        return sprintf(
            'otpauth://totp/%s:%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            rawurlencode($issuer),
            rawurlencode($email),
            $secret,
            rawurlencode($issuer),
            self::DIGITS,
            self::PERIOD
        );
    }

    /**
     * Tính mã OTP tại một mốc thời gian.
     */
    public function codeAt(string $secret, int $timestamp): string
    {
        $counter = intdiv($timestamp, self::PERIOD);
        $key = $this->base32Decode($secret);

        if ($key === '') {
            return '';
        }

        $binaryCounter = pack('N*', 0).pack('N*', $counter);
        $hash = hash_hmac('sha1', $binaryCounter, $key, true);

        $offset = ord($hash[strlen($hash) - 1]) & 0x0F;

        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $modulo = 10 ** self::DIGITS;

        return str_pad((string) ($value % $modulo), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Xác minh mã OTP do người dùng nhập.
     */
    public function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';

        if (strlen($code) !== self::DIGITS) {
            return false;
        }

        $timestamp ??= time();

        for ($step = -self::WINDOW; $step <= self::WINDOW; $step++) {
            if (hash_equals($this->codeAt($secret, $timestamp + $step * self::PERIOD), $code)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Giải mã Base32 về chuỗi nhị phân.
     */
    protected function base32Decode(string $secret): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = strtoupper(rtrim(trim($secret), '='));
        $buffer = 0;
        $bitsLeft = 0;
        $output = '';

        for ($i = 0, $length = strlen($secret); $i < $length; $i++) {
            $position = strpos($alphabet, $secret[$i]);

            if ($position === false) {
                continue;
            }

            $buffer = ($buffer << 5) | $position;
            $bitsLeft += 5;

            if ($bitsLeft >= 8) {
                $bitsLeft -= 8;
                $output .= chr(($buffer >> $bitsLeft) & 0xFF);
            }
        }

        return $output;
    }
}
