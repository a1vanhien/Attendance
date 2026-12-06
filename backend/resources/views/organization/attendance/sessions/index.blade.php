@extends('layouts.app')

@section('title', 'Phiên điểm danh')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0 fw-semibold">Phiên điểm danh</h1>

        @can('attendance.sessions.create')
            <a href="{{ route('organization.attendance.sessions.index', ['tab' => 'create']) }}"
               class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i>Tạo phiên
            </a>
        @endcan
    </div>

    @if ($mode === 'list')
        {{-- ============ DANH SÁCH PHIÊN ============ --}}
        <div class="sap-card">
            <div class="sap-card-header sap-list-filter">
                <form method="GET" class="row g-2 flex-grow-1" style="max-width: 900px;" data-list-filter>
                    <div class="col-md-3">
                        <input type="search" name="search" value="{{ request('search') }}"
                               class="form-control form-control-sm" placeholder="Tìm tên hoặc mã phiên...">
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select form-control-sm">
                            <option value="">Tất cả trạng thái</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected(request('status') === $status)>
                                    {{ \App\Services\Attendance\AttendanceSessionService::statusLabel($status) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="date" name="date" value="{{ request('date') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2">
                        <button class="btn btn-sm btn-primary w-100" type="submit">
                            <i class="bi bi-funnel me-1"></i>Lọc
                        </button>
                    </div>
                </form>
            </div>

            <div class="table-responsive" data-live-search>
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Mã phiên</th>
                            <th>Tiêu đề</th>
                            <th>Thời gian</th>
                            <th>Phương thức</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($sessions as $session)
                            <tr>
                                <td><code class="small">{{ $session->session_code }}</code></td>
                                <td class="fw-medium">{{ $session->title }}</td>
                                <td class="small text-muted">
                                    {{ $session->session_date?->format('d/m/Y') }}<br>
                                    <span>
                                        {{ $session->start_time?->format('H:i') }}
                                        @if ($session->end_time)
                                            – {{ $session->end_time->format('H:i') }}
                                        @endif
                                    </span>
                                </td>
                                <td>
                                    @foreach ($session->allowed_methods as $method)
                                        <span class="badge text-bg-light border me-1">
                                            {{ \App\Http\Controllers\Web\Organization\AttendanceMethodController::methodLabel($method) }}
                                        </span>
                                    @endforeach
                                </td>
                                <td>
                                    @php
                                        $tone = match ($session->status) {
                                            'open' => 'text-bg-success',
                                            'scheduled' => 'text-bg-info',
                                            'closed' => 'text-bg-secondary',
                                            default => 'text-bg-danger',
                                        };
                                    @endphp
                                    <span class="badge {{ $tone }}">
                                        {{ \App\Services\Attendance\AttendanceSessionService::statusLabel($session->status) }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <x-action-menu id="session-{{ $session->id }}">
                                        <a class="dropdown-item"
                                           href="{{ route('organization.attendance.sessions.show', $session) }}">
                                            <i class="bi bi-eye me-2"></i>Chi tiết
                                        </a>

                                        @can('attendance.sessions.update')
                                            {{-- Sửa: mở form sửa NGAY TRONG TRANG (không dùng popup,
                                                 tránh 2 modal chồng lên nhau). --}}
                                            <a class="dropdown-item"
                                               href="{{ route('organization.attendance.sessions.index', ['edit' => $session->id]) }}">
                                                <i class="bi bi-pencil me-2"></i>Sửa
                                            </a>
                                        @endcan
                                    </x-action-menu>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="p-0 border-0">
                                    <x-empty-state :message="'Chưa có phiên điểm danh nào.'" icon="bi-calendar2-week" :colspan="6" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($sessions instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $sessions->hasPages())
                <div class="sap-card-body border-top">
                    @if ($sessions instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                        {{ $sessions->links() }}
                    @endif
                </div>
            @endif
        </div>
    @else
        {{-- ============ TẠO / SỬA PHIÊN (dùng chung 1 form) ============ --}}
        <div class="sap-card mb-3">
            <div class="sap-card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h2 class="sap-card-title mb-0">
                    <i class="bi bi-{{ $editing ? 'pencil' : 'plus-lg' }} me-1"></i>
                    {{ $editing ? 'Cập nhật phiên điểm danh' : 'Tạo phiên điểm danh' }}
                </h2>

                <a href="{{ route('organization.attendance.sessions.index') }}"
                   class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Danh sách
                </a>
            </div>
            <div class="sap-card-body">
                <form method="POST"
                      id="sap-session-form"
                      action="{{ $editing
                          ? route('organization.attendance.sessions.update', $editing)
                          : route('organization.attendance.sessions.store') }}">
                    @csrf
                    @if ($editing)
                        @method('PUT')
                    @endif

                    @include('organization.attendance.sessions.partials.form-fields', [
                        'session' => $editing,
                        'methodOptions' => $methodOptions,
                        'selectedParticipants' => $selectedParticipants,
                    ])
                </form>
            </div>
        </div>
    @endif

    {{-- MODULE DÙNG CHUNG: popup chọn sinh viên (dùng cho "Danh sách tham gia") --}}
    <x-student-picker-modal
        id="sap-participant-picker"
        title="Chọn sinh viên tham gia"
        title-prefix="Danh sách tham gia — "
        input-name="participant_ids[]"
        submit-label="Dùng danh sách này"
        disabled-label="Đã chọn"
        :departments="$departments" />
@endsection

@push('scripts')
    @include('organization.attendance.sessions.partials.form-script')
@endpush
