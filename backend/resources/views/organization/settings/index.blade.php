@extends('layouts.app')

@section('title', 'Cài đặt tổ chức')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Cài đặt tổ chức</h1>
            <p class="text-muted small mb-0">
                Mọi cấu hình của <strong>{{ $organization->name }}</strong> gom trong một chỗ.
            </p>
        </div>
    </div>

    {{-- Tabs --}}
    <ul class="nav nav-tabs mb-3">
        @foreach ($tabs as $tab)
            <li class="nav-item">
                <a class="nav-link {{ $current === $tab['key'] ? 'active' : '' }}"
                   href="{{ route('organization.settings.index', ['tab' => $tab['key']]) }}">
                    <i class="bi {{ $tab['icon'] }} me-1"></i>{{ $tab['label'] }}
                </a>
            </li>
        @endforeach
    </ul>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">
                        @switch($current)
                            @case('profile')
                                Thông tin tổ chức
                                @break
                            @case('branding')
                                Màu sắc & mẫu thông báo
                                @break
                            @case('security')
                                Chính sách bảo mật
                                @break
                            @case('methods')
                                Phương thức điểm danh
                                @break
                            @case('settings')
                                Giới hạn & phạm vi lớp
                                @break
                            @case('departments')
                                Cấu trúc: Khoa → Ngành → Lớp
                                @break
                            @default
                                Cơ cấu tổ chức
                        @endswitch
                    </h2>
                </div>

                <div class="sap-card-body">
                    @if ($current === 'profile')
                        @include('organization.settings.partials.profile')
                    @elseif ($current === 'branding')
                        @include('organization.settings.partials.branding')
                    @elseif ($current === 'security')
                        @include('organization.settings.partials.security')
                    @elseif ($current === 'methods')
                        @include('organization.settings.partials.methods')
                    @elseif ($current === 'settings')
                        @include('organization.settings.partials.structure')
                    @endif
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
            @if ($current === 'branding')
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Logo</h2>
                    </div>
                    <div class="sap-card-body">
                        @include('organization.settings.partials.logo')
                    </div>
                </div>
            @elseif ($current === 'security')
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Ảnh đại diện & sinh trắc học</h2>
                    </div>
                    <div class="sap-card-body">
                        <form method="POST" action="{{ route('organization.settings.avatar-policy') }}">
                            @csrf
                            @method('PUT')

                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       id="avatar_auto_from_face" name="avatar_auto_from_face" value="1"
                                       @checked(old('avatar_auto_from_face', $avatarAutoFromFace))>
                                <label class="form-check-label" for="avatar_auto_from_face">
                                    <span class="d-block fw-medium">Dùng ảnh chụp khuôn mặt làm ảnh đại diện</span>
                                    <span class="d-block small text-muted">
                                        Khi thành viên đăng ký khuôn mặt, ảnh chụp đầu tiên được lưu làm
                                        ảnh đại diện. Thành viên có thể tự thay hoặc xoá ảnh này.
                                    </span>
                                </label>
                            </div>

                            <div class="alert alert-light border small mt-3 mb-3">
                                <i class="bi bi-shield-lock me-1"></i>
                                Ảnh được lưu trên disk riêng tư, tách khỏi dữ liệu khuôn mặt đã mã hoá,
                                và mọi lần dùng đều được ghi nhận ký.
                            </div>

                            <button type="submit" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-check-lg me-1"></i>Lưu chính sách
                            </button>
                        </form>
                    </div>
                </div>

                <div class="sap-card mt-3">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Lịch sử đăng nhập gần đây</h2>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Thời điểm</th>
                                    <th>Email</th>
                                    <th>Kết quả</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($recentAttempts as $attempt)
                                    <tr>
                                        <td class="text-muted small text-nowrap">
                                            {{ $attempt->created_at?->format('d/m/Y H:i') }}
                                        </td>
                                        <td class="small">{{ $attempt->email }}</td>
                                        <td>
                                            @php
                                                $tone = match ($attempt->result) {
                                                    'success' => 'text-bg-success',
                                                    'blocked' => 'text-bg-warning',
                                                    default => 'text-bg-danger',
                                                };
                                            @endphp
                                            <span class="badge {{ $tone }}">{{ ucfirst($attempt->result) }}</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="text-center text-muted py-4">Chưa có lần đăng nhập nào.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            @elseif ($current === 'methods')
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Lưu ý</h2>
                    </div>
                    <div class="sap-card-body">
                        <ul class="small text-muted ps-3 mb-0">
                            <li class="mb-2">
                                Phương thức mặc định được áp dụng khi tạo phiên mới nếu không chọn thủ công.
                            </li>
                            <li class="mb-2">
                                Tắt phương thức không ảnh hưởng các phiên đang mở — mỗi phiên có cấu hình riêng.
                            </li>
                            <li>
                                Khuôn mặt và GPS sẽ khả dụng ở Giai đoạn 4 và Giai đoạn 5.
                            </li>
                        </ul>
                    </div>
                </div>
            @elseif ($current === 'settings')
                {{-- Tab "Cài đặt": liên kết tới các trang quản lý khác. --}}
                @php
                    $extraLinks = [
                        [
                            'route' => 'organization.members.index',
                            'params' => ['group' => 'accounts'],
                            'title' => 'Tài khoản quản trị',
                            'desc' => 'Cấp & đặt lại mật khẩu cho tài khoản quản trị.',
                            'icon' => 'bi-key',
                            'permission' => 'organization.accounts.manage',
                        ],
                        [
                            'route' => 'organization.notifications.index',
                            'title' => 'Gửi thông báo',
                            'desc' => 'Gửi thông báo hàng loạt tới thành viên.',
                            'icon' => 'bi-send',
                            'permission' => 'organization.notifications.broadcast',
                        ],
                    ];
                @endphp

                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Quản lý khác</h2>
                    </div>
                    <div class="sap-card-body">
                        <div class="d-flex flex-column gap-2">
                            @foreach ($extraLinks as $link)
                                @can($link['permission'])
                                    <a href="{{ route($link['route'], $link['params'] ?? []) }}"
                                       class="d-flex align-items-start gap-3 p-3 border rounded text-decoration-none">
                                        <span class="sap-avatar" style="width:36px;height:36px;font-size:.85rem;">
                                            <i class="bi {{ $link['icon'] }}"></i>
                                        </span>
                                        <span>
                                            <strong class="d-block small">{{ $link['title'] }}</strong>
                                            <small class="text-muted d-block">{{ $link['desc'] }}</small>
                                        </span>
                                    </a>
                                @endcan
                            @endforeach
                        </div>
                    </div>
                </div>
            @else
                <div class="sap-card">
                    <div class="sap-card-header">
                        <h2 class="sap-card-title">Thông tin nền tảng</h2>
                    </div>
                    <div class="sap-card-body">
                        <dl class="row small mb-0">
                            <dt class="col-5 text-muted fw-normal">Tên</dt>
                            <dd class="col-7">{{ $organization->name }}</dd>

                            <dt class="col-5 text-muted fw-normal">Slug</dt>
                            <dd class="col-7"><code>{{ $organization->slug }}</code></dd>

                            <dt class="col-5 text-muted fw-normal">Loại</dt>
                            <dd class="col-7">{{ \App\Models\Organization::typeLabel($organization->type) }}</dd>

                            <dt class="col-5 text-muted fw-normal">Trạng thái</dt>
                            <dd class="col-7">
                                <span class="badge text-bg-{{ $organization->isActive() ? 'success' : 'secondary' }}">
                                    {{ \App\Models\Organization::statusLabel($organization->status) }}
                                </span>
                            </dd>

                            <dt class="col-5 text-muted fw-normal">Múi giờ</dt>
                            <dd class="col-7">{{ $organization->timezone }}</dd>

                            <dt class="col-5 text-muted fw-normal">Ngôn ngữ</dt>
                            <dd class="col-7 text-uppercase">{{ $organization->locale }}</dd>
                        </dl>
                    </div>
                </div>
            @endif
        </div>
    </div>
@endsection
