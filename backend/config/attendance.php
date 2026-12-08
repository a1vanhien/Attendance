<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Attendance Methods
    |--------------------------------------------------------------------------
    |
    | Danh sách phương thức điểm danh mà người dùng CHỌN khi tạo phiên.
    |
    | "manual" (điểm danh thủ công bởi giảng viên) KHÔNG nằm trong danh
    | sách này: đó là chức năng sẵn có trên lưới kết quả, không phải một
    | phương thức được cấu hình khi tạo phiên.
    |
    */

    'methods' => ['qr', 'face', 'gps'],

    /*
    |--------------------------------------------------------------------------
    | Phương thức "thủ công" (nội bộ)
    |--------------------------------------------------------------------------
    |
    | Vẫn được chấp nhận khi chuẩn hoá `allowed_methods` để tương thích với
    | các phiên cũ đã lưu phương thức này. KHÔNG hiển thị cho người dùng.
    |
    */

    'internal_methods' => ['manual'],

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
        /*
         * Số lần nhận diện khuôn mặt thất bại tối đa trước khi hệ thống
         * hỏi thành viên "có muốn gửi yêu cầu giảng viên xác nhận không?".
         *
         * Tổ chức có thể ghi đè trong trang "Cấu hình phương thức điểm danh".
         * Đặt 0 để tắt (không bao giờ hỏi).
         */
        'review_threshold' => (int) env('ATTENDANCE_FACE_REVIEW_THRESHOLD', 3),
        'review_threshold_limit' => 10,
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
    | QR ĐỘNG (điểm danh bằng mã QR)
    |--------------------------------------------------------------------------
    |
    | Mỗi phiên điểm danh có một MÃ QR ĐỘNG trên màn hình giảng viên:
    |
    |   - Mã tự xoay theo chu kỳ `ttl_seconds` -> mã mới thay mã cũ.
    |   - Mỗi mã dùng được MỘT LẦN (1 thành viên = 1 mã).
    |   - Mã cũ hết hạn ngay khi mã mới được phát hành -> không quét được nữa.
    |   - Thành viên CHỈ vào được qua mã QR (không có nút điểm danh trực tiếp
    |     trên cổng thành viên).
    |
    | `ttl_seconds` là GIÁ TRỊ MẶC ĐỊNH. Giảng viên có thể tuỳ chỉnh theo
    | phiên (kéo thanh trượt trên màn hình trực tiếp) trong khoảng
    | `min_ttl_seconds` .. `max_ttl_seconds`.
    |
    */

    'qr' => [
        // TTL mặc định của mã QR (giây).
        'ttl_seconds' => (int) env('ATTENDANCE_QR_TTL_SECONDS', 30),

        // Giới hạn cho phép giảng viên tuỳ chỉnh (giây).
        'min_ttl_seconds' => (int) env('ATTENDANCE_QR_MIN_TTL', 10),
        'max_ttl_seconds' => (int) env('ATTENDANCE_QR_MAX_TTL', 300),

        // Chu kỳ xoay mã (giây) — bằng TTL nên mỗi lần xoay là một mã mới.
        'rotate_seconds' => (int) env('ATTENDANCE_QR_ROTATE_SECONDS', 30),

        // Độ dài nonce (byte) — sinh ngẫu nhiên, base64url cắt còn 32 ký tự.
        'nonce_bytes' => 16,

        // Store dùng để chống phát lại mã QR đã dùng.
        'nonce_store' => (string) env('ATTENDANCE_QR_NONCE_STORE', 'redis'),

        // Tiền tố khoá cache.
        'redis_prefix' => (string) env('ATTENDANCE_QR_REDIS_PREFIX', 'attendance:qr:nonce:'),

        /*
         | Link điểm danh (dự phòng) — thời gian hiệu lực của URL chứa chữ ký.
         | Luôn bị chặn bởi thời điểm kết thúc phiên.
         */
        'link_ttl_seconds' => (int) env('ATTENDANCE_QR_LINK_TTL', 300),
        'link_max_ttl_minutes' => 30,

        /*
         | Vé điểm danh — cấp cho thành viên ĐÃ mở được trang điểm danh.
         |
         | Hạn của mã QR chỉ có tác dụng lúc MỞ trang (quét mã). Sau khi
         | vào được trang, thành viên có vé → mã xoay/hết hạn vẫn điểm danh
         | được bình thường.
         |
         | Vé là riêng cho từng (phiên, thành viên) và bị chặn bởi thời điểm
         | kết thúc phiên.
         */
        'checkin_grant_seconds' => (int) env('ATTENDANCE_QR_CHECKIN_GRANT', 1800),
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
    |
    | `per_page`        Số bản ghi mỗi trang (dùng khi bật phân trang).
    | `per_page_max`    Trần cứng, bảo vệ khỏi truy vấn quá nặng.
    | `unpaginated`     BẬT = danh sách hiển thị TOÀN BỘ bản ghi, KHÔNG phân
    |                   trang; cuộn nằm trong bảng (`.table-responsive` có
    |                   `max-height` + `overflow:auto` + tiêu đề cột dính).
    |                   Tắt = phân trang như cũ.
    |
    */

    'per_page' => (int) env('ATTENDANCE_PER_PAGE', 10),
    'per_page_max' => 100,

    'unpaginated' => (bool) env('ATTENDANCE_UNPAGINATED', false),

];
