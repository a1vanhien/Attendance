<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Plans & Subscription
    |--------------------------------------------------------------------------
    */

    'default_currency' => env('SUBSCRIPTION_CURRENCY', 'VND'),

    /*
    |--------------------------------------------------------------------------
    | Expiry Warning
    |--------------------------------------------------------------------------
    |
    | Cảnh báo trước N ngày khi hết hạn.
    |
    */

    'expiry_warning_days' => [7, 3, 1],

    /*
    |--------------------------------------------------------------------------
    | Grace Period
    |--------------------------------------------------------------------------
    |
    | Số ngày sau khi hết hạn vẫn cho phép đăng nhập (chỉ chặn tạo phiên mới).
    |
    */

    'grace_period_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 0),

    /*
    |--------------------------------------------------------------------------
    | Quota Limits
    |--------------------------------------------------------------------------
    |
    | Giới hạn mặc định khi gói không đặt hạn mức cụ thể (null = không giới hạn).
    |
    */

    'quota' => [
        'check_members' => true,
        'check_sessions' => true,
        'check_attempts' => true,
        'check_ai_recognitions' => true,
        'warn_ratio' => (float) env('SUBSCRIPTION_WARN_RATIO', 0.8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Manual Payment
    |--------------------------------------------------------------------------
    |
    | Thanh toán thủ công ở giai đoạn đầu: không có cổng thanh toán tự động.
    |
    */

    'payment_methods' => ['bank_transfer', 'cash', 'other'],

    'invoice_prefix' => env('SUBSCRIPTION_INVOICE_PREFIX', 'SAP'),

    'invoice_due_days' => (int) env('SUBSCRIPTION_INVOICE_DUE_DAYS', 14),

];
