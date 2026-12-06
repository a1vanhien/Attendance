<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Yêu cầu điều chỉnh kết quả điểm danh (GĐ6 — hạng mục 6.4 & 6.5).
 *
 * Vòng đời: `pending` → `approved` | `rejected` | `cancelled`.
 * - Thành viên gửi yêu cầu kèm lý do + bằng chứng (tệp).
 * - Người duyệt (giảng viên / trưởng đơn vị / admin) quyết định.
 * - Khi được duyệt, trạng thái của `attendance_records` được cập nhật tương ứng.
*/
class AdjustmentRequest extends BaseTenantModel
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'organization_id',
        'record_id',
        'member_id',
        'requested_status',
        'final_status',
        'reason',
        'status',
        'reviewer_id',
        'review_note',
        'reviewed_at',
        'current_status',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AdjustmentAttachment::class, 'adjustment_request_id');
    }

    /**
     * Yêu cầu còn chờ xử lý hay không.
    */
    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Trạng thái thực sự được áp dụng sau khi duyệt.
     *
     * Nếu giáo viên duyệt đúng đề xuất thì bằng `requested_status`; nếu
     * giáo viên điều chỉnh sang trạng thái khác thì là `final_status`.
    */
    public function appliedStatus(): ?string
    {
        return $this->final_status ?? $this->requested_status;
    }

    /**
     * Giáo viên có điều chỉnh khác với đề xuất của học sinh không?
    */
    public function wasAdjusted(): bool
    {
        return $this->final_status !== null
            && $this->final_status !== $this->requested_status;
    }

    /**
     * Nhãn tiếng Việt của trạng thái yêu cầu.
    */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'Đang chờ duyệt',
            self::STATUS_APPROVED => 'Đã duyệt',
            self::STATUS_REJECTED => 'Đã từ chối',
            self::STATUS_CANCELLED => 'Đã huỷ',
            default => '—',
        };
    }

    /**
     * Nhãn tiếng Việt của trạng thái điểm danh được yêu cầu (CHI TIẾT).
     *
     * - `absent`  → "Vắng không phép"
     * - `excused` → "Vắng có phép"
     */
    public static function attendanceStatusLabel(?string $status): string
    {
        return match ($status) {
            'present' => 'Đúng giờ',
            'late' => 'Đi muộn',
            'absent' => 'Vắng không phép',
            'excused' => 'Vắng có phép',
            default => '—',
        };
    }
}
