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
    |--------------------------------------------------------------------------
    | Timeout cho endpoint NẶNG (đăng ký khuôn mặt theo hướng quay, liveness)
    |--------------------------------------------------------------------------
    |
    | Các endpoint này xử lý ~30 frame liveness + 4 hướng quay → mất vài
    | giây, và còn lâu hơn nữa khi container AI đang bận (CPU tranh chấp với
    | request khác). Timeout 5s (mặc định) là KHÔNG ĐỦ → client ngắt kết nối
    | trong khi server còn đang xử lý.
    |
    | Hậu quả khi timeout: server đã xử lý xong và TIÊU THỤ nonce → request
    | lần hai (retry) bị từ chối với `INVALID_LIVENESS_SESSION` → người
    | dùng thấy "Phiên kiểm tra sống không hợp lệ hoặc đã hết hạn".
    |
    | Vì vậy: timeout riêng cho endpoint nặng + KHÔNG retry endpoint tiêu thụ
    | nonce (xem `AiServiceClient::NON_RETRYABLE`).
    */
    'heavy_timeout_seconds' => (int) env('AI_SERVICE_HEAVY_TIMEOUT', 60),

    /*
    | Số lần thử lại cho lỗi mạng / 5xx của AI service. Lỗi 4xx (ảnh kém,
    | không có mặt...) là lỗi nghiệp vụ nên không retry.
    */
    'retry_attempts' => (int) env('AI_SERVICE_RETRIES', 1),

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
    | Mặc định là 3 ảnh: một ảnh đơn lẻ có thể bị ảnh in, nhiễu sáng hoặc
    | nhiễu nén — template sinh ra từ 1 ảnh thì không đáng tin, và ngưỡng
    | cá nhân cũng không có dữ liệu nội bộ để tính (rơi về mặc định chung).
    |
    | Với 3-5 mẫu ta dùng **trung vị theo từng chiều** (bền hơn trung bình
    | khi có một mẫu lạc lõang) và kiểm tra tính nhất quán giữa các mẫu —
    | nếu các mẫu quá khác nhau thì đăng ký thất bại, bắt người dùng chụp lại.
    |
    | Nếu tổ chức muốn nhiều mẫu hơn (độ ổn định cao hơn), đặt
    | AI_ENROLL_MIN_SAMPLES=5.
    |
    */

    'enroll' => [
        'min_samples' => (int) env('AI_ENROLL_MIN_SAMPLES', 3),
        'max_samples' => (int) env('AI_ENROLL_MAX_SAMPLES', 5),
        /*
         * Ngưỡng cosine similarity tối thiểu giữa HAI MẪU bất kỳ khi đăng ký.
         * Nếu có một mẫu lạc lõang (mặt bị che, chụp sai góc) thì mẫu đó
         * lệch mạnh so với phần còn lại → coi như đăng ký không đủ nhất quán.
         */
        'consistency_threshold' => (float) env('AI_ENROLL_CONSISTENCY_THRESHOLD', 0.45),
        /*
         * Yêu cầu liveness mạnh khi đăng ký: bắt buộc cả lớp hình học
         * (chống ảnh in) chứ không chỉ chớm mắt. Không đạt → đăng ký thất bại.
         */
        'require_strong_liveness' => (bool) env('AI_ENROLL_REQUIRE_STRONG_LIVENESS', true),
    ],

    'embedding_encryption_key' => env('BIOMETRIC_ENC_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Verification Thresholds
    |--------------------------------------------------------------------------
    |
    | Ngưỡng similarity mặc định. Tổ chức có thể đặt riêng nhưng không vượt
    | quá `max_organization_threshold`.
    |
    | Đo thực tế trên bộ fixture (6 người × 18 ảnh gồm biến thể mờ/tối/sáng/
    | nhiễu): similarity nội bộ min = 0.833, giữa hai người khác max = 0.199.
    | Khoảng phân tách rất rộng nên ngưỡng 0.65 vẫn cho FAR = 0%.
    |
    | Xem `ai-service/scripts/evaluate_threshold.py` để đo lại khi có ảnh thật
    | của tổ chức.
    |
    */

    'default_threshold' => (float) env('AI_SIMILARITY_THRESHOLD', 0.65),

    'max_organization_threshold' => 0.65,

    /*
    |--------------------------------------------------------------------------
    | Ngưỡng cá nhân theo thành viên
    |--------------------------------------------------------------------------
    |
    | Mỗi người có độ tương đồng nội bộ khác nhau. Ta tính ngưỡng riêng cho
    | từng thành viên từ độ tương đồng giữa chính các mẫu họ đã đăng ký:
    |
    |   ngưỡng_cá_nhân = kẹp( default ≤ x ≤ max, trung_vị_nội_bộ - safety_gap )
    |
    | `safety_gap` là khoảng đệm an toàn: một ảnh chụp ở điều kiện khác
    | (ánh sáng, góc nghiêng) thường lệch vài điểm phần trăm so với ảnh
    | đăng ký. 0.08 đủ để bao trọn độ lệch đó mà vẫn chặt.
    |
    */

    'threshold_safety_gap' => (float) env('AI_THRESHOLD_SAFETY_GAP', 0.08),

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

];
