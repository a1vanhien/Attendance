<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

/**
 * Cấu hình cổng thanh toán do Super Admin thiết lập trên giao diện web.
 *
 * Thay thế cho việc sửa `.env` thủ công. Mỗi dòng là một cổng thanh toán
 * (`momo` / `zalopay`).
 *
 * `credentials_json` được mã hóa bằng `Crypt` (AES-256-CBC + HMAC-SHA256)
 * vì chứa access token / secret key của cổng thanh toán.
 */
class PaymentGatewayConfig extends BaseModel
{
    use HasFactory;

    /**
     * Tiền tố đánh dấu giá trị đã mã hóa.
     */
    public const ENCRYPTED_PREFIX = 'enc:';

    protected $fillable = [
        'gateway',
        'name',
        'credentials_json',
        'is_active',
        'is_default',
        'notes',
        'updated_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /**
     * Thông tin đã giải mã (dạng mảng).
     *
     * @return array<string, mixed>
     */
    public function credentials(): array
    {
        $raw = $this->credentials_json;

        if (! is_string($raw) || $raw === '') {
            return [];
        }

        $value = $raw;

        if (str_starts_with($value, self::ENCRYPTED_PREFIX)) {
            try {
                $value = Crypt::decryptString(substr($value, strlen(self::ENCRYPTED_PREFIX)));
            } catch (\Throwable) {
                // Khóa đã đổi / dữ liệu hỏng → coi như chưa cấu hình.
                return [];
            }
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Ghi thông tin (tự động mã hóa).
     *
     * @param  array<string, mixed>  $credentials
     */
    public function setCredentials(array $credentials): void
    {
        $clean = [];

        foreach ($credentials as $key => $value) {
            if ($value === null) {
                continue;
            }

            $value = is_scalar($value) ? trim((string) $value) : $value;

            if ($value === '') {
                continue;
            }

            $clean[$key] = $value;
        }

        if ($clean === []) {
            $this->credentials_json = null;

            return;
        }

        $this->credentials_json = self::ENCRYPTED_PREFIX.Crypt::encryptString(
            json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Cổng đã có đủ thông tin để gọi API thật chưa?
     */
    public function isConfigured(): bool
    {
        $credentials = $this->credentials();

        return match ($this->gateway) {
            Payment::GATEWAY_MOMO => ($credentials['partner_code'] ?? '') !== ''
                && ($credentials['access_token'] ?? '') !== ''
                && ($credentials['secret_key'] ?? '') !== '',
            Payment::GATEWAY_ZALOPAY => ($credentials['app_id'] ?? '') !== ''
                && ($credentials['app_secret'] ?? '') !== '',
            default => false,
        };
    }

    /**
     * Nhãn hiển thị.
     */
    public function displayName(): string
    {
        return $this->name ?: Payment::gatewayLabel($this->gateway);
    }
}
