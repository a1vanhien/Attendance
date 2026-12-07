@php
    /**
     * FLOATING GLASS NAVIGATION — thanh menu nổi kiểu iOS ở đáy màn hình.
     *
     * Dùng cho MỌI vai trò (sinh viên, giảng viên, quản trị tổ chức, quản trị
     * nền tảng) — thay thế hoàn toàn menu dọc (sidebar).
     *
     * - Nền kính mờ, bo góc viên thuốc, nổi lơ lửng ở đáy màn hình.
     * - Các mục xếp NGANG, đều nhau, có icon + nhãn.
     * - Hiển thị HẾT các mục; khi nhiều quá thì thanh cho phép cuộn ngang.
     *
     * Dùng CHUNG cấu trúc dữ liệu với sidebar (`Navigation::forUser`) → không
     * nhân bản danh sách mục, không đổi route, không đổi phân quyền.
     */
    $organization = request()->attributes->get('organization') ?? app(\App\Services\Tenant\TenantContext::class)->organization();
    $user = auth()->user();

    if ($user === null) {
        return;
    }

    $sections = \App\Support\Navigation::forUser($user, $organization?->vertical());

    // Gom mọi mục (phẳng) của mọi nhóm thành 1 danh sách — thanh nổi hiển thị
    // phẳng, không có nhóm lồng nhau.
    $items = [];

    foreach ($sections as $section) {
        foreach ($section['items'] as $group) {
            foreach ($group['items'] as $item) {
                if (! empty($item['route']) && \Illuminate\Support\Facades\Route::has($item['route'])) {
                    $items[] = $item;
                }
            }
        }
    }

    if ($items === []) {
        return;
    }

    $currentRoute = request()->route()?->getName();

    $isActive = function (?string $routeName) use ($currentRoute): bool {
        if ($routeName === null || $routeName === '') {
            return false;
        }

        if ($currentRoute === $routeName) {
            return true;
        }

        return $currentRoute !== null && str_starts_with((string) $currentRoute, $routeName.'.');
    };

    // Badge đếm số (chờ duyệt, thông báo chưa đọc...).
    $badges = [];

    if ($organization !== null) {
        try {
            $badges = app(\App\Services\Organization\MenuBadgeService::class)->forUser($user, $organization);
        } catch (\Throwable) {
            $badges = [];
        }
    }

    $badgeFor = function (?string $route) use ($badges): ?int {
        if ($route === null || ! isset($badges[$route])) {
            return null;
        }

        $count = (int) $badges[$route];

        return $count > 0 ? $count : null;
    };
@endphp

<nav class="sap-glass-nav" aria-label="Điều hướng nhanh">
    <div class="sap-glass-nav-inner">
        @foreach ($items as $item)
            @php $count = $badgeFor($item['route'] ?? null); @endphp

            <a class="sap-glass-nav-item {{ $isActive($item['route'] ?? null) ? 'is-active' : '' }}"
               href="{{ route($item['route'], $item['params'] ?? []) }}"
               @if ($isActive($item['route'] ?? null)) aria-current="page" @endif>
                <span class="sap-glass-nav-icon">
                    <i class="bi {{ $item['icon'] }}"></i>
                    @if ($count !== null)
                        <span class="sap-glass-nav-badge">{{ $count > 99 ? '99+' : $count }}</span>
                    @endif
                </span>
                <span class="sap-glass-nav-label">{{ $item['label'] }}</span>
            </a>
        @endforeach

        {{-- Nút quay về trang chủ công khai — luôn ở cuối thanh --}}
        <a class="sap-glass-nav-item" href="{{ route('home') }}" title="Về trang chủ">
            <span class="sap-glass-nav-icon">
                <i class="bi bi-house-door"></i>
            </span>
            <span class="sap-glass-nav-label">Trang chủ</span>
        </a>
    </div>
</nav>

{{-- LOGO ứng dụng ở góc trên bên trái (đồng bộ với utility-dock ở góc trên
     bên phải) — bấm vào → về trang chủ.
     Đặt NGOÀI thanh pill vì thanh có `transform` → mọi phần tử con
     `position: fixed` đều bị neo theo thanh thay vì theo viewport.

     Dùng bản `app-mark-white` (đã CẮT SÁT nội dung, bỏ viền trong suốt
     thừa của file gốc) → icon hiện to đúng ý, không bị "lùi" lại trong hộp. --}}
<a class="sap-glass-nav-logo" href="{{ route('home') }}"
   title="Về trang chủ" aria-label="Về trang chủ">
    <img src="{{ asset('images/app-mark-white-128.png') }}" alt="{{ config('app.name') }}">
</a>
