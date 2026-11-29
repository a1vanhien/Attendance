<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Phân công giáo viên phụ trách lớp.
 *
 * Bảng `teaching_assignments` là nguồn sự thật cho "giáo viên này phụ trách
 * lớp này" — dùng để:
 *
 *   - giới hạn phạm vi giáo viên duyệt yêu cầu điều chỉnh điểm danh;
 *   - xây dựng màn hình "Lớp của tôi";
 *   - hiển thị giáo viên phụ trách trong danh sách thành viên lớp.
 *
 * `class_members.role = 'lecturer'` vẫn được giữ để tương thích ngược,
 * nhưng hai bảng được đồng bộ khi gán/huỷ giáo viên khỏi lớp.
 *
 * Bảng này KHÔNG có cột `deleted_at` nên model không dùng SoftDeletes.
 */
class TeachingAssignment extends BaseModel
{
    use BelongsToOrganization;
    use HasFactory;

    protected $table = 'teaching_assignments';

    protected $fillable = [
        'organization_id',
        'class_id',
        'member_id',
        'starts_on',
        'ends_on',
    ];

    /**
     * Cô lập tenant.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new OrganizationScope);
    }

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function class(): BelongsTo
    {
        return $this->belongsTo(ClassRoom::class, 'class_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(OrganizationMember::class, 'member_id');
    }

    /**
     * Phân công còn hiệu lực tại ngày $date không?
     */
    public function isActiveOn(?string $date = null): bool
    {
        $date = $date ?? now()->toDateString();

        if ($this->starts_on !== null && $this->starts_on->toDateString() > $date) {
            return false;
        }

        if ($this->ends_on !== null && $this->ends_on->toDateString() < $date) {
            return false;
        }

        return true;
    }
}
