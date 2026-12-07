@php
    $organization = request()->attributes->get('organization') ?? app(\App\Services\Tenant\TenantContext::class)->organization();
    $user = auth()->user();
    $sections = \App\Support\Navigation::forUser($user, $organization?->vertical());

    // Route hiện tại — dùng để đánh dấu mục đang xem (active).
    $currentRoute = request()->route()?->getName();

    $isActive = function (?string $routeName) use ($currentRoute): bool {
        if ($routeName === null || $routeName === '') {
            return false;
        }

        if ($currentRoute === $routeName) {
            return true;
        }

        // Route con: `organization.teaching-courses.show` -> `organization.teaching-courses.*`
        return $currentRoute !== null && str_starts_with((string) $currentRoute, $routeName.'.');
    };

    // Badge đếm số (yêu cầu chờ duyệt, thông báo chưa đọc...).
    $badges = [];

    if ($user !== null && $organization !== null) {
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

    // URL của một mục menu — hỗ trợ tham số `params` (ví dụ mở sẵn một tab/lọc).
    $urlFor = function (array $item): string {
        $routeName = $item['route'] ?? null;

        if (! $routeName || ! \Illuminate\Support\Facades\Route::has($routeName)) {
            return '#';
        }

        return route($routeName, $item['params'] ?? []);
    };
@endphp

<aside class="sap-sidebar" id="sap-sidebar">
    <div class="sap-sidebar-brand">
        {{-- LOGO ứng dụng — góc trên bên trái. Bấm vào → về trang chủ công khai. --}}
        <a href="{{ route('home') }}" class="sap-sidebar-brand-link"
           title="Về trang chủ" aria-label="Về trang chủ">
            @if (! empty($brandLogoUrl))
                <img src="{{ $brandLogoUrl }}" alt="Logo tổ chức" class="sap-brand-logo">
            @else
                <span class="sap-brand-mark">SA</span>
            @endif
            <span class="sap-sidebar-brand-text">
                <strong>{{ config('app.name') }}</strong>
                <small>{{ $organization?->name ?? 'Nền tảng' }}</small>
            </span>
        </a>

        <button class="sap-sidebar-toggle d-lg-none" type="button" data-sidebar-toggle aria-label="Đóng menu">
            <i class="bi bi-x-lg"></i>
        </button>

        {{-- Nút thu gọn sidebar (chỉ icon) — desktop. --}}
        <button class="sap-sidebar-collapse d-none d-lg-inline-flex" type="button"
                data-sidebar-collapse aria-label="Thu gọn menu" title="Thu gọn menu">
            <i class="bi bi-layout-sidebar-inset"></i>
        </button>
    </div>

    <nav class="sap-sidebar-nav">
        @foreach ($sections as $section)
            @if (! empty($section['items']))
                @php $isFlat = ($section['style'] ?? 'accordion') === 'flat'; @endphp

                <div class="sap-nav-group">
                    @unless ($isFlat)
                        <span class="sap-nav-group-label">{{ $section['label'] }}</span>
                    @endunless

                    @foreach ($section['items'] as $group)
                        @if ($isFlat)
                            {{-- Chế độ PHẲNG: mọi mục hiện thẳng, 1 lần bấm là tới --}}
                            @if (! empty($group['label']))
                                <span class="sap-nav-group-label">{{ $group['label'] }}</span>
                            @endif

                            @foreach ($group['items'] as $item)
                                @php $count = $badgeFor($item['route'] ?? null); @endphp
                                <a class="sap-nav-link {{ $isActive($item['route'] ?? null) ? 'active' : '' }}"
                                   href="{{ $urlFor($item) }}">
                                    <i class="bi {{ $item['icon'] }}"></i>
                                    <span>{{ $item['label'] }}</span>
                                    @if ($count !== null)
                                        <span class="sap-nav-badge">{{ $count > 99 ? '99+' : $count }}</span>
                                    @endif
                                </a>
                            @endforeach
                        @else
                            {{-- Chế độ ACCORDION: nhóm có thể mở/đóng --}}
                            @php
                                $collapseId = 'nav-'.$section['key'].'-'.\Illuminate\Support\Str::slug($group['label'] ?? 'group');
                                $groupHasActive = collect($group['items'])->contains(
                                    fn ($child) => $isActive($child['route'] ?? null)
                                );
                            @endphp

                            <div class="sap-nav-collapse">
                                <button class="sap-nav-link sap-nav-collapse-toggle {{ $groupHasActive ? 'active' : '' }}"
                                        type="button"
                                        data-bs-toggle="collapse" data-bs-target="#{{ $collapseId }}"
                                        aria-expanded="{{ $groupHasActive ? 'true' : 'false' }}">
                                    <i class="bi {{ $group['icon'] ?? 'bi-folder2' }}"></i>
                                    <span>{{ $group['label'] }}</span>
                                    <i class="bi bi-chevron-down sap-nav-chevron ms-auto"></i>
                                </button>

                                <div class="collapse {{ $groupHasActive ? 'show' : '' }}" id="{{ $collapseId }}">
                                    @foreach ($group['items'] as $item)
                                        @php $count = $badgeFor($item['route'] ?? null); @endphp
                                        <a class="sap-nav-sublink {{ $isActive($item['route'] ?? null) ? 'active' : '' }}"
                                           href="{{ $urlFor($item) }}">
                                            <i class="bi {{ $item['icon'] }}"></i>
                                            <span>{{ $item['label'] }}</span>
                                            @if ($count !== null)
                                                <span class="sap-nav-badge">{{ $count > 99 ? '99+' : $count }}</span>
                                            @endif
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        @endforeach
    </nav>

    <div class="sap-sidebar-footer">
        <div class="sap-tenant-chip">
            <i class="bi bi-building"></i>
            <div>
                <small>Tổ chức</small>
                <strong>{{ $organization?->name ?? '—' }}</strong>
            </div>
        </div>
    </div>
</aside>

<div class="sap-sidebar-backdrop" data-sidebar-toggle></div>
