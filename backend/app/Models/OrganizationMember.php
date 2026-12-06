<?php

namespace App\Models;

use App\Support\EncryptedAttribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Thành viên của tổ chức: sinh viên, giảng viên, nhân sự.
 *
 * Mỗi hồ sơ thành viên có **đúng 1 vai trò** — "loại thành viên" đã được gộp
 * vào vai trò (xem `Role::member_kind`).
*/
class OrganizationMember extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'user_id',
        'role_id',
        'member_code',
        'full_name',
        'email',
        'phone',
        'department_id',
        'course_program_id',
        'status',
        'graduated_at',
        'joined_at',
        'dob',
        'gender',
        'avatar_path',
        'face_enrolled_at',
        'face_status',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'joined_at' => 'date',
            'dob' => 'date',
            'graduated_at' => 'date',
            'face_enrolled_at' => 'datetime',
            'metadata_json' => 'array',
            // GĐ8 — mã hóa cột nhạy cảm (số điện thoại).
            'phone' => EncryptedAttribute::class,
        ];
    }

    /**
     * Gán vai trò mặc định khi tạo hồ sơ thành viên mà chưa chỉ định.
     *
     * Quy tắc của hệ thống: **mỗi hồ sơ thành viên có đúng 1 vai trò**.
     * Nếu dữ liệu tạo ra không kèm `role_id` (VD: import cũ, dữ liệu seed),
     * ta gán vai trò `student` — nhóm người mặc định của hệ thống.
    */
    protected static function booted(): void
    {
        parent::booted();

        static::creating(function (self $member): void {
            if ($member->role_id !== null && $member->role_id !== 0) {
                return;
            }

            $member->role_id = static::defaultRoleId($member->organization_id);
        });
    }

    /**
     * Id của vai trò `student` thuộc tổ chức — tự tạo (đủ quyền) nếu chưa có.
    */
    protected static function defaultRoleId(mixed $organizationId): ?int
    {
        if ($organizationId === null) {
            return null;
        }

        $organizationId = (int) $organizationId;

        $role = Role::query()
            ->where('organization_id', $organizationId)
            ->where('slug', 'student')
            ->first();

        if ($role !== null) {
            return $role->getKey();
        }

        $definition = \App\Support\PermissionCatalog::ORGANIZATION_ROLES['student'];

        $role = Role::query()->create([
            'organization_id' => $organizationId,
            'name' => $definition['name'],
            'slug' => 'student',
            'description' => 'Vai trò mặc định của tổ chức',
            'is_system' => true,
            'hierarchy_level' => $definition['level'],
            'scope_level' => $definition['scope'],
            'member_kind' => $definition['kind'],
            'is_owner' => $definition['owner'],
        ]);

        // Gắn đủ quyền mặc định của vai trò `student`.
        $names = \App\Support\PermissionCatalog::expand($definition['permissions']);

        $role->permissions()->sync(
            Permission::query()->whereIn('name', $names)->pluck('id')->all()
        );

        return $role->getKey();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Khóa mà thành viên đang theo học.
    */
    public function courseProgram(): BelongsTo
    {
        return $this->belongsTo(CourseProgram::class, 'course_program_id');
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'organization_member_roles', 'member_id', 'role_id')
            ->withPivot(['granted_at', 'granted_by'])
            ->withTimestamps();
    }

    /**
     * Vai trò của thành viên — mỗi hồ sơ thành viên có **đúng 1** vai trò.
     *
     * @return BelongsTo<Role, $this>
    */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id', 'id');
    }

    /**
     * Nhóm người của thành viên (`student` / `teacher` / `staff`), lấy từ vai trò.
     */
    public function kind(): string
    {
        return $this->role?->kind() ?? 'staff';
    }

    /**
     * Các trạng thái mà thành viên vẫn được phép tương tác với hệ thống.
     *
     * `graduated` (đã tốt nghiệp) **vẫn hoạt động**: sinh viên tốt nghiệp vẫn xem
     * được lịch sử điểm danh, gửi yêu cầu điều chỉnh và check-in. Vì vậy ta không
     * lọc cứng `status = 'active'` mà dùng danh sách trạng thái hợp lệ.
     *
     * @return array<int, string>
     */
    public static function accessibleStatuses(): array
    {
        return ['active', 'graduated'];
    }

    /**
     * Tài khoản vẫn dùng được (chưa bị khoá / thu hồi).
     */
    public function isAccessible(): bool
    {
        return in_array((string) $this->status, self::accessibleStatuses(), true);
    }

    /**
     * Đã tốt nghiệp hay chưa.
     */
    public function isGraduated(): bool
    {
        return (string) $this->status === 'graduated';
    }

    /**
     * Các template khuôn mặt của thành viên.
     *
     * LƯU Ý: cột khoá ngoại thật trong bảng `face_templates` là `member_id`
     * (không phải `organization_member_id` như `hasMany` sẽ tự suy ra) — phải
     * chỉ định rõ tên cột.
    */
    public function faceTemplates()
    {
        return $this->hasMany(FaceTemplate::class, 'member_id');
    }

    /**
     * Các lớp học mà thành viên đang tham gia.
    */
    public function classes()
    {
        return $this->belongsToMany(ClassRoom::class, 'class_members', 'member_id', 'class_id')
            ->withPivot(['role', 'joined_at'])
            ->withTimestamps();
    }

    /**
     * Các lớp mà thành viên được phân công phụ trách (dành cho giáo viên).
     *
     * @return HasMany<TeachingAssignment, $this>
    */
    public function teachingAssignments()
    {
        return $this->hasMany(TeachingAssignment::class, 'member_id');
    }

    public function isStudent(): bool
    {
        return $this->role?->isStudentKind() === true;
    }

    /**
     * Thành viên này là giảng viên (hoặc trưởng đơn vị) không?
    */
    public function isTeacher(): bool
    {
        return $this->role?->isTeacherKind() === true;
    }

    /**
     * Nhãn hiển thị của vai trò của thành viên.
    */
    public function roleLabel(): string
    {
        return $this->role?->name ?? '—';
    }

    /**
     * Nhãn hiển thị của nhóm người (Sinh viên / Giảng viên / Nhân sự).
    */
    public function kindLabel(): string
    {
        return $this->role?->kindLabel() ?? Role::KIND_LABELS['staff'];
    }

    /**
     * Các trạng thái thành viên.
     *
     * @return array<int, string>
    */
    public static function statuses(): array
    {
        return ['active', 'suspended', 'graduated', 'resigned'];
    }

    /**
     * Nhãn tiếng Việt của trạng thái thành viên.
    */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            'invited' => 'Đã mời',
            'active' => 'Đang hoạt động',
            'suspended' => 'Tạm khoá',
            'graduated' => 'Đã tốt nghiệp',
            'resigned' => 'Đã rời',
            default => '—',
        };
    }
}
