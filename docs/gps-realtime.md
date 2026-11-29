# Giai đoạn 5 — GPS Geofencing & Realtime

Tài liệu kỹ thuật chi tiết cho phân hệ định vị và cập nhật realtime, triển khai xong ngày **2026-11-05**.

---

## 1. Phạm vi

| Hạng mục | Nội dung | Trạng thái |
|---|---|---|
| 5.1 | `GeoFenceService` — khoảng cách Haversine, chọn fence, kiểm tra bán kính + độ chính xác | ✅ |
| 5.2 | Phát hiện GPS giả lập (mock provider, emulator, điểm mô phỏng, accuracy phi lý, dữ liệu cũ) | ✅ |
| 5.3 | Frontend `geolocation.js` + UI yêu cầu quyền vị trí, hiển thị khoảng cách | ✅ |
| 5.4 | Laravel Reverb — `config/broadcasting.php`, kênh private, chính sách broadcast | ✅ |
| 5.5 | Event `RecordCheckedIn` → broadcast realtime + cập nhật thống kê phiên | ✅ |
| 5.6 | Frontend `realtime.js` — subscribe, cập nhật bảng không tải lại trang | ✅ |
| 5.7 | Fallback polling khi WebSocket lỗi | ✅ |
| 5.8 | Job tổng hợp counter quota (Redis + DB) | ✅ |

**Điều kiện thoát đã đạt**: điểm danh GPS trong/ngoài bán kính; realtime cập nhật qua WebSocket, tự động chuyển sang polling khi mất kết nối.

---

## 2. Kiến trúc phân hệ

```text
┌────────────────────── Thành viên (Mobile) ─────────────────────────┐
│  /organization/attendance/gps                                      │
│    <geolocation.js>  →  navigator.geolocation (enableHighAccuracy) │
│         │  POST {latitude, longitude, accuracy, timestamp,          │
│         │        is_mocked, is_emulator}                            │
│         ▼                                                            │
│  ┌────────────────────┐   verifyPosition()  ┌──────────────────┐   │
│  │ MemberGpsController│ ──────────────────► │  GeoFenceService │   │
│  └─────────┬──────────┘                     └────────┬─────────┘   │
│            │  OK                                     │              │
│            ▼                                         ▼              │
│  ┌──────────────────────────┐              ┌────────────────────┐  │
│  │ AttendanceCheckInService │              │ detectMock()      │  │
│  │  checkInWithGps()        │              │  5 lớp kiểm tra    │  │
│  └─────────┬────────────────┘              └────────────────────┘  │
│            │  markPresent(method='gps')                             │
│            ▼                                                       │
│  ┌────────────────────┐                    ┌──────────────────┐  │
│  │  attendance_records │                    │  location_checks │  │
│  │  (+ distance_m)     │                    │  (nhật ký truy vết)│ │
│  └─────────┬──────────┘                    └──────────────────┘  │
│            │  dispatch                                          │
│            ▼                                                      │
│  ┌────────────────────────────────────────────┐                   │
│  │  Event RecordCheckedIn (ShouldBroadcastNow) │                   │
│  │    → private-organization.{orgId}            │                   │
│  │    → private-attendance.session.{sessionId}  │                   │
│  └─────────┬──────────────────────────────────┘                   │
└────────────┼──────────────────────────────────────────────────────┘
             │  WebSocket (Reverb / Pusher protocol)
             ▼
┌────────────────────── Giảng viên (Web) ────────────────────────────┐
│  /organization/attendance/sessions/{id}/records                     │
│    <realtime.js> → Echo.private('attendance.session.{id}')          │
│         │  prepend dòng mới + highlight (không reload)              │
│         ▼  (khi WebSocket lỗi)                                     │
│    fallback polling 5s → GET .../records/recent?since=<ts>          │
└─────────────────────────────────────────────────────────────────────┘
```

---

## 3. `GeoFenceService` — hạng mục 5.1

### 3.1. Công thức Haversine

Khoảng cách trên bán cầu WGS-84 (bán kính `R = 6371008.8 m`):

