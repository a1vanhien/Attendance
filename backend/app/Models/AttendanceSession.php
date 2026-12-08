<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Phiên điểm danh.
 *
 * ## GĐ9 — Chuẩn hóa 3NF (C-04)
 *
 * Cột `allowed_methods` (CSV) đã bị xoá khỏi bảng vì vi phạm 1NF
 * (multi-valued attribute trong 1 cột chuỗi). Dữ liệu được lưu ở bảng
 * junction `attendance_session_methods`.
 *
 * Accessor `allowed_methods` được giữ lại (trả về mảng) để **không phá vỡ**
 * code gọi cũ: `in_array('gps', $session->allowed_methods, true)`.
 */
class AttendanceSession extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'teaching_course_id',
        'session_code',
        'title',
        'session_date',
        'start_time',
        'end_time',
        'late_after_minutes',
        'require_face',
        'require_gps',
        'gps_radius_m',
        'gps_latitude',
        'gps_longitude',
        'status',
        'created_by',
        'closed_at',
        // TTL (giây) của mã QR động cho phiên này — giảng viên tuỳ chỉnh.
        'qr_ttl_seconds',
        // GĐ9 (C-04): cột CSV đã bị xoá — giữ trong `$fillable` để các luồng
        // cũ (`AttendanceSession::create(['allowed_methods' => [...]])`) không
        // bị lỗi mass-assignment. Setter chuyển giá trị vào bảng con
        // `attendance_session_methods` (xem hook `saved`).
        'allowed_methods',
    ];

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'start_time' => 'datetime',
            'end_time' => 'datetime',
            'closed_at' => 'datetime',
            'require_face' => 'boolean',
            'require_gps' => 'boolean',
            'gps_latitude' => 'decimal:7',
            'gps_longitude' => 'decimal:7',
            'qr_ttl_seconds' => 'integer',
        ];
    }

    /**
     * Danh sách phương thức đang chờ ghi vào bảng con
     * `attendance_session_methods` (GĐ9 — C-04).
     *
     * @var array<int, string>
     */
    protected array $pendingMethods = [];

    /**
     * Danh sách phương thức điểm danh được phép — đọc từ bảng con.
     *
     * GĐ9 (C-04): giá trị lưu ở `attendance_session_methods` (1 dòng = 1
     * phương thức) thay vì CSV trong 1 cột.
     */
    protected function allowedMethods(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                // Nếu quan hệ đã được eager-load thì dùng luôn, tránh N+1.
                if ($this->relationLoaded('sessionMethods')) {
                    return $this->sessionMethods
                        ->pluck('method')
                        ->map(fn ($method): string => (string) $method)
                        ->values()
                        ->all();
                }

                return $this->sessionMethods()
                    ->orderBy('method')
                    ->pluck('method')
                    ->map(fn ($method): string => (string) $method)
                    ->values()
                    ->all();
            },
            set: function ($value): void {
                // GĐ9 (C-04): giá trị được nhận vào RAM (chưa ghi DB) — bảng con
                // được ghi ở hook `saved` (xem `booted()`).
                $this->pendingMethods = is_array($value)
                    ? array_values(array_unique(array_map('strval', $value)))
                    : array_values(array_filter(array_map('trim', explode(',', (string) $value))));
            },
        );
    }

    /**
     * Gán danh sách phương thức — chuyển sang bảng con.
     *
     * GĐ9 (C-04): setter không còn ghi CSV; việc ghi bảng con do hook
     * `saved` trong `booted()` đảm nhiệm. Setter ở đây chỉ giữ dữ liệu trong
     * RAM để hook đọc lại.
     */
    public function setAllowedMethods(array|string|null $methods): static
    {
        $this->pendingMethods = is_array($methods)
            ? array_values(array_unique(array_map('strval', $methods)))
            : array_values(array_filter(array_map('trim', explode(',', (string) $methods))));

        return $this;
    }

    /**
     * Danh sách phương thức đang chờ ghi vào bảng con.
     *
     * @return array<int, string>
     */
    public function pendingMethods(): array
    {
        return $this->pendingMethods;
    }

    /**
     * Khóa học mở phiên điểm danh (giảng viên quản lý).
     */
    public function teachingCourse(): BelongsTo
    {
        return $this->belongsTo(TeachingCourse::class, 'teaching_course_id');
    }

    /**
     * Các phương thức điểm danh được phép cho phiên này.
     */
    public function sessionMethods(): HasMany
    {
        return $this->hasMany(AttendanceSessionMethod::class, 'attendance_session_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class, 'session_id');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * Thời điểm bắt đầu bị tính là muộn.
     */
    public function lateThreshold(): Carbon
    {
        return Carbon::instance($this->start_time)->copy()->addMinutes($this->late_after_minutes);
    }

    /**
     * Ghi danh sách phương thức xuống bảng con `attendance_session_methods`.
     *
     * GĐ9 (C-04): setter chỉ giữ giá trị trong RAM; việc ghi bảng con xảy ra
     * ở đây (sau khi phiên đã có `id`) để mọi luồng tạo phiên — kể cả
     * `AttendanceSession::create(['allowed_methods' => [...]])` — đều lưu đúng.
     *
     * `AttendanceSessionService` ghi bảng con trong cùng transaction nên
     * hook này không chạy cho các phiên do service tạo (service gọi
     * `saveQuietly` / tự quản lý), tránh ghi trùng.
     */
    protected static function booted(): void
    {
        parent::booted();

        static::saving(function (self $session): void {
            // GĐ9 (C-04): `allowed_methods` KHÔNG phải cột thật — nó là
            // multi-valued attribute đã tách sang bảng con. Phải gỡ khỏi
            // payload ghi DB, nếu không sẽ lỗi "no such column".
            unset($session->attributes['allowed_methods']);
        });

        static::saved(function (self $session): void {
            $methods = $session->pendingMethods();

            if ($methods === []) {
                return;
            }

            // Đã có bản ghi con khớp với yêu cầu → không ghi lại.
            $current = $session->sessionMethods()
                ->pluck('method')
                ->map(fn ($method): string => (string) $method)
                ->sort()
                ->values()
                ->all();

            $target = collect($methods)->unique()->sort()->values()->all();

            if ($current === $target) {
                return;
            }

            $session->sessionMethods()->delete();
            $session->sessionMethods()->createMany(
                collect($target)->map(fn (string $method): array => [
                    'organization_id' => $session->organization_id,
                    'method' => $method,
                ])->all()
            );

            $session->unsetRelation('sessionMethods');
        });
    }
}
