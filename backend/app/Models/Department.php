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
     * Cấu trúc đơn vị chỉ có 2 loại: Khoa → Ngành.
     * Nhãn cấp 1 đổi theo vertical ("Khoa" ở đại học, "Khối" ở phổ thông,
     * "Phòng ban" ở tổ chức chung).
    */
    public static function typeLabel(?string $type, ?VerticalProfile $vertical = null): string
    {
        if ($vertical !== null) {
            return $vertical->departmentTypes()[$type] ?? '—';
        }

        return match ($type) {
            'faculty' => 'Khoa',
            'major' => 'Ngành',
            default => '—',
        };
    }

    /**
     * Loại đơn vị CHA hợp lệ của một loại đơn vị.
     *
     * Cấu trúc 2 tầng: Khoa → Ngành.
     * - `faculty` (Khoa)  → không có cha (đơn vị cấp cao nhất).
     * - `major` (Ngành)   → cha bắt buộc là 1 Khoa.
     *
     * Lớp học KHÔNG phải là đơn vị — nó thuộc 1 Ngành (xem `classes.department_id`).
     *
     * @return array<int, string> Danh sách loại được phép làm cha (rỗng = không có cha)
    */
    public static function allowedParentTypes(?string $type): array
    {
        return match ($type) {
            'faculty' => [],
            'major' => ['faculty'],
            default => [],
        };
    }

    /**
     * Loại đơn vị này có BẮT BUỘC phải có đơn vị cha không.
    */
    public static function requiresParent(?string $type): bool
    {
        return self::allowedParentTypes($type) !== [];
    }

    /**
     * Loại đơn vị này có BỊ CẤM có đơn vị cha không.
     *
     * `faculty` (Khoa) là cấp cao nhất — cha của nó là chính TRƯỜNG (tổ chức),
     * nên không được gán đơn vị cha trong cây đơn vị.
    */
    public static function forbidsParent(?string $type): bool
    {
        return $type === 'faculty';
    }
}