\[
a = \sin^2\left(\frac{\Delta\varphi}{2}\right) + \cos\varphi_1 \cdot \cos\varphi_2 \cdot \sin^2\left(\frac{\Delta\lambda}{2}\right)
\]

\[
d = 2R \cdot \operatorname{atan2}\left(\sqrt{a},\ \sqrt{1-a}\right)
\]

Haversine được chọn thay vì công thức Vincenty (geodesic) vì:
- sai số dưới 0.5% ở khoảng cách < 100 km — quá đủ cho bán kính điểm danh 20–5000 m;
- không cần thư viện toán học ngoài, chạy nhanh;
- tránh hiện tượng "iterative convergence" của Vincenty ở các điểm gần cực.

### 3.2. Bảng `geo_fences`

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| `id` | bigint | Khóa chính |
| `organization_id` | FK | Tenant — scope bắt buộc |
| `department_id` | FK nullable | Gắn với khoa/phòng ban (tuỳ chọn) |
| `name` | string(190) | Tên vị trí hiển thị |
| `latitude` | decimal(10,7) | Vĩ độ tâm |
| `longitude` | decimal(10,7) | Kinh độ tâm |
| `radius_m` | int | Bán kính cho phép (20–5000) |
| `max_accuracy_m` | int | Ngưỡng độ chính xác GPS tối đa (5–500) |
| `is_default` | bool | Vị trí mặc định khi không có fence chứa vị trí |
| `is_active` | bool | Tạm dừng vị trí mà không xoá |
| `address` | string nullable | Địa chỉ mô tả |

Index: `(organization_id, is_active)`, `(organization_id, is_default)`.

### 3.3. Thuật toán chọn fence

`resolveFence()` trả về fence **phù hợp nhất**:

1. Duyệt tất cả fence đang hoạt động của tổ chức.
2. Fence nào có `distance <= radius_m` được coi là "chứa vị trí" → ưu tiên fence có **bán kính nhỏ nhất** (vùng chặt hơn, tránh chấp nhận vị trí quá rộng).
3. Nếu không fence nào chứa vị trí → trả về fence **gần nhất** (để thông báo khoảng cách).
4. Không có fence nào → `null` → mã lỗi `NO_GEOFENCE`.

### 3.4. Kiểm tra bán kính có tính sai số GPS

```php
$effective = $distance + ($accuracy ?? 0);
$within    = $effective <= $fence->radius_m;
```

> **Quyết định thiết kế**: sai số GPS được **cộng** vào khoảng cách chứ không trừ.
> Nếu trừ, một vị trí cách tâm 140 m với độ chính xác 30 m sẽ bị coi là "chắc chắn
> trong vùng" — nhưng thực tế vị trí thật có thể nằm ngoài bán kính. Cộng sai số
> là cách bảo thủ đúng đắn: hệ thống chỉ chấp nhận khi **chắc chắn** ở trong vùng.

### 3.5. Ngưỡng độ chính xác

| Cấu hình | Mặc định | Ý nghĩa |
|---|---|---|
| `attendance.geofence.max_accuracy_m` | 50 | Vị trí có `accuracy > 50m` bị từ chối (`ACCURACY_TOO_LOW`) |
| `attendance.geofence.default_radius_m` | 150 | Bán kính mặc định khi tạo vị trí |
| `attendance.geofence.max_position_age_seconds` | 60 | Dữ liệu vị trí cũ hơn 60s bị từ chối |

---

## 4. Phát hiện GPS giả lập — hạng mục 5.2

`detectMock()` chạy **5 lớp kiểm tra**, theo thứ tự từ rõ ràng đến suy đoán:

| # | Lớp | Cách phát hiện | Mã lỗi |
|---|---|---|---|
| 1 | Client tự báo | `is_mocked: true` từ client (Chrome DevTools override, thư viện mock Android) | `MOCK_LOCATION` |
| 2 | Emulator | `is_emulator: true` (UA chứa `sdk_gphone` / `Android SDK built for`) | `MOCK_LOCATION` |
| 3 | Điểm mô phỏng | Trùng < 1m với Null Island `(0,0)`, Googleplex `(37.422, -122.084)`, Singapore `(1.3521, 103.8198)` | `MOCK_LOCATION` |
| 4 | Accuracy phi lý | `0 <= accuracy <= 3m` — GPS thật ngoài trời không chính xác đến vậy | `MOCK_LOCATION` |
| 5 | Dữ liệu cũ | `timestamp` cách hiện tại > 60s (tính lại vị trí / replay) | `MOCK_LOCATION` |

