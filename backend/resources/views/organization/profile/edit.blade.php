@extends('layouts.app')

@section('title', 'Hồ sơ tổ chức')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Hồ sơ tổ chức</h1>
            <p class="text-muted small mb-0">
                Thông tin hiển thị, thương hiệu và liên hệ của <strong>{{ $organization->name }}</strong>.
            </p>
        </div>

        <a href="{{ route('organization.settings.index', ['tab' => 'profile']) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-sliders me-1"></i>Mở trong Cài đặt tổ chức
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-8">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thông tin</h2>
                </div>

                <div class="sap-card-body">
                    @include('organization.settings.partials.profile')
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-4">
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
        </div>
    </div>
@endsection
