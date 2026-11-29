<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tenant Resolution
    |--------------------------------------------------------------------------
    |
    | Thứ tự ưu tiên xác định tổ chức hiện tại:
    |   1. Tiền tố đường dẫn  : /org/{slug}/...  (fallback khi chưa có subdomain)
    |   2. Tiêu đề HTTP      : X-Organization: {slug}
    |   3. Subdomain         : {slug}.{root}
    |   4. Ngữ cảnh đã đăng nhập (session / token)
    |
    | Tổ chức KHÔNG BAO GIỜ được lấy từ dữ liệu do người dùng gửi lên trong
    | body của request. Giá trị luôn được xác thực lại qua cơ sở dữ liệu.
    |
    */

    'resolver_order' => ['path', 'header', 'subdomain', 'session'],

    /*
    |--------------------------------------------------------------------------
    | Subdomain Routing
    |--------------------------------------------------------------------------
    |
    | Root domain dùng để tách subdomain của tổ chức, ví dụ:
    |   root        = smart-attendance.vn
    |   subdomain   = truong-da
    |   full host   = truong-da.smart-attendance.vn
    |
    */

    'root_domain' => env('TENANT_ROOT_DOMAIN', 'localhost'),

    'use_subdomain' => env('TENANT_USE_SUBDOMAIN', false),

    'path_prefix' => env('TENANT_PATH_PREFIX', 'org'),

    /*
    |--------------------------------------------------------------------------
    | Header Name
    |--------------------------------------------------------------------------
    */

    'header' => env('TENANT_HEADER', 'X-Organization'),

    /*
    |--------------------------------------------------------------------------
    | Cache
    |--------------------------------------------------------------------------
    |
    | Cache TTL cho bản ghi tổ chức theo slug (giây).
    |
    */

    'cache_ttl' => (int) env('TENANT_CACHE_TTL', 300),

    /*
    |--------------------------------------------------------------------------
    | Cross-Tenant Behaviour
    |--------------------------------------------------------------------------
    |
    | Khi truy cập dữ liệu thuộc tổ chức khác, hệ thống trả về 404 (không phải
    | 403) để không rò rỉ sự tồn tại của dữ liệu. Giá trị: 404 hoặc 403.
    |
    */

    'cross_tenant_status' => (int) env('TENANT_CROSS_STATUS', 404),

    /*
    |--------------------------------------------------------------------------
    | Subscription Guard
    |--------------------------------------------------------------------------
    |
    | Tự động chặn truy cập khi tổ chức hết hạn hoặc vượt hạn mức.
    |
    */

    'guard_expired_subscription' => (bool) env('TENANT_GUARD_SUBSCRIPTION', true),

    'guard_quota' => (bool) env('TENANT_GUARD_QUOTA', true),

];
