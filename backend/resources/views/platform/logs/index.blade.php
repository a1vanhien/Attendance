@extends('layouts.app')

@section('title', 'Nhật ký hoạt động')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Nhật ký hoạt động</h1>
            <p class="text-muted small mb-0">Theo dõi mọi hành động thay đổi dữ liệu trên nền tảng.</p>
        </div>
    </div>

    <div class="sap-card">
        <div class="sap-card-header">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 640px;">
                <div class="col-md-6">
                    <input type="search" name="action" value="{{ request('action') }}"
                           class="form-control form-control-sm" placeholder="Lọc theo hành động (VD: organization.approve)">
                </div>
                <div class="col-md-4">
                    <select name="organization_id" class="form-select form-select-sm">
                        <option value="">Tất cả tổ chức</option>
                        @foreach (\App\Models\Organization::query()->orderBy('name')->get() as $org)
                            <option value="{{ $org->id }}" @selected((int) request('organization_id') === $org->id)>{{ $org->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button class="btn btn-sm btn-primary w-100" type="submit"><i class="bi bi-funnel"></i> Lọc</button>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Thời gian</th>
                        <th>Hành động</th>
                        <th>Tổ chức</th>
                        <th>Người thực hiện</th>
                        <th>Mô tả</th>
                        <th>IP</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="text-muted small text-nowrap">{{ $log->created_at?->format('d/m/Y H:i:s') }}</td>
                            <td><code class="small">{{ $log->action }}</code></td>
                            <td class="small">{{ $log->organization_id ?? 'Nền tảng' }}</td>
                            <td class="small">{{ $log->actor_id ?? '—' }}</td>
                            <td class="text-muted small">{{ $log->description }}</td>
                            <td class="text-muted small">{{ $log->ip_address ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-0 border-0">
                                <x-empty-state :message="'Chưa có nhật ký nào.'" icon="bi-journal-text" :colspan="6" />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($logs instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $logs->hasPages())
            @if ($logs instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                <div class="sap-card-body border-top">{{ $logs->links() }}</div>
            @endif
        @endif
    </div>
@endsection
