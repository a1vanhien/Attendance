/**
 * Web Component `<geo-map>` — bản đồ trực quan cho GPS điểm danh (GĐ5).
 *
 * Hiển thị:
 *  - Các vùng điểm danh (geo fence) dạng vòng tròn bán kính thực tế.
 *  - Vị trí hiện tại của người dùng (marker + vòng sáng độ chính xác).
 *  - Đường nối từ vị trí người dùng tới vùng điểm danh gần nhất.
 *
 * Chế độ:
 *  - `readonly` (mặc định) — chỉ xem.
 *  - `picker` — bấm trên bản đồ để chọn toạ độ (dùng cho form cấu hình).
 *
 * Sự kiện:
 *  - `sap:map-pick` — { detail: { latitude, longitude } } khi người dùng bấm
 *    trên bản đồ ở chế độ `picker`.
 */

const DEFAULT_CENTER = { lat: 10.8231, lon: 106.6297 };
const DEFAULT_ZOOM = 12;

export class GeoMap extends HTMLElement {
    constructor() {
        super();

        this._map = null;
        this._fenceLayer = null;
        this._userMarker = null;
        this._accuracyCircle = null;
        this._line = null;
        this._pickerMarker = null;
        this._fences = [];
        this._user = null;
        this._mode = 'readonly';
    }

    static get observedAttributes() {
        return ['mode', 'height', 'center-lat', 'center-lon', 'zoom'];
    }

    connectedCallback() {
        this._mode = this.getAttribute('mode') || 'readonly';
        this._height = this.getAttribute('height') || '360px';

        this.innerHTML = `
            <div class="sap-map" style="height: ${this._height}">
                <div class="sap-map-empty">
                    <i class="bi bi-map"></i>
                    <span>Đang tải bản đồ…</span>
                </div>
            </div>
        `;

        this._container = this.querySelector('.sap-map');

        this._loadLeaflet().then(() => {
            this._init();
        });
    }

    attributeChangedCallback(name, oldValue, newValue) {
        if (oldValue === newValue) {
            return;
        }

        if (name === 'mode') {
            this._mode = newValue || 'readonly';
        }

        if (name === 'height' && this._container) {
            this._container.style.height = newValue || '360px';
            this._map?.invalidateSize();
        }
    }

    /**
     * Nạp Leaflet — bản local trong `public/vendor/leaflet` (không dùng CDN
     * vì CSP chỉ cho phép `'self'`).
     */
    async _loadLeaflet() {
        if (window.L) {
            return;
        }

        const base = '/vendor/leaflet';

        await new Promise((resolve, reject) => {
            const css = document.createElement('link');
            css.rel = 'stylesheet';
            css.href = `${base}/leaflet.css`;
            document.head.appendChild(css);

            const script = document.createElement('script');
            script.src = `${base}/leaflet.js`;
            script.onload = resolve;
            script.onerror = () => reject(new Error('Không tải được thư viện bản đồ.'));
            document.head.appendChild(script);
        });
    }

    _init() {
        const L = window.L;

        // Nếu phần tử chưa có kích thước (ví dụ nằm trong modal Bootstrap đang
        // ẩn), chờ tới khi nó hiển thị rồi mới khởi tạo bản đồ.
        if (this._container.offsetWidth === 0 || this._container.offsetHeight === 0) {
            this._observeVisibility();

            return;
        }

        this._createMap();
    }

    /**
     * Chờ phần tử container trở nên hiển thị rồi khởi tạo bản đồ.
     */
    _observeVisibility() {
        const observer = new ResizeObserver(() => {
            if (this._container.offsetWidth > 0 && this._container.offsetHeight > 0) {
                observer.disconnect();
                this._createMap();
            }
        });

        observer.observe(this._container);
        this._resizeObserver = observer;

        // Dự phòng cho trình duyệt không hỗ trợ ResizeObserver.
        if (! window.ResizeObserver) {
            setTimeout(() => {
                if (! this._map) {
                    this._createMap();
                }
            }, 400);
        }
    }

    /**
     * Bản đồ có thể nằm trong khối đang ẩn (ví dụ khối "Vị trí điểm danh"
     * chỉ hiện khi bật phương thức GPS). Khi khối được hiện ra, Leaflet cần
     * được báo lại kích thước để vẽ đúng (nếu không sẽ hiện vùng trắng).
     */
    refreshSize() {
        this._map?.invalidateSize();
    }

