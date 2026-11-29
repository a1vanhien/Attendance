<?php

namespace App\Services\Rbac;

use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Support\Collection;

/**
 * Xác định PHẠM VI DỮ LIỆU của người dùng dựa trên vai trò đang gán.
 *
 * Permission trả lời "được làm gì"; scope trả lời "được làm với dữ liệu nào".
 * Trước đây phạm vi được suy ra từ SLUG của vai trò (VD: `dept-head`), nên
 * tổ chức không tạo được vai trò tùy chỉnh (VD: "Trưởng khoa") có phạm vi
 * đúng nghĩa. Nay phạm vi nằm trong chính vai trò (`roles.scope_level`).
 *
 * Thứ tự ưu tiên (rộng → hẹp):
 *
 *   organization  → toàn bộ tổ chức
 *   department    → đơn vị của thành viên + các đơn vị con
 *   class         → các lớp được phân công phụ trách
 *   self          → chỉ bản thân
 */
class RoleScopeResolver
{
    /**
     * Mức phạm vi, theo thứ tự ưu tiên (số lớn = rộng hơn).
     *
     * @var array<string, int>
     */
    public const LEVELS = [
        'organization' => 4,
        'department' => 3,
        'class' => 2,
        'self' => 1,
    ];

    /**
     * Phạm vi dữ liệu của người dùng — mức RỘNG NHẤT trong các vai trò đang có.
     *
     * @param  Organization|null  $organization  Tổ chức đang đăng nhập. Khi
     *                                          null, chỉ tính role toàn cục.
     */
    public function scopeLevel(User $user, ?Organization $organization = null): string
    {
        $levels = $this->roleScopes($user, $organization);

        if ($levels->isEmpty()) {
            return 'self';
        }

        return $levels->sortByDesc(fn (string $level): int => self::LEVELS[$level] ?? 0)
            ->first();
    }

    /**
     * Tất cả mức phạm vi của các vai trò người dùng đang có.
     *
     * @return Collection<int, string>
     */
    public function roleScopes(User $user, ?Organization $organization = null): Collection
    {
        return $this->rolesOf($user, $organization)
            ->map(function (Role $role): string {
                // Vai trò chưa được đặt phạm vi tường minh → suy ra từ catalog
                // (vai trò hệ thống) hoặc mặc định hẹp nhất.
                return $role->scope_level
                    ?? PermissionCatalog::roleScopeFor($role->slug);
            })
            ->filter(fn (string $level): bool => Role::isValidScopeLevel($level))
            ->unique()
            ->values();
    }

    /**
     * Người dùng có phạm vi `organization` không?
     */
    public function isOrganizationScope(User $user, ?Organization $organization = null): bool
    {
        return $this->scopeLevel($user, $organization) === 'organization';
    }

    /**
     * Người dùng có phạm vi `department` (đơn vị của mình + đơn vị con) không?
     */
    public function isDepartmentScope(User $user, ?Organization $organization = null): bool
    {
        return $this->scopeLevel($user, $organization) === 'department';
    }

    /**
     * Các mức phạm vi mà người đang đăng nhập được phép đặt cho vai trò mới.
     *
     * Người có phạm vi `organization` được đặt mọi mức; người có phạm vi
     * `department` chỉ được đặt tối đa `department`; `class` → `class`/`self`;
     * `self` → chỉ `self`.
     *
     * @return array<int, string>
     */
    public function assignableLevels(User $user, ?Organization $organization = null): array
    {
        $current = $this->scopeLevel($user, $organization);

        return array_values(array_filter(
            array_keys(self::LEVELS),
            fn (string $level): bool => (self::LEVELS[$level] ?? 0) <= (self::LEVELS[$current] ?? 0)
        ));
    }

    /**
     * Truy vấn các vai trò người dùng đang có, thuộc đúng tổ chức hiện tại
     * (hoặc vai trò toàn cục `organization_id IS NULL`).
     *
     * Vai trò đến từ HAI nguồn:
     *  - `user_roles`               → tài khoản quản trị (tab "Tài khoản quản trị")
     *  - `organization_member_roles` → hồ sơ thành viên (giảng viên, sinh viên…)
     *
     * @return Collection<int, Role>
     */
    protected function rolesOf(User $user, ?Organization $organization = null): Collection
    {
        $query = Role::query()->withoutGlobalScopes();

        if ($organization !== null) {
            $organizationId = (int) $organization->getKey();

            $query->where(function ($inner) use ($organizationId): void {
                $inner->where('organization_id', $organizationId)
                    ->orWhereNull('organization_id');
            });
        } else {
            $query->whereNull('organization_id');
        }

        $memberId = $user->member?->getKey();

        return $query->where(function ($inner) use ($user, $memberId): void {
            $inner->whereHas('users', fn ($relation) => $relation->where('users.id', $user->getKey()));

            if ($memberId !== null) {
                $inner->orWhereHas('members', fn ($relation) => $relation->where('organization_members.id', $memberId));
            }
        })->get();
    }
}
