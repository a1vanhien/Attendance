<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Trait cung cấp helper truy vấn theo tổ chức cho các model thuộc phạm vi
 * nền tảng (Role, Subscription, Invoice, ActivityLog...).
 *
 * KHÁC với `BelongsToOrganization`: model dùng trait này KHÔNG tự động áp
 * dụng global scope — việc cô lập tenant cho các bảng này do lớp trên
 * (middleware / policy) đảm bảo, còn truy vấn nền tảng gọi tường minh
 * `->acrossOrganizations()`.
 */
trait HasOrganizationQueries
{
    /**
     * Ép buộc truy vấn vào một tổ chức cụ thể.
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
