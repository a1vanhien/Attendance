<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Lớp cơ sở cho toàn bộ model thuộc phạm vi tổ chức (multi-tenant).
 *
 * Bắt buộc:
 *  - cột `organization_id` trong bảng.
 *  - index bắt đầu bằng `organization_id`.
 *
 * Dùng cho: organization_profiles, departments, organization_members, classes,
 * courses, attendance_*, face_templates, adjustment_requests, notifications...
 */
abstract class BaseTenantModel extends BaseModel
{
    use BelongsToOrganization;
    use SoftDeletes;

    /**
     * Global scope cô lập tenant.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new OrganizationScope);
    }
}