    _createMap() {
        const L = window.L;

        this._container.innerHTML = '';
        this._container.classList.add('is-ready');

        const center = this._readCenter();

        this._map = L.map(this._container, {
            center: [center.lat, center.lon],
            zoom: Number(this.getAttribute('zoom') || DEFAULT_ZOOM),
            zoomControl: true,
            attributionControl: true,
        });

        // Nguồn tile bản đồ.
        //
        // Một số mạng (còn DNS của máy) KHÔNG phân giải được
        // `*.tile.openstreetmap.org` → bản đồ trắng / lỗi `ERR_NAME_NOT_RESOLVED`.
        // Vì vậy dùng danh sách nhiều nguồn: Leaflet sẽ tự thử lần lượt và
        // dùng nguồn đầu tiên tải được.
        this._addTileLayers();

        this._fenceLayer = L.layerGroup().addTo(this._map);

        if (this._mode === 'picker') {
            this._map.getContainer().classList.add('is-picker');
            this._map.on('click', (event) => {
                this._setPickerMarker(event.latlng.lat, event.latlng.lng);
                this._dispatchPick(event.latlng.lat, event.latlng.lng);
            });
        }

        // Dữ liệu khởi tạo từ thuộc tính JSON.
        this._applyInitialData();

        // Áp dụng dữ liệu đã set trước khi map sẵn sàng.
        if (this._pendingFences) {
            this.setFences(this._pendingFences);
            this._pendingFences = null;
        }

        if (this._pendingUser) {
            this.setUser(this._pendingUser);
            this._pendingUser = null;
        }

        if (this._pendingPicker) {
            this._applyPicker();
        }

        this.dispatchEvent(new CustomEvent('sap:map-ready', { bubbles: true }));
    }

    /**
     * Thêm các lớp tile bản đồ (có fallback).
     *
     * Leaflet chỉ hiển thị tile của lớp trên cùng. Ta thêm nhiều lớp, mỗi
     * lớp có `errorTileUrl` trỏ về 1×1 pixel trong suốt: nếu nguồn chính
     * (OpenStreetMap) không tải được — ví dụ DNS của mạng không phân giải
     * được `*.tile.openstreetmap.org` — Leaflet sẽ tự chuyển sang lớp kế
     * tiếp và bản đồ vẫn hiển thị.
     */
    _addTileLayers() {
        const L = window.L;

        const sources = [
            {
                url: 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
                attribution: '&copy; OpenStreetMap',
                subdomains: ['a', 'b', 'c'],
            },
            {
                // Mirror OSM (Đức) — dùng khi không phân giải được domain chính.
                url: 'https://{s}.tile.openstreetmap.de/{z}/{x}/{y}.png',
                attribution: '&copy; OpenStreetMap contributors',
                subdomains: ['a', 'b', 'c'],
            },
            {
                // Carto — nguồn dự phòng thứ hai.
                url: 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}.png',
                attribution: '&copy; OpenStreetMap contributors &copy; CARTO',
                subdomains: ['a', 'b', 'c', 'd'],
            },
        ];

