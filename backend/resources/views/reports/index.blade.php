@extends('layouts.app')

@section('title', 'Thống kê')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0 fw-semibold">
            Thống kê
            <span class="text-muted fw-normal small ms-1">{{ $groupByOptions[$groupBy] }}</span>
        </h1>

        @can('reports.export')
            <div class="dropdown">
                <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button"
                        data-bs-toggle="dropdown" aria-expanded="false">
                    <i class="bi bi-download me-1"></i>Tải xuống
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li>
                        <a class="dropdown-item" href="{{ route('reports.download', array_merge($filter->toQuery(), ['format' => 'excel'])) }}">
                            <i class="bi bi-file-earmark-excel me-2"></i>Excel (.xlsx)
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item" href="{{ route('reports.download', array_merge($filter->toQuery(), ['format' => 'pdf'])) }}">
                            <i class="bi bi-file-earmark-pdf me-2"></i>PDF (.pdf)
                        </a>
                    </li>
                </ul>
            </div>
        @endcan
    </div>

    @include('reports.partials.tab')
@endsection