### 4.1. Kiểm tra chéo client ↔ server

Lớp 1–2 được client báo (`geolocation.js` → `detectMockLocation()`, `isEmulator()`), nhưng **server luôn kiểm tra lại** độc lập. Client có thể bị sửa đổi bằng DevTools, nên không được tin tuyệt đối.

Lớp 3–5 là kiểm tra **hoàn toàn phía server** — không thể bị lách bởi client.

### 4.2. Vì sao không chặn được tuyệt đối

Không có cách nào chống giả lập GPS 100%: một thiết bị thật với module GPS bị can thiệp (root + framework Xposed) vẫn có thể trả vị trí giả hợp lệ. Vì vậy hệ thống dùng **phòng thủ nhiều lớp**:

1. Geo fence hẹp (150m mặc định) → giả lập sai lệch vài chục mét sẽ bị phát hiện.
2. Kết hợp phương thức khác (QR động có nonce 1-lần, khuôn mặt có liveness) — xem `docs/threat-model.md`.
3. Ghi log đầy đủ vào `location_checks` để điều tra gian lận.

---

## 5. Frontend `geolocation.js` — hạng mục 5.3

### 5.1. API

| Hàm | Mô tả |
|---|---|
| `getCurrentPosition({highAccuracy, timeout})` | Bọc `navigator.geolocation.getCurrentPosition`, trả `{latitude, longitude, accuracy, timestamp, is_mocked, is_emulator}` |
| `detectMockLocation()` | Phát hiện mock phía trình duyệt (cờ DevTools) |
| `isEmulator()` | Phát hiện trình mô phỏng qua User-Agent |
| `inspectPosition(position)` | Heuristic tổng hợp phía client |
| `describeError(error)` | Thông báo lỗi tiếng Việt thân thiện (từ chối quyền / timeout / không xác định) |
| `formatDistance(meters)` | Định dạng khoảng cách (`850 m` / `1.24 km`) |

### 5.2. Yêu cầu trình duyệt

Geolocation API **bắt buộc** ngữ cảnh bảo mật (HTTPS hoặc `localhost`). Khi chạy trên HTTP, `navigator.geolocation` không tồn tại → frontend hiển thị thông báo tiếng Việt rõ ràng thay vì lỗi kỹ thuật.

### 5.3. Luồng UI (`/organization/attendance/gps`)

```text
[ Lấy vị trí ]  →  đọc accuracy & kiểm tra mock phía client
      │
      ├── isMocked ──► hiện cảnh báo đỏ, KHÔNG gọi server
      │
      └── POST /attendance/gps/verify
              │
              ├── OK ──► hiện khoảng cách + độ chính xác, bật nút [ Điểm danh ]
              └── lỗi ──► hiện lý do (ngoài vùng / độ chính xác thấp / mock)

[ Điểm danh ]  →  POST /attendance/gps/check-in {session_id, ...vị trí}
```

Hai bước (verify → check-in) cho phép người dùng thấy khoảng cách **trước khi** ghi điểm danh, tránh trường hợp bấm nhầm.

---

## 5.4. Bản đồ trực quan (Leaflet) — bổ sung 2026-11-07

Hai màn hình được thiết kế lại theo yêu cầu "chọn vị trí & bán kính trực quan bằng bản đồ" và "hiện bản đồ khi điểm danh bằng GPS".

### Thư viện

- **Leaflet 1.9.4** được cài local tại `backend/public/vendor/leaflet/` (không dùng CDN vì CSP chỉ cho phép `'self'`).
- Tile bản đồ: OpenStreetMap (`https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png`) — đã thêm `https://tile.openstreetmap.org` vào `connect_src` của CSP.
- `npm install leaflet@1.9.4` đã thêm vào `package.json`.

### Component `<geo-map>` (`resources/js/geo-map.js`)

