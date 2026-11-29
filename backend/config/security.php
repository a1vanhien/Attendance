<?php

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy (GĐ8 — hạng mục 8.8)
    |--------------------------------------------------------------------------
    |
    | CSP được áp dụng bằng header `Content-Security-Policy` cho mọi response
    | HTML. Danh sách nguồn được cấu hình ở đây để có thể mở rộng theo từng
    | môi trường (ví dụ thêm domain CDN khi dùng Vite build production).
    |
    | Bật/tắt bằng biến môi trường `SECURITY_CSP_ENABLED`.
    |
    */

    'csp' => [
        'enabled' => (bool) env('SECURITY_CSP_ENABLED', true),

        // Nguồn script: 'self' + Vite dev server (chỉ dùng ở môi trường dev).
        'script_src' => array_values(array_filter([
            "'self'",
            "'unsafe-inline'",
            'https://fonts.bunny.net',
            env('APP_URL'),
            env('VITE_DEV_SERVER_URL'),
        ])),

        // Nguồn style.
        'style_src' => array_values(array_filter([
            "'self'",
            "'unsafe-inline'",
            'https://fonts.bunny.net',
        ])),

        // Nguồn ảnh (logo tổ chức, QR code sinh trực tuyến).
        'img_src' => array_values(array_filter([
            "'self'",
            'data:',
            'https:',
        ])),

        // Kết nối ra ngoài (AI service, Reverb, tile bản đồ).
        'connect_src' => array_values(array_filter([
            "'self'",
            'ws:',
            'wss:',
            env('AI_SERVICE_URL'),
            // Tile bản đồ — nguồn chính + nguồn dự phòng (khi DNS không
            // phân giải được domain chính thì bản đồ vẫn hiển thị).
            'https://tile.openstreetmap.org',
            'https://*.tile.openstreetmap.org',
            'https://*.tile.openstreetmap.de',
            'https://*.basemaps.cartocdn.com',
        ])),

        // Nguồn khung nhúng (khung QR).
        'frame_src' => array_values(array_filter([
            "'self'",
            'https://api.qrserver.com',
        ])),

        'font_src' => ["'self'", 'https://fonts.bunny.net', 'data:'],

        'object_src' => ["'none'"],

        'base_uri' => ["'self'"],

        'form_action' => ["'self'"],

        'frame_ancestors' => ["'self'"],
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP Security Headers (GĐ8 — hạng mục 8.8)
    |--------------------------------------------------------------------------
    */

    'headers' => [
        'enabled' => (bool) env('SECURITY_HEADERS_ENABLED', true),

        // Ẩn phiên bản framework khỏi header.
        'remove_server_header' => true,

        'x_content_type_options' => 'nosniff',
        'x_frame_options' => 'SAMEORIGIN',
        'referrer_policy' => 'strict-origin-when-cross-origin',
        'permissions_policy' => 'geolocation=(self), camera=(self), microphone=()',
        'strict_transport_security' => env('SECURITY_HSTS', 'max-age=31536000; includeSubDomains'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mã hóa cột nhạy cảm (GĐ8 — hạng mục 8.8)
    |--------------------------------------------------------------------------
    |
    | Các trường được liệt kê sẽ được mã hóa ở tầng ứng dụng bằng
    | `App\Support\EncryptedAttribute` (AES-256-GCM). Giá trị đã mã hóa được
    | lưu dạng chuỗi base64 có tiền tố `enc:`.
    |
    | Danh sách: `model => [thuộc tính, ...]`
    |
    */

    'encrypted_attributes' => [
        OrganizationMember::class => ['phone', 'address'],
        User::class => ['phone'],
        Organization::class => ['tax_code'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Rate limit mặc định cho API (GĐ8 — hạng mục 8.8)
    |--------------------------------------------------------------------------
    */

    'rate_limits' => [
        'login' => (int) env('RATE_LIMIT_LOGIN', 10),
        'api' => (int) env('RATE_LIMIT_API', 120),
        'reports' => (int) env('RATE_LIMIT_REPORTS', 60),
        'export' => (int) env('RATE_LIMIT_EXPORT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Giới hạn số phiên đăng nhập đồng thời (GĐ8 — hạng mục 8.5)
    |--------------------------------------------------------------------------
    |
    | Số phiên tối đa tính theo số bản ghi trong bảng `sessions` của Laravel
    | (driver `database`). Giá trị 0 nghĩa là không giới hạn.
    |
    */

    'max_login_sessions' => (int) env('SECURITY_MAX_LOGIN_SESSIONS', 0),

];
