{{--
    Modal thêm / sửa KHÓA (chương trình đào tạo).

    Gọn: tên + ngày bắt đầu + ngày kết thúc.
--}}
<div class="modal fade" id="sap-program-modal" tabindex="-1" aria-hidden="true"
     aria-labelledby="sap-program-modal-label"
     data-store-url="{{ route('organization.course-programs.store') }}"
     data-update-url-template="{{ route('organization.course-programs.update', ['courseProgram' => '__PROGRAM_ID__']) }}">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" id="sap-program-form">
                @csrf
                <input type="hidden" name="_method" id="sap-program-method" value="">

                <div class="modal-header py-2">
                    <h6 class="modal-title" id="sap-program-modal-label">Thêm khóa</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body py-3">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="mf_program_name" class="form-label small fw-medium">
                                Tên khóa <span class="text-danger">*</span>
                            </label>
                            <input type="text" name="name" id="mf_program_name"
                                   class="form-control form-control-sm @error('name') is-invalid @enderror" required
                                   placeholder="VD: Kỹ thuật phần mềm">
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-6">
                            <label for="mf_program_start_date" class="form-label small fw-medium">
                                Ngày bắt đầu <span class="text-danger">*</span>
                            </label>
                            <input type="date" name="start_date" id="mf_program_start_date"
                                   class="form-control form-control-sm @error('start_date') is-invalid @enderror" required>
                            @error('start_date')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-6">
                            <label for="mf_program_end_date" class="form-label small fw-medium">
                                Ngày kết thúc <span class="text-danger">*</span>
                            </label>
                            <input type="date" name="end_date" id="mf_program_end_date"
                                   class="form-control form-control-sm @error('end_date') is-invalid @enderror" required>
                            @error('end_date')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input type="checkbox" name="is_active" id="mf_program_is_active" value="1"
                                       class="form-check-input @error('is_active') is-invalid @enderror" checked>
                                <label class="form-check-label small" for="mf_program_is_active">
                                    Khóa đang hoạt động
                                </label>
                                @error('is_active')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="form-text">
                                Khi ngày kết thúc đã qua, <strong>sinh viên</strong> trong các lớp của khóa
                                sẽ tự động được đánh dấu <strong>đã tốt nghiệp</strong>.
                                Giảng viên không bị đánh dấu tốt nghiệp.
                                Sinh viên chưa tốt nghiệp (nợ môn, thi trượt) giảng viên
                                có thể đánh dấu tay tại trang <strong>Thành viên lớp</strong>.
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="sap-program-submit">
                        <i class="bi bi-check-lg me-1"></i>Thêm khóa
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
