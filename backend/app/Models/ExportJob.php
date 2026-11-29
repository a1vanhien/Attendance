<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Lịch s�� xuất báo cáo Excel (GĐ7 — hạng mục 7.5).
 *
 * Bảng `export_jobs` được tạo sẵn ở GĐ1 — model này hiện thực hoá nó.
 */
class ExportJob extends BaseTenantModel
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'organization_id',
        'user_id',
        'report_type',
        'status',
        'filters_json',
        'file_path',
        'error_message',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'filters_json' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_COMPLETED && $this->file_path !== null;
    }

    /**
     * Nhãn tiếng Việt của trạng thái.
     */
    public function statusLabel(?string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'Đang chờ',
            self::STATUS_PROCESSING => 'Đang xử lý',
            self::STATUS_COMPLETED => 'Hoàn thành',
            self::STATUS_FAILED => 'Thất bại',
            default => '—',
        };
    }

    /**
     * Nhãn tiếng Việt của loại báo cáo.
     */
    public static function reportTypeLabel(?string $type): string
    {
        return match ($type) {
            'attendance' => 'Báo cáo điểm danh',
            'member' => 'Báo cáo thành viên',
            'department' => 'Báo cáo theo đơn vị',
            default => 'Báo cáo',
        };
    }
}
