<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

/**
 * Ảnh chụp số liệu báo cáo (GĐ7 — hạng mục 7.6).
 *
 * Snapshot lưu kết quả tính toán của một báo cáo tại một thời điểm, giúp:
 *  - Giảm tải truy vấn nặng (báo cáo được tính 1 lần, đọc lại nhiều lần).
 *  - Giữ lại số liệu lịch sử để đối chiếu khi dữ liệu gốc thay đổi.
 *
 * Bảng `report_snapshots` được tạo sẵn ở GĐ1 — model này hiện thực hoá nó.
 */
class ReportSnapshot extends BaseTenantModel
{
    protected $fillable = [
        'organization_id',
        'name',
        'report_type',
        'filters_json',
        'data_json',
        'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'filters_json' => 'array',
            'data_json' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    /**
     * Lấy snapshot mới nhất theo loại báo cáo.
     */
    public function scopeLatestOfType(Builder $query, string $reportType): Builder
    {
        return $query->where('report_type', $reportType)
            ->orderByDesc('generated_at')
            ->orderByDesc('id');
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
