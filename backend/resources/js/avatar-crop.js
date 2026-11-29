/**
 * Helper cắt (crop) ảnh đại diện ở CLIENT.
 *
 * Lý do: máy chủ KHÔNG có extension GD/Imagick nên không thể resize/crop
 * ảnh ở server. Vì vậy ảnh được cắt thành hình vuông 256×256 ngay trên
 * trình duyệt rồi mới gửi lên (JPEG quality 0.85).
 *
 * API:
 *   cropImageToSquare(fileOrDataUrl, { size = 256, quality = 0.85 })
 *       → Promise<{ base64: string, dataUrl: string, blob: Blob }>
 *
 *   initAvatarCrop(root = document)
 *       → Gắn sự kiện cho mọi khối `[data-avatar-crop]`.
 */

export const AVATAR_SIZE = 256;
export const AVATAR_QUALITY = 0.85;

/**
 * Đọc một nguồn ảnh (File / Blob / data URL) thành HTMLImageElement.
 *
 * Lưu ý: một số môi trường nhúng (Electron webview) chặn `blob:` URL khi
 * tải qua `Image.src`. Vì vậy với File/Blob ta chuyển sang data URL bằng
 * `FileReader` — luôn hoạt động ở mọi nơi.
 */
function loadImage(source) {
    return new Promise((resolve, reject) => {
        const image = new Image();

        const isUrl = typeof source === 'string';

        const handleLoad = () => resolve(image);

        const handleError = () => {
            if (isUrl) {
                reject(new Error('Không đọc được ảnh.'));

                return;
            }

            // Thử lại bằng data URL.
            const reader = new FileReader();

            reader.onload = () => {
                image.onload = handleLoad;
                image.onerror = handleError;
                image.src = String(reader.result);
            };

            reader.onerror = () => reject(new Error('Không đọc được ảnh.'));

            reader.readAsDataURL(source);
        };

        image.onload = handleLoad;
        image.onerror = handleError;

        if (isUrl) {
            image.src = source;
        } else {
            const url = URL.createObjectURL(source);

            image.onload = () => {
                URL.revokeObjectURL(url);
                handleLoad();
            };

            image.src = url;
        }
    });
}

/**
 * Cắt ảnh thành hình vuông, canh giữa, rồi xuất JPEG.
 *
 * @param {File|Blob|string} source
 * @param {{size?: number, quality?: number}} options
 * @returns {Promise<{base64: string, dataUrl: string, blob: Blob}>}
 */
export async function cropImageToSquare(source, options = {}) {
    const size = options.size ?? AVATAR_SIZE;
    const quality = options.quality ?? AVATAR_QUALITY;

    const image = await loadImage(source);

    const width = image.naturalWidth || image.width;
    const height = image.naturalHeight || image.height;

    if (! width || ! height) {
        throw new Error('Ảnh không hợp lệ.');
    }

    // Cắt vuông: lấy cạnh nhỏ nhất, canh giữa.
    const side = Math.min(width, height);
    const sx = Math.floor((width - side) / 2);
    const sy = Math.floor((height - side) / 2);

    const canvas = document.createElement('canvas');
    canvas.width = size;
    canvas.height = size;

    const ctx = canvas.getContext('2d');

    if (! ctx) {
        throw new Error('Trình duyệt không hỗ trợ xử lý ảnh.');
    }

    ctx.fillStyle = '#ffffff';
    ctx.fillRect(0, 0, size, size);
    ctx.drawImage(image, sx, sy, side, side, 0, 0, size, size);

    const dataUrl = canvas.toDataURL('image/jpeg', quality);
    const base64 = dataUrl.split(',')[1];

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));

    return { base64, dataUrl, blob };
}

/**
 * Gắn sự kiện cho các khối cắt ảnh trong trang.
 *
 * Cấu trúc HTML mong đợi:
 *   <div data-avatar-crop>
 *     <input type="file" data-avatar-input accept="image/*">
 *     <img data-avatar-preview>          (preview ảnh)
 *     <input type="hidden" name="image_base64" data-avatar-base64>
 *     <button data-avatar-clear>          (xoá ảnh)
 *   </div>
 */
export function initAvatarCrop(root = document) {
    root.querySelectorAll('[data-avatar-crop]').forEach((block) => {
        if (block.dataset.avatarCropReady === '1') {
            return;
        }

        block.dataset.avatarCropReady = '1';

        const input = block.querySelector('[data-avatar-input]');
        const preview = block.querySelector('[data-avatar-preview]');
        const hidden = block.querySelector('[data-avatar-base64]');
        const clear = block.querySelector('[data-avatar-clear]');
        const status = block.querySelector('[data-avatar-status]');

        if (! input) {
            return;
        }

        const setStatus = (text, tone = 'info') => {
            if (! status) {
                return;
            }

            status.textContent = text;
            status.dataset.tone = tone;
        };

        input.addEventListener('change', async () => {
            const file = input.files?.[0];

            if (! file) {
                return;
            }

            if (! file.type.startsWith('image/')) {
                setStatus('Vui lòng chọn một tệp ảnh.', 'danger');

                return;
            }

            if (file.size > 2 * 1024 * 1024) {
                setStatus('Ảnh vượt quá 2 MB.', 'danger');

                return;
            }

            setStatus('Đang xử lý ảnh…', 'info');

            try {
                const cropped = await cropImageToSquare(file);

                if (hidden) {
                    hidden.value = cropped.base64;
                }

                if (preview) {
                    preview.src = cropped.dataUrl;
                    preview.hidden = false;
                }

                if (clear) {
                    clear.hidden = false;
                }

                // Bỏ trạng thái chọn file (để chọn lại cùng file vẫn được).
                input.value = '';

                setStatus('Ảnh đã sẵn sàng. Bấm "Lưu ảnh đại diện" để hoàn tất.', 'success');
            } catch (error) {
                setStatus(error?.message ?? 'Không xử lý được ảnh.', 'danger');
            }
        });

        clear?.addEventListener('click', () => {
            if (hidden) {
                hidden.value = '';
            }

            if (preview) {
                preview.src = '';
                preview.hidden = true;
            }

            clear.hidden = true;
            setStatus('Đã bỏ ảnh đã chọn.', 'info');
        });
    });
}

export default { cropImageToSquare, initAvatarCrop };
