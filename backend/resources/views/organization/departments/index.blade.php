@extends('layouts.app')

@section('title', 'Cấu trúc tổ chức')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Cấu trúc tổ chức</h1>
            <p class="text-muted small mb-0">
                Khoa → Ngành của <strong>{{ $organization->name }}</strong>.
            </p>
        </div>
    </div>

    <div class="sap-card">
        <div class="sap-card-body">
            @include('organization.settings.partials.departments')
        </div>
    </div>
@endsection
