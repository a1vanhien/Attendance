<?php

return [

    /*
    |--------------------------------------------------------------------------
    | AI Recognition Service
    |--------------------------------------------------------------------------
    |
    | FastAPI chạy độc lập, KHÔNG có quyền truy cập cơ sở dữ liệu. Laravel gửi
    | ảnh/embedding qua REST nội bộ kèm service token.
    |
    */

    'base_url' => env('AI_SERVICE_URL', 'http://ai-service:8000'),

    'service_token' => env('AI_SERVICE_TOKEN'),

    'timeout_seconds' => (int) env('AI_SERVICE_TIMEOUT', 5),

    'connect_timeout_seconds' => (int) env('AI_SERVICE_CONNECT_TIMEOUT', 2),

    /*
    | Số lần thử lại cho lỗi mạng / 5xx của AI service. Lỗi 4xx (ảnh kém,
    | không có mặt...) là lỗi nghiệp vụ nên không retry.
    */
    'retry_attempts' => (int) env('AI_SERVICE_RETRIES', 1),

    'verify_tls' => (bool) env('AI_SERVICE_VERIFY_TLS', true),

    /*
    |--------------------------------------------------------------------------
    | Model Metadata
    |--------------------------------------------------------------------------
    */

    'model_name' => env('AI_MODEL_NAME', 'buffalo_l'),

    /*
    |--------------------------------------------------------------------------
    | Enrollment
    |--------------------------------------------------------------------------
    |
    | Số mẫu khuôn mặt tối thiểu/tối đa cho một lần đăng ký.
    |
    */

    'enroll' => [
        'min_samples' => (int) env('AI_ENROLL_MIN_SAMPLES', 3),
        'max_samples' => (int) env('AI_ENROLL_MAX_SAMPLES', 5),
    ],

    /*
    |--------------------------------------------------------------------------
    | Reference Image Retention
    |--------------------------------------------------------------------------
    |
    | Ảnh tham chiếu được tự động xóa sau số ngày cấu hình (theo
    | docs/data-retention.md). Embedding được mã hóa bằng khóa riêng.
    |
    */

    'image_retention_days' => (int) env('AI_IMAGE_RETENTION_DAYS', 30),

    'embedding_encryption_key' => env('BIOMETRIC_ENC_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Verification Thresholds
    |--------------------------------------------------------------------------
    |
    | Ngưỡng similarity mặc định. Tổ chức có thể đặt riêng nhưng không vượt
    | quá `max_organization_threshold`.
    |
    */

    'default_threshold' => (float) env('AI_SIMILARITY_THRESHOLD', 0.55),

    'max_organization_threshold' => 0.65,

    'min_quality_score' => (float) env('AI_MIN_QUALITY_SCORE', 0.5),

    /*
    |--------------------------------------------------------------------------
    | Liveness
    |--------------------------------------------------------------------------
    */

    'liveness' => [
        'mode' => env('AI_LIVENESS_MODE', 'strict'), // strict | relaxed
        'min_blinks' => (int) env('AI_LIVENESS_MIN_BLINKS', 2),
        'min_motion' => (float) env('AI_LIVENESS_MIN_MOTION', 0.15),
        'replay_ttl_seconds' => (int) env('AI_REPLAY_TTL', 300),
        'max_frame_interval_ms' => (int) env('AI_MAX_FRAME_INTERVAL', 800),
        'max_frames' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging
    |--------------------------------------------------------------------------
    |
    | Ảnh gốc KHÔNG BAO GIỜ được ghi vào log. Chỉ lưu hash và metadata.
    |
    */

    'log_inference' => (bool) env('AI_LOG_INFERENCE', true),

    'inference_log_retention_days' => (int) env('AI_INFERENCE_LOG_RETENTION_DAYS', 90),

];