Web Component dùng chung cho cả hai màn hình. Đăng ký trong `resources/js/app.js`.

| Thuộc tính / phương thức | Mô tả |
|---|---|
| `mode="readonly" \| "picker"` | Chế độ xem hoặc chọn toạ độ (bấm/kéo trên bản đồ) |
| `height` | Chiều cao bản đồ (mặc định `360px`) |
| `center-lat` / `center-lon` / `zoom` | Tâm & mức phóng ban đầu |
| `fences` (JSON) | Danh sách vùng điểm danh vẽ thành vòng tròn theo tỉ lệ thật |
| `setFences(fences)` | Thay toàn bộ vùng điểm danh |
| `setUser({latitude, longitude, accuracy})` | Marker vị trí người dùng + vòng sáng sai số GPS |
| `setRoute(target, distanceMeters)` | Đường nối tới vùng gần nhất + nhãn khoảng cách |
| `setPicker(lat, lon, radius)` / `setPickerRadius(r)` | Chế độ chọn: đặt tâm & bán kính |
| `focusUser()` | Đưa khung nhìn về vị trí người dùng |
| Sự kiện `sap:map-pick` | `{detail: {latitude, longitude}}` khi bấm/kéo trên bản đồ |
| Sự kiện `sap:map-ready` | Bản đồ đã khởi tạo xong |

Bản đồ nằm trong modal Bootstrap sẽ chờ (`ResizeObserver`) tới khi container có kích thước rồi mới khởi tạo.

### Màn hình 1 — Quản lý vị trí điểm danh (`/organization/attendance/geo-fences`)

- Bản đồ tổng quan bên trái: vẽ tất cả vùng điểm danh (mặc định = viền xanh đậm, còn lại = nét đứt xanh nhạt).
- Modal thêm/sửa: bản đồ **picker** — bấm để đặt tâm vùng, kéo marker để tinh chỉnh, slider chỉnh bán kính (20–1000 m) vẽ lại vòng tròn theo thời gian thực.
- Nút **"Dùng vị trí hiện tại của tôi"** lấy GPS của quản trị viên làm tâm vùng.
- Toạ độ luôn được đồng bộ hai chiều giữa bản đồ và các ô nhập.

### Màn hình 2 — Điểm danh bằng GPS (`/organization/attendance/gps`)

- Bản đồ lớn bên trái: vùng điểm danh + marker vị trí người dùng + vòng sáng sai số GPS + đường nối tới vùng gần nhất kèm nhãn khoảng cách (mét).
- Bấm **"Lấy vị trí của tôi"** → gọi `POST /attendance/gps/verify` → vẽ vị trí lên bản đồ.
- Trạng thái (hợp lệ / ngoài vùng / GPS giả lập / độ chính xác thấp) hiển thị bằng badge + alert kèm hướng dẫn xử lý.
- Endpoint `verify` trả thêm `fence_latitude` / `fence_longitude` để frontend vẽ đường nối.

### 5.5. Ngưỡng độ chính xác theo từng vùng

Trước đây `verifyPosition()` kiểm tra `config('attendance.geofence.max_accuracy_m')` (mặc định 50 m) **trước khi** tìm vùng điểm danh, khiến cả những vùng cho phép độ chính xác cao hơn cũng bị từ chối (422 `ACCURACY_TOO_LOW`).

Sau thay đổi: hệ thống **tìm vùng điểm danh trước**, rồi áp ngưỡng `max_accuracy_m` **của chính vùng đó** (fallback về cấu hình hệ thống nếu vùng không thiết lập).

### 5.6. Sửa lỗi cross-tenant khi tra cứu thành viên

`MemberGpsController::member()`, `MemberCheckInController::member()` và `MemberFaceController::member()` trước đây tra cứu thành viên **chỉ theo `user_id`**, không giới hạn theo tổ chức hiện tại.

Hệ quả: với tài khoản thuộc nhiều tổ chức, controller có thể lấy nhầm `organization_member` của tổ chức khác → khoảng cách được tính so với geo fence không liên quan, hoặc lỗi `NO_GEOFENCE` dù tổ chức đã cấu hình vị trí.

