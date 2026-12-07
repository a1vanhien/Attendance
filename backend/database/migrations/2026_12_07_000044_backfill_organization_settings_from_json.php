<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * C-06 — Backfill `organization_settings` từ 2 nguồn JSON.
 *
 * Nguồn cũ:
 *   1. `organizations.settings_json`
 *   2. `organization_profiles.settings_json`
 *
 * Bảng EAV `organization_settings` (UK organization_id + key) là nguồn chuẩn
 * mới. Migration này CHỈ INSERT — chưa xoá 2 cột JSON.
 */
return new class extends Migration
{
    /**
     * Danh sách khóa cấu hình được phép đưa sang bảng EAV.
     *
     * Gồm: key đọc từ dữ liệu thực tế (`organizations.settings_json`,
     * `organization_profiles.settings_json`) + key do các service hiện đang
     * đọc/ghi trong `settings_json` — để không mất cấu hình khi chuyển nguồn.
     */
    private const ALLOWED_KEYS = [
        // organizations.settings_json (OrganizationVertical::defaultSettings)
        'vertical',
        'education_level',
        'allow_teacher_self_service',
        'has_courses',
        'has_classes',
        'has_terms',

        // organization_profiles.settings_json — ClassAssignmentPolicy
        'max_classes_per_teacher',
        'max_teachers_per_class',

        // organization_profiles.settings_json — TeachingCourseEnrollmentPolicy
        'teaching_course_enrollment_scope',
        'teaching_course_enrollment_class_ids',

        // organization_profiles.settings_json — AvatarService
        'avatar_auto_from_face',

        // organization_profiles.settings_json — BrandingService
        'notification_prefix',
        'notification_suffix',

        // organization_profiles.settings_json — LoginDeviceService
        'security_single_device_login',
        'security_max_login_devices',

        // organization_profiles.settings_json — FaceApprovalPolicy
        'face_approval_required',
        'face_approval_reviewers',
        'face_approval_auto_approve',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('organization_settings')) {
            return;
        }

        $now = now();
        $insert = [];

        foreach (['organizations' => 'id', 'organization_profiles' => 'organization_id'] as $table => $orgKey) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'settings_json')) {
                continue;
            }

            $rows = DB::table($table)
                ->select($orgKey, 'settings_json')
                ->whereNotNull('settings_json')
                ->where('settings_json', '!=', '')
                ->get();

            foreach ($rows as $row) {
                $decoded = json_decode((string) $row->settings_json, true);

                if (! is_array($decoded)) {
                    continue;
                }

                foreach ($decoded as $key => $value) {
                    if (! in_array($key, self::ALLOWED_KEYS, true)) {
                        continue;
                    }

                    if (is_array($value)) {
                        $value = json_encode($value, JSON_UNESCAPED_UNICODE);
                        $type = 'json';
                    } elseif (is_bool($value)) {
                        $value = $value ? '1' : '0';
                        $type = 'bool';
                    } elseif (is_int($value) || is_float($value)) {
                        $value = (string) $value;
                        $type = 'int';
                    } else {
                        $type = 'string';
                    }

                    $insert[] = [
                        'organization_id' => $row->{$orgKey},
                        'key' => $key,
                        'value' => $value === null ? null : (string) $value,
                        'type' => $type,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
            }
        }

        foreach (array_chunk($insert, 200) as $chunk) {
            // Bỏ qua bản ghi trùng UK (organization_id, key) — idempotent.
            foreach ($chunk as $row) {
                DB::table('organization_settings')->updateOrInsert(
                    ['organization_id' => $row['organization_id'], 'key' => $row['key']],
                    $row,
                );
            }
        }
    }

    public function down(): void
    {
        // Không xoá: bảng có thể đã có dữ liệu do nghiệp vụ tạo.
    }
};
