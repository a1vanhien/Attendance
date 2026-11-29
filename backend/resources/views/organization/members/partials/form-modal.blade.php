{{--
    Modal thêm / sửa thành viên — dùng chung cho các tab của trang "Tài khoản".

    - Vai trò là khái niệm DUY NHẤT ("loại thành viên" đã gộp vào vai trò).
    - Vai trò cố định theo tab (giáo viên / học sinh) — không hiện dropdown.
    - Mã thành viên: bỏ trống để hệ thống tự sinh theo vai trò (GV-*, SV-*, ...).
    - Ngày sinh bắt buộc — dùng làm mật khẩu đăng nhập ban đầu (ddmmyyyy).
    - Ngày tham gia: LUÔN là hôm nay (hệ thống tự gán) — không cho nhập.
    - Lớp:
        + Giảng viên  → lớp PHỤ TRÁCH (có thể chọn nhiều).
        + Sinh viên   → lớp ĐANG HỌC (bắt buộc, chọn nhiều).
        + Trưởng khoa → phụ trách KHOA (một đơn vị, chọn 1).

    PHẦN NHẬP LIỆU nằm ở `organization.members.partials.form-fields` —
    dùng lại được cho popup "Thêm sinh viên" trong trang Quản lý lớp học.
--}}

@php
    $editing = $editingMember ?? null;
    $member = $editing;

    // Nhãn theo vertical (Giáo viên / Giảng viên / Học sinh ...).
    $teacherLabel = $vertical->teacherLabel ?? 'Giáo viên';
    $studentLabel = $vertical->studentLabel ?? 'Học sinh';

    // Slug vai trò cố định theo tab (luôn có — không còn tab "Tất cả").
    //
    // Khi SỬA hồ sơ: vai trò phải theo VAI TRÒ THẬT của thành viên, không
    // theo tab đang mở — nếu không, sinh viên sẽ bị hiển thị (và lưu) thành
    // giảng viên khi mở modal sửa từ tab "Giảng viên".
    $fixedRoleSlug = match ($group ?? 'teachers') {
        'teachers' => 'instructor',
        'students' => 'student',
        default => 'instructor',
    };

    if ($editing !== null && $member?->role?->slug !== null) {
        $fixedRoleSlug = $member->role->slug;
    }

    // Nhóm người — lấy theo vai trò của tab đang mở.
    $currentKind = match ($fixedRoleSlug) {
        'student' => 'student',
        'instructor' => 'teacher',
        default => $member?->role?->kind() ?? 'teacher',
    };

    // Nhãn vai trò dùng cho tiêu đề modal.
    $entityLabel = $fixedRoleSlug === 'instructor'
        ? $teacherLabel
        : ($fixedRoleSlug === 'student' ? $studentLabel : ($member?->role?->name ?? 'thành viên'));
@endphp

<div class="modal fade" id="member-form-modal" tabindex="-1" aria-hidden="true"
     aria-labelledby="member-form-modal-label">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" id="member-form"
                  action="{{ $editing
                      ? route('organization.members.update', $editing)
                      : route('organization.members.store') }}">
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                {{-- Hidden `group`: khi sửa, gửi nhóm THẬT của thành viên để
                     server giữ đúng vai trò (không đổi sinh viên → giảng viên). --}}
                <input type="hidden" name="group" value="{{ $editing !== null
                    ? ($currentKind === 'student' ? 'students' : 'teachers')
                    : ($group ?? 'teachers') }}">

                <div class="modal-header">
                    <h5 class="modal-title" id="member-form-modal-label">
                        {{ $editing ? 'Cập nhật '.$entityLabel : 'Thêm '.$entityLabel }}
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    @include('organization.members.partials.form-fields', [
                        'member' => $member,
                        'fixedRoleSlug' => $fixedRoleSlug,
                        'currentKind' => $currentKind,
                        'entityLabel' => $entityLabel,
                        'teacherLabel' => $teacherLabel,
                        'studentLabel' => $studentLabel,
                        'departments' => $departments,
                        'classes' => $classes,
                        'maxClassesPerTeacher' => $maxClassesPerTeacher,
                        'classMode' => 'picker',
                    ])
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Huỷ</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg me-1"></i>{{ $editing ? 'Lưu thay đổi' : 'Thêm' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
