<?php

namespace App\Models;

use App\Models\Concerns\HasOrganizationQueries;
use App\Support\EncryptedAttribute;
use App\Support\Vertical\OrganizationVertical;
use App\Support\Vertical\VerticalProfile;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Tổ chức khách hàng (tenant).
 *
 * Đây là model NỀN TẢNG — không mang global scope của tenant, vì bảng
 * `organizations` chính là nơi định nghĩa ranh giới tenant.
*/
class Organization extends BaseModel
{
    use HasFactory;
    use HasOrganizationQueries;
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Loại tổ chức "trường học" — vertical giáo dục.
     *
     * Gồm cả trường phổ thông, cao đẳng và đại học: cả ba đều có cùng
     * mô hình nghiệp vụ (quản trị → giáo viên → học sinh) nên dùng chung
     * một nhóm nhãn.
    */
    public const TYPE_SCHOOL = 'school';

    public const TYPE_UNIVERSITY = 'university';

    public const TYPE_COLLEGE = 'college';

    /**
     * Loại tổ chức chung — doanh nghiệp, trung tâm đào tạo, hiệp hội…
     *
     * Mô hình nghiệp vụ khác trường học: quản trị → quản lý/nhân sự →
     * nhân viên; không có Lớp học / Khóa học.
    */
    public const TYPE_COMPANY = 'company';

    public const TYPE_TRAINING_CENTER = 'training_center';

    public const TYPE_OTHER = 'other';

    /**
     * Các loại tổ chức thuộc nhóm trường học.
     *
     * @return array<int, string>
    */
    public static function schoolTypes(): array
    {
        return [self::TYPE_SCHOOL, self::TYPE_UNIVERSITY, self::TYPE_COLLEGE];
    }

    protected $fillable = [
        'name',
        'slug',
        'type',
        'status',
        'owner_user_id',
        'contact_email',
        'contact_phone',
        'address',
        'tax_code',
        'timezone',
        'locale',
        'custom_domain',
        'max_login_sessions',
        'max_failed_logins',
        'lockout_minutes',
    ];

    protected function casts(): array
    {
        return [
            // GĐ8 — mã hóa cột nhạy cảm (mã số thuế).
            'tax_code' => EncryptedAttribute::class,
            'approved_at' => 'datetime',
            'activated_at' => 'datetime',
        ];
    }

