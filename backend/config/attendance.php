<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Attendance Methods
    |--------------------------------------------------------------------------
    |
    | Danh sách phương thức điểm danh được hỗ trợ ở tầng ứng dụng.
    |
    */

    'methods' => ['qr', 'face', 'gps', 'manual'],

    /*
    |--------------------------------------------------------------------------
    | QR Token
    |--------------------------------------------------------------------------
    |
    | Token QR động: TTL mặc định 30 giây, chữ ký HMAC-SHA256 bằng APP_KEY.
    | Nonce 1-lần được lưu trong Redis với TTL bằng hạn của token.
    |
    */

    'qr' => [
        'ttl_seconds' => (int) env('ATTENDANCE_QR_TTL', 30),
        'min_ttl_seconds' => 15,
        'max_ttl_seconds' => 60,
        // Thời gian hiệu lực của **link** điểm danh nằm trong mã QR.
        // Mã QR chỉ là đường dẫn có hạn — hết hạn thì thành viên quét lại.
        'link_ttl_seconds' => (int) env('ATTENDANCE_QR_LINK_TTL', 300),
        'link_max_ttl_minutes' => (int) env('ATTENDANCE_QR_LINK_MAX_TTL_MINUTES', 30),
        'nonce_bytes' => 16,
        'redis_prefix' => 'attendance:qr:nonce:',
    ],

    /*
    |--------------------------------------------------------------------------
    | Manual Marking
    |--------------------------------------------------------------------------
    */

    'manual' => [
        'require_reason' => true,
        'max_reason_length' => 500,
    ],

    /*
    |--------------------------------------------------------------------------
    | Face Verification
    |--------------------------------------------------------------------------
    |
    | Cấu hình nhận diện khuôn mặt.
    |
    | `max_retries` — số lần TỰ ĐỘNG nhận diện lại khi lần đầu thất bại
    | (khuôn mặt không khớp hoặc liveness không đạt). Người dùng không cần
    | bấm nút: camera tự chụp lại và thử lại. Tổ chức có thể ghi đè trong
    | trang "Cấu hình phương thức điểm danh".
    |
    */

    'face' => [
        'max_retries' => (int) env('ATTENDANCE_FACE_MAX_RETRIES', 3),
        'max_retries_limit' => 10,
        // Khoảng nghỉ (ms) giữa hai lần nhận diện lại — đủ để người dùng
        // điều chỉnh lại tư thế/ánh sáng trước lần thử tiếp theo.
        'retry_delay_ms' => (int) env('ATTENDANCE_FACE_RETRY_DELAY', 1200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Geofence
    |--------------------------------------------------------------------------
    |
    | Bán kính cho phép (mét) và ngưỡng độ chính xác GPS tối đa.
    |
    */

    'geofence' => [
        'default_radius_m' => (int) env('ATTENDANCE_GPS_RADIUS', 150),
        /*
         * Ngưỡng độ chính xác GPS mặc định của hệ thống (mét).
         *
         * GPS điện thoại trong nhà thường có accuracy 100–200m. Khoá cứng 50m
         * khiến thành viên đang đúng vị trí vẫn bị từ chối, nên mặc định
         * được đặt bằng `default_radius_m`. Vùng/phiên có thể ghi đè bằng
         * `max_accuracy_m` riêng.
         */
        'max_accuracy_m' => (int) env('ATTENDANCE_GPS_MAX_ACCURACY', 150),
        'max_position_age_seconds' => (int) env('ATTENDANCE_GPS_MAX_AGE', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Session Lifecycle
    |--------------------------------------------------------------------------
    */

    'session' => [
        'default_late_after_minutes' => 10,
        'auto_close_after_minutes' => 240,
    ],

    /*
    |--------------------------------------------------------------------------
    | Adjustment Requests
    |--------------------------------------------------------------------------
    |
    | Cấu hình luồng yêu cầu điều chỉnh kết quả điểm danh (GĐ6).
    |
    */

    'adjustment' => [
        // Disk lưu bằng chứng — `local` là disk private trong Laravel 12.
        'disk' => env('ATTENDANCE_ADJUSTMENT_DISK', 'local'),
        'max_upload_kb' => (int) env('ATTENDANCE_ADJUSTMENT_MAX_KB', 5120),
        'max_attachments' => 5,
        'max_reason_length' => 1000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */

    'per_page' => (int) env('ATTENDANCE_PER_PAGE', 20),
    'per_page_max' => 100,

];
