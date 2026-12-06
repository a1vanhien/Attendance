<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch sử duyệt khuôn mặt.
 *
 * Mỗi lần hệ thống tự duyệt / giảng viên duyệt / từ chối / thu hồi đều
 * ghi một bản ghi — giúp truy vết ai đã xác minh khuôn mặt của ai.
 */
class FaceApproval extends BaseTenantModel
{
    /**
     * Hành động: hệ thống tự duyệt.
     */
    public const ACTION_AUTO = 'auto';

    /**
     * Hành động: giảng viên xác minh / duyệt tay.
     */
    public const ACTION_MANUAL = 'manual';

    /**
     * Hành động: thu hồi (xoá dữ liệu khuôn mặt).
     */
    public const ACTION_REVOKE = 'revoke';

    /**
     * Kết quả duyệt.
     */
    public const RESULT_APPROVED = 'approved';

    public const RESULT_REJECTED = 'rejected';

    public const RESULT_REVOKED = 'revoked';

    protected $fillable = [
        'organization_id',
        'member_id',
        'face_template_id',
        'action',
        'result',
        'actor_id',
        'actor_type',
        'reason',
        'quality_score',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'quality_score' => 'decimal:4',
            'metadata_json' => 'array',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(FaceTemplate::class, 'face_template_id');
    }

    /**
     * Nhãn tiếng Việt của hành động.
     */
    public static function actionLabel(?string $action): string
    {
        return match ($action) {
            self::ACTION_AUTO => 'Hệ thống tự duyệt',
            self::ACTION_MANUAL => 'Giảng viên xác minh',
            self::ACTION_REVOKE => 'Thu hồi',
            default => '—',
        };
    }

    /**
     * Nhãn tiếng Việt của kết quả.
     */
    public static function resultLabel(?string $result): string
    {
        return match ($result) {
            self::RESULT_APPROVED => 'Đã duyệt',
            self::RESULT_REJECTED => 'Từ chối',
            self::RESULT_REVOKED => 'Đã thu hồi',
            default => '—',
        };
    }
}
