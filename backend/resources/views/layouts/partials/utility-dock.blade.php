@php
    /**
     * FLOATING UTILITY DOCK — góc trên bên phải (kiểu iOS).
     *
     * Gom toàn bộ chức năng của header cũ vào một "viên thuốc" nổi, các
     * icon nằm NGANG cạnh nhau:
     *   - Thông tin đơn vị → popover tên trường/đơn vị.
     *   - Cài đặt PWA      → chỉ hiện khi trình duyệt cho phép.
     *   - Thông báo        → popover danh sách thông báo + số chưa đọc.
     *   - Avatar           → menu tài khoản (hồ sơ, hộp thư, đăng xuất).
     *   - Giao diện        → xoay vòng Sáng / Tối / Theo hệ điều hành.
     *
     * Ô TÌM KIẾM không nằm ở đây — nó là khối nổi riêng ở giữa trên
     * (xem `layouts/partials/search-bar.blade.php`).
     *
     * Menu điều hướng nằm ở SIDEBAR dọc bên trái (xem `sidebar.blade.php`).
     * Logo ứng dụng ở góc trên bên trái bấm được → về trang chủ.
     *
     * Không đổi API, routing, authentication hay phân quyền — chỉ dời
     * chỗ hiển thị của các chức năng có sẵn.
     */
    $organization = request()->attributes->get('organization') ?? app(\App\Services\Tenant\TenantContext::class)->organization();
    $user = auth()->user();
@endphp

{{-- Thanh điều hướng nổi ở đáy đã thay cho menu dọc cho MỌI vai trò
     → không còn nút mở menu riêng. --}}

<div class="sap-dock" id="sap-dock">
    <div class="sap-dock-inner">
        {{-- 1. Thông tin trường / đơn vị --}}
        <button class="sap-dock-btn" type="button"
                data-dock-action="tenant"
                data-dock-tip="{{ $organization?->name ?? 'Đơn vị' }}"
                aria-label="Thông tin đơn vị" aria-haspopup="dialog">
            <i class="bi bi-building"></i>
        </button>

        {{-- 1b. Về trang chủ công khai --}}
        <a class="sap-dock-btn" href="{{ route('home') }}"
           data-dock-tip="Về trang chủ"
           aria-label="Về trang chủ">
            <i class="bi bi-house-door"></i>
        </a>

        {{-- 3. Cài đặt PWA (chỉ hiện khi trình duyệt cho phép) --}}
        <button class="sap-dock-btn is-hidden" type="button"
                data-pwa-install
                data-dock-tip="Cài đặt ứng dụng"
                aria-label="Cài đặt ứng dụng">
            <i class="bi bi-download"></i>
        </button>

        {{-- 4. Thông báo + số chưa đọc --}}
        <button class="sap-dock-btn" type="button"
                data-dock-action="notifications"
                data-dock-tip="Thông báo"
                aria-label="Thông báo" aria-haspopup="dialog"
                aria-expanded="false" id="sap-notification-btn">
            <i class="bi bi-bell"></i>
            <span class="sap-dot" id="sap-notification-dot" @hidden></span>
        </button>

        {{-- 5. Avatar + menu tài khoản --}}
        <div class="sap-dock-sep" aria-hidden="true"></div>

        <button class="sap-dock-btn sap-dock-avatar" type="button"
                data-dock-action="account"
                data-dock-tip="{{ $user?->name ?? 'Tài khoản' }}"
                aria-label="Tài khoản người dùng" aria-haspopup="dialog"
                aria-expanded="false">
            <x-avatar :user="$user" :size="30" />
        </button>

        {{-- 6. Chuyển đổi giao diện --}}
        <button class="sap-dock-btn" type="button"
                data-theme-toggle
                data-dock-tip="Giao diện"
                aria-label="Giao diện" aria-live="polite">
            <i class="bi bi-moon-stars" data-theme-icon></i>
        </button>
    </div>

    {{-- ============ Popover: đơn vị ============ --}}
    <div class="sap-dock-pop" id="sap-dock-tenant" role="dialog" aria-label="Thông tin đơn vị" hidden>
        <div class="sap-dock-pop-head">
            <i class="bi bi-building"></i>
            <strong>Đơn vị đang hoạt động</strong>
        </div>
        <div class="sap-dock-pop-body">
            <p class="sap-dock-pop-title">{{ $organization?->name ?? 'Chưa gắn đơn vị' }}</p>
            @if ($organization?->code)
                <p class="sap-dock-pop-sub">Mã đơn vị: {{ $organization->code }}</p>
            @endif
            @if ($organization?->email)
                <p class="sap-dock-pop-sub">{{ $organization->email }}</p>
            @endif
            @if ($organization?->address)
                <p class="sap-dock-pop-sub">{{ $organization->address }}</p>
            @endif
        </div>
    </div>

    {{-- ============ Popover: thông báo ============ --}}
    <div class="sap-dock-pop" id="sap-dock-notifications" role="dialog" aria-label="Thông báo" hidden>
        <div class="sap-dock-pop-head">
            <strong>Thông báo</strong>
            <a href="{{ route('notifications.index') }}" class="sap-dock-pop-link">Xem tất cả</a>
        </div>

        <div id="sap-notification-list" class="sap-notification-list">
            <div class="text-center text-muted small py-4">
                <span class="spinner-border spinner-border-sm me-1"></span>Đang tải...
            </div>
        </div>
    </div>

    {{-- ============ Popover: menu tài khoản ============ --}}
    <div class="sap-dock-pop" id="sap-dock-account" role="dialog" aria-label="Tài khoản" hidden>
        <div class="sap-dock-pop-head">
            <x-avatar :user="$user" :size="36" />
            <div class="sap-dock-pop-user">
                <strong>{{ $user?->name ?? 'Khách' }}</strong>
                <small>{{ $user?->roleLabel() ?? 'Khách' }}</small>
            </div>
        </div>

        <div class="sap-dock-pop-body">
            <p class="sap-dock-pop-sub">{{ $user?->email }}</p>

            <a class="sap-dock-item" href="{{ route('account.settings') }}">
                <i class="bi bi-person"></i><span>Hồ sơ của tôi</span>
            </a>

            <a class="sap-dock-item" href="{{ route('notifications.index') }}">
                <i class="bi bi-envelope"></i><span>Hộp thư</span>
                <span class="badge rounded-pill text-bg-danger ms-auto d-none" id="sap-inbox-count">0</span>
            </a>

            <a class="sap-dock-item" href="{{ route('home') }}">
                <i class="bi bi-house-door"></i><span>Về trang chủ</span>
            </a>

            <div class="sap-dock-pop-sep"></div>

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="sap-dock-item is-danger w-100">
                    <i class="bi bi-box-arrow-right"></i><span>Đăng xuất</span>
                </button>
            </form>
        </div>
    </div>
</div>

{{-- ============ Floating Search (overlay) ============ --}}
{{--
    Thanh tìm kiếm đã tách ra thành khối riêng ở đầu nội dung trang →
    xem `layouts/partials/search-bar.blade.php`.

    Nút "Tìm kiếm nhanh" trong dock chỉ còn vai trò MỞ/ĐÓNG khối đó
    (xem `resources/js/contextual-search.js`).
--}}
