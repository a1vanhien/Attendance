/**
 * Tiện ích định vị (GĐ5 — hạng mục 5.3).
 *
 * Cung cấp:
 *  - `getCurrentPosition()` — bọc Geolocation API với timeout & tuỳ chọn
 *    `enableHighAccuracy`.
 *  - `detectMockLocation()` — phát hiện vị trí giả lập phía trình duyệt
 *    (DevTools override location, thư viện mock).
 *  - `describeError()` — thông báo lỗi tiếng Việt thân thiện.
 */

/** Ngưỡng độ chính xác GPS bị nghi giả lập (mét). */
const SUSPICIOUS_ACCURACY_M = 3;

/** Các toạ độ mô phỏng phổ biến. */
const KNOWN_MOCK_POINTS = [
    { lat: 0, lon: 0, name: 'Null Island' },
    { lat: 37.422, lon: -122.084, name: 'Googleplex' },
    { lat: 1.3521, lon: 103.8198, name: 'Singapore' },
];

/**
 * Khoảng cách Haversine (mét).
 */
function haversine(lat1, lon1, lat2, lon2) {
    const R = 6371008.8;
    const toRad = (deg) => (deg * Math.PI) / 180;

    const dLat = toRad(lat2 - lat1);
    const dLon = toRad(lon2 - lon1);

    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;

    return 2 * R * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
}

/**
 * Lấy vị trí hiện tại.
 *
 * @param {object}  options
 * @param {boolean} options.highAccuracy  Dùng GPS độ chính xác cao.
 * @param {number}  options.timeout       Thời gian chờ tối đa (ms).
 * @returns {Promise<{latitude:number, longitude:number, accuracy:number, timestamp:number, is_mocked:boolean, is_emulator:boolean}>}
 */
export function getCurrentPosition({ highAccuracy = true, timeout = 15000 } = {}) {
    return new Promise((resolve, reject) => {
        if (! navigator.geolocation) {
            reject(new Error('Trình duyệt của bạn không hỗ trợ định vị.'));

            return;
        }

        navigator.geolocation.getCurrentPosition(
            (position) => {
                const coords = position.coords;
                const timestamp = Math.round(position.timestamp || Date.now());

                resolve({
                    latitude: Number(coords.latitude),
                    longitude: Number(coords.longitude),
                    accuracy: Number(coords.accuracy ?? 0),
                    altitude: Number(coords.altitude ?? 0),
                    heading: Number(coords.heading ?? 0),
                    speed: Number(coords.speed ?? 0),
                    timestamp,
                    is_mocked: detectMockLocation().isMocked,
                    is_emulator: isEmulator(),
                });
            },
            (error) => reject(new Error(describeError(error))),
            {
                enableHighAccuracy: highAccuracy,
                timeout,
                maximumAge: 0,
            },
        );
    });
}

/**
 * Phát hiện vị trí giả lập phía trình duyệt.
 *
 * @returns {{isMocked: boolean, reason: string}}
 */
export function detectMockLocation() {
    // 1. Chrome DevTools: ghi đè vị trí qua Protocol.setGeolocationOverride.
    //    API chuẩn không expose cờ này, nhưng DevTools ghi cờ cục bộ.
    if (typeof window !== 'undefined' && window.__devtools_mocked_geolocation__ === true) {
        return { isMocked: true, reason: 'Trình duyệt đang mô phỏng vị trí (DevTools).' };
    }

    // 2. Một số thư viện/test harness set cờ toàn cục.
    if (typeof window !== 'undefined' && window.__mocked_geolocation__ === true) {
        return { isMocked: true, reason: 'Vị trí đang được mô phỏng bởi công cụ kiểm thử.' };
    }

    return { isMocked: false, reason: '' };
}

/**
 * Phát hiện trình mô phỏng (emulator) — server cũng kiểm tra lại.
 */
export function isEmulator() {
    if (typeof navigator === 'undefined') {
        return false;
    }

    const ua = navigator.userAgent || '';

    return (
        ua.includes('Android') &&
        (ua.includes('sdk_gphone') ||
            ua.includes('Emulator') ||
            ua.includes('Android SDK built for') ||
            /google_sdk/i.test(ua))
    );
}

/**
 * Kiểm tra vị trí có khả năng là giả lập hay không (heuristic phía client).
 *
 * @param {object} position
 * @returns {{isMocked: boolean, reason: string}}
 */
export function inspectPosition(position) {
    const browser = detectMockLocation();

    if (browser.isMocked) {
        return browser;
    }

    for (const point of KNOWN_MOCK_POINTS) {
        if (haversine(position.latitude, position.longitude, point.lat, point.lon) < 1) {
            return { isMocked: true, reason: `Vị trí trùng với điểm mô phỏng (${point.name}).` };
        }
    }

    if (position.accuracy >= 0 && position.accuracy <= SUSPICIOUS_ACCURACY_M) {
        return {
            isMocked: true,
            reason: `Độ chính xác ${Math.round(position.accuracy)}m không khả thi với GPS thực tế.`,
        };
    }

    return { isMocked: false, reason: '' };
}

/**
 * Thông báo lỗi định vị bằng tiếng Việt.
 */
export function describeError(error) {
    switch (error?.code) {
        case 1:
            return 'Bạn đã từ chối quyền truy cập vị trí. Vui lòng bật quyền trong cài đặt trình duyệt.';
        case 2:
            return 'Không xác định được vị trí. Hãy bật GPS và thử lại ngoài trời.';
        case 3:
            return 'Lấy vị trí quá thời gian cho phép. Vui lòng thử lại.';
        default:
            return error?.message || 'Không lấy được vị trí. Vui lòng thử lại.';
    }
}

/**
 * Định dạng khoảng cách dễ đọc.
 */
export function formatDistance(meters) {
    if (meters === null || meters === undefined) {
        return '—';
    }

    if (meters < 1000) {
        return `${Math.round(meters)} m`;
    }

    return `${(meters / 1000).toFixed(2)} km`;
}

export default {
    getCurrentPosition,
    detectMockLocation,
    isEmulator,
    inspectPosition,
    describeError,
    formatDistance,
    haversine,
};
