@extends('layouts.app')

@section('title', 'Bảo mật tổ chức')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Bảo mật tổ chức</h1>
            <p class="text-muted small mb-0">
                Chính sách đăng nhập &amp; bảo vệ tài khoản cho <strong>{{ $organization->name }}</strong>.
            </p>
        </div>

        <a href="{{ route('organization.settings.index', ['tab' => 'security']) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-sliders me-1"></i>Mở trong Cài đặt tổ chức
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Chính sách</h2>
                </div>

                <div class="sap-card-body">
                    @include('organization.settings.partials.security')
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Lịch sử đăng nhập gần đây</h2>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Thời điểm</th>
                                <th>Email</th>
                                <th>IP</th>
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
                                    <td class="small font-monospace">{{ $attempt->ip_address ?? '—' }}</td>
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
                                    <td colspan="4" class="p-0 border-0">
                                        <x-empty-state :message="'Chưa có lần đăng nhập nào.'" icon="bi-shield-check" :colspan="4" />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="sap-card mt-3">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Xác thực 2 yếu tố của bạn</h2>
                </div>
                <div class="sap-card-body">
                    @php $currentUser = auth()->user(); @endphp
                    @if ($currentUser?->mfa_enabled_at)
                        <p class="small text-muted">
                            <i class="bi bi-shield-check text-success"></i>
                            2FA đang bật (từ {{ $currentUser->mfa_enabled_at->format('d/m/Y') }}).
                        </p>
                        <form method="POST" action="{{ route('mfa.disable') }}">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger btn-sm">
                                <i class="bi bi-shield-slash me-1"></i>Tắt 2FA
                            </button>
                        </form>
                    @else
                        <p class="small text-muted mb-2">Tài khoản của bạn chưa bật xác thực 2 yếu tố.</p>
                        <a href="{{ route('mfa.setup') }}" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-shield-plus me-1"></i>Thiết lập 2FA
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
