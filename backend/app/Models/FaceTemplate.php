<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Template khuôn mặt. Embedding được mã hóa AES-256-GCM trước khi lưu.
*/
class FaceTemplate extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'member_id',
        'model_name',
        'embedding',
        'embedding_size',
        'image_ref',
        'preview_path',
        'quality_score',
        'match_threshold',
        'liveness_passed',
        'version',
        'is_active',
        'approval_status',
        'approved_by',
        'approved_at',
        'auto_quality_score',
    ];

    /**
     * Trạng thái duyệt của template.
    */
    public const APPROVAL_NONE = 'none';

    /**
     * Đã được hệ thống tự duyệt (chỉ dùng điểm danh khi tổ chức bật
     * chế độ "tự động duyệt").
    */
    public const APPROVAL_AUTO = 'auto';

    /**
     * Đã qua bước tự động, chờ giảng viên xác minh.
    */
    public const APPROVAL_PENDING = 'pending';

    /**
     * Đã được giảng viên xác minh — dùng để điểm danh.
    */
    public const APPROVAL_APPROVED = 'approved';

    /**
     * Giảng viên từ chối.
    */
    public const APPROVAL_REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'quality_score' => 'decimal:4',
            'auto_quality_score' => 'decimal:4',
            'match_threshold' => 'float',
            'liveness_passed' => 'boolean',
            'is_active' => 'boolean',
            'version' => 'integer',
            'embedding_size' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class);
    }

    /**
     * Lịch sử duyệt của template này.
    */
    public function approvals(): HasMany
    {
        return $this->hasMany(FaceApproval::class, 'face_template_id');
    }

    /**
     * Template này đã được phép dùng để điểm danh chưa?
    */
    public function isUsable(): bool
    {
        return in_array($this->approval_status, [self::APPROVAL_AUTO, self::APPROVAL_APPROVED], true);
    }

    /**
     * Nhãn tiếng Việt của trạng thái duyệt.
    */
    public static function approvalLabel(?string $status): string
    {
        return match ($status) {
            self::APPROVAL_NONE => 'Chưa duyệt',
            self::APPROVAL_AUTO => 'Tự động duyệt',
            self::APPROVAL_PENDING => 'Chờ giảng viên xác minh',
            self::APPROVAL_APPROVED => 'Đã xác minh',
            self::APPROVAL_REJECTED => 'Bị từ chối',
            default => 'Chưa duyệt',
        };
    }

    /**
     * Bản đánh sạp trạng thái → nhãn (dùng cho JS hiển thị nhanh).
     *
     * @return array<string, string>
    */
    public static function approvalLabels(): array
    {
        return [
            self::APPROVAL_NONE => self::approvalLabel(self::APPROVAL_NONE),
            self::APPROVAL_AUTO => self::approvalLabel(self::APPROVAL_AUTO),
            self::APPROVAL_PENDING => self::approvalLabel(self::APPROVAL_PENDING),
            self::APPROVAL_APPROVED => self::approvalLabel(self::APPROVAL_APPROVED),
            self::APPROVAL_REJECTED => self::approvalLabel(self::APPROVAL_REJECTED),
        ];
    }

    /**
     * Class CSS badge theo trạng thái duyệt.
    */
    public static function approvalTone(?string $status): string
    {
        return match ($status) {
            self::APPROVAL_AUTO => 'text-bg-info',
            self::APPROVAL_PENDING => 'text-bg-warning',
            self::APPROVAL_APPROVED => 'text-bg-success',
            self::APPROVAL_REJECTED => 'text-bg-danger',
            default => 'text-bg-secondary',
        };
    }
}
