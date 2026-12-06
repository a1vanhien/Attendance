@extends('layouts.app')

@section('title', 'Thành viên lớp')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h1 class="h4 mb-1 fw-semibold">Thành viên lớp "{{ $classroom->name }}"</h1>
            <p class="text-muted small mb-0">
                <a href="{{ route('organization.classes.index') }}" class="text-decoration-none">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại danh sách lớp
                </a>
            </p>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12">
            <div class="sap-card mb-3">
                <div class="sap-card-header d-flex align-items-center justify-content-between gap-2">
                    <h2 class="sap-card-title mb-0">
                        <i class="bi bi-person-badge me-1"></i>{{ $vertical->teacherLabel ?? 'Giáo viên' }} đồng chủ nhiệm
                    </h2>

                    {{-- Nút thêm giảng viên đồng chủ nhiệm — ẨN khi lớp đã đủ số GV
                         tối đa theo cấu hình tổ chức. --}}
                    @if (count($teachers) < $maxTeachersPerClass)
                        <button type="button" class="btn btn-outline-primary btn-sm"
                                data-bs-toggle="modal"
                                data-bs-target="#sap-class-teacher-modal">
                            <i class="bi bi-person-plus me-1"></i>Thêm {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }}
                        </button>
                    @endif
                </div>
                <div class="sap-card-body">
                    @forelse ($teachers as $teacher)
                        <div class="d-flex align-items-center gap-2 mb-2">
                            <x-avatar :member="$teacher" :size="30" />
                            <span class="fw-medium">{{ $teacher['full_name'] }}</span>
                            <span class="text-muted small">{{ $teacher['member_code'] }}</span>
                            @if ($teacher['is_homeroom'])
                                <span class="badge text-bg-primary ms-auto">Chủ nhiệm</span>
                            @elseif ($teacher['starts_on'])
                                <span class="badge text-bg-light border ms-auto">
                                    Từ {{ \Illuminate\Support\Carbon::parse($teacher['starts_on'])->format('d/m/Y') }}
                                </span>
                            @else
                                <span class="ms-auto"></span>
                            @endif

                            {{-- Gỡ giảng viên đồng chủ nhiệm khỏi lớp. --}}
                            @can('organization.classes.manage')
                                <form method="POST" class="d-inline"
                                      action="{{ route('organization.classes.members.remove', [$classroom, $teacher['id']]) }}"
                                      data-sap-confirm="Gỡ {{ $vertical->teacherLabel ?? 'giáo viên' }} đồng chủ nhiệm '{{ $teacher['full_name'] }}' khỏi lớp?"
                                      data-sap-confirm-title="Gỡ giảng viên đồng chủ nhiệm"
                                      data-sap-confirm-ok="Gỡ khỏi lớp"
                                      data-sap-confirm-variant="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Gỡ khỏi lớp">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            @endcan
                        </div>
                    @empty
                        <p class="text-muted small mb-0">
                            Chưa có {{ strtolower($vertical->teacherLabel ?? 'giáo viên') }} đồng chủ nhiệm.
                        </p>
                    @endforelse
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">{{ $vertical->studentLabel ?? 'Sinh viên' }} trong lớp ({{ $currentMembers->count() }})</h2>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Mã</th>
                                <th>Họ tên</th>
                                <th>Đơn vị</th>
                                <th>Vai trò</th>
                                <th class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($currentMembers as $member)
                                <tr @class(['table-light' => $member->status === 'graduated'])>
                                    <td><code class="small">{{ $member->member_code }}</code></td>
                                    <td class="fw-medium">
                                        {{ $member->full_name }}
                                        {{-- Badge tốt nghiệp — SV đã tốt nghiệp vẫn ở lại lớp. --}}
                                        @if ($member->status === 'graduated')
                                            <span class="badge text-bg-success"
                                                  title="Đã tốt nghiệp{{ $member->graduated_at ? ' ngày '.$member->graduated_at->format('d/m/Y') : '' }}">
                                                <i class="bi bi-mortarboard-fill me-1"></i>Đã tốt nghiệp
                                            </span>
                                        @endif
                                    </td>
                                    <td class="small text-muted">{{ $member->department?->name ?? '—' }}</td>
                                    <td>
                                        @php
                                            $roleLabel = match ($member->pivot->role) {
                                                'lecturer' => $vertical->teacherLabel ?? 'Giáo viên',
                                                'assistant' => 'Trợ giảng',
                                                default => $vertical->studentLabel ?? 'Học sinh',
                                            };
                                        @endphp
                                        <span class="badge text-bg-light border">{{ $roleLabel }}</span>
                                    </td>
                                    <td class="text-end">
                                        @can('organization.classes.manage')
                                            <x-action-menu id="class-member-{{ $member->id }}">
                                                {{-- Đánh dấu / gỡ tốt nghiệp (chỉ sinh viên). --}}
                                                @if ($member->pivot->role === 'student')
                                                    @if ($member->status === 'graduated')
                                                        <form method="POST"
                                                              action="{{ route('organization.classes.members.ungraduate', [$classroom, $member]) }}"
                                                              data-sap-confirm="Gỡ trạng thái tốt nghiệp của '{{ $member->full_name }}'?"
                                                              data-sap-confirm-title="Gỡ tốt nghiệp"
                                                              data-sap-confirm-ok="Gỡ tốt nghiệp"
                                                              data-sap-confirm-variant="warning">
                                                            @csrf
                                                            <button class="dropdown-item" type="submit">
                                                                <i class="bi bi-arrow-counterclockwise me-2"></i>Gỡ tốt nghiệp
                                                            </button>
                                                        </form>
                                                    @else
                                                        <form method="POST"
                                                              action="{{ route('organization.classes.members.graduate', [$classroom, $member]) }}"
                                                              data-sap-confirm="Đánh dấu '{{ $member->full_name }}' đã tốt nghiệp?"
                                                              data-sap-confirm-title="Đánh dấu tốt nghiệp"
                                                              data-sap-confirm-ok="Đánh dấu tốt nghiệp"
                                                              data-sap-confirm-variant="success">
                                                            @csrf
                                                            <button class="dropdown-item text-success" type="submit">
                                                                <i class="bi bi-mortarboard me-2"></i>Đánh dấu tốt nghiệp
                                                            </button>
                                                        </form>
                                                    @endif
                                                @endif

                                                <form method="POST"
                                                      action="{{ route('organization.classes.members.remove', [$classroom, $member]) }}"
                                                      data-sap-confirm="Gỡ '{{ $member->full_name }}' khỏi lớp?"
                                                      data-sap-confirm-title="Gỡ thành viên"
                                                      data-sap-confirm-ok="Gỡ khỏi lớp"
                                                      data-sap-confirm-variant="danger">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="dropdown-item text-danger" type="submit">
                                                        <i class="bi bi-trash me-2"></i>Gỡ khỏi lớp
                                                    </button>
                                                </form>
                                            </x-action-menu>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">Lớp chưa có thành viên.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="sap-card">
                <div class="sap-card-header">
                    <h2 class="sap-card-title">Thêm thành viên vào lớp</h2>
                </div>

                <div class="sap-card-body">
                    @if ($candidates->isEmpty())
                        <p class="text-muted mb-0">Tất cả thành viên của tổ chức đã có trong lớp.</p>
                    @else
                        <form method="POST" action="{{ route('organization.classes.members.add', $classroom) }}">
                            @csrf

                            <div class="mb-3">
                                <label for="member_id" class="form-label small fw-medium">Thành viên</label>
                                <select name="member_id" id="member_id"
                                        class="form-select @error('member_id') is-invalid @enderror" required>
                                    <option value="">-- Chọn thành viên --</option>
                                    @foreach ($candidates as $candidate)
                                        <option value="{{ $candidate->getKey() }}" @selected((int) old('member_id') === $candidate->getKey())>
                                            {{ $candidate->full_name }} ({{ $candidate->member_code }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('member_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="mb-3">
                                <label for="role" class="form-label small fw-medium">Vai trò trong lớp</label>
                                <select name="role" id="role" class="form-select @error('role') is-invalid @enderror" required>
                                    <option value="student">{{ $vertical->studentLabel ?? 'Học sinh' }}</option>
                                    <option value="lecturer">{{ $vertical->teacherLabel ?? 'Giáo viên' }}</option>
                                    <option value="assistant">Trợ giảng</option>
                                </select>
                                @error('role')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>

                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-person-plus me-1"></i>Thêm vào lớp
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL: thêm giảng viên đồng chủ nhiệm lớp (hiện khi lớp chưa đủ GV). --}}
    @if (count($teachers) < $maxTeachersPerClass)
        <div class="modal fade" id="sap-class-teacher-modal" tabindex="-1"
             aria-labelledby="sap-class-teacher-modal-label" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" action="{{ route('organization.classes.teachers.assign', $classroom) }}">
                        @csrf

                        <div class="modal-header">
                            <h5 class="modal-title" id="sap-class-teacher-modal-label">
                                <i class="bi bi-person-badge me-1"></i>Thêm {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} đồng chủ nhiệm
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                        </div>

                        <div class="modal-body">
                            <p class="small text-muted">
                                Chọn {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} đồng chủ nhiệm cho lớp
                                <strong>{{ $classroom->name }}</strong>.
                                Chỉ {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} thuộc khoa của lớp mới được chọn.
                            </p>

                            <div class="mb-3">
                                <label for="sap-class-teacher-select" class="form-label small fw-medium">
                                    {{ $vertical->teacherLabel ?? 'Giáo viên' }} <span class="text-danger">*</span>
                                </label>
                        <select name="member_id" id="sap-class-teacher-select"
                                class="form-select @error('member_id') is-invalid @enderror" required>
                            <option value="">— Chọn {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} —</option>
                            @foreach ($teacherCandidates as $candidate)
                                <option value="{{ $candidate['id'] }}" @selected((int) old('member_id') === $candidate['id'])>
                                    {{ $candidate['full_name'] }} ({{ $candidate['member_code'] }}) —
                                    {{ $candidate['assigned_classes_count'] ?? 0 }}/{{ $candidate['max_classes_per_teacher'] ?? 1 }}
                                </option>
                            @endforeach
                        </select>
                                @error('member_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            @if (count($teacherCandidates) === 0)
                                <div class="form-text">
                                    Không còn {{ strtolower($vertical->teacherLabel ?? 'giảng viên') }} nào thuộc khoa của lớp và còn dưới giới hạn lớp chủ nhiệm để phân công.
                                </div>
                            @endif
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bi bi-check-lg me-1"></i>Thêm
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endsection
