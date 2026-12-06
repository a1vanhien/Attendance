/**
 * Fingerprint thiết bị — dùng để nhận diện "cùng một máy" khi chống gian lận.
 *
 * Ý nghĩa: hệ thống giới hạn số thiết bị đăng nhập đồng thời (mặc định 1).
 * Nếu chỉ dựa vào cookie thì xoá cookie là qua được; fingerprint bổ sung
 * giúp phát hiện "cùng máy nhưng cookie khác" và ngược lại.
 *
 * Cách hoạt động:
 *  1. Tính một chuỗi đặc trưng của trình duyệt (màn hình, timezone, ngôn
 *     ngữ, số nhân xử lý, canvas...).
 *  2. Băm (SHA-256) thành chuỗi hex ngắn.
 *  3. Lưu trong `localStorage` để ổn định giữa các lần tải trang.
 *
 * Lưu ý: đây KHÔNG phải fingerprint chống gian lận ở mức pháp lý — chỉ là
 * tín hiệu hỗ trợ. Giá trị được gửi kèm form đăng nhập, server băm lại rồi
 * lưu cùng thiết bị.
 */

const STORAGE_KEY = 'sap_device_fingerprint';

/**
 * Tính chuỗi đặc trưng thô của trình duyệt.
 *
 * @returns {string}
 */
function rawSignature() {
    const parts = [];

    // Màn hình.
    if (window.screen) {
        parts.push([
            'screen',
            window.screen.width,
            window.screen.height,
            window.screen.colorDepth,
            window.screen.pixelDepth,
        ].join('x'));
    }

    // Timezone + ngôn ngữ + vùng thời gian.
    parts.push('tz:' + Intl.DateTimeFormat().resolvedOptions().timeZone);
    parts.push('lang:' + navigator.language);
    parts.push('langs:' + (navigator.languages || []).join(','));

    // Số nhân xử lý, dung lượng bộ nhớ.
    parts.push('cpu:' + (navigator.hardwareConcurrency || 0));
    parts.push('mem:' + (navigator.deviceMemory || 0));

    // Canvas — dấu vân tay đồ hoạ ổn định theo máy.
    parts.push('canvas:' + canvasSignature());

    // API hỗ trợ (dấu vân tay khả năng trình duyệt).
    parts.push('api:' + apiSignature());

    return parts.join('|');
}

/**
 * Chữ ký canvas.
 *
 * @returns {string}
 */
function canvasSignature() {
    try {
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');

        if (!ctx) {
            return 'no-ctx';
        }

        canvas.width = 200;
        canvas.height = 40;

        ctx.textBaseline = 'top';
        ctx.font = '14px "Arial"';
        ctx.fillStyle = '#f60';
        ctx.fillRect(10, 5, 100, 20);

        ctx.fillStyle = '#069';
        ctx.fillText('Sap Attendance ✦', 4, 15);

        ctx.strokeStyle = 'rgba(102,204,0,0.7)';
        ctx.beginPath();
        ctx.arc(60, 20, 15, 0, Math.PI * 2, true);
        ctx.stroke();

        return canvas.toDataURL().slice(-120);
    } catch (e) {
        return 'canvas-error';
    }
}

/**
 * Danh sách API trình duyệt hỗ trợ.
 *
 * @returns {string}
 */
function apiSignature() {
    const candidates = [
        'getBattery',
        'getBroadcastChannel',
        'getGamepads',
        'getUserMedia',
        'requestMIDIAccess',
        'webkitRequestFileSystem',
        'webkitResolveLocalFileSystemURL',
        'showOpenFilePicker',
    ];

    return candidates.filter((name) => name in window).join(',');
}

/**
 * Băm chuỗi bằng SHA-256 (Web Crypto).
 *
 * @param {string} value
 * @returns {Promise<string>}
 */
async function sha256(value) {
    try {
        const data = new TextEncoder().encode(value);
        const digest = await window.crypto.subtle.digest('SHA-256', data);

        return Array.from(new Uint8Array(digest))
            .map((b) => b.toString(16).padStart(2, '0'))
            .join('');
    } catch (e) {
        // Trình duyệt cũ / không có Web Crypto -> dùng hàm băm đơn giản.
        return simpleHash(value);
    }
}

/**
 * Hàm băm đơn giản (fallback).
 *
 * @param {string} value
 * @returns {string}
 */
function simpleHash(value) {
    let h1 = 0xdeadbeef;
    let h2 = 0x41c6ce57;

    for (let i = 0; i < value.length; i++) {
        const ch = value.charCodeAt(i);
        h1 = Math.imul(h1 ^ ch, 2654435761);
        h2 = Math.imul(h2 ^ ch, 1597334677);
    }

    h1 = Math.imul(h1 ^ (h1 >>> 16), 2246822507) ^ Math.imul(h2 ^ (h2 >>> 13), 3266489909);
    h2 = Math.imul(h2 ^ (h2 >>> 16), 2246822507) ^ Math.imul(h1 ^ (h1 >>> 13), 3266489909);

    return (4294967296 * (2097151 & h2) + (h1 >>> 0)).toString(16);
}

/**
 * Lấy fingerprint của thiết bị (ổn định giữa các lần tải trang).
 *
 * @returns {Promise<string>}
 */
export async function deviceFingerprint() {
    try {
        const cached = window.localStorage.getItem(STORAGE_KEY);

        if (cached) {
            return cached;
        }
    } catch (e) {
        // localStorage bị chặn -> bỏ qua, dùng giá trị tạm thời.
    }

    const hash = await sha256(rawSignature());

    try {
        window.localStorage.setItem(STORAGE_KEY, hash);
    } catch (e) {
        // Không lưu được -> vẫn dùng hash trong phiên này.
    }

    return hash;
}

/**
 * Gắn fingerprint vào form đăng nhập (input ẩn).
 */
export async function attachDeviceFingerprint() {
    const forms = document.querySelectorAll('form[action*="login"]');

    if (!forms.length) {
        return;
    }

    const fingerprint = await deviceFingerprint();

    forms.forEach((form) => {
        if (form.querySelector('input[name="device_fingerprint"]')) {
            return;
        }

        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'device_fingerprint';
        input.value = fingerprint;

        form.appendChild(input);
    });
}

// Tự động gắn khi trang đăng nhập sẵn sàng.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', attachDeviceFingerprint);
} else {
    attachDeviceFingerprint();
}
