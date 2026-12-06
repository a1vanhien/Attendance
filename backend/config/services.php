<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Service (FastAPI microservice — GĐ4)
    |--------------------------------------------------------------------------
    |
    | Dùng cho: đăng ký khuôn mặt, nhận diện, xác minh liveness.
    | Health check (GĐ9-9.8) gọi `{url}/health` để kiểm tra tình trạng.
    |
    */

    'ai' => [
        'url' => env('AI_SERVICE_URL', 'http://127.0.0.1:8001'),
        'token' => env('AI_SERVICE_TOKEN'),
        'timeout' => (int) env('AI_SERVICE_TIMEOUT', 5),
        'connect_timeout' => (int) env('AI_SERVICE_CONNECT_TIMEOUT', 3),
        'retries' => (int) env('AI_SERVICE_RETRIES', 2),
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment Gateways (MoMo / ZaloPay)
    |--------------------------------------------------------------------------
    |
    | Cấu hình chi tiết cho từng cổng nằm ở `config/payment.php` — giữ
    | tất cả thông số thanh toán trong một chỗ cho dễ tra cứu.
    |
    */

    'momo' => [
        'partner_code' => env('MOMO_PARTNER_CODE'),
        'access_token' => env('MOMO_ACCESS_TOKEN'),
        'secret_key' => env('MOMO_SECRET_KEY'),
    ],

    'zalopay' => [
        'app_id' => env('ZALOPAY_APP_ID'),
        'app_secret' => env('ZALOPAY_APP_SECRET'),
    ],

];
