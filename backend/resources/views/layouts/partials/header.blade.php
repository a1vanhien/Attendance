@php
    $organization = request()->attributes->get('organization') ?? app(\App\Services\Tenant\TenantContext::class)->organization();
    $user = auth()->user();
@endphp

<header class="sap-header">
    <div class="sap-header-left">
        <button class="sap-icon-btn d-lg-none" type="button" data-sidebar-toggle aria-label="Mở menu">
            <i class="bi bi-list"></i>
        </button>

        <a href="{{ route('home') }}" class="sap-icon-btn d-none d-md-inline-flex" title="Về trang chủ" aria-label="Về trang chủ">
            <i class="bi bi-house"></i>
        </a>

        <div class="sap-header-search">
            <i class="bi bi-search"></i>
            <input type="search" placeholder="Tìm kiếm nhanh..." aria-label="Tìm kiếm">
        </div>
    </div>

    <div class="sap-header-right">
        @if ($organization)
            <span class="sap-header-tenant d-none d-md-inline-flex">
                <i class="bi bi-building"></i>{{ $organization->name }}
            </span>
        @endif

        <button class="sap-icon-btn is-hidden" type="button" data-pwa-install title="Cài đặt ứng dụng">
            <i class="bi bi-download"></i>
        </button>

        <div class="dropdown">
            <button class="sap-icon-btn" type="button" title="Thông báo" data-bs-toggle="dropdown"
                    data-bs-auto-close="outside" aria-expanded="false" id="sap-notification-btn">
                <i class="bi bi-bell"></i>
                <span class="sap-dot" id="sap-notification-dot" @hidden></span>
            </button>

            <div class="dropdown-menu dropdown-menu-end p-0" style="width: 340px;" aria-labelledby="sap-notification-btn">
                <div class="d-flex align-items-center justify-content-between px-3 py-2 border-bottom">
                    <strong class="small">Thông báo</strong>
                    <a href="{{ route('notifications.index') }}" class="small text-decoration-none">Xem tất cả</a>
                </div>

                <div id="sap-notification-list" class="sap-notification-list">
                    <div class="text-center text-muted small py-4">
                        <span class="spinner-border spinner-border-sm me-1"></span>Đang tải...
                    </div>
                </div>
            </div>
        </div>

        <div class="dropdown">
            <button class="sap-user-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <x-avatar :user="$user" :size="36" />
                <span class="d-none d-md-inline">
                    <strong>{{ $user?->name ?? 'Khách' }}</strong>
                    <small>{{ $user?->roleLabel() ?? 'Khách' }}</small>
                </span>
                <i class="bi bi-chevron-down"></i>
            </button>

            <ul class="dropdown-menu dropdown-menu-end">
                <li><span class="dropdown-item-text small text-muted">{{ $user?->email }}</span></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <a class="dropdown-item d-flex align-items-center" href="{{ route('account.settings') }}">
                        <i class="bi bi-person me-2"></i>Hồ sơ của tôi
                    </a>
                </li>
                <li>
                    <a class="dropdown-item d-flex align-items-center" href="{{ route('notifications.index') }}">
                        <i class="bi bi-envelope me-2"></i>Hộp thư
                        <span class="badge rounded-pill text-bg-danger ms-auto d-none" id="sap-inbox-count">0</span>
                    </a>
                </li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="dropdown-item text-danger">
                            <i class="bi bi-box-arrow-right me-2"></i>Đăng xuất
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
