<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Tenant\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Các permission mà Super Admin nền tảng được bypass.
     *
     * Ngoại lệ: dữ liệu sinh trắc học — Super Admin KHÔNG được đọc
     * (docs/authorization.md, mục 7).
     */
    protected const PLATFORM_BYPASS_EXCEPT = [
        'biometric.data.export',
        'biometric.face.view-logs',
    ];

    public function boot(): void
    {
        Gate::before(function (User $user, string $ability) {
            if (! $user->is_platform_admin) {
                return null;
            }

            if (in_array($ability, self::PLATFORM_BYPASS_EXCEPT, true)) {
                return null;
            }

            return true;
        });

        Gate::before(function (User $user, string $ability) {
            if ($user->is_platform_admin) {
                return null;
            }

            $organizationId = $this->resolveOrganizationId($user);

            if ($organizationId === null) {
                return null;
            }

            // Role thuộc đúng tổ chức hiện tại mới được tính.
            $hasPermission = $user->roles()
                ->where(function ($query) use ($organizationId) {
                    $query->where('organization_id', $organizationId)
                        ->orWhereNull('organization_id');
                })
                ->whereHas('permissions', function ($query) use ($ability) {
                    $query->where('name', $ability);
                })
                ->exists();

            if ($hasPermission) {
                return true;
            }

            // Thành viên tổ chức được gán vai trò qua hồ sơ thành viên
            // (`organization_member_roles`). Vì vậy quyền của họ được
            // tra cứu thêm từ vai trò gắn với hồ sơ.
            if ($this->memberHasPermission($user, $organizationId, $ability)) {
                return true;
            }

            return null;
        });
    }

    /**
     * Người dùng có quyền nhờ vai trò được gán cho hồ sơ thành viên không.
     */
    protected function memberHasPermission(User $user, int $organizationId, string $ability): bool
    {
        $member = $user->member;

        if ($member === null) {
            return false;
        }

        if ((int) $member->organization_id !== $organizationId) {
            return false;
        }

        // Thành viên đã bị vô hiệu hoá / rời tổ chức thì mất toàn bộ quyền
        // được cấp qua hồ sơ thành viên.
        if ($member->status !== 'active') {
            return false;
        }

        return $member->roles()
            ->where(function ($query) use ($organizationId) {
                $query->where('organization_id', $organizationId)
                    ->orWhereNull('organization_id');
            })
            ->whereHas('permissions', function ($query) use ($ability) {
                $query->where('name', $ability);
            })
            ->exists();
    }

    /**
     * Lấy id tổ chức hiện tại: ưu tiên ngữ cảnh request, fallback về tổ chức
     * gắn với tài khoản người dùng.
     */
    protected function resolveOrganizationId(User $user): ?int
    {
        $contextId = app(TenantContext::class)->id();

        if ($contextId !== null) {
            return $contextId;
        }

        return $user->organization_id !== null ? (int) $user->organization_id : null;
    }
}
