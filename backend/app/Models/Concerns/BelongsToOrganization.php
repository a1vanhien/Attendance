<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Trait áp dụng cho mọi model thuộc phạm vi tổ chức.
 *
 * - Khai báo quan hệ belongsTo organizations.
 * - Cung cấp các helper truy vấn theo tổ chức.
 *
 * Lưu ý: model muốn được cô lập tự động phải kế thừa BaseTenantModel
 * (dùng HasOrganizationScope). Trait này chỉ cung cấp quan hệ + helper.
 */
trait BelongsToOrganization
{
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Ép buộc truy vấn vào một tổ chức cụ thể (bỏ qua global scope).
     */
    public function scopeForOrganization(Builder $query, int|Organization $organization): Builder
    {
        $id = $organization instanceof Organization ? $organization->getKey() : $organization;

        return $query->withoutGlobalScope(OrganizationScope::class)
            ->where($this->qualifyColumn('organization_id'), $id);
    }

    /**
     * Truy vấn không giới hạn tổ chức — chỉ dùng cho tác vụ nền tảng.
     */
    public function scopeAcrossOrganizations(Builder $query): Builder
    {
        return $query->withoutGlobalScope(OrganizationScope::class);
    }
}
