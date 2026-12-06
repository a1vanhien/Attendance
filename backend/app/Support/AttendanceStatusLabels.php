<?php

namespace App\Support;

/**
 * Nhãn & gom nhóm trạng thái điểm danh — dùng chung cho MỌI màn hình
 * (thống kê, lịch sử, cổng thành viên, điểm danh, xuất Excel/PDF).
 *
 * Quy ước hiển thị:
 *  - `present`  → **Đúng giờ**    (điểm danh đúng giờ)
 *  - `late`     → **Đi muộn**     (điểm danh sau ngưỡng cho phép)
 *  - `absent`   → **Vắng không phép** (vắng KHÔNG được phép)
 *  - `excused`  → **Vắng có phép** (vắng CÓ phép / được miễn, có lý do)
 *  - `pending`  → **Chưa điểm danh**
 *
 * Khi cần gộp "vắng mặt" thành MỘT nhóm (có phép + không phép) dùng
 * `absentStatuses()`.
 */
final class AttendanceStatusLabels
{
    /**
     * Nhãn tiếng Việt của từng trạng thái.
     *
     * @var array<string, string>
     */
    public const LABELS = [
        'present' => 'Đúng giờ',
        'late' => 'Đi muộn',
        'absent' => 'Vắng không phép',
        'excused' => 'Vắng có phép',
        'pending' => 'Chưa điểm danh',
    ];

    /**
     * Màu hiển thị (Bootstrap) của từng trạng thái.
     *
     * @var array<string, string>
     */
    public const TONES = [
        'present' => 'success',
        'late' => 'warning',
        'absent' => 'danger',
        'excused' => 'secondary',
        'pending' => 'muted',
    ];

    /**
     * Trạng thái được gộp thành nhóm "VẮNG MẶT" (có phép + không phép).
     *
     * @return array<int, string>
     */
    public static function absentStatuses(): array
    {
        return ['absent', 'excused'];
    }

    /**
     * Nhãn chi tiết của một trạng thái (KHÔNG gộp).
     *
     * Ở màn hình chi tiết (lịch sử điểm danh, bản ghi, phiên) ta phân biệt rõ:
     * - `absent`  → **Vắng không phép** (không được phép vắng)
     * - `excused` → **Vắng có phép**   (được phép vắng, có lý do)
     *
     * Còn ở màn hình tổng hợp (thống kê, biểu đồ) hai trạng thái này được gộp
     * thành nhóm "Vắng mặt" — dùng `absentLabel()`.
     */
    public static function detailLabel(?string $status): string
    {
        return match ($status) {
            'absent' => 'Vắng không phép',
            'excused' => 'Vắng có phép',
            default => self::label($status),
        };
    }

    /**
     * Nhãn của một trạng thái.
     */
    public static function label(?string $status): string
    {
        return self::LABELS[$status ?? ''] ?? '—';
    }

    /**
     * Nhãn nhóm gộp: "vắng mặt" = không phép + có phép.
     */
    public static function absentLabel(): string
    {
        return 'Vắng mặt';
    }
}
