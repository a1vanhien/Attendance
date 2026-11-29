<?php

namespace App\Models;

use App\Support\Vertical\OrganizationVertical;
use App\Support\Vertical\VerticalProfile;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Khóa học / môn học.
 */
class Course extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'department_id',
        'code',
        'name',
        'description',
        'credit_hours',
        'type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'credit_hours' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Các loại khóa học được hỗ trợ.
     *
     * @return array<int, string>
     */
    public static function types(?VerticalProfile $vertical = null): array
    {
        $vertical ??= OrganizationVertical::university();

        return array_keys($vertical->courseTypes());
    }

    /**
     * Nhãn tiếng Việt của loại khóa học.
     *
     * Nhãn đổi theo vertical: "Môn học" (trường phổ thông),
     * "Học phần" (đại học). Tổ chức chung không có module khóa học.
     */
    public static function typeLabel(?string $type, ?VerticalProfile $vertical = null): string
    {
        if ($vertical !== null) {
            return $vertical->courseTypes()[$type] ?? '—';
        }

        return match ($type) {
            'subject' => 'Môn học',
            'course' => 'Khoá học',
            'program' => 'Chương trình đào tạo',
            default => '—',
        };
    }
}
