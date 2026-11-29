@extends('layouts.app')

@section('title', 'Thương hiệu tổ chức')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Thương hiệu tổ chức</h1>
            <p class="text-muted small mb-0">
                Logo, màu sắc &amp; mẫu thông báo của <strong>{{ $organization->name }}</strong>.
            </p>
        </div>

        <a href="{{ route('organization.settings.index', ['tab' => 'branding']) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-sliders me-1"></i>Mở trong Cài đặt tổ chức
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Màu sắc &amp; mẫu thông báo</h2>
                </div>

                <div class="sap-card-body">
                    @include('organization.settings.partials.branding')
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Logo</h2>
                </div>

                <div class="sap-card-body">
                    @include('organization.settings.partials.logo')
                </div>
            </div>
        </div>
    </div>
@endsection
