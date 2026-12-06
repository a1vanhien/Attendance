<?php

namespace App\Models;

use App\Support\EncryptedAttribute;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /**
     * @use HasFactory<UserFactory>
    */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
    */
    protected $fillable = [
        'name',
        'email',
        'password',
        'organization_id',
        'avatar_path',
        'is_platform_admin',
        'must_change_password',
        'phone',
        'locked_until',
        'failed_login_count',
        'password_changed_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
    */
    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
    */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
            'mfa_enabled_at' => 'datetime',
            'mfa_reset_at' => 'datetime',
            'locked_until' => 'datetime',
            'password_changed_at' => 'datetime',
            'failed_login_count' => 'integer',
            // GĐ8 — mã hóa cột nhạy cảm (số điện thoại).
            'phone' => EncryptedAttribute::class,
        ];
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function member()
    {
        return $this->hasOne(OrganizationMember::class);
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id')
            ->withPivot(['granted_at', 'granted_by'])
            ->withTimestamps();
    }

    /**
     * Vai trò của tài khoản — mỗi tài khoản có **đúng 1** vai trò.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<Role, $this>
    */
    public function role()
    {
        return $this->hasOne(Role::class, 'user_roles', 'user_id', 'role_id');
    }

    /**
     * Tất cả tên permission mà người dùng có (lấy từ vai trò).
     *
     * @return array<int, string>
    */
    public function permissionNames(): array
    {
        return $this->roles()
            ->with('permissions')
            ->get()
            ->pluck('permissions')
            ->flatten()
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }

    public function hasRole(string $slug): bool
    {
        return $this->roles()->where('slug', $slug)->exists();
    }

    /**
     * Tài khoản này có phải chủ tổ chức không?
    */
    public function isOrganizationOwner(): bool
    {
        return $this->roles()->where('is_owner', true)->exists()
            || $this->roles()->where('slug', 'org-owner')->exists();
    }

    /**
     * Super Admin nền tảng bypass mọi kiểm tra quyền.
    */
    public function isPlatformAdmin(): bool
    {
        return (bool) $this->is_platform_admin;
    }

    /**
     * Tài khoản đang bị khoá tạm thời do quá số lần đăng nhập sai.
    */
    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /**
     * Số phút còn lại của khoá (0 nếu không bị khoá).
    */
    public function lockRemainingMinutes(): int
    {
        if (! $this->isLocked()) {
            return 0;
        }

        return max(1, (int) now()->diffInMinutes($this->locked_until));
    }

    /**
     * Nhãn vai trò hiển thị cho tài khoản (dùng ở header).
     *
     * Trả về tên vai trò của tài khoản — ví dụ "Chủ tổ chức", "Trưởng khoa",
     * "Giảng viên"… — thay vì nhãn chung chung "Thành viên" khiến chủ tổ
     * chức tưởng bị cấp quyền sai.
    */
    public function roleLabel(): string
    {
        if ($this->is_platform_admin) {
            return 'Super Admin';
        }

        $role = $this->role ?? $this->roles()->orderByDesc('roles.hierarchy_level')->first();

        if ($role !== null && $role->name !== null && $role->name !== '') {
            return $role->name;
        }

        return 'Thành viên';
    }
}
