{{--
    Modal thêm / sửa khóa học — mở từ danh sách (trang "Khóa học").
--}}
<div class="modal fade" id="sap-course-modal" tabindex="-1" aria-hidden="true"
     aria-labelledby="sap-course-modal-label"
     data-store-url="{{ route('organization.courses.store') }}"
     data-update-url-template="{{ route('organization.courses.update', ['course' => '__COURSE_ID__']) }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" id="sap-course-form">
                @csrf
                <input type="hidden" name="_method" id="sap-course-method" value="">

                <div class="modal-header">
                    <h5 class="modal-title" id="sap-course-modal-label">Thêm khóa học</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    @include('organization.courses.partials.form-fields', [
                        'course' => null,
                        'vertical' => $vertical,
                        'departments' => $departments,
                        'types' => $types,
                    ])
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="sap-course-submit">
                        <i class="bi bi-check-lg me-1"></i>Thêm khóa học
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
