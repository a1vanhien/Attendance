@extends('layouts.app')

@section('title', 'Lớp của tôi')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Lớp của tôi</h1>
            <p class="text-muted small mb-0">
                Các lớp bạn được phân công phụ trách tại {{ $organization->name }}.
            </p>
        </div>

        <div class="d-flex gap-2">
            @if ($totalPending > 0)
                <a href="{{ route('organization.adjustments.index', ['status' => 'pending']) }}"
                   class="btn btn-outline-warning btn-sm">
                    <i class="bi bi-hourglass-split me-1"></i>{{ $totalPending }} yêu cầu chờ duyệt
                </a>
            @endif
        </div>
    </div>

    @if ($classes->isEmpty())
        <div class="sap-card">
            <div class="sap-card-body text-center py-5">
                <i class="bi bi-journal-x fs-1 text-muted"></i>
                <p class="text-muted mb-0 mt-2">
                    Bạn chưa được phân công lớp nào. Quản trị tổ chức có thể gán bạn vào lớp
                    tại trang <strong>Thành viên</strong> hoặc <strong>Lớp / Khóa học</strong>.
                </p>
            </div>
        </div>
    @else
        @if ($sessions->isNotEmpty())
            <div class="sap-card mb-4">
                <div class="sap-card-header">
                    <h2 class="sap-card-title mb-0">
                        <i class="bi bi-broadcast me-1"></i>Phiên điểm danh đang mở / sắp diễn ra
                    </h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Phiên</th>
                                <th>Khóa học</th>
                                <th>Thời gian</th>
                                <th>Trạng thái</th>
                                <th class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($sessions as $session)
                                <tr>
                                    <td class="fw-medium">{{ $session->title }}</td>
                                    <td class="small">{{ $session->teachingCourse?->name ?? '—' }}</td>
                                    <td class="small text-muted">
                                        {{ $session->session_date?->format('d/m/Y') }}
                                        @if ($session->start_time)
                                            · {{ $session->start_time->format('H:i') }}
                                        @endif
                                    </td>
                                    <td>
                                        @if ($session->isOpen())
                                            <span class="badge text-bg-success">Đang mở</span>
                                        @else
                                            <span class="badge text-bg-info">Sắp diễn ra</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <x-action-menu id="teaching-session-{{ $session->id }}">
                                            @if ($session->isOpen())
                                                <a class="dropdown-item"
                                                   href="{{ route('organization.attendance.sessions.show', $session) }}">
                                                    <i class="bi bi-broadcast me-2"></i>Vào điểm danh
                                                </a>
                                            @else
                                                <a class="dropdown-item"
                                                   href="{{ route('organization.attendance.sessions.show', $session) }}">
                                                    <i class="bi bi-eye me-2"></i>Chi tiết
                                                </a>
                                            @endif
                                        </x-action-menu>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <div class="row g-3">
            @foreach ($classes as $classroom)
                @php
                    $classId = $classroom->getKey();
                    $stats = $statsByClass[$classId] ?? ['present' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'total' => 0];
                    $pending = $pendingByClass[$classId] ?? 0;
                    $students = $studentCounts[$classId] ?? 0;
                    $total = max(1, (int) $stats['total']);
                    $presentPct = (int) round($stats['present'] / $total * 100);
                    $latePct = (int) round($stats['late'] / $total * 100);
                    // "Vắng không phép" = không có phép (đã tách riêng "Vắng có phép").
                    $absentPct = (int) round($stats['absent'] / $total * 100);
                    $excusedPct = (int) round($stats['excused'] / $total * 100);
                @endphp
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="sap-card h-100">
                        <div class="sap-card-header d-flex align-items-center justify-content-between gap-2">
                            <div>
                                <h2 class="sap-card-title mb-0">{{ $classroom->name }}</h2>
                                <small class="text-muted">{{ $classroom->code }}</small>
                            </div>
                            @if ($pending > 0)
                                <a href="{{ route('organization.adjustments.index', ['status' => 'pending']) }}"
                                   class="badge text-bg-warning text-decoration-none">
                                    <i class="bi bi-hourglass-split me-1"></i>{{ $pending }} chờ duyệt
                                </a>
                            @endif
                        </div>

                        <div class="sap-card-body">
                            <div class="d-flex gap-3 small text-muted mb-3">
                                <span><i class="bi bi-people me-1"></i>{{ $students }} học sinh</span>
                                <span><i class="bi bi-calendar2-week me-1"></i>{{ $stats['total'] }} lượt điểm danh</span>
                            </div>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="text-muted">Đúng giờ</span>
                                    <span class="fw-medium">{{ $presentPct }}%</span>
                                </div>
                                <div class="progress" style="height:6px;">
                                    <div class="progress-bar bg-success" style="width:{{ $presentPct }}%"></div>
                                </div>
                            </div>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="text-muted">Đi muộn</span>
                                    <span class="fw-medium">{{ $latePct }}%</span>
                                </div>
                                <div class="progress" style="height:6px;">
                                    <div class="progress-bar bg-warning" style="width:{{ $latePct }}%"></div>
                                </div>
                            </div>

                            <div class="mb-2">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="text-muted">Vắng không phép</span>
                                    <span class="fw-medium">{{ $absentPct }}%</span>
                                </div>
                                <div class="progress" style="height:6px;">
                                    <div class="progress-bar bg-danger" style="width:{{ $absentPct }}%"></div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="text-muted">Vắng có phép</span>
                                    <span class="fw-medium">{{ $excusedPct }}%</span>
                                </div>
                                <div class="progress" style="height:6px;">
                                    <div class="progress-bar" style="width:{{ $excusedPct }}%;background-color:#db2777"></div>
                                </div>
                            </div>

                            <div class="d-flex gap-2">
                                <a href="{{ route('organization.classes.members', $classroom) }}"
                                   class="btn btn-sm btn-outline-secondary">Danh sách lớp</a>
                                <a href="{{ route('organization.attendance.sessions.index', ['class_id' => $classId]) }}"
                                   class="btn btn-sm btn-outline-primary">Kết quả</a>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endsection
