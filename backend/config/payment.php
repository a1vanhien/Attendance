<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cổng thanh toán mặc định
    |--------------------------------------------------------------------------
    |
    | Cổng dùng khi tổ chức bấm "Thanh toán ngay" mà không chọn cụ thể.
    | Giá trị hợp lệ: `momo`, `zalopay`, `manual`.
    |
    | `manual` giữ luồng thanh toán thủ công (chuyển khoản ngân hàng) — dùng
    | khi chưa cấu hình cổng online, hoặc trong môi trường dev.
    |
    */

    'gateway' => env('PAYMENT_GATEWAY', 'momo'),

    /*
    |--------------------------------------------------------------------------
    | Tiền tệ thanh toán
    |--------------------------------------------------------------------------
    */

    'currency' => env('PAYMENT_CURRENCY', 'VND'),

    /*
    |--------------------------------------------------------------------------
    | Thời hạn thanh toán
    |--------------------------------------------------------------------------
    |
    | Số phút một giao dịch được coi là còn hiệu lực. Hết hạn, giao dịch ở
    | trạng thái `pending`/`processing` sẽ bị đánh dấu `failed` bởi lệnh
    | `php artisan payments:reconcile`.
    |
    */

    'expires_in_minutes' => (int) env('PAYMENT_EXPIRES_IN_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Cổng MoMo
    |--------------------------------------------------------------------------
    |
    | Thông tin Partner API (https://partner.momo.vn). Bản test dùng endpoint
    | `https://test-payment.momo.vn`.
    |
    */

    'momo' => [
        'partner_code' => env('MOMO_PARTNER_CODE'),
        'access_token' => env('MOMO_ACCESS_TOKEN'),
        'secret_key' => env('MOMO_SECRET_KEY'),
        'api_url' => env('MOMO_API_URL', 'https://payment.momo.vn'),
        'return_url' => env('MOMO_RETURN_URL', env('APP_URL', 'http://localhost:8000').'/organization/subscription/payment-return'),
        'notify_url' => env('MOMO_NOTIFY_URL', env('APP_URL', 'http://localhost:8000').'/payment/webhook/momo'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cổng ZaloPay
    |--------------------------------------------------------------------------
    |
    | Thông tin từ https://zalo.me/business/portal. Bản test dùng endpoint
    | `https://sandbox.zalopay.vn`.
    |
    */

    'zalopay' => [
        'app_id' => env('ZALOPAY_APP_ID'),
        'app_secret' => env('ZALOPAY_APP_SECRET'),
        'api_url' => env('ZALOPAY_API_URL', 'https://payment.zalopay.vn'),
        'return_url' => env('ZALOPAY_RETURN_URL', env('APP_URL', 'http://localhost:8000').'/organization/subscription/payment-return'),
        'notify_url' => env('ZALOPAY_NOTIFY_URL', env('APP_URL', 'http://localhost:8000').'/payment/webhook/zalopay'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tuỳ chọn HTTP
    |--------------------------------------------------------------------------
    |
    | - `verify_ssl`: tắt khi chứng thư CA của cổng thanh toán không được hệ
    |   thống tin cậy (thường gặp ở môi trường dev).
    | - `timeout` / `retries`: thời gian chờ và số lần thử lại khi gọi API.
    |
    */

    'http' => [
        'verify_ssl' => (bool) env('PAYMENT_VERIFY_SSL', true),
        'timeout' => (int) env('PAYMENT_HTTP_TIMEOUT', 15),
        'retries' => (int) env('PAYMENT_HTTP_RETRIES', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Đối soát giao dịch
    |--------------------------------------------------------------------------
    |
    | Số phút một giao dịch treo (`pending`/`processing`) bị coi là thất bại
    | và chuyển sang `failed` khi chạy `php artisan payments:reconcile`.
    |
    */

    'reconcile_after_minutes' => (int) env('PAYMENT_RECONCILE_AFTER_MINUTES', 30),

];