Sau thay đổi, cả ba controller đều lọc thêm `organization_id` của tổ chức hiện tại.

---

## 6. Realtime — hạng mục 5.4 → 5.7

### 6.1. Cấu hình Reverb

`config/broadcasting.php` được tạo mới với các connection `reverb` / `pusher` / `redis` / `log` / `null`.

| Môi trường | `BROADCAST_CONNECTION` |
|---|---|
| Local (chưa bật Reverb) | `log` — sự kiện ghi log, frontend tự chuyển sang polling |
| Docker / Production | `reverb` |

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=sap-app
REVERB_APP_KEY=sap-key
REVERB_APP_SECRET=sap-secret
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
```

`BroadcastServiceProvider` được đăng ký trong `bootstrap/providers.php`; route `/broadcasting/auth` được Laravel tự sinh từ `routes/channels.php`.

### 6.2. Chính sách kênh (`routes/channels.php`)

```php
Broadcast::channel('organization.{organizationId}', fn ($user, $id) =>
    (int) $user->organization_id === $id);

Broadcast::channel('attendance.session.{sessionId}', fn ($user, $id) =>
    $user->is_platform_admin
        || ($user->can('attendance.sessions.view') && $user->organization_id !== null));
```

> **Lưu ý cô lập tenant**: kênh `organization.*` kiểm tra `organization_id` của
> user khớp `organizationId` trong tên kênh — không thể subscribe kênh của tổ
> chức khác. Kênh `attendance.session.*` yêu cầu quyền `attendance.sessions.view`.

### 6.3. Event `RecordCheckedIn`

```php
class RecordCheckedIn implements ShouldBroadcastNow
```

| Thuộc tính | Giá trị |
|---|---|
| Kênh 1 | `private-organization.{organization_id}` |
| Kênh 2 | `private-attendance.session.{session_id}` |
| Tên sự kiện | `record.checked-in` |
| Payload | `record_id`, `session_id`, `organization_id`, `member_id`, `member_name`, `member_code`, `status`, `method`, `source`, `note`, `checked_in_at`, `session_title`, `session_code` |

**Vì sao dùng `ShouldBroadcastNow` (đồng bộ) thay vì `ShouldBroadcast` (queue)?**
Yêu cầu của GĐ5 là realtime cập nhật **< 2 giây**. `ShouldBroadcast` đẩy job
vào queue → phụ thuộc độ trễ worker. `ShouldBroadcastNow` phát sóng ngay trong
request, độ trễ chỉ = thời gian gửi frame qua WebSocket (vài chục ms).

Đánh đổi: web server phải gửi frame → tăng tải I/O. Với hệ thống tải cao,
nên chuyển sang `ShouldBroadcast` + queue `realtime` (ghi chú trong file event).

**Chống spam**: event chỉ được phát khi `statusChanged === true` — điểm danh lại
cùng một phiên (idempotent) không phát lại event.

### 6.4. Frontend `realtime.js`

```js
window.sapRealtime({
    sessionId: 12,
    organizationId: 3,
    pollUrl: '/organization/attendance/sessions/12/records/recent',
});
```

| Chế độ | Điều kiện | Hành vi |
|---|---|---|
| `websocket` | Echo kết nối thành công | Nhận `.record.checked-in` → prepend dòng + highlight |
| `polling` | Mất kết nối / lỗi / không có cấu hình Reverb | `GET .../records/recent?since=<ts>` mỗi 5 giây |

Sự kiện phát ra trên `window`:
- `sap:realtime` → `{ detail: payload }` — bản ghi điểm danh mới.
- `sap:realtime-status` → `{ detail: { status, message } }` — trạng thái kết nối.

`bindRealtimeTable()` cập nhật bảng **không tải lại trang**: dòng mới được
`prepend` vào `<tbody>`, có class `table-row-flash` (animation 3s) để giảng viên
nhận biết. Tập `seen` chống hiển thị trùng với dữ liệu đã render sẵn.

### 6.5. Endpoint polling fallback

```http
GET /organization/attendance/sessions/{session}/records/recent?since=<unix_ms>
```

Trả về tối đa 50 bản ghi mới nhất (kể cả `source`, `note` để dựng hàng đầy đủ).
Quyền yêu cầu: `attendance.records.view`.

### 6.6. Meta tags cho frontend

`layouts/app.blade.php` khai báo:

```html
<meta name="reverb-key" content="...">
<meta name="reverb-host" content="...">
<meta name="reverb-port" content="...">
<meta name="reverb-scheme" content="...">
```

`realtime.js` đọc các meta này để cấu hình Echo — không cần build lại frontend
khi đổi host/port.

---

## 7. Tổng hợp counter quota — hạng mục 5.8

### 7.1. Mô hình hai tầng

```text
Ghi nhận sự kiện (điểm danh, nhận diện AI...)
        │
        ├──► Redis  quota:counter:{orgId}:{resource}:{YYYY-MM}   (nóng, tức thì)
        │
        └──► DB     subscription_usage.{counter}_count             (chuẩn, chính xác)