        sources.forEach((source, index) => {
            const layer = L.tileLayer(source.url, {
                maxZoom: 19,
                attribution: source.attribution,
                subdomains: source.subdomains,
                // Tile lỗi = ảnh trong suốt (không đè lên lớp dưới).
                errorTileUrl:
                    'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7',
                zIndex: 10 - index,
                crossOrigin: true,
            });

            layer.addTo(this._map);

            // Đếm lỗi: chỉ gỡ lớp khi nhiều tile liên tiếp lỗi (nghĩa là
            // cả nguồn không tải được) — tránh gỡ lớt vì 1 tile 404.
            let errorCount = 0;

            layer.on('tileerror', () => {
                errorCount += 1;

                if (errorCount >= 3 && this._map.hasLayer(layer)) {
                    this._map.removeLayer(layer);
                }
            });

            layer.on('tileload', () => {
                errorCount = 0;
            });
        });
    }

    _readCenter() {
        const lat = parseFloat(this.getAttribute('center-lat'));
        const lon = parseFloat(this.getAttribute('center-lon'));

        if (Number.isFinite(lat) && Number.isFinite(lon)) {
            return { lat, lon };
        }

        return DEFAULT_CENTER;
    }

    _applyInitialData() {
        const fencesJson = this.getAttribute('fences');

        if (fencesJson) {
            try {
                this.setFences(JSON.parse(fencesJson));
            } catch (error) {
                console.warn('[geo-map] Không đọc được dữ liệu geo fence.', error);
            }
        }

        const userJson = this.getAttribute('user');

        if (userJson) {
            try {
                this.setUser(JSON.parse(userJson));
            } catch (error) {
                console.warn('[geo-map] Không đọc được vị trí người dùng.', error);
            }
        }
    }

    /**
     * Vẽ các vùng điểm danh.
     *
     * @param {Array<{name:string, latitude:number, longitude:number, radius_m:number, is_default:boolean, address?:string}>} fences
     */
    setFences(fences) {
        this._fences = fences || [];

        if (!this._map) {
            // Chưa sẵn sàng -> sẽ áp dụng khi map được tạo.
            this._pendingFences = this._fences;

            return;
        }

        const L = window.L;

        this._fenceLayer.clearLayers();

        this._fences.forEach((fence) => {
            const isDefault = Boolean(fence.is_default);

            const circle = L.circle([fence.latitude, fence.longitude], {
                radius: Number(fence.radius_m) || 0,
                color: isDefault ? '#2563eb' : '#0ea5e9',
                weight: isDefault ? 2.5 : 1.8,
                opacity: 0.85,
                fillColor: isDefault ? '#2563eb' : '#38bdf8',
                fillOpacity: 0.16,
                dashArray: isDefault ? null : '6 4',
            });

            const label = fence.name + ' · ' + Math.round(fence.radius_m) + 'm';

            circle.bindTooltip(label, { direction: 'top', sticky: true });

            circle.addTo(this._fenceLayer);
        });

        this._fitToContent();
    }

    /**
     * Hiển thị vị trí người dùng.
     *
     * @param {{latitude:number, longitude:number, accuracy?:number, label?:string}} user
     */
    setUser(user) {
        this._user = user;

        if (! this._map) {
            this._pendingUser = user;

            return;
        }

        // Xoá marker cũ TRƯỚC (kể cả khi không có user mới) để vị trí của
        // thành viên trước đó không còn sót trên bản đồ.
        if (this._userMarker) {
            this._map.removeLayer(this._userMarker);
            this._userMarker = null;
        }

        if (this._accuracyCircle) {
            this._map.removeLayer(this._accuracyCircle);
            this._accuracyCircle = null;
        }

        if (! user) {
            this._pendingUser = null;

            return;
        }

        const L = window.L;

        const position = [user.latitude, user.longitude];

        // Vòng sáng thể hiện sai số GPS.
        if (user.accuracy && Number(user.accuracy) > 0) {
            this._accuracyCircle = L.circle(position, {
                radius: Number(user.accuracy),
                color: '#f59e0b',
                weight: 1.4,
                opacity: 0.7,
                fillColor: '#fbbf24',
                fillOpacity: 0.12,
            }).addTo(this._map);
        }

        this._userMarker = L.marker(position, {
            icon: L.divIcon({
                className: 'sap-map-user',
                html: '<span class="sap-map-user-dot"></span>',
                iconSize: [22, 22],
                iconAnchor: [11, 11],
            }),
            zIndexOffset: 1000,
        }).addTo(this._map);

        this._userMarker.bindTooltip(user.label || 'Vị trí của bạn', {
            direction: 'top',
            sticky: true,
        });

        this._fitToContent();
    }

    /**
     * Vẽ đường nối tới vùng điểm danh gần nhất.
     *
     * @param {{latitude:number, longitude:number}} target
     * @param {number} distanceMeters Khoảng cách (mét) để hiển thị trên nhãn.
     */
    setRoute(target, distanceMeters) {
        if (!this._map || !this._user || !target) {
            return;
        }

        const L = window.L;

        if (this._line) {
            this._map.removeLayer(this._line);
        }

        this._line = L.polyline(
            [
                [this._user.latitude, this._user.longitude],
                [target.latitude, target.longitude],
            ],
            { color: '#2563eb', weight: 3, opacity: 0.8, dashArray: '8 6' },
        ).addTo(this._map);

        const mid = [
            (this._user.latitude + target.latitude) / 2,
            (this._user.longitude + target.longitude) / 2,
        ];

        L.marker(mid, {
            interactive: false,
            icon: L.divIcon({
                className: 'sap-map-distance',
                html: `<span>${Math.round(distanceMeters || 0)} m</span>`,
                iconSize: [70, 24],
                iconAnchor: [35, 12],
            }),
        }).addTo(this._map);
    }

    _setPickerMarker(lat, lon) {
        const L = window.L;

        this._pendingPicker = {
            latitude: lat,
            longitude: lon,
            radiusMeters: this._pendingPicker?.radiusMeters ?? 0,
        };

        if (this._pickerMarker) {
            this._map.removeLayer(this._pickerMarker);
        }

        this._pickerMarker = L.marker([lat, lon], {
            draggable: true,
            icon: L.divIcon({
                className: 'sap-map-user is-picker',
                html: '<span class="sap-map-user-dot"></span>',
                iconSize: [22, 22],
                iconAnchor: [11, 11],
            }),
        }).addTo(this._map);

        this._pickerMarker.on('dragend', () => {
            const pos = this._pickerMarker.getLatLng();

            this._dispatchPick(pos.lat, pos.lng);
            this._applyPickerRadius();
        });
    }

    /**
     * Vẽ lại vòng tròn bán kính theo marker hiện tại.
     */
    _applyPickerRadius() {
        if (!this._map || !this._pickerMarker) {
            return;
        }

        const radius = this._pendingPicker?.radiusMeters ?? 0;

        if (radius > 0) {
            this.setPickerRadius(radius);
        }
    }

    _dispatchPick(latitude, longitude) {
        this.dispatchEvent(
            new CustomEvent('sap:map-pick', {
                detail: { latitude, longitude },
                bubbles: true,
            }),
        );
    }

    /**
     * Đặt tâm vùng điểm danh đang chỉnh sửa (chế độ picker).
     *
     * @param {number} latitude
     * @param {number} longitude
     * @param {number} radiusMeters
     */
    setPicker(latitude, longitude, radiusMeters = 0) {
        this._pendingPicker = { latitude, longitude, radiusMeters };

        if (!this._map) {
            return;
        }

        this._applyPicker();
    }

    _applyPicker() {
        if (!this._map || !this._pendingPicker) {
            return;
        }

        const { latitude, longitude, radiusMeters } = this._pendingPicker;

        this._setPickerMarker(latitude, longitude);

        if (radiusMeters > 0) {
            this.setFences([
                {
                    name: 'Vùng đang chỉnh',
                    latitude,
                    longitude,
                    radius_m: radiusMeters,
                    is_default: true,
                },
            ]);

            // Đưa khung nhìn về đúng vùng đang chỉnh.
            const L = window.L;
            const radiusDeg = radiusMeters / 111320;

            this._map.fitBounds(
                L.latLngBounds([
                    [latitude - radiusDeg, longitude - radiusDeg],
                    [latitude + radiusDeg, longitude + radiusDeg],
                ]).pad(0.35),
            );
        }
    }

    /**
     * Cập nhật bán kính vùng đang chỉnh sửa mà không đụng tới các vùng khác.
     *
     * @param {number} radiusMeters
     */
    setPickerRadius(radiusMeters) {
        if (this._pendingPicker) {
            this._pendingPicker.radiusMeters = radiusMeters;
        }

        if (!this._map) {
            return;
        }

        const position = this._pickerMarker
            ? this._pickerMarker.getLatLng()
            : (this._pendingPicker
                ? { lat: this._pendingPicker.latitude, lng: this._pendingPicker.longitude }
                : null);

        if (!position) {
            return;
        }

        this.setFences([
            {
                name: 'Vùng đang chỉnh',
                latitude: position.lat,
                longitude: position.lng,
                radius_m: radiusMeters,
                is_default: true,
            },
        ]);
    }

    /**
     * Đưa khung nhìn về bao trọn tất cả marker.
     */
    _fitToContent() {
        if (!this._map) {
            return;
        }

        const L = window.L;
        const points = [];

        this._fences.forEach((fence) => {
            points.push([fence.latitude, fence.longitude]);

            // Thêm điểm ở mép bán kính để vòng tròn nằm trọn khung nhìn.
            const radiusDeg = Number(fence.radius_m) / 111320;

            points.push([fence.latitude + radiusDeg, fence.longitude]);
            points.push([fence.latitude - radiusDeg, fence.longitude]);
            points.push([fence.latitude, fence.longitude + radiusDeg]);
            points.push([fence.latitude, fence.longitude - radiusDeg]);
        });

        if (this._user) {
            points.push([this._user.latitude, this._user.longitude]);
        }

        if (points.length === 0) {
            return;
        }

        if (points.length === 1) {
            this._map.setView(points[0], 16);

            return;
        }

        this._map.fitBounds(L.latLngBounds(points).pad(0.25));
    }

    /**
     * Đưa bản đồ về vị trí người dùng.
     */
    focusUser() {
        if (this._map && this._user) {
            this._map.setView([this._user.latitude, this._user.longitude], 16);
        }
    }

    /**
     * Bật/tắt chế độ chọn toạ độ.
     */
    setMode(mode) {
        this._mode = mode;

        if (!this._map) {
            return;
        }

        if (mode === 'picker') {
            this._map.getContainer().classList.add('is-picker');
        } else {
            this._map.getContainer().classList.remove('is-picker');
        }
    }
}

if (!customElements.get('geo-map')) {
    customElements.define('geo-map', GeoMap);
}

export default GeoMap;
