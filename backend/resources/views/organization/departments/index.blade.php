@extends('layouts.app')

@section('title', 'Phòng ban / Khoa')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Cơ cấu tổ chức</h1>
            <p class="text-muted small mb-0">
                Khoa, phòng ban, bộ môn của <strong>{{ $organization->name }}</strong>.
            </p>
        </div>

        <a href="{{ route('organization.settings.index', ['tab' => 'structure']) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-sliders me-1"></i>Mở trong Cài đặt tổ chức
        </a>
    </div>

    <div class="sap-card">
        <div class="sap-card-header">
            <h2 class="sap-card-title">Danh sách đơn vị</h2>
            <span class="badge text-bg-light border">{{ $tree->count() }} cấp gốc</span>
        </div>

        <div class="sap-card-body">
            @include('organization.settings.partials.structure')
        </div>
    </div>
@endsection
