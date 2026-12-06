@extends('layouts.app')

@section('title', 'Thông báo')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Thông báo</h1>
            <p class="text-muted small mb-0">
                @if ($unreadCount > 0)
                    {{ $unreadCount }} thông báo chưa đọc.
                @else
                    Bạn đã đọc hết thông báo.
                @endif
                @if ($organization)
                    · {{ $organization->name }}
                @endif
            </p>
        </div>

        @if ($unreadCount > 0)
            <form method="POST" action="{{ route('notifications.read-all') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-check2-all me-1"></i>Đánh dấu đã đọc tất cả
                </button>
            </form>
        @endif
    </div>

    <div class="sap-card">
        <div class="sap-card-header">
            <h2 class="sap-card-title mb-0">Danh sách</h2>

            <form method="GET" class="d-flex">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Tất cả</option>
                    <option value="unread" @selected(request('status') === 'unread')>Chưa đọc</option>
                    <option value="read" @selected(request('status') === 'read')>Đã đọc</option>
                </select>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 40px;"></th>
                        <th>Tiêu đề</th>
                        <th>Nội dung</th>
                        <th>Thời điểm</th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($notifications as $notification)
                        @php
                            $icon = match ($notification->severity) {
                                'warning' => 'bi-exclamation-triangle text-bg-warning',
                                'critical' => 'bi-exclamation-octagon text-bg-danger',
                                default => 'bi-info-circle text-bg-info',
                            };
                        @endphp
                        <tr class="{{ $notification->read_at ? '' : 'table-light' }}">
                            <td>
                                <span class="badge {{ $icon }}"><i class="bi {{ explode(' ', $icon)[0] }}"></i></span>
                            </td>
                            <td class="fw-medium">{{ $notification->title }}</td>
                            <td class="small text-muted">{{ Str::limit($notification->body, 140) }}</td>
                            <td class="small text-muted">{{ $notification->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="text-end">
                                @if ($notification->action_url)
                                    <a href="{{ $notification->action_url }}" class="btn btn-sm btn-link p-0">Mở</a>
                                @endif
                                @unless ($notification->read_at)
                                    <form method="POST" action="{{ route('notifications.read', $notification) }}" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-link p-0">Đánh dấu đã đọc</button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">Chưa có thông báo nào.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($notifications instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $notifications->hasPages())
            <div class="sap-card-body border-top">
                @if ($notifications instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $notifications->links() }}
                @endif
            </div>
        @endif
    </div>
@endsection
