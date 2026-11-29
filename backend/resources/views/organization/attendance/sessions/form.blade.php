@extends('layouts.app')

@php
    // Danh sách vùng điểm danh đã cấu hình của tổ chức (dùng cho bản đồ).
    $sessionFences = $fences->map(fn ($f): array => [
        'name' => $f->name,
        'latitude' => (float) $f->latitude,
        'longitude' => (float) $f->longitude,
        'radius_m' => (int) $f->radius_m,
        'is_default' => (bool) $f->is_default,
    ])->values();

    $sessionFencesJson = json_encode($sessionFences, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@endphp

@section('title', ($session && $session->exists) ? 'Sửa phiên điểm danh' : 'Tạo phiên điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">
                {{ ($session && $session->exists) ? 'Cập nhật phiên điểm danh' : 'Tạo phiên điểm danh' }}
            </h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.attendance.sessions.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách
                </a>
            </p>
        </div>
    </div>

    <form method="POST"
          action="{{ ($session && $session->exists)
              ? route('organization.attendance.sessions.update', $session)
              : route('organization.attendance.sessions.store') }}">
        @csrf
        @if ($session && $session->exists)
            @method('PUT')
        @endif

        @include('organization.attendance.sessions.partials.form-fields', [
            'session' => $session,
            'classes' => $classes,
            'methodOptions' => $methodOptions,
            'rosterClasses' => $rosterClasses,
            'selectedParticipants' => $selectedParticipants ?? [],
            'fences' => $fences,
            'sessionFencesJson' => $sessionFencesJson,
            'vertical' => $organization->vertical(),
            'isModal' => false,
        ])
    </form>
@endsection

@push('scripts')
    @include('organization.attendance.sessions.partials.form-script')
@endpush
