<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cấu hình tổ chức theo dạng EAV (Entity-Attribute-Value).
 *
 * GĐ9 (C-06) — Thay thế 2 cột JSON blob (`organizations.settings_json`,
 * `organization_profiles.settings_json`) bằng một bảng chuẩn hoá có
 * unique constraint `(organization_id, key)` → truy vấn/index được.
 *
 * Dùng `BaseModel` (không soft delete) vì bảng không có cột `deleted_at`;
 * tenant isolation vẫn được áp dụng thủ công qua `BelongsToOrganization`.
 */
class OrganizationSetting extends BaseTenantModelNoSoftDelete
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'key',
        'value',
        'type',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Giá trị đã được ép kiểu theo cột `type`.
     *
     * Cột `value` lưu dạng chuỗi (chuẩn hoá 1NF: mọi giá trị đều là
     * scalar). Cột `type` cho biết cách diễn giải lại giá trị đó.
     */
    public function typedValue(): mixed
    {
        $value = $this->value;

        return match ($this->type) {
            'bool', 'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'int', 'integer' => (int) $value,
            'float', 'double', 'decimal' => (float) $value,
            'json', 'array' => json_decode((string) $value, true),
            default => $value,
        };
    }
}
