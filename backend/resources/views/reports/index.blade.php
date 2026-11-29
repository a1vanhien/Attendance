@extends('layouts.app')

@section('title', 'Báo cáo điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Báo cáo điểm danh</h1>
            <p class="text-muted small mb-0">
                Tổng hợp theo {{ strtolower($vertical->unitLabel ?? 'đơn vị') }}, {{ strtolower($vertical->classLabel ?? 'lớp') }}, khóa học, giảng viên và thành viên —
                {{ $organization->name }}
            </p>
        </div>
    </div>

    {{-- Tabs: Tổng quan / Xuất Excel / Ảnh chụp --}}
    <ul class="nav nav-tabs mb-3">
        @foreach ($tabs as $item)
            <li class="nav-item">
                <a class="nav-link {{ $tab === $item['key'] ? 'active' : '' }}"
                   href="{{ route('reports.overview', ['tab' => $item['key']]) }}">
                    <i class="bi {{ $item['icon'] }} me-1"></i>{{ $item['label'] }}
                </a>
            </li>
        @endforeach
    </ul>

    @include('reports.partials.'.$tab)
@endsection
