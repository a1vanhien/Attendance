<?php

namespace App\Models\Scopes;

use App\Services\Tenant\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope cô lập dữ liệu theo tổ chức.
 *
 * Mọi truy vấn tới model thuộc tenant đều tự động bị giới hạn trong tổ chức
 * hiện tại. Khi không có ngữ cảnh tổ chức (ví dụ job nền tảng, seeder),
 * truy vấn sẽ KHÔNG tự động thêm điều kiện nào — cần gọi rõ ràng
 * ->forOrganization() hoặc ->acrossOrganizations() để truy cập có chủ đích.
 */
class OrganizationScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $organizationId = app(TenantContext::class)->id();

        if ($organizationId === null) {
            return;
        }

        $builder->where(
            $model->qualifyColumn('organization_id'),
            $organizationId
        );
    }
}
