@extends('layouts.app')

@section('title', 'Tổ chức')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Quản lý tổ chức</h1>
            <p class="text-muted small mb-0">Duyệt, khóa và theo dõi tất cả tổ chức trên nền tảng.</p>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @php
            $cards = [
                ['Tổng tổ chức', $stats['total'], 'bi-building', 'is-blue'],
                ['Đang hoạt động', $stats['active'], 'bi-check-circle', 'is-green'],
                ['Chờ duyệt', $stats['pending'], 'bi-hourglass-split', 'is-amber'],
                ['Tạm khóa', $stats['suspended'], 'bi-lock', 'is-slate'],
            ];
        @endphp
        @foreach ($cards as [$label, $value, $icon, $tone])
            <div class="col-6 col-xl-3">
                <div class="sap-card h-100">
                    <div class="sap-card-body d-flex align-items-center gap-3">
                        <span class="sap-stat-icon {{ $tone }}"><i class="bi {{ $icon }}"></i></span>
                        <div class="sap-stat">
                            <span class="sap-stat-label">{{ $label }}</span>
                            <span class="sap-stat-value">{{ number_format($value) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="sap-card mb-4">
        <div class="sap-card-header sap-list-filter">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 720px;" data-list-filter>
                <div class="col-md-5">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm theo tên, slug, email...">
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>
                                {{ \App\Models\Organization::statusLabel($status) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="type" class="form-select form-select-sm">
                        <option value="">Tất cả loại</option>
                        @foreach ($types as $type)
                            <option value="{{ $type }}" @selected(request('type') === $type)>
                                {{ \App\Models\Organization::typeLabel($type) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-sm btn-primary w-100" type="submit">
                        <i class="bi bi-funnel"></i> Lọc
                    </button>
                </div>
            </form>
        </div>

        <div class="table-responsive" data-live-search>
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Tổ chức</th>
                        <th>Loại</th>
                        <th>Gói dịch vụ</th>
                        <th>Trạng thái</th>
                        <th>Ngày tạo</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($organizations as $organization)
                        @php
                            $subscription = $organization->activeSubscription();
                        @endphp
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="sap-avatar" style="width:32px;height:32px;font-size:.75rem;">
                                        {{ strtoupper(mb_substr($organization->name, 0, 1)) }}
                                    </span>
                                    <div>
                                        <a href="{{ route('platform.organizations.show', $organization) }}"
                                           class="text-decoration-none fw-medium d-block">
                                            {{ $organization->name }}
                                        </a>
                                        <small class="text-muted">{{ $organization->slug }}</small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                {{ \App\Models\Organization::typeLabel($organization->type) }}
                                @if ($organization->isSchool())
                                    <span class="badge text-bg-info ms-1">Trường học</span>
                                @endif
                            </td>
                            <td>
                                @if ($subscription)
                                    <span class="badge text-bg-light border">{{ $subscription->plan?->name ?? '—' }}</span>
                                @else
                                    <span class="text-muted small">Chưa có</span>
                                @endif
                            </td>
                            <td>
                                @php
                                    $tone = match ($organization->status) {
                                        'active' => 'text-bg-success',
                                        'pending' => 'text-bg-warning',
                                        'suspended' => 'text-bg-danger',
                                        default => 'text-bg-secondary',
                                    };
                                @endphp
                                <span class="badge {{ $tone }}">
                                    {{ \App\Models\Organization::statusLabel($organization->status) }}
                                </span>
                            </td>
                            <td class="text-muted small">{{ $organization->created_at?->format('d/m/Y') }}</td>
                            <td class="text-end">
                                <x-action-menu id="platform-org-{{ $organization->id }}">
                                    @if ($organization->status === 'pending')
                                        <form method="POST" action="{{ route('platform.organizations.approve', $organization) }}">
                                            @csrf
                                            <button class="dropdown-item text-success" type="submit">
                                                <i class="bi bi-check-lg me-2"></i>Duyệt tổ chức
                                            </button>
                                        </form>
                                    @endif

                                    @if ($organization->status === 'active')
                                        <form method="POST" action="{{ route('platform.organizations.suspend', $organization) }}">
                                            @csrf
                                            <button class="dropdown-item text-danger" type="submit">
                                                <i class="bi bi-lock me-2"></i>Khóa tổ chức
                                            </button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('platform.organizations.reactivate', $organization) }}">
                                            @csrf
                                            <button class="dropdown-item text-success" type="submit">
                                                <i class="bi bi-unlock me-2"></i>Kích hoạt lại
                                            </button>
                                        </form>
                                    @endif
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có tổ chức nào.'" icon="bi-building" :colspan="6" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($organizations instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $organizations->hasPages())
            <div class="sap-card-body border-top">
                {{ $organizations->links() }}
            </div>
        @endif
    </div>
@endsection
