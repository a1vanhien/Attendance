<?php

namespace App\Services\Organization;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Services\Rbac\RoleScopeResolver;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Ràng buộc quản lý thành viên theo mô hình 5 tầng vai trò.
 *
 * Mô hình của hệ thống:
 *
 * Super Admin        → quản lý thuê bao & duyệt tổ chức
 * Chủ tổ chức        → duy nhất quản lý TÀI KHOẢN QUẢN TRỊ + toàn trường
 * Quản trị viên      → quản lý TOÀN TRƯỜNG (giảng viên, sinh viên, các khoa)
 * Giảng viên         → quản lý HỌC SINH / SINH VIÊN của lớp mình phụ trách
 *
 * LƯU Ý: vai trò "Trưởng khoa / Trưởng đơn vị" đã được gộp vào "Giảng viên"
 * (xem `PermissionCatalog::ORGANIZATION_ROLES`) → mô hình còn 4 tầng.
 *
 * Vì vậy quyền quản lý được tách theo *nhóm người* của vai trò
 * (`roles.member_kind` — `teacher` / `student` / `staff`) chứ không theo
 * hành động chung:
 *
 * organization.members.manage  → quản lý được TẤT CẢ (chủ tổ chức, quản trị viên)
 * organization.teachers.manage → quản lý giáo viên
 * organization.students.manage → quản lý học sinh
 *
 * Ngoài ra, quyền quản lý TÀI KHOẢN QUẢN TRỊ (thêm/sửa/xoá tài khoản Quản
 * trị viên) là độc quyền của CHỦ TỔ CHỨC (`organization.accounts.manage`).
 *
 * Ràng buộc nằm ở tầng service (không chỉ ẩn nút trên UI) để mọi lời gọi
 * HTTP/Service khác đều bị chặn đúng.
*/
class MemberManagementService
{
    public function __construct(
        protected RoleScopeResolver $scopes,
    ) {}

    /**
     * Quyền cần có để quản lý một nhóm người.
    */
    public function requiredPermissionFor(string $kind): string
    {
        return match ($kind) {
            'teacher' => 'organization.teachers.manage',
            'student' => 'organization.students.manage',
            default => 'organization.members.manage',
        };
    }

    /**
     * Người thực hiện có quyền quản lý nhóm người này không?
    */
    public function canManageKind(User $actor, string $kind): bool
    {
        if ($actor->can('organization.members.manage')) {
            return true;
        }

        return $actor->can($this->requiredPermissionFor($kind));
    }

    /**
     * Người thực hiện có quyền quản lý loại thành viên này không?
     *
     * @param  string  $kind  Nhóm người (`teacher` / `student` / `staff`).
    */
    public function canManageType(User $actor, string $kind): bool
    {
        return $this->canManageKind($actor, $kind);
    }

    /**
     * Người thực hiện có quyền quản lý hồ sơ thành viên cụ thể không?
     *
     * Khi biết tổ chức, áp thêm ràng buộc PHẠM VI:
     * - Phạm vi `organization` (chủ tổ chức, quản trị viên) → quản lý được
     * mọi nhóm người, kể cả `staff` (quản trị viên / chủ tổ chức).
     * - Phạm vi `department` (trưởng khoa) → chỉ quản lý `teacher` và
     * `student`; KHÔNG quản lý được tài khoản quản trị / chủ tổ chức.
     * - Phạm vi `class` (giảng viên) → chỉ quản lý `student`.
    */
    public function canManage(User $actor, OrganizationMember $target, ?Organization $organization = null): bool
    {
        $kind = $target->kind();

        if (! $this->canManageKind($actor, $kind)) {
            return false;
        }

        // Nhóm `staff` (chủ tổ chức / quản trị viên) chỉ cấp phạm vi
        // `organization` mới quản lý được — trưởng khoa / giảng viên không
        // chạm được vào tài khoản quản trị.
        if ($kind === 'staff' && $organization !== null
            && ! $this->scopes->isOrganizationScope($actor, $organization)) {
            return false;
        }

        return true;
    }

    /**
     * Bảo đảm người thực hiện được phép quản lý hồ sơ thành viên này.
     *
     * @throws HttpException 403 khi không đủ quyền
    */
    public function assertCanManage(
        User $actor,
        OrganizationMember $target,
        string $action = 'quản lý',
        ?Organization $organization = null,
    ): void {
        if ($this->canManage($actor, $target, $organization)) {
            return;
        }

        abort(403, 'Bạn không có quyền '.$action.' thành viên này.');
    }

    /**
     * Bảo đảm người thực hiện được phép quản lý nhóm người này.
     *
     * @throws HttpException 403 khi không đủ quyền
    */
    public function assertCanManageType(User $actor, string $kind, string $action = 'quản lý'): void
    {
        if ($this->canManageKind($actor, $kind)) {
            return;
        }

        abort(403, 'Bạn không có quyền '.$action.' nhóm thành viên này.');
    }

    /* -------------------------------------------------------------------
     | Tài khoản quản trị (Quản trị viên)
     | -------------------------------------------------------------------*/

    /**
     * Người thực hiện có quyền quản lý tài khoản Quản trị viên không?
     *
     * Chỉ CHỦ TỔ CHỨC được phép (qua `organization.accounts.manage`).
     * Quản trị viên (`org-admin`) quản lý toàn trường nhưng KHÔNG quản lý
     * được tài khoản quản trị — tài khoản quản trị chỉ do chủ tổ chức cấp.
    */
    public function canManageAccounts(User $actor): bool
    {
        return $actor->can('organization.accounts.manage');
    }

    /**
     * Người thực hiện có quyền quản lý tài khoản quản trị này không?
    */
    public function canManageAccount(User $actor, User $target): bool
    {
        if (! $this->canManageAccounts($actor)) {
            return false;
        }

        // Không tự quản lý chính mình (chủ tổ chức).
        if ((int) $actor->getKey() === (int) $target->getKey()) {
            return false;
        }

        // Không quản lý tài khoản chủ tổ chức — mỗi tổ chức chỉ có 1 chủ tổ chức.
        if ($target->roles()->where('roles.is_owner', true)->exists()) {
            return false;
        }

        return true;
    }

    /**
     * Bảo đảm người thực hiện được phép quản lý tài khoản quản trị này.
     *
     * @throws HttpException 403 khi không đủ quyền
    */
    public function assertCanManageAccount(User $actor, User $target, string $action = 'quản lý'): void
    {
        if ($this->canManageAccount($actor, $target)) {
            return;
        }

        abort(403, 'Bạn không có quyền '.$action.' tài khoản này.');
    }
}
