/**
 * Xác nhận yêu cầu điểm danh thủ công (giảng viên).
 *
 * Yêu cầu phát sinh khi thành viên không đạt điều kiện tự động:
 *  - Vị trí GPS không chính xác / ngoài vùng điểm danh.
 *  - Khuôn mặt không khớp quá N lần.
 *
 * Giảng viên xem ảnh chụp khuôn mặt (nếu có) + bản đồ 2 điểm vị trí
 * (vị trí thành viên & tâm vùng điểm danh) rồi Duyệt / Từ chối.
 */
export function bindCheckInReview(options = {}) {
    const modalEl = document.getElementById('sap-review-modal');
    const mapEl = document.getElementById('sap-review-map');

    if (! modalEl || ! window.bootstrap) {
        return;
    }

    const modal = new window.bootstrap.Modal(modalEl);

    const memberEl = document.getElementById('sap-review-member');
    const reasonEl = document.getElementById('sap-review-reason');
    const faceImage = document.getElementById('sap-review-face-image');
    const faceEmpty = document.getElementById('sap-review-face-empty');
    const faceMeta = document.getElementById('sap-review-face-meta');
    const gpsMeta = document.getElementById('sap-review-gps-meta');
    const noteEl = document.getElementById('sap-review-note');
    const approveBtn = document.getElementById('sap-review-approve');
    const rejectBtn = document.getElementById('sap-review-reject');

    let activeReviewId = null;

    /**
     * Mở popup xác nhận cho một yêu cầu.
     *
     * @param {HTMLElement} button
     */
    function openReview(button) {
        const dataset = button.dataset;

        activeReviewId = dataset.reviewId ?? null;

        if (memberEl) memberEl.textContent = dataset.memberName ?? '';
        if (reasonEl) {
            reasonEl.textContent = (dataset.reasonLabel ?? 'Yêu cầu xác nhận')
                + (dataset.note ? ' — “' + dataset.note + '”' : '');
        }
        if (noteEl) noteEl.value = '';

        // Ảnh khuôn mặt.
        const faceUrl = dataset.faceUrl ?? '';

        if (faceImage) {
            if (faceUrl) {
                faceImage.src = faceUrl;
                faceImage.classList.remove('d-none');
            } else {
                faceImage.classList.add('d-none');
                faceImage.removeAttribute('src');
            }
        }

        if (faceEmpty) faceEmpty.classList.toggle('d-none', Boolean(faceUrl));

        if (faceMeta) {
            const bits = [];

            if (dataset.similarity) bits.push('Độ tương đồng ' + dataset.similarity);
            if (dataset.attempts) bits.push('đã thử ' + dataset.attempts + ' lần');

            faceMeta.textContent = bits.join(' · ');
            faceMeta.classList.toggle('d-none', bits.length === 0);
        }

        // 2 điểm vị trí.
        if (gpsMeta) {
            const bits = [];

            if (dataset.distance) bits.push('Cách tâm vùng ' + dataset.distance + 'm');
            if (dataset.accuracy) bits.push('Độ chính xác GPS ' + dataset.accuracy + 'm');

            gpsMeta.textContent = bits.length
                ? bits.join(' · ')
                : 'Không có dữ liệu vị trí cho yêu cầu này.';
        }

        // Vẽ vị trí thành viên lên bản đồ.
        if (mapEl && typeof mapEl.setUser === 'function') {
            const lat = parseFloat(dataset.latitude);
            const lon = parseFloat(dataset.longitude);

            if (Number.isFinite(lat) && Number.isFinite(lon)) {
                mapEl.setUser({
                    latitude: lat,
                    longitude: lon,
                    accuracy: parseFloat(dataset.accuracy) || undefined,
                    label: dataset.memberName ?? 'Thành viên',
                });
            } else {
                mapEl.setUser(null);
            }
        }

        modal.show();

        // Bản đồ nằm trong modal -> cần báo lại kích thước sau khi hiện,
        // nếu không Leaflet sẽ vẽ sai khung (vùng trắng).
        modalEl.addEventListener('shown.bs.modal', () => {
            mapEl?.refreshSize?.();
        }, { once: true });
    }

    document.querySelectorAll('[data-sap-review-open]').forEach((button) => {
        button.addEventListener('click', () => openReview(button));
    });

    /**
     * Gửi kết quả xác nhận.
     *
     * @param {boolean} approve
     */
    async function submit(approve) {
        if (! activeReviewId || ! options.reviewUrl) {
            return;
        }

        const button = approve ? approveBtn : rejectBtn;
        const original = button.innerHTML;

        button.disabled = true;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Đang lưu...';

        try {
            const response = await window.axios.post(options.reviewUrl, {
                review_id: activeReviewId,
                approve,
                note: noteEl?.value?.trim() || null,
            });

            modal.hide();
            window.sapToast?.(response.data?.message ?? 'Đã lưu kết quả xác nhận.', 'success');

            // Cập nhật lại danh sách yêu cầu đang chờ (nếu có callback).
            options.onReviewed?.(activeReviewId, approve);
        } catch (error) {
            const message = error?.response?.data?.message ?? 'Không lưu được kết quả.';
            window.sapToast?.(message, 'danger');
        } finally {
            button.disabled = false;
            button.innerHTML = original;
        }
    }

    approveBtn?.addEventListener('click', () => submit(true));
    rejectBtn?.addEventListener('click', () => submit(false));
}
