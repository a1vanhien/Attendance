<?php

namespace App\Services\Biometric;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Mã hóa/giải mã embedding khuôn mặt bằng AES-256-GCM.
 *
 * Yêu cầu bảo mật:
 *  - Khoá mã hóa tách biệt khỏi `APP_KEY` (`BIOMETRIC_ENC_KEY`), xoay vòng
 *    định kỳ mà không ảnh hưởng tới phiên đăng nhập.
 *  - Mỗi bản ghi dùng IV ngẫu nhiên 12 byte — IV được lưu kèm ciphertext.
 *  - GCM kèm auth tag phát hiện thao tác sửa đổi trên ciphertext.
 *  - AAD (Additional Authenticated Data) gắn với `organization_id` +
 *    `member_id` để một template không thể bị "di chuyển" sang thành viên
 *    hoặc tổ chức khác.
 *
 * Định dạng lưu trữ (binary, base64 khi truyền tải):
 *   [version:1][iv:12][auth_tag:16][ciphertext:N]
 */
class EmbeddingCipher
{
    protected const CIPHER = 'aes-256-gcm';

    protected const VERSION = "\x01";

    public function __construct(
        protected string $key,
    ) {
        if (strlen($this->key) !== 32) {
            throw new RuntimeException(
                'BIOMETRIC_ENC_KEY phải là chuỗi 32 byte (base64 hoặc hex). '
            );
        }
    }

    /**
     * Mã hóa embedding.
     *
     * @param  array<int, float>  $embedding
     * @param  string  $aad  Dữ liệu gắn kèm để chống hoán đổi bản ghi.
     */
    public function encrypt(array $embedding, string $aad = ''): string
    {
        if ($embedding === []) {
            throw new RuntimeException('Embedding rỗng không thể mã hóa.');
        }

        $iv = random_bytes(12);
        $tag = '';

        $ciphertext = openssl_encrypt(
            $this->pack($embedding),
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
            16,
        );

        if ($ciphertext === false) {
            throw new RuntimeException('Không thể mã hóa embedding.');
        }

        return self::VERSION.$iv.$tag.$ciphertext;
    }

    /**
     * Giải mã embedding.
     *
     * @return array<int, float>
     */
    public function decrypt(string $payload, string $aad = ''): array
    {
        if (strlen($payload) < 1 + 12 + 16) {
            throw new RuntimeException('Dữ liệu embedding không hợp lệ.');
        }

        $version = substr($payload, 0, 1);

        if ($version !== self::VERSION) {
            throw new RuntimeException('Phiên bản định dạng embedding không được hỗ trợ.');
        }

        $iv = substr($payload, 1, 12);
        $tag = substr($payload, 13, 16);
        $ciphertext = substr($payload, 29);

        $plain = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv,
            $tag,
            $aad,
        );

        if ($plain === false) {
            throw new DecryptException('Không thể giải mã embedding — dữ liệu có thể đã bị thay đổi.');
        }

        return $this->unpack($plain);
    }

    /**
     * Dữ liệu gắn kèm (AAD) cho một template cụ thể.
     */
    public function aadFor(int $organizationId, int $memberId, int $templateId = 0): string
    {
        return implode(':', [
            'face-template',
            $organizationId,
            $memberId,
            $templateId,
        ]);
    }

    /**
     * Khoá mã hóa lấy từ cấu hình. Nếu chưa cấu hình thì dùng `APP_KEY`.
     */
    public static function keyFromConfig(): string
    {
        $configured = (string) (config('ai_service.embedding_encryption_key') ?? '');

        if ($configured !== '') {
            $decoded = base64_decode($configured, true);

            if ($decoded !== false && strlen($decoded) === 32) {
                return $decoded;
            }

            if (strlen($configured) === 64 && ctype_xdigit($configured)) {
                return (string) hex2bin($configured);
            }

            if (strlen($configured) === 32) {
                return $configured;
            }
        }

        // Fallback: dùng APP_KEY để môi trường dev vẫn chạy được.
        $appKey = (string) config('app.key');
        $decoded = base64_decode(str_starts_with($appKey, 'base64:') ? substr($appKey, 7) : $appKey, true);

        if ($decoded !== false && strlen($decoded) === 32) {
            return $decoded;
        }

        Log::warning('BIOMETRIC_ENC_KEY chưa được cấu hình — đang dùng APP_KEY làm khoá mã hóa.');

        return hash('sha256', $appKey, true);
    }

    /**
     * Đóng gói vector float32 thành chuỗi byte nhỏ gọn.
     *
     * @param  array<int, float>  $embedding
     */
    protected function pack(array $embedding): string
    {
        $values = array_map(static fn ($value): float => (float) $value, array_values($embedding));

        return pack('N', count($values)).pack('f*', ...$values);
    }

    /**
     * Giải nén chuỗi byte thành vector float32.
     *
     * @return array<int, float>
     */
    protected function unpack(string $binary): array
    {
        $count = unpack('N', substr($binary, 0, 4))[1] ?? 0;

        if ($count === 0) {
            return [];
        }

        $values = unpack('f*', substr($binary, 4, $count * 4));

        if ($values === false) {
            throw new RuntimeException('Không thể giải nén embedding.');
        }

        return array_values(array_map(static fn ($value): float => (float) $value, $values));
    }
}
