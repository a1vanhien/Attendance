<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Yêu cầu giảng viên xác nhận thủ công khi điểm danh tự động KHÔNG đạt.
 *
 * Vòng đời: `pending` → `approved` | `rejected`.
 *
 * Sinh ra trong 2 trường hợp:
 *  - Vị trí GPS không chính xác / ngoài vùng điểm danh -> thành viên được
 *    hỏi "có muốn điểm danh không?" và đồng ý.
 *  - Khuôn mặt không khớp quá N lần (N cấu hình ở tổ chức) -> thành viên
 *    được hỏi "có muốn gửi yêu cầu điểm danh không?".
 *
 * Giảng viên xem ảnh chụp khuôn mặt và 2 điểm vị trí để xác nhận.
 */
class CheckInReview extends BaseTenantModel
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const REASON_GPS = 'gps';

    public const REASON_FACE = 'face';

    protected $fillable = [
        'organization_id',
        'session_id',
        'member_id',
        'record_id',
        'reason_type',
        'status',
        'gps_code',
        'latitude',
        'longitude',
        'accuracy_m',
        'distance_m',
        'face_image_path',
        'face_similarity',
        'face_attempts',
        'note',
        'reviewed_by',
        'review_note',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy_m' => 'integer',
            'distance_m' => 'integer',
            'face_similarity' => 'decimal:4',
            'face_attempts' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(AttendanceSession::class, 'session_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class, 'member_id');
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'record_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    /**
     * Yêu cầu này có ảnh khuôn mặt để giảng viên xem không?
     */
    public function hasFaceImage(): bool
    {
        return $this->reason_type === self::REASON_FACE
            && $this->face_image_path !== null;
    }

    /**
     * Yêu cầu này có dữ liệu vị trí để giảng viên xem không?
     */
    public function hasPosition(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /**
     * Nhãn tiếng Việt của trạng thái.
     */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'Đang chờ xác nhận',
            self::STATUS_APPROVED => 'Đã xác nhận',
            self::STATUS_REJECTED => 'Đã từ chối',
            default => '—',
        };
    }

    /**
     * Nhãn tiếng Việt của lý do.
     */
    public static function reasonLabel(?string $reason): string
    {
        return match ($reason) {
            self::REASON_GPS => 'Vị trí không chính xác',
            self::REASON_FACE => 'Khuôn mặt không khớp',
            default => '—',
        };
    }
}
