@extends('layouts.app')

@section('title', 'Tài khoản')

@section('content')
    @php
        // Tab đang chọn — server đã kiểm tra quyền.
        $currentGroup = $group ?? 'teachers';

        // Nhãn + hành động thêm theo từng tab.
        $addLabel = match ($currentGroup) {
            'teachers' => 'Thêm '.$vertical->teacherLabel,
            'students' => 'Thêm '.$vertical->studentLabel,
            'accounts' => 'Thêm tài khoản Quản trị viên',
            default => 'Thêm thành viên',
        };

        $tabUrl = function (string $group) {
            $params = request()->except(['group', 'page', 'modal', 'edit']);
            $params['group'] = $group;
            return route('organization.members.index', $params);
        };
    @endphp

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h5 mb-0 fw-semibold">Tài khoản</h1>

        @php
            // Quyền hiển thị nút thêm theo tab.
            $canAdd = match ($currentGroup) {
                'teachers' => $canManageAll || $canManageTeachers,
                'students' => $canManageAll || $canManageStudents,
                'accounts' => $canManageAccounts,
                default => false,
            };
        @endphp

        @if ($canAdd)
            <div class="d-flex gap-2">
                @if ($currentGroup !== 'accounts')
                    <a href="{{ route('organization.members.import') }}" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-upload me-1"></i>Import danh sách
                    </a>

                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal"
                            data-bs-target="#member-form-modal">
                        <i class="bi bi-person-plus me-1"></i>{{ $addLabel }}
                    </button>
                @else
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal"
                            data-bs-target="#account-form-modal">
                        <i class="bi bi-person-plus me-1"></i>{{ $addLabel }}
                    </button>
                @endif
            </div>
        @endif
    </div>

    @if (session('temporary_password'))
        @php $temp = session('temporary_password'); @endphp
        <div class="alert alert-success">
            <h2 class="h6 fw-semibold mb-1">
                <i class="bi bi-key me-1"></i>Tài khoản "{{ $temp['name'] }}" đã được tạo
            </h2>
            <p class="small mb-1">
                Email đăng nhập: <code>{{ $temp['email'] }}</code><br>
                Mật khẩu ban đầu: <code class="fw-semibold">{{ $temp['password'] }}</code>
            </p>
            <p class="small mb-0">
                Hãy gửi thông tin này cho người dùng — hệ thống sẽ bắt họ đổi mật khẩu ở lần đăng nhập đầu tiên.
            </p>
        </div>
    @endif

    {{-- Tabs: Giảng viên / Học sinh / Tài khoản quản trị --}}
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link {{ $currentGroup === 'teachers' ? 'active' : '' }}"
               href="{{ $tabUrl('teachers') }}">
                <i class="bi bi-person-badge me-1"></i>{{ $vertical->teacherLabel ?? 'Giáo viên' }}
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link {{ $currentGroup === 'students' ? 'active' : '' }}"
               href="{{ $tabUrl('students') }}">
                <i class="bi bi-mortarboard me-1"></i>{{ $vertical->studentLabel ?? 'Học sinh' }}
            </a>
        </li>
        @if ($canManageAccounts || $canResetAccountPassword)
            <li class="nav-item">
                <a class="nav-link {{ $currentGroup === 'accounts' ? 'active' : '' }}"
                   href="{{ $tabUrl('accounts') }}">
                    <i class="bi bi-key me-1"></i>Tài khoản quản trị
                </a>
            </li>
        @endif
    </ul>

    @if ($currentGroup === 'accounts' && $adminAccounts !== null)
        @include('organization.members.partials.accounts')
    @else
        <div class="sap-card">
            {{-- Thanh tìm kiếm + bộ lọc → đã hợp nhất vào overlay "Tìm kiếm nhanh"
                 (góc trên bên phải). Form VẪN giữ trong DOM để JS đọc được
                 danh sách bộ lọc của tab này. --}}
            <div class="sap-card-header sap-list-filter">
                <form method="GET" class="row g-2 flex-grow-1" style="max-width: 860px;" data-list-filter>
                    <input type="hidden" name="group" value="{{ $currentGroup }}">
                    <div class="col-md-4">
                        <input type="search" name="search" value="{{ request('search') }}"
                               class="form-control form-control-sm" placeholder="Tìm tên, mã, email...">
                    </div>
                    <div class="col-md-3">
                        <select name="department_id" class="form-select form-control-sm">
                            <option value="">Tất cả đơn vị</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->getKey() }}" @selected((int) request('department_id') === $department->getKey())>
                                    {{ $department->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="role_id" class="form-select form-control-sm">
                            <option value="">Tất cả vai trò</option>
                            @foreach ($organizationRoles as $role)
                                <option value="{{ $role->getKey() }}" @selected((int) request('role_id') === $role->getKey())>
                                    {{ $role->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select form-control-sm">
                            <option value="">Tất cả trạng thái</option>
                            @foreach ($statuses as $status)
                                <option value="{{ $status }}" @selected(request('status') === $status)>
                                    {{ \App\Models\OrganizationMember::statusLabel($status) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-1">
                        <button class="btn btn-sm btn-primary w-100" type="submit" title="Lọc">
                            <i class="bi bi-funnel"></i>
                        </button>
                    </div>
                </form>
            </div>

            <div class="table-responsive" data-live-search>
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Mã</th>
                            <th>Họ tên</th>
                            <th>Vai trò</th>
                            <th>Đơn vị</th>
                            <th>Email</th>
                            <th>Lớp</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($members as $member)
                            @php
                                $isTeacher = $member->isTeacher();
                                $isStudent = $member->isStudent();
                                $canManageThis = $canManageAll
                                    || ($isTeacher && $canManageTeachers)
                                    || ($isStudent && $canManageStudents);
                                $assignedClasses = $isTeacher
                                    ? $member->teachingAssignments->pluck('class')->filter()->unique('id')
                                    : collect();
                                $assignedIds = $assignedClasses->pluck('id')->map(fn ($id) => (int) $id)->all();
                                // Lớp đang học của sinh viên (bảng `class_members`).
                                $enrolledClasses = $isStudent
                                    ? $member->classes->unique('id')
                                    : collect();
                            @endphp
                            <tr>
                                <td><code class="small">{{ $member->member_code }}</code></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <x-avatar :member="$member" :size="30" />
                                        <span class="fw-medium">{{ $member->full_name }}</span>
                                    </div>
                                </td>
                                <td class="small">
                                    @if ($member->role)
                                        {{-- Chỉ hiển thị TÊN VAI TRÒ — không lặp lại nhãn nhóm
                                             người (Sinh viên / Giảng viên…) vì vai trò đã
                                             nói đủ ý. --}}
                                        <span class="badge text-bg-light border">{{ $member->role->name }}</span>
                                    @else
                                        <span class="text-muted small">—</span>
                                    @endif
                                </td>
                                <td class="small text-muted">{{ $member->department?->name ?? '—' }}</td>
                                <td class="small text-muted">{{ $member->email ?? '—' }}</td>
                                <td>
                                    @forelse ($assignedClasses as $classroom)
                                        <span class="badge text-bg-light border me-1">{{ $classroom->name }}</span>
                                    @empty
                                        @forelse ($enrolledClasses as $classroom)
                                            <span class="badge text-bg-light border me-1">{{ $classroom->name }}</span>
                                        @empty
                                            <span class="text-muted small">—</span>
                                        @endforelse
                                    @endforelse
                                </td>
                                <td>
                                    @php
                                        $tone = match ($member->status) {
                                            'active' => 'text-bg-success',
                                            'suspended' => 'text-bg-danger',
                                            'graduated' => 'text-bg-primary',
                                            default => 'text-bg-secondary',
                                        };
                                    @endphp
                                    <span class="badge {{ $tone }}">
                                        {{ \App\Models\OrganizationMember::statusLabel($member->status) }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    @php
                                        $canAssignClasses = $isTeacher
                                            && ($canManageTeachers || $canAssignTeachers)
                                            && $classes->isNotEmpty();
                                    @endphp

                                    @if ($canAssignClasses || $canManageThis)
                                        {{-- Menu thao tác 3 chấm — gộp toàn bộ thao tác của dòng.
                                             Menu được portal ra `body` (xem resources/js/action-menu.js)
                                             để không bị khung bảng cuộn cắt mất. --}}
                                        <div class="dropdown">
                                            <button class="btn btn-sm btn-outline-secondary"
                                                    type="button"
                                                    data-sap-menu-toggle="{{ $member->id }}"
                                                    aria-expanded="false" title="Thao tác">
                                                <i class="bi bi-three-dots-vertical"></i>
                                            </button>

                                            <div class="dropdown-menu dropdown-menu-end"
                                                 data-sap-menu data-sap-menu-for="{{ $member->id }}">
                                                @if ($canAssignClasses)
                                                    <button class="dropdown-item" type="button"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#classes-{{ $member->id }}">
                                                        <i class="bi bi-journal-bookmark me-2"></i>
                                                        Phân công lớp phụ trách
                                                    </button>
                                                @endif

                                                @if ($canManageThis)
                                                    {{-- Luôn mang `group` để modal sửa dùng đúng vai trò
                                                         của tab đang mở (sinh viên ≠ giảng viên). --}}
                                                    <a class="dropdown-item"
                                                       href="{{ route('organization.members.edit', $member, ['group' => $currentGroup]) }}">
                                                        <i class="bi bi-pencil me-2"></i>
                                                        Sửa hồ sơ
                                                    </a>

                                                    <hr class="dropdown-divider">

                                                    <form method="POST"
                                                          action="{{ route('organization.members.reset-password', $member) }}"
                                                          onsubmit="return confirm('Đặt lại mật khẩu theo ngày sinh cho \'{{ $member->full_name }}\'?');">
                                                        @csrf
                                                        <button class="dropdown-item" type="submit">
                                                            <i class="bi bi-key me-2"></i>
                                                            Đặt lại mật khẩu theo ngày sinh
                                                        </button>
                                                    </form>

                                                    {{-- RESET 2FA — tài khoản có tài khoản đăng nhập & đang bật 2FA. --}}
                                                    @if ($canResetMfa && $member->user?->mfa_enabled_at)
                                                        <form method="POST"
                                                              action="{{ route('mfa.reset', $member->user) }}"
                                                              onsubmit="return confirm('Reset xác thực 2 yếu tố cho \'{{ $member->full_name }}\'?\n\nTài khoản sẽ phải thiết lập lại ứng dụng xác thực ở lần đăng nhập kế tiếp.');">
                                                            @csrf
                                                            <button class="dropdown-item" type="submit">
                                                                <i class="bi bi-shield-exclamation me-2"></i>
                                                                Reset xác thực 2 yếu tố
                                                            </button>
                                                        </form>
                                                    @endif

                                                    @if ($member->status !== 'resigned')
                                                        <form method="POST"
                                                              action="{{ route('organization.members.resign', $member) }}"
                                                              onsubmit="return confirm('Đánh dấu \'{{ $member->full_name }}\' đã rời tổ chức?');">
                                                            @csrf
                                                            <button class="dropdown-item text-warning" type="submit">
                                                                <i class="bi bi-box-arrow-right me-2"></i>
                                                                Đánh dấu rời tổ chức
                                                            </button>
                                                        </form>
                                                    @endif
                                                @endif
                                            </div>
                                        </div>
                                    @endif
                                </td>
                            </tr>

                            @if ($isTeacher && ($canManageTeachers || $canAssignTeachers) && $classes->isNotEmpty())
                                <div class="modal fade" id="classes-{{ $member->id }}" tabindex="-1" aria-hidden="true"
                                     aria-labelledby="classes-{{ $member->id }}-label">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <form method="POST" action="{{ route('organization.members.classes.sync', $member) }}">
                                                @csrf
                                                @method('PUT')

                                                <div class="modal-header">
                                                    <h5 class="modal-title" id="classes-{{ $member->id }}-label">
                                                        Lớp phụ trách — "{{ $member->full_name }}"
                                                    </h5>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal"
                                                            aria-label="Đóng"></button>
                                                </div>

                                                <div class="modal-body">
                                                    <p class="small text-muted">
                                                        Tối đa <strong>{{ $maxClassesPerTeacher }}</strong> lớp —
                                                        cấu hình trong Cài đặt tổ chức.
                                                    </p>
                                                    @foreach ($classes as $classroom)
                                                        @php
                                                            // Giảng viên chỉ phụ trách lớp TRONG KHOA của mình.
                                                            $sameDepartment = $member->department_id === null
                                                                || (int) ($classroom->department_id ?? 0) === (int) $member->department_id;
                                                        @endphp
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="checkbox" name="classes[]"
                                                                   value="{{ $classroom->code }}"
                                                                   id="teacher-class-{{ $member->id }}-{{ $classroom->getKey() }}"
                                                                   @checked(in_array((int) $classroom->getKey(), $assignedIds, true))
                                                                   @disabled(! $sameDepartment)>
                                                            <label class="form-check-label @unless ($sameDepartment) text-muted @endunless"
                                                                   for="teacher-class-{{ $member->id }}-{{ $classroom->getKey() }}">
                                                                {{ $classroom->name }}
                                                                <span class="text-muted small">({{ $classroom->code }})</span>
                                                                @unless ($sameDepartment)
                                                                    <span class="text-muted small">— khoa khác</span>
                                                                @endunless
                                                            </label>
                                                        </div>
                                                    @endforeach
                                                </div>

                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                                                    <button type="submit" class="btn btn-primary">
                                                        <i class="bi bi-check-lg me-1"></i>Lưu
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        @empty
                            <tr>
                                <td colspan="8" class="p-0 border-0">
                                    <x-empty-state :message="'Chưa có thành viên nào.'" icon="bi-people" :colspan="8" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($members instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator && $members->hasPages())
                <div class="sap-card-body border-top">
                    @if ($members instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
                        {{ $members->links() }}
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- Modal thêm / sửa thành viên (dùng chung cho các tab). --}}
    @if ($currentGroup !== 'accounts')
        @include('organization.members.partials.form-modal')
    @else
        @include('organization.members.partials.account-form-modal')
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            // Bootstrap (Vite, `type="module"`) nạp bất đồng bộ — script inline này
            // có thể chạy TRƯỚC khi `window.bootstrap` sẵn sàng. Vì vậy chờ
            // Bootstrap sẵn sàng rồi mới mở modal, nếu không modal sẽ không hiện.
            function openModalWhenReady() {
                var params = new URLSearchParams(window.location.search);

                // Modal nào cần mở:
                //   - `?modal=create` → mở modal THÊM (đúng tab hiện tại).
                //   - `?edit=<id>`    → mở modal SỬA.
                //   - có lỗi validate → mở lại modal chứa lỗi.
                var group = params.get('group') || 'teachers';
                var createId = group === 'accounts' ? 'account-form-modal' : 'member-form-modal';
                var editId = 'member-form-modal';

                var targetId = null;

                if (params.get('modal') === 'create') {
                    targetId = createId;
                } else if (params.get('edit')) {
                    targetId = editId;
                } else if (document.querySelector('.modal .is-invalid')) {
                    // Vừa submit form bị lỗi → mở lại modal chứa lỗi.
                    targetId = document.querySelector('.modal .is-invalid').closest('.modal').id;
                }

                if (!targetId) {
                    return;
                }

                var target = document.getElementById(targetId);

                if (!target) {
                    return;
                }

                new window.bootstrap.Modal(target).show();
            }

            function waitForBootstrap(attempts) {
                if (window.bootstrap && window.bootstrap.Modal) {
                    openModalWhenReady();

                    return;
                }

                if (attempts <= 0) {
                    return;
                }

                window.setTimeout(function () {
                    waitForBootstrap(attempts - 1);
                }, 50);
            }

            if (document.readyState === 'complete') {
                waitForBootstrap(100);
            } else {
                window.addEventListener('load', function () {
                    waitForBootstrap(100);
                });
            }
        })();
    </script>
@endpush
