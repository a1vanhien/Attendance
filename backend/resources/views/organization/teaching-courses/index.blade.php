@extends('layouts.app')

@section('title', 'Khóa học của tôi')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Khóa học của tôi</h1>
            <p class="text-muted small mb-0">
                Mỗi khóa học gom sinh viên từ nhiều lớp học khác nhau — phiên điểm danh được mở ngay từ khóa học.
            </p>
        </div>

        {{-- Tạo khóa học: dùng trang riêng (KHÔNG popup) để có không gian đầy đủ. --}}
        <a href="{{ route('organization.teaching-courses.create') }}" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i>Tạo khóa học
        </a>
    </div>

    <div class="sap-card">
        <div class="sap-card-header sap-list-filter">
            <form method="GET" class="row g-2 flex-grow-1" style="max-width: 980px;" data-list-filter>
                <div class="col-md-4">
                    <input type="search" name="search" value="{{ request('search') }}"
                           class="form-control form-control-sm" placeholder="Tìm theo tên hoặc mã khóa học...">
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select form-control-sm">
                        <option value="">Tất cả trạng thái</option>
                        @foreach ($statuses as $status)
                            <option value="{{ $status }}" @selected(request('status') === $status)>
                                {{ \App\Models\TeachingCourse::statusLabel($status) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="class_id" class="form-select form-select-sm">
                        <option value="">Tất cả lớp</option>
                        @foreach ($filterClasses as $classroom)
                            <option value="{{ $classroom->id }}" @selected((int) request('class_id') === (int) $classroom->id)>
                                {{ $classroom->name }}
                            </option>
                        @endforeach
                    </select>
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
                        <th>Mã</th>
                        <th>Tên khóa học</th>
                        <th>Thời gian</th>
                        <th>Giảng viên</th>
                        <th>Số sinh viên</th>
                        <th>Phiên điểm danh</th>
                        <th>Trạng thái</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($courses as $course)
                        <tr>
                            <td><code class="small">{{ $course->code }}</code></td>
                            <td>
                                <a href="{{ route('organization.teaching-courses.show', $course) }}"
                                   class="fw-medium text-decoration-none">{{ $course->name }}</a>
                            </td>
                            <td class="small text-muted">
                                <span class="d-inline-flex align-items-center gap-1">
                                    <i class="bi bi-calendar-range"></i>
                                    {{ $course->dateRangeLabel() }}
                                </span>
                            </td>
                            <td class="small text-muted">{{ $course->teacher?->full_name ?? '—' }}</td>
                            <td>
                                <span class="badge text-bg-light border">{{ $course->members()->count() }}</span>
                            </td>
                            <td>
                                <span class="badge text-bg-light border">{{ $course->sessions()->count() }}</span>
                            </td>
                            <td>
                                @php
                                    $tone = match ($course->status) {
                                        'active' => 'text-bg-success',
                                        'planning' => 'text-bg-info',
                                        'finished' => 'text-bg-primary',
                                        'archived' => 'text-bg-secondary',
                                        default => 'text-bg-secondary',
                                    };
                                @endphp
                                <span class="badge {{ $tone }}">{{ \App\Models\TeachingCourse::statusLabel($course->status) }}</span>
                            </td>
                            <td class="text-end">
                                <x-action-menu id="teaching-course-{{ $course->id }}">
                                    <a class="dropdown-item"
                                       href="{{ route('organization.teaching-courses.show', $course) }}">
                                        <i class="bi bi-eye me-2"></i>Chi tiết
                                    </a>

                                    <a class="dropdown-item"
                                       href="{{ route('organization.teaching-courses.edit', $course) }}">
                                        <i class="bi bi-pencil me-2"></i>Sửa
                                    </a>

                                    {{-- Thêm sinh viên: MỞ POPUP (modal) — có tìm kiếm + lọc lớp/khoa. --}}
                                    <button class="dropdown-item" type="button"
                                            data-bs-toggle="modal"
                                            data-bs-target="#sap-enroll-modal"
                                            data-enroll-course="{{ $course->id }}"
                                            data-enroll-course-name="{{ $course->name }}"
                                            data-enroll-url="{{ route('organization.teaching-courses.members.available', $course) }}"
                                            data-enroll-store-url="{{ route('organization.teaching-courses.members.store', $course) }}">
                                        <i class="bi bi-person-plus me-2"></i>Thêm sinh viên
                                    </button>

                                    <form method="POST"
                                          action="{{ route('organization.teaching-courses.destroy', $course) }}"
                                          onsubmit="return confirm('Xoá khóa học \'{{ $course->name }}\'?');">
                                        @csrf
                                        @method('DELETE')
                                        <button class="dropdown-item text-danger" type="submit">
                                            <i class="bi bi-trash me-2"></i>Xoá
                                        </button>
                                    </form>
                                </x-action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                Chưa có khóa học nào. Bấm <strong>Tạo khóa học</strong> để bắt đầu.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($courses instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $courses->hasPages())
            <div class="sap-card-body border-top">
                @if ($courses instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                    {{ $courses->links() }}
                @endif
            </div>
        @endif
    </div>

    {{-- ============ POPUP: THÊM SINH VIÊN VÀO KHÓA HỌC ============ --}}
    @include('organization.teaching-courses.partials.enroll-modal')
@endsection
