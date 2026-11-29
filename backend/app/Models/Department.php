<?php

namespace App\Models;

use App\Support\Vertical\OrganizationVertical;
use App\Support\Vertical\VerticalProfile;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Đơn vị tổ chức (phòng ban / khoa / bộ môn) — cây phân cấp vô hạn.
 */
class Department extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'parent_id',
        'code',
        'name',
        'type',
        'leader_member_id',
        'sort_order',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order');
    }

    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /**
     * Các loại đơn vị được hỗ trợ.
     *
     * @return array<int, string>
     */
    public static function types(?VerticalProfile $vertical = null): array
    {
        $vertical ??= OrganizationVertical::university();

        return array_keys($vertical->departmentTypes());
    }

    /**
     * Nhãn tiếng Việt của loại đơn vị.
     *
     * Nhãn đổi theo vertical: "Khối / Bộ môn" (trường phổ thông),
     * "Khoa / Viện" (đại học), "Phòng ban" (tổ chức chung).
     */
    public static function typeLabel(?string $type, ?VerticalProfile $vertical = null): string
    {
        if ($vertical !== null) {
            return $vertical->departmentTypes()[$type] ?? '—';
        }

        return match ($type) {
            'faculty' => 'Khoa / Viện',
            'department' => 'Phòng ban / Bộ môn',
            'division' => 'Ban / Chi nhánh',
            'team' => 'Nhóm / Đội',
            default => '—',
        };
    }
}
