<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Platform (Super Admin)
    |--------------------------------------------------------------------------
    */

    'admin_email' => env('PLATFORM_ADMIN_EMAIL', 'admin@smart-attendance.local'),

    'admin_name' => env('PLATFORM_ADMIN_NAME', 'Super Admin'),

    /*
    |--------------------------------------------------------------------------
    | Path prefix cho khu vực quản trị nền tảng
    |--------------------------------------------------------------------------
    */

    'path_prefix' => env('PLATFORM_PATH_PREFIX', 'platform'),

    /*
    |--------------------------------------------------------------------------
    | Registration
    |--------------------------------------------------------------------------
    |
    | Tổ chức tự đăng ký sẽ ở trạng thái `pending` cho tới khi Super Admin duyệt.
    |
    */

    'auto_approve' => (bool) env('PLATFORM_AUTO_APPROVE', false),

    'allowed_types' => ['university', 'college', 'school', 'training_center', 'company', 'other'],

    /*
    |--------------------------------------------------------------------------
    | Activity Log Retention
    |--------------------------------------------------------------------------
    */

    'activity_log_retention_months' => (int) env('PLATFORM_LOG_RETENTION_MONTHS', 12),

    'activity_log_partition_threshold' => (int) env('PLATFORM_LOG_PARTITION_THRESHOLD', 5_000_000),

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    */

    'broadcast_batch_size' => (int) env('PLATFORM_BROADCAST_BATCH', 100),

];
