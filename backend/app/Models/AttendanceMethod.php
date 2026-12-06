<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

/**
 * Cấu hình phương thức điểm danh (bảng tenant).
*/
class AttendanceMethod extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'method',
        'is_enabled',
        'is_default',
        'config_json',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'is_default' => 'boolean',
            'config_json' => 'array',
        ];
    }

    /**
     * Nhãn tiếng Việt của phương thức điểm danh.
    */
    public static function methodLabel(?string $method): string
    {
        return match ($method) {
            'face' => 'Khuôn mặt',
            'gps' => 'GPS',
            'manual' => 'Thủ công',
            default => '—',
        };
    }

    /**
     * Số lần tự động nhận diện lại khuôn mặt của tổ chức.
     *
     * Khi nhận diện thất bại (không khớp / liveness không đạt), hệ thống tự
     * chụp lại và thử lại tối đa số lần này — người dùng không cần bấm nút.
    */
    public static function faceMaxRetries(int $organizationId): int
    {
        $configured = static::query()
            ->where('organization_id', $organizationId)
            ->where('method', 'face')
            ->first();

        $value = $configured?->config_json['max_retries'] ?? null;

        if ($value === null) {
            return (int) config('attendance.face.max_retries', 3);
        }

        return max(0, min(
            (int) $value,
            (int) config('attendance.face.max_retries_limit', 10),
        ));
    }

    /**
     * Số lần nhận diện khuôn mặt thất bại tối đa trước khi hỏi thành viên
     * "có muốn gửi yêu cầu giảng viên xác nhận không?".
     *
     * Tổ chức có thể ghi đè trong trang "Cấu hình phương thức điểm danh".
     * Đặt 0 để tắt hoàn toàn (không bao giờ hỏi).
    */
    public static function faceReviewThreshold(int $organizationId): int
    {
        $configured = static::query()
            ->where('organization_id', $organizationId)
            ->where('method', 'face')
            ->first();

        $value = $configured?->config_json['review_threshold'] ?? null;

        if ($value === null) {
            return (int) config('attendance.face.review_threshold', 3);
        }

        return max(0, min(
            (int) $value,
            (int) config('attendance.face.review_threshold_limit', 10),
        ));
    }
}