Job AggregateQuotaCounters (mỗi 5 phút)
        │  đọc & xoá giá trị Redis → cộng vào DB
        ▼
   subscription_usage
```

**Vì sao cần hai tầng?**

| Vấn đề | Giải pháp |
|---|---|
| Ghi DB trong mỗi request điểm danh → nhiều lần `UPDATE`, gây contention | Ghi nóng vào Redis (O(1), không lock dòng) |
| Đọc hạn mức phải chính xác tại thời điểm kiểm tra | DB vẫn được cập nhật tức thời trong `QuotaService::increment()` |
| Redis mất dữ liệu khi restart | Job định kỳ đồng bộ lại; Redis là bộ đệm, không phải nguồn sự thật |

### 7.2. Job `AggregateQuotaCounters`

```php
Schedule::job(new AggregateQuotaCounters)
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();
```

| Thuộc tính | Giá trị | Lý do |
|---|---|---|
| `timeout` | 120s | Quét toàn bộ tổ chức active |
| `tries` | 3 | Retry khi Redis/DB lỗi tạm thời |
| `REDIS_TTL` | 3600s | Đủ lâu để job kịp đổ về DB |

Cơ chế chống cộng trùng: giá trị Redis bị **xoá trước** khi cộng vào DB
(`Cache::forget` trước `DB::raw("col + delta")`). Nếu job chạy lại do lỗi
mạng, giá trị đã xoá nên không cộng hai lần.

### 7.3. API của job

| Hàm | Mô tả |
|---|---|
| `bump($org, $resource, $amount)` | Tăng bộ đếm nóng trong Redis (gọi từ `QuotaService::increment()`) |
| `peek($org, $resource)` | Đọc giá trị hiện tại (không xoá) |
| `set($org, $resource, $value)` | Ghi đè giá trị (khởi tạo / sửa thủ công) |
| `counterKey($org, $resource)` | Khoá Redis theo chu kỳ tháng |

Redis không khả dụng → job bắt exception, ghi `Log::warning`, và luồng DB vẫn
đảm bảo hạn mức chính xác.

---

## 8. Bảng dữ liệu & mô hình

### 8.1. `location_checks` (dùng lại từ GĐ3)

| Cột | Kiểu | Ý nghĩa |
|---|---|---|
| `organization_id` | FK | Tenant |
| `session_id` | FK nullable | Phiên (null khi chỉ kiểm tra vị trí) |
| `member_id` | FK nullable | Thành viên |
| `latitude` / `longitude` | decimal(10,7) | Toạ độ |
| `accuracy_m` | int nullable | Độ chính xác GPS |
| `distance_m` | int nullable | Khoảng cách tới tâm fence |
| `within_radius` | bool | Có nằm trong vùng không |
| `is_mocked` | bool | Có bị phát hiện giả lập không |
| `reason` | string(120) | Mã lỗi (`OUT_OF_RANGE`, `MOCK_LOCATION`…) |
| `checked_at` | timestamp | Thời điểm kiểm tra |

> Mọi lần kiểm tra — **kể cả khi bị từ chối** — đều được ghi lại để phục vụ
> điều tra gian lận và thống kê.

### 8.2. `attendance_records`

Bổ sung trường `distance_m` (đã có sẵn từ GĐ3) — khoảng cách tới tâm vị trí
điểm danh tại thời điểm ghi nhận.

---

## 9. Ma trận phân quyền

| Quyền | owner | admin | dept-head | instructor | hr | staff | student |
|---|---|---|---|---|---|---|---|
| `attendance.gps.verify` (điểm danh GPS) | ● | ● | ● | ● | ● | ● | ● |
| `attendance.gps.manage` (quản lý vị trí) | ● | ● | ● | – | – | – | – |

- Route cổng thành viên dùng `member.portal.access` (đã có sẵn từ GĐ3).
- Route quản lý vị trí dùng `attendance.gps.manage`.

---

## 10. Cấu hình môi trường

```dotenv
# --- Geofence ---
ATTENDANCE_GPS_RADIUS=150
ATTENDANCE_GPS_MAX_ACCURACY=50
ATTENDANCE_GPS_MAX_AGE=60

