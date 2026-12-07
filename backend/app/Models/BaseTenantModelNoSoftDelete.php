<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Scopes\OrganizationScope;

/**
 * Lớp cơ sở cho các bảng thuộc phạm vi tổ chức **không có soft delete**.
 *
 * GĐ9 — bổ sung trong lúc chuẩn hóa 3NF: hai bảng mới
 * (`attendance_session_methods`, `organization_settings`) không có cột
 * `deleted_at` nên không thể kế thừa `BaseTenantModel` (vốn dùng SoftDeletes).
 *
 * Vẫn áp dụng global scope cô lập tenant giống `BaseTenantModel`.
 */
abstract class BaseTenantModelNoSoftDelete extends BaseModel
{
    use BelongsToOrganization;

    protected static function booted(): void
    {
        static::addGlobalScope(new OrganizationScope);
    }
}
