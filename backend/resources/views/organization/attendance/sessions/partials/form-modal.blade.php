{{--
    Modal tạo / sửa phiên điểm danh — mở từ danh sách (trang "Phiên điểm danh").
--}}
<div class="modal fade" id="sap-session-modal" tabindex="-1" aria-hidden="true"
     aria-labelledby="sap-session-modal-label"
     data-store-url="{{ route('organization.attendance.sessions.store') }}"
     data-update-url-template="{{ route('organization.attendance.sessions.update', ['session' => '__SESSION_ID__']) }}">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <form method="POST" id="sap-session-form">
                @csrf
                <input type="hidden" name="_method" id="sap-session-method" value="">

                <div class="modal-header">
                    <h5 class="modal-title" id="sap-session-modal-label">Tạo phiên điểm danh</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>

                <div class="modal-body">
                    @include('organization.attendance.sessions.partials.form-fields', [
                        'session' => null,
                        'classes' => $classes,
                        'methodOptions' => $methodOptions,
                        'rosterClasses' => $rosterClasses,
                        'selectedParticipants' => [],
                        'fences' => $fences,
                        'sessionFencesJson' => $sessionFencesJson,
                        'vertical' => $organization->vertical(),
                        'isModal' => true,
                    ])
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="sap-session-submit">
                        <i class="bi bi-check-lg me-1"></i>Tạo phiên
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
