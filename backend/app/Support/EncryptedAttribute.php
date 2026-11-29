<?php

namespace App\Support;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Cast mã hóa cột nhạy cảm (GĐ8 — hạng mục 8.8).
 *
 * Giá trị được mã hóa bằng `Crypt` (AES-256-CBC + HMAC-SHA256 qua
 * `encrypt` của Laravel) trước khi ghi xuống DB. Giá trị đã mã hóa được
 * đánh dấu bằng tiền tố `enc:` để phân biệt với dữ liệu cũ chưa mã hóa.
 *
 * Dùng cho: số điện thoại, địa chỉ, mã số thuế.
 *
 * ```php
 * protected function casts(): array
 * {
 *     return ['phone' => EncryptedAttribute::class];
 * }
 * ```
 */
class EncryptedAttribute implements CastsAttributes
{
    /**
     * Tiền tố đánh dấu giá trị đã mã hóa.
     */
    public const PREFIX = 'enc:';

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = (string) $value;

        if (! str_starts_with($value, self::PREFIX)) {
            // Dữ liệu cũ chưa mã hóa — trả về nguyên bản.
            return $value;
        }

        try {
            return Crypt::decryptString(substr($value, strlen(self::PREFIX)));
        } catch (\Throwable) {
            // Không giải mã được (khóa đã đổi / dữ liệu hỏng) — trả về rỗng
            // thay vì ném lỗi làm hỏng cả trang.
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = (string) $value;

        // Không mã hóa hai lần.
        if (str_starts_with($value, self::PREFIX)) {
            return $value;
        }

        return self::PREFIX.Crypt::encryptString($value);
    }
}