    protected function name(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): string => $value ?? '',
        );
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /**
     * Cấu hình tổ chức dạng EAV.
     *
     * GĐ9 (C-06): 2 cột JSON blob (`organizations.settings_json` và
     * `organization_profiles.settings_json`) đã bị xoá, thay bằng bảng
     * `organization_settings` với unique constraint `(organization_id, key)`.
     *
     * @return HasMany<OrganizationSetting, $this>
     */
    public function settings(): HasMany
    {
        return $this->hasMany(OrganizationSetting::class);
    }

    /**
     * Đọc MỘT cấu hình của tổ chức.
     *
     * @param  mixed  $default  Giá trị trả về khi không có cấu hình này.
     */
    public function setting(string $key, mixed $default = null): mixed
    {
        $row = $this->settings()
            ->where('key', $key)
            ->first();

        if ($row === null) {
            return $default;
        }

        return $row->typedValue();
    }

    /**
     * Toàn bộ cấu hình của tổ chức, dạng mảng `key => value`.
     *
     * @return array<string, mixed>
     */
    public function settingsMap(): array
    {
        return $this->settings()
            ->get()
            ->mapWithKeys(fn (OrganizationSetting $setting): array => [$setting->key => $setting->typedValue()])
            ->all();
    }

    /**
     * Alias tương thích ngược — đọc cấu hình tổ chức dạng mảng.
     *
     * GĐ9 (C-06): trước đây đây là cột JSON thật; nay là accessor đọc từ bảng
     * EAV `organization_settings`.
     *
     * @return array<string, mixed>
     */
    public function getSettingsJsonAttribute(): array
    {
        return $this->settingsMap();
    }

    /**
     * Alias tương thích ngược — ghi cấu hình tổ chức dạng mảng.
     *
     * @param  array<string, mixed>|null  $value
     */
    public function setSettingsJsonAttribute(mixed $value): void
    {
        $settings = is_array($value) ? $value : [];

        foreach ($settings as $key => $item) {
            [$normalized, $type] = $this->normalizeSettingValue($item);

            $this->settings()->updateOrCreate(
                ['key' => $key],
                ['value' => $normalized, 'type' => $type],
            );
        }

        $this->unsetRelation('settings');
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    protected function normalizeSettingValue(mixed $value): array
    {
        if ($value === null) {
            return [null, 'string'];
        }

        if (is_bool($value)) {
            return [$value ? '1' : '0', 'bool'];
        }

        if (is_int($value)) {
            return [(string) $value, 'int'];
        }

        if (is_float($value)) {
            return [(string) $value, 'float'];
        }

        if (is_array($value)) {
            return [(string) json_encode($value, JSON_UNESCAPED_UNICODE), 'json'];
        }

        return [(string) $value, 'string'];
    }

    /**
     * Các gói dịch vụ mà tổ chức đang đăng ký.
     *
     * @return HasMany<Subscription, $this>
    */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Thành viên thuộc tổ chức.
     *
     * @return HasMany<OrganizationMember, $this>
    */
    public function members(): HasMany
    {
        return $this->hasMany(OrganizationMember::class);
    }

    /**
     * Hồ sơ mở rộng của tổ chức (settings, logo, liên hệ).
     *
     * @return HasOne<OrganizationProfile, $this>
    */
    public function profile(): HasOne
    {
        return $this->hasOne(OrganizationProfile::class);
    }

    /**
     * Hóa đơn của tổ chức.
     *
     * @return HasMany<Invoice, $this>
    */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function activeSubscription(): ?Subscription
    {
        $subscription = $this->subscriptions()
            ->where('status', 'active')
            ->whereDate('ends_at', '>=', now()->toDateString())
            ->orderByDesc('ends_at')
            ->first();

        return $subscription instanceof Subscription ? $subscription : null;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /**
     * Danh sách loại tổ chức được hỗ trợ.
     *
     * @return array<int, string>
    */
    public static function types(): array
    {
        return [
            self::TYPE_SCHOOL,
            self::TYPE_UNIVERSITY,
            self::TYPE_COLLEGE,
            self::TYPE_TRAINING_CENTER,
            self::TYPE_COMPANY,
            self::TYPE_OTHER,
        ];
    }

    /**
     * Loại tổ chức được mở cho đăng ký công khai.
     *
     * Hệ thống mở 3 lựa chọn cho người đăng ký:
     * - Tổ chức chung (doanh nghiệp / trung tâm đào tạo / tổ chức phi lợi nhuận)
     * - Trường Đại học (bao gồm cả cao đẳng)
     * - Trường phổ thông
     *
     * @return array<int, string>
    */
    public static function publicRegistrationTypes(): array
    {
        return OrganizationVertical::registrationTypes();
    }

    /**
     * Hồ sơ vertical (nhóm nghiệp vụ) của tổ chức này.
    */
    public function vertical(): VerticalProfile
    {
        return OrganizationVertical::for($this);
    }

    /**
     * Tổ chức này có phải là trường học không?
     *
     * Trường học dùng mô hình 3 tầng: quản trị → giáo viên → học sinh.
    */
    public function isSchool(): bool
    {
        return in_array($this->type, self::schoolTypes(), true);
    }

    /**
     * Tổ chức này có thuộc nhóm giáo dục (trường học) không?
    */
    public function isEducation(): bool
    {
        return $this->isSchool();
    }

    /**
     * Cấu hình mặc định cho một tổ chức trường học mới.
     *
     * @return array<string, mixed>
    */
    public static function defaultSchoolSettings(): array
    {
        return OrganizationVertical::defaultSettings(self::TYPE_SCHOOL);
    }

    /**
     * Cấu hình mặc định theo loại tổ chức.
     *
     * @return array<string, mixed>
    */
    public static function defaultSettingsFor(?string $type): array
    {
        return OrganizationVertical::defaultSettings($type);
    }

    /**
     * Danh sách trạng thái tổ chức.
     *
     * @return array<int, string>
    */
    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING,
            self::STATUS_ACTIVE,
            self::STATUS_SUSPENDED,
            self::STATUS_EXPIRED,
            self::STATUS_CANCELLED,
        ];
    }

    /**
     * Nhãn tiếng Việt của loại tổ chức.
    */
    public static function typeLabel(?string $type): string
    {
        return OrganizationVertical::labelFor($type);
    }

    /**
     * Nhãn tiếng Việt của trạng thái.
    */
    public static function statusLabel(?string $status): string
    {
        return match ($status) {
            self::STATUS_PENDING => 'Chờ duyệt',
            self::STATUS_ACTIVE => 'Đang hoạt động',
            self::STATUS_SUSPENDED => 'Tạm khóa',
            self::STATUS_EXPIRED => 'Hết hạn',
            self::STATUS_CANCELLED => 'Đã hủy',
            default => '—',
        };
    }

    /**
     * Tạo slug duy nhất từ tên tổ chức.
    */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'org';
        }

        $slug = $base;
        $suffix = 1;

        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $suffix++;
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
