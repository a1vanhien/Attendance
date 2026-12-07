<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hồ sơ mở rộng của tổ chức.
 *
 * ## GĐ9 — Chuẩn hóa 3NF (C-06, C-07)
 *
 * - `logo_path` là nguồn duy nhất (cột trùng ở `organizations` đã bị xoá).
 * - `settings_json` đã bị xoá khỏi bảng: cấu hình tổ chức giờ nằm trong bảng
 *   EAV `organization_settings` (UK organization_id + key) → index được,
 *   truy vấn được, không còn JSON blob không chuẩn hoá.
 *
 * Model vẫn expose `settings_json` (dạng mảng) qua accessor để **không phá
 * vỡ** code gọi cũ. Dữ liệu được đọc/ghi đồng bộ với bảng EAV.
 */
class OrganizationProfile extends BaseTenantModel
{
    use HasFactory;

    protected $fillable = [
        'organization_id',
        'description',
        'primary_color',
        'secondary_color',
        'logo_path',
        'support_email',
        'support_phone',
        'website',
        'attendance_notice',
    ];

    /**
     * Cấu hình tổ chức dạng mảng key => value.
     *
     * Đọc từ bảng EAV `organization_settings` (nếu quan hệ đã eager-load thì
     * dùng luôn để tránh N+1).
     *
     * @return array<string, mixed>
     */
    public function settingsArray(): array
    {
        if ($this->relationLoaded('settings')) {
            $rows = $this->settings;
        } else {
            $rows = $this->settings()->get();
        }

        $result = [];

        foreach ($rows as $row) {
            $value = $row->value;

            $result[$row->key] = match ($row->type) {
                'bool', 'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'int', 'integer' => $value === null ? null : (int) $value,
                'float', 'double', 'decimal' => $value === null ? null : (float) $value,
                'json', 'array' => $value === null ? null : (json_decode((string) $value, true) ?? []),
                default => $value,
            };
        }

        return $result;
    }

    /**
     * Alias tương thích ngược — đọc cấu hình dạng mảng.
     *
     * GĐ9 (C-06): trước đây đây là cột JSON thật; nay là accessor đọc từ
     * bảng EAV `organization_settings`. Giữ lại để 8 service cũ tiếp tục
     * chạy mà không cần sửa.
     *
     * @return array<string, mixed>
     */
    public function getSettingsJsonAttribute(): array
    {
        return $this->settingsArray();
    }

    /**
     * Alias tương thích ngược — ghi cấu hình dạng mảng.
     *
     * @param  array<string, mixed>|null  $value
     */
    public function setSettingsJsonAttribute(mixed $value): void
    {
        $this->saveSettings(is_array($value) ? $value : []);
    }

    /**
     * Ghi cấu hình tổ chức (mảng key => value) vào bảng EAV.
     *
     * @param  array<string, mixed>  $settings
     */
    public function saveSettings(array $settings): void
    {
        $now = now();
        $rows = [];

        foreach ($settings as $key => $value) {
            [$normalized, $type] = $this->normalizeSettingValue($value);

            $rows[] = [
                'organization_id' => $this->organization_id,
                'key' => $key,
                'value' => $normalized,
                'type' => $type,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach ($rows as $row) {
            \Illuminate\Support\Facades\DB::table('organization_settings')->updateOrInsert(
                ['organization_id' => $row['organization_id'], 'key' => $row['key']],
                $row,
            );
        }

        $this->unsetRelation('settings');
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function normalizeSettingValue(mixed $value): array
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
            return [json_encode($value, JSON_UNESCAPED_UNICODE), 'json'];
        }

        return [(string) $value, 'string'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Các dòng cấu hình (EAV) của tổ chức.
     */
    public function settings()
    {
        return $this->hasMany(OrganizationSetting::class, 'organization_id', 'organization_id');
    }
}
