{{--
    Modal thêm / sửa khóa học giảng dạy — mở từ danh sách (trang "Khóa học của tôi").
--}}
<div class="modal fade" id="sap-teaching-course-modal" tabindex="-1" aria-hidden="true"
     aria-labelledby="sap-teaching-course-modal-label"
     data-store-url="{{ route('organization.teaching-courses.store') }}"
     data-update-url-template="{{ route('organization.teaching-courses.update', ['course' => '__COURSE_ID__']) }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" id="sap-teaching-course-form">
                @csrf
                <input type="hidden" name="_method" id="sap-teaching-course-method" value="">

                <div class="modal-header">
                    <h5 class="modal-title" id="sap-teaching-course-modal-label">Tạo khóa học</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    @include('organization.teaching-courses.partials.form-fields', [
                        'course' => null,
                        'statuses' => $statuses,
                        'classes' => $classes,
                    ])
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="sap-teaching-course-submit">
                        <i class="bi bi-check-lg me-1"></i>Tạo khóa học
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
