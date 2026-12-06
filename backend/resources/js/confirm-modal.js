/**
 * Hộp xoá / gỡ bằng POPUP (modal Bootstrap) — thay cho `confirm()` mặc định
 * của trình duyệt.
 *
 * VÌ SAO CẦN?
 * `window.confirm()` hiện hộp thoại của hệ điều hành: xấu, không đồng nhất
 * với giao diện, và không thể tùy biến. Ở đây mọi thao tác xoá / gỡ trong
 * bảng đều mở modal Bootstrap đồng nhất với phần còn lại của ứng dụng.
 *
 * CÁCH DÙNG
 *   <form method="POST" data-sap-confirm="Xoá lớp này?"
 *         data-sap-confirm-title="Xoá lớp"
 *         data-sap-confirm-ok="Xoá"
 *         data-sap-confirm-variant="danger">
 *       @csrf @method('DELETE')
 *       <button type="submit">Xoá</button>
 *   </form>
 *
 * Hoặc với nút không nằm trong form:
 *   <button type="button" data-sap-confirm-action="URL"
 *           data-sap-confirm-method="DELETE"
 *           data-sap-confirm="Xoá?">Xoá</button>
 *
 * SỰ KIỆN
 *   Sau khi hành động thành công, hệ thống bắn sự kiện `sap:confirmed` trên
 *   `document` với `detail = { url, method, ok: true, source }` → các trang
 *   dùng modal có thể tự làm mới danh sách mà KHÔNG phải reload trang.
 */

const MODAL_ID = 'sap-confirm-modal';

let pending = null;

function ensureModal() {
    let modalEl = document.getElementById(MODAL_ID);

    if (modalEl) {
        return modalEl;
    }

    modalEl = document.createElement('div');
    modalEl.id = MODAL_ID;
    modalEl.className = 'modal fade';
    modalEl.tabIndex = -1;
    modalEl.setAttribute('aria-hidden', 'true');
    modalEl.setAttribute('aria-labelledby', 'sap-confirm-modal-label');
    modalEl.innerHTML = `
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="sap-confirm-modal-label">Xác nhận</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-0" id="sap-confirm-modal-message">Bạn có chắc không?</p>
                    <p class="text-danger small mb-0 d-none" id="sap-confirm-modal-error"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Huỷ</button>
                    <button type="button" class="btn btn-primary btn-sm" id="sap-confirm-modal-ok">Tiếp tục</button>
                </div>
            </div>
        </div>
    `;

    document.body.appendChild(modalEl);

    modalEl.querySelector('#sap-confirm-modal-ok').addEventListener('click', async () => {
        const action = pending;

        pending = null;

        const okBtn = modalEl.querySelector('#sap-confirm-modal-ok');
        const errorEl = modalEl.querySelector('#sap-confirm-modal-error');

        if (errorEl) {
            errorEl.textContent = '';
            errorEl.classList.add('d-none');
        }

        if (! action) {
            window.bootstrap?.Modal?.getOrCreateInstance(modalEl)?.hide();

            return;
        }

        const restoreButton = () => {
            if (! okBtn) {
                return;
            }

            okBtn.disabled = false;
            okBtn.innerHTML = action.okLabel ?? 'Tiếp tục';
        };

        if (okBtn) {
            okBtn.disabled = true;
            okBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang xử lý...';
        }

        if (action.type === 'form') {
            // `form.submit()` bỏ qua sự kiện `submit` → không bị lặp lại
            // (và không kích hoạt lại `confirm`).
            window.bootstrap?.Modal?.getOrCreateInstance(modalEl)?.hide();

            action.form.submit();

            return;
        }

        // Gọi API bằng fetch để KHÔNG reload trang (giữ nguyên modal cha).
        //
        // Laravel dùng method spoofing: gửi `POST` kèm field `_method=DELETE`
        // trong body (FormData) để khớp với route `Route::delete(...)`.
        const method = (action.method || 'POST').toUpperCase();

        try {
            const body = new FormData();

            body.append('_method', method);

            const response = await fetch(action.url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.head.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body,
            });

            if (! response.ok) {
                const payload = await response.json().catch(() => ({}));

                throw new Error(payload.message ?? 'Không thực hiện được thao tác.');
            }

            window.bootstrap?.Modal?.getOrCreateInstance(modalEl)?.hide();

            document.dispatchEvent(new CustomEvent('sap:confirmed', {
                detail: {
                    url: action.url,
                    method,
                    ok: true,
                    source: action.source ?? null,
                },
            }));
        } catch (error) {
            restoreButton();

            if (errorEl) {
                errorEl.textContent = error.message ?? 'Không thực hiện được thao tác.';
                errorEl.classList.remove('d-none');
            }
        }
    });

    return modalEl;
}

function openConfirm(options) {
    const modalEl = ensureModal();

    const messageEl = modalEl.querySelector('#sap-confirm-modal-message');
    const titleEl = modalEl.querySelector('#sap-confirm-modal-label');
    const okEl = modalEl.querySelector('#sap-confirm-modal-ok');
    const errorEl = modalEl.querySelector('#sap-confirm-modal-error');

    if (messageEl) messageEl.textContent = options.message || 'Bạn có chắc không?';
    if (titleEl) titleEl.textContent = options.title || 'Xác nhận';

    if (errorEl) {
        errorEl.textContent = '';
        errorEl.classList.add('d-none');
    }

    if (okEl) {
        okEl.textContent = options.ok || 'Tiếp tục';

        // Biến thể nút: `danger` (xoá), `warning` (gỡ / hoàn tác),
        // `success` (đánh dấu tốt nghiệp), mặc định `primary`.
        const variantClass = {
            danger: 'btn-danger',
            warning: 'btn-warning',
            success: 'btn-success',
        }[options.variant] ?? 'btn-primary';

        okEl.className = `btn btn-sm ${variantClass}`;
    }

    pending = options.pending;

    window.bootstrap?.Modal?.getOrCreateInstance(modalEl)?.show();
}

export function initConfirmModals(root = document) {
    // Dùng EVENT DELEGATION trên `document` để các nút được tạo động (render
    // bằng JS sau này) cũng hoạt động mà không cần bind lại.
    if (document.documentElement.dataset.sapConfirmBound === '1') {
        return;
    }

    document.documentElement.dataset.sapConfirmBound = '1';

    document.addEventListener('submit', (event) => {
        const form = event.target;

        if (! form?.matches?.('form[data-sap-confirm]')) {
            return;
        }

        event.preventDefault();

        openConfirm({
            message: form.dataset.sapConfirm,
            title: form.dataset.sapConfirmTitle,
            ok: form.dataset.sapConfirmOk,
            variant: form.dataset.sapConfirmVariant,
            pending: { type: 'form', form },
        });
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-sap-confirm-action]');

        if (! button) {
            return;
        }

        event.preventDefault();

        openConfirm({
            message: button.dataset.sapConfirm,
            title: button.dataset.sapConfirmTitle,
            ok: button.dataset.sapConfirmOk,
            variant: button.dataset.sapConfirmVariant,
            pending: {
                type: 'action',
                url: button.dataset.sapConfirmAction,
                method: button.dataset.sapConfirmMethod || 'POST',
                okLabel: button.dataset.sapConfirmOk || 'Tiếp tục',
                source: button.dataset.sapConfirmSource ?? null,
            },
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initConfirmModals();
});