# --- Realtime ---
BROADCAST_CONNECTION=log      # đổi sang `reverb` khi bật Reverb
REVERB_APP_ID=sap-app
REVERB_APP_KEY=sap-key
REVERB_APP_SECRET=sap-secret
REVERB_HOST=127.0.0.1
REVERB_PORT=8080
REVERB_SCHEME=http
```

---

## 11. Kiểm thử

`tests/Feature/GpsAttendanceTest.php` — **31 test / 76 assertions**:

| Nhóm | Số test | Nội dung |
|---|---|---|
| Haversine & chọn fence | 3 | Khoảng cách đúng (Hà Nội ↔ TP.HCM ≈ 1.138 km), ưu tiên fence chặt, tách tenant |
| Kiểm tra vị trí | 4 | Trong vùng, ngoài vùng, chưa cấu hình, độ chính xác thấp |
| Phát hiện giả lập | 5 | Client báo, emulator, Null Island, accuracy phi lý, dữ liệu cũ |
| Điểm danh GPS | 5 | Thành công, ngoài vùng, idempotent, sai phương thức, sai tenant |
| Realtime | 3 | Event được phát, không phát lại khi idempotent, đúng kênh broadcast |
| Web + phân quyền | 6 | Trang, check-in qua web, lỗi ngoài vùng, chặn role thiếu quyền, CRUD fence, polling |
| Quota counter | 3 | Tăng bộ đếm, tách theo tổ chức, job đổ về DB |

**Tổng toàn hệ thống: 115 test / 282 assertions — xanh.**

---

## 12. Ghi chú vận hành

1. **HTTPS bắt buộc** cho Geolocation API ngoài `localhost`. Nếu triển khai HTTP,
   trình duyệt sẽ không cấp `navigator.geolocation` — UI hiển thị thông báo tiếng Việt.
2. **Bật Reverb**: `php artisan reverb:start` (hoặc container `reverb` trong
   `docker-compose.yml`). Đổi `BROADCAST_CONNECTION=reverb`.
3. **Redis**: job tổng hợp quota cần Redis. Nếu Redis không chạy, luồng điểm danh
   vẫn hoạt động bình thường (chỉ bộ đếm nóng bị bỏ qua).
4. **Android**: cần bật quyền `ACCESS_FINE_LOCATION`; các ứng dụng giả lập vị trí
   (Fake GPS) sẽ bị phát hiện qua lớp 1–3.
5. **Quyền `attendance.gps.manage`** mới được cấp cho `dept-head` — giới hạn theo
   khoa/phòng ban sẽ được triển khai ở GĐ6 khi có policy phạm vi dữ liệu.

---

## 13. Liên kết tài liệu

- `docs/attendance-core.md` — GĐ3: phiên điểm danh, QR động, điểm danh thủ công.
- `docs/face-biometrics.md` — GĐ4: sinh trắc học khuôn mặt & liveness.
- `docs/authorization.md` — Ma trận quyền đầy đủ.
- `docs/api.md` — Thiết kế API.
- `docs/threat-model.md` — Mô hình đe doạ & biện pháp chống giả lập.
- `docs/database.md` — Lược đồ CSDL.
- `docs/roadmap.md` — Lộ trình tổng thể.
