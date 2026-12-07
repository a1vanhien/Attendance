<?php

namespace App\Models;

use App\Models\Concerns\HasOrganizationQueries;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Vai trò (role). NULL organization_id = role nền tảng.
*/
class Role extends BaseModel
{
    use HasFactory;
    use HasOrganizationQueries;

    protected $fillable = [
        'organization_id',
        'name',
        'slug',
        'description',
        'is_system',
        'hierarchy_level',
        'scope_level',
        'member_kind',
        'is_owner',
        'based_on_slug',
        'permissions_modified_at',
        'permissions_modified_by',
    ];

    /**
     * Phạm vi dữ liệu của vai trò.
     *
     * - `organization` : toàn bộ tổ chức
     * - `department`   : đơn vị của thành viên + các đơn vị con
     * - `class`        : các lớp được phân công phụ trách
     * - `self`         : chỉ bản thân
     *
     * @var array<int, string>
    */
    public const SCOPE_LEVELS = ['organization', 'department', 'class', 'self'];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'is_owner' => 'boolean',
            'permissions_modified_at' => 'datetime',
        ];
    }

    /**
     * Nhóm người của vai trò.
     *
     * - `student` : sinh viên / học sinh
     * - `teacher` : giảng viên / giáo viên / trưởng đơn vị
     * - `staff`   : nhân sự văn phòng, chủ tổ chức
    */
    public const KINDS = ['student', 'teacher', 'staff'];

    /**
     * Nhãn tiếng Việt của các nhóm người.
     *
     * @var array<string, string>
    */
    public const KIND_LABELS = [
        'student' => 'Sinh viên',
        'teacher' => 'Giảng viên',
        'staff' => 'Nhân sự',
    ];

    /**
     * Tiền tố mã thành viên theo nhóm người.
     *
     * @var array<string, string>
    */
    public const CODE_PREFIXES = [
        'student' => 'SV',
        'teacher' => 'GV',
        'staff' => 'NV',
    ];

    /**
     * Nhóm người của vai trò (fallback về `staff` nếu dữ liệu cũ chưa có).
    */
    public function kind(): string
    {
        $kind = $this->member_kind
            ?: \App\Support\PermissionCatalog::roleKindFor($this->slug);

        return in_array($kind, self::KINDS, true) ? $kind : 'staff';
    }

    /**
     * Vai trò này dành cho sinh viên?
    */
    public function isStudentKind(): bool
    {
        return $this->kind() === 'student';
    }

    /**
     * Vai trò này dành cho giảng viên (gồm cả trưởng đơn vị)?
    */
    public function isTeacherKind(): bool
    {
        return $this->kind() === 'teacher';
    }

    /**
     * Tiền tố mã thành viên (`GV`, `SV`, `NV`).
    */
    public function codePrefix(): string
    {
        return self::CODE_PREFIXES[$this->kind()] ?? 'NV';
    }

    /**
     * Nhãn hiển thị của nhóm người.
    */
    public function kindLabel(): string
    {
        return self::KIND_LABELS[$this->kind()] ?? 'Nhân sự';
    }

    /**
     * Vai trò này là chủ tổ chức không?
    */
    public function isOwner(): bool
    {
        if ($this->is_owner) {
            return true;
        }

        return \App\Support\PermissionCatalog::isOwnerSlug($this->slug);
    }

    /**
     * Vai trò này có phạm vi dữ liệu hợp lệ không?
    */
    public static function isValidScopeLevel(?string $scope): bool
    {
        return $scope !== null && in_array($scope, self::SCOPE_LEVELS, true);
    }

    /**
     * Nhãn tiếng Việt của các mức phạm vi dữ liệu.
     *
     * @var array<string, string>
    */
    public const SCOPE_LABELS = [
        'organization' => 'Toàn tổ chức',
        'department' => 'Trong đơn vị của tôi',
        'class' => 'Lớp tôi phụ trách',
        'self' => 'Bản thân',
    ];

    /**
     * Nhãn hiển thị của một mức phạm vi.
    */
    public static function scopeLabel(?string $scope): string
    {
        return self::SCOPE_LABELS[$scope ?? ''] ?? ($scope ?? '—');
    }

    /**
     * Phạm vi dữ liệu THỰC TẾ của vai trò.
     *
     * Vai trò chưa được đặt `scope_level` tường minh → suy ra từ catalog
     * (vai trò hệ thống) hoặc mặc định hẹp nhất.
    */
    public function effectiveScopeLevel(): string
    {
        if (Role::isValidScopeLevel($this->scope_level)) {
            return $this->scope_level;
        }

        return \App\Support\PermissionCatalog::roleScopeFor($this->slug);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permission', 'role_id', 'permission_id');
    }

    /**
     * Tài khoản quản trị được gán trực tiếp vai trò này (`user_roles`).
    */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_roles', 'role_id', 'user_id')
            ->withPivot(['granted_at', 'granted_by'])
            ->withTimestamps();
    }

    /**
     * Hồ sơ thành viên được gán vai trò này.
     *
     * GĐ9 (C-02): bảng pivot `organization_member_roles` đã bị xoá vì trùng
     * lặp — mỗi thành viên có đúng 1 vai trò, lưu tại `organization_members.role_id`.
     * Vì vậy quan hệ giờ là hasMany (1 role → nhiều member).
     */
    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
