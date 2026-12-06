{{--
    Modal thêm / sửa lớp học — mở từ danh sách (trang "Lớp").

    Dùng chung form fields với trang form riêng (`organization.classes.form`)
    nên không phải viết lại logic.
--}}
<div class="modal fade" id="sap-class-modal" tabindex="-1" aria-hidden="true"
     aria-labelledby="sap-class-modal-label"
     data-store-url="{{ route('organization.classes.store') }}"
     data-update-url-template="{{ route('organization.classes.update', ['classroom' => '__CLASS_ID__']) }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" id="sap-class-form">
                @csrf
                <input type="hidden" name="_method" id="sap-class-method" value="">

                <div class="modal-header py-2">
                    <h6 class="modal-title" id="sap-class-modal-label">Thêm lớp học</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body py-3">
                    @include('organization.classes.partials.form-fields', [
                        'classroom' => null,
                        'vertical' => $vertical,
                        'departments' => $departments,
                        'faculties' => $faculties,
                        'majors' => $majors,
                        'coursePrograms' => $coursePrograms,
                        'teachers' => $teachers,
                        'statuses' => $statuses,
                    ])
                </div>

                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="sap-class-submit">
                        <i class="bi bi-check-lg me-1"></i>Thêm lớp
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
