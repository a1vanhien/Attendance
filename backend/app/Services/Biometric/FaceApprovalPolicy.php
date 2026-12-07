<?php

namespace App\Services\Biometric;

/**
 * Chính sách duyệt khuôn mặt của tổ chức.
 *
 * 3 chế độ:
 *
 *  - `auto`       : hệ thống tự duyệt khi đạt ngưỡng chất lượng. KHÔNG cần
 *                   giảng viên xác minh.
 *  - `two_step`   : hệ thống duyệt tự động (bước 1) nhưng giảng viên vẫn
 *                   phải XÁC MINH (bước 2) trước khi khuôn mặt được dùng
 *                   để điểm danh.
 *  - `manual`     : giảng viên phải duyệt từ đầu (không có bước tự động).
 *
 * Cấu hình được lưu trong bảng `organization_settings` (EAV — GĐ9 / C-06):
 *
 *   key                       | type   | value
 *   ------------------------- | ------ | ------
 *   face_approval_mode        | string | two_step
 *   face_auto_quality_min     | float  | 0.70
 *   face_require_liveness     | bool   | 1
 *   face_allow_student_revoke | bool   | 0
 */
class FaceApprovalPolicy
{
    /**
     * Chế độ duyệt hợp lệ.
     */
    public const MODE_AUTO = 'auto';

    public const MODE_TWO_STEP = 'two_step';

    public const MODE_MANUAL = 'manual';

    /**
     * Chế độ mặc định khi tổ chức chưa cấu hình.
     */
    public const DEFAULT_MODE = self::MODE_TWO_STEP;

    /**
     * Ngưỡng chất lượng mặc định để hệ thống tự duyệt.
     */
    public const DEFAULT_AUTO_QUALITY_MIN = 0.70;

    /**
     * @return array<int, string>
     */
    public static function modes(): array
    {
        return [self::MODE_AUTO, self::MODE_TWO_STEP, self::MODE_MANUAL];
    }

    /**
     * Nhãn tiếng Việt của chế độ.
     */
    public static function modeLabel(?string $mode): string
    {
        return match ($mode) {
            self::MODE_AUTO => 'Tự động duyệt',
            self::MODE_TWO_STEP => 'Duyệt 2 bước (tự động + giảng viên xác minh)',
            self::MODE_MANUAL => 'Giảng viên duyệt từ đầu',
            default => 'Duyệt 2 bước (tự động + giảng viên xác minh)',
        };
    }

    /**
     * Nhãn NGẮN của chế độ — dùng cho badge trên màn hình camera.
     *
     * Nhãn đầy đủ quá dài nên không vừa trong lớp phủ camera.
     */
    public static function modeShortLabel(?string $mode): string
    {
        return match ($mode) {
            self::MODE_AUTO => 'Tự động duyệt',
            self::MODE_TWO_STEP => 'Duyệt 2 bước',
            self::MODE_MANUAL => 'GV duyệt',
            default => 'Duyệt 2 bước',
        };
    }

    /**
     * Mô tả ngắn chế độ (hiển thị dưới dropdown cấu hình).
     */
    public static function modeDescription(?string $mode): string
    {
        return match ($mode) {
            self::MODE_AUTO => 'Khi đạt ngưỡng chất lượng, hệ thống tự duyệt và dùng để điểm danh ngay.',
            self::MODE_TWO_STEP => 'Hệ thống tự duyệt, nhưng giảng viên vẫn phải xác minh một lần trước khi dùng điểm danh.',
            self::MODE_MANUAL => 'Giảng viên phải duyệt từ đầu, hệ thống không tự quyết định.',
            default => 'Hệ thống tự duyệt, nhưng giảng viên vẫn phải xác minh một lần trước khi dùng điểm danh.',
        };
    }

    /**
     * Toàn bộ mô tả, dùng để đưa sang client (JSON).
     *
     * @return array<string, string>
     */
    public static function modeDescriptions(): array
    {
        $descriptions = [];

        foreach (self::modes() as $mode) {
            $descriptions[$mode] = self::modeDescription($mode);
        }

        return $descriptions;
    }

    /**
     * Chế độ hiện tại của tổ chức.
     */
    public function mode(\App\Models\Organization $organization): string
    {
        $mode = $this->settings($organization)['face_approval_mode'] ?? self::DEFAULT_MODE;

        return in_array($mode, self::modes(), true) ? $mode : self::DEFAULT_MODE;
    }

    /**
     * Ngưỡng chất lượng để hệ thống tự duyệt (0..1).
     */
    public function autoQualityMin(\App\Models\Organization $organization): float
    {
        $value = $this->settings($organization)['face_auto_quality_min'] ?? self::DEFAULT_AUTO_QUALITY_MIN;

        return (float) $value;
    }

    /**
     * Bước tự động có bắt buộc kiểm tra liveness không?
     */
    public function requireLiveness(\App\Models\Organization $organization): bool
    {
        return (bool) ($this->settings($organization)['face_require_liveness'] ?? true);
    }

    /**
     * Sinh viên có được tự xoá khuôn mặt đã đăng ký không?
     *
     * Mặc định: KHÔNG (chỉ quản trị / giảng viên được xoá).
     */
    public function allowStudentRevoke(\App\Models\Organization $organization): bool
    {
        return (bool) ($this->settings($organization)['face_allow_student_revoke'] ?? false);
    }

    /**
     * Lưu cấu hình.
     *
     * @param  array<string, mixed>  $values
     */
    public function save(\App\Models\Organization $organization, array $values): void
    {
        foreach ($values as $key => $value) {
            $organization->settings()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $this->encode($value),
                    'type' => $this->typeOf($value),
                ],
            );
        }
    }

    /**
     * Toàn bộ cấu hình liên quan tới duyệt khuôn mặt.
     *
     * GĐ9 (C-06): đọc từ bảng EAV `organization_settings`.
     *
     * @return array<string, mixed>
     */
    public function settings(\App\Models\Organization $organization): array
    {
        return $organization->settingsMap();
    }

    /**
     * Mã hoá giá trị thành chuỗi để lưu vào cột `value`.
     */
    protected function encode(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_array($value)) {
            return (string) json_encode($value);
        }

        if ($value === null) {
            return '';
        }

        return (string) $value;
    }

    /**
     * Kiểu dữ liệu của giá trị — lưu vào cột `type` để đọc lại đúng kiểu.
     */
    protected function typeOf(mixed $value): string
    {
        return match (true) {
            is_bool($value) => 'bool',
            is_int($value) => 'int',
            is_float($value) => 'float',
            is_array($value) => 'json',
            default => 'string',
        };
    }
}
