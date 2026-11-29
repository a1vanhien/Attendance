<?php

namespace App\Services\Attendance;

use App\Models\GeoFence;
use App\Models\LocationCheck;
use Illuminate\Support\Collection;

/**
 * Kiểm tra vị trí địa lý (Giai đoạn 5 — hạng mục 5.1 & 5.2).
 *
 * Nguyên tắc:
 *  - Khoảng cách tính bằng công thức Haversine trên bán cầu WGS-84.
 *  - Mọi kiểm tra đều ghi lại vào `location_checks` để truy vết.
 *  - GPS bị nghi giả lập (mock provider / emulator / độ chính xác phi lý)
 *    bị từ chối trước khi tính khoảng cách.
 */
class GeoFenceService
{
    /**
     * Bán kính Trái Đất theo WGS-84 (mét).
     */
    public const EARTH_RADIUS_M = 6371008.8;

    /**
     * Ngưỡng độ chính xác GPS "quá tốt" — dưới ngưỡng này gần như chắc chắn
     * là vị trí giả lập (mock provider trả accuracy cố định 0–5m).
     */
    public const SUSPICIOUS_ACCURACY_M = 3;

    /**
     * Khoảng cách Haversine giữa hai điểm (mét).
     */
    public function distanceMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $deltaPhi = deg2rad($lat2 - $lat1);
        $deltaLambda = deg2rad($lon2 - $lon1);

        $a = sin($deltaPhi / 2) ** 2
            + cos($phi1) * cos($phi2) * sin($deltaLambda / 2) ** 2;

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return self::EARTH_RADIUS_M * $c;
    }

    /**
     * Danh sách geo fence đang hoạt động của tổ chức.
     *
     * @return Collection<int, GeoFence>
     */
    public function activeFences(int $organizationId): Collection
    {
        return GeoFence::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();
    }

    /**
     * Tìm geo fence phù hợp nhất với một vị trí.
     *
     * Ưu tiên fence có chứa vị trí (khoảng cách <= bán kính), sau đó tới fence
     * gần nhất. Trả về null nếu tổ chức chưa cấu hình vị trí nào.
     */
    public function resolveFence(int $organizationId, float $latitude, float $longitude): ?GeoFence
    {
        $fences = $this->activeFences($organizationId);

        if ($fences->isEmpty()) {
            return null;
        }

        $inside = null;
        $insideRadius = PHP_INT_MAX;
        $nearest = null;
        $nearestDistance = PHP_FLOAT_MAX;

        foreach ($fences as $fence) {
            $distance = $this->distanceMeters(
                $latitude,
                $longitude,
                (float) $fence->latitude,
                (float) $fence->longitude,
            );

            $radius = (int) $fence->radius_m;

            if ($distance <= $radius) {
                // Trong bán kính — chọn fence có bán kính nhỏ nhất (chặt hơn)
                // để tránh chấp nhận vị trí quá rộng.
                if ($radius < $insideRadius) {
                    $inside = $fence;
                    $insideRadius = $radius;
                }
            } elseif ($distance < $nearestDistance) {
                $nearest = $fence;
                $nearestDistance = $distance;
            }
        }

        return $inside ?? $nearest;
    }

    /**
     * Kiểm tra vị trí có hợp lệ để điểm danh hay không.
     *
     * @param  array<string, mixed>  $payload  Dữ liệu vị trí từ client.
     * @param  array{latitude?:float, longitude?:float, radius_m?:int, max_accuracy_m?:int, name?:string}|null  $target
     *                                                                                                                   Vùng điểm danh riêng của phiên (có toạ độ trên bản đồ). Khi có
     *                                                                                                                   vùng này thì hệ thống kiểm tra theo vùng đó thay vì geo fence.
     * @return array{
     *     ok: bool,
     *     code: string,
     *     message: string,
     *     distance_m: ?int,
     *     accuracy_m: ?int,
     *     fence: ?GeoFence,
     *     is_mocked: bool
     * }
     */
    public function verifyPosition(array $payload, ?int $organizationId = null, ?array $target = null): array
    {
        $latitude = (float) ($payload['latitude'] ?? 0);
        $longitude = (float) ($payload['longitude'] ?? 0);
        $accuracy = isset($payload['accuracy']) ? (float) $payload['accuracy'] : null;
        $timestamp = $payload['timestamp'] ?? null;

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return $this->reject('INVALID_POSITION', 'Toạ độ vị trí không hợp lệ.');
        }

        // 5.2 — Phát hiện GPS giả lập (trước khi kiểm tra bán kính).
        $mock = $this->detectMock($payload, $accuracy, $timestamp);

        if ($mock['is_mocked']) {
            return [
                'ok' => false,
                'code' => 'MOCK_LOCATION',
                'message' => $mock['reason'],
                'distance_m' => null,
                'accuracy_m' => $accuracy !== null ? (int) round($accuracy) : null,
                'fence' => null,
                'is_mocked' => true,
            ];
        }

        $organizationId ??= (int) ($payload['organization_id'] ?? 0);

        // Vùng điểm danh riêng của phiên (có toạ độ chọn trên bản đồ) được
        // ưu tiên hơn geo fence của tổ chức.
        if (is_array($target)
            && isset($target['latitude'], $target['longitude'])
            && $target['latitude'] !== null
            && $target['longitude'] !== null) {
            return $this->verifyAgainstTarget($payload, $target, $latitude, $longitude, $accuracy);
        }

        // Tìm vùng điểm danh phù hợp TRƯỚC khi kiểm tra độ chính xác, vì mỗi
        // vùng có ngưỡng `max_accuracy_m` riêng. Nếu không, ngưỡng toàn hệ
        // thống (mặc định 50m) sẽ chặn cả những vùng cho phép độ chính xác
        // thấp hơn.
        $fence = $organizationId > 0
            ? $this->resolveFence($organizationId, $latitude, $longitude)
            : null;

        if ($fence === null) {
            return [
                'ok' => false,
                'code' => 'NO_GEOFENCE',
                'message' => 'Tổ chức chưa cấu hình vị trí điểm danh. Vui lòng liên hệ quản trị viên.',
                'distance_m' => null,
                'accuracy_m' => $accuracy !== null ? (int) round($accuracy) : null,
                'fence' => null,
                'is_mocked' => false,
            ];
        }

        // Độ chính xác theo ngưỡng của vùng (có trần theo cấu hình).
        //
        // Nếu vùng không cấu hình `max_accuracy_m` thì dùng ngưỡng mặc định
        // của hệ thống, nhưng KHÔNG được thấp hơn bán kính của vùng: GPS
        // điện thoại trong nhà thường có accuracy ~100-200m, nếu khoá cứng 50m
        // thì thành viên đang đúng vị trí vẫn bị từ chối.
        $radius = (int) $fence->radius_m;
        $maxAccuracy = (int) $fence->max_accuracy_m > 0
            ? (int) $fence->max_accuracy_m
            : (int) min(
                max((int) config('attendance.geofence.max_accuracy_m', 50), $radius),
                250,
            );

        if ($accuracy !== null && $accuracy > $maxAccuracy) {
            return [
                'ok' => false,
                'code' => 'ACCURACY_TOO_LOW',
                'message' => 'Độ chính xác vị trí ('.round($accuracy).'m) thấp hơn mức yêu cầu ('.$maxAccuracy.'m). '
                    .'Hãy ra ngoài trời, tránh vật cản và thử lại.',
                'distance_m' => null,
                'accuracy_m' => (int) round($accuracy),
                'fence' => $fence,
                'is_mocked' => false,
            ];
        }

        $distance = $this->distanceMeters(
            $latitude,
            $longitude,
            (float) $fence->latitude,
            (float) $fence->longitude,
        );

        // Vị trí phải nằm trong bán kính, và còn phải chịu được sai số GPS:
        // nếu sai số >= bán kính thì không thể khẳng định bên trong.
        $effective = $distance + ($accuracy ?? 0);
        $within = $effective <= $fence->radius_m;

        return [
            'ok' => $within,
            'code' => $within ? 'OK' : 'OUT_OF_RANGE',
            'message' => $within
                ? 'Vị trí hợp lệ (cách trung tâm '.round($distance).'m).'
                : 'Bạn đang ở ngoài vùng điểm danh (cách '.round($distance).'m, cho phép tối đa '.$fence->radius_m.'m).',
            'distance_m' => (int) round($distance),
            'accuracy_m' => $accuracy !== null ? (int) round($accuracy) : null,
            'fence' => $fence,
            'is_mocked' => false,
        ];
    }

    /**
     * Kiểm tra vị trí so với vùng điểm danh riêng của phiên.
     *
     * Vùng này không phải `GeoFence` nên không có trong bảng `geo_fences`,
     * nhưng dùng chung công thức Haversine & quy tắc sai số GPS.
     *
     * @param  array<string, mixed>  $payload
     * @param  array{latitude:float, longitude:float, radius_m?:int, max_accuracy_m?:int, name?:string}  $target
     * @return array{
     *     ok: bool,
     *     code: string,
     *     message: string,
     *     distance_m: ?int,
     *     accuracy_m: ?int,
     *     fence: ?GeoFence,
     *     is_mocked: bool
     * }
     */
    protected function verifyAgainstTarget(
        array $payload,
        array $target,
        float $latitude,
        float $longitude,
        ?float $accuracy,
    ): array {
        $radius = (int) ($target['radius_m'] ?? config('attendance.geofence.default_radius_m', 150));
        $maxAccuracy = (int) ($target['max_accuracy_m'] ?? config('attendance.geofence.max_accuracy_m', 50));
        $name = (string) ($target['name'] ?? 'vùng điểm danh của phiên');

        if ($accuracy !== null && $accuracy > $maxAccuracy) {
            return [
                'ok' => false,
                'code' => 'ACCURACY_TOO_LOW',
                'message' => 'Độ chính xác vị trí ('.round($accuracy).'m) thấp hơn mức yêu cầu ('.$maxAccuracy.'m). '
                    .'Hãy ra ngoài trời, tránh vật cản và thử lại.',
                'distance_m' => null,
                'accuracy_m' => (int) round($accuracy),
                'fence' => null,
                'is_mocked' => false,
            ];
        }

        $distance = $this->distanceMeters(
            $latitude,
            $longitude,
            (float) $target['latitude'],
            (float) $target['longitude'],
        );

        $effective = $distance + ($accuracy ?? 0);
        $within = $effective <= $radius;

        return [
            'ok' => $within,
            'code' => $within ? 'OK' : 'OUT_OF_RANGE',
            'message' => $within
                ? 'Vị trí hợp lệ (cách trung tâm '.round($distance).'m).'
                : 'Bạn đang ở ngoài vùng điểm danh của phiên (cách '.round($distance).'m, cho phép tối đa '.$radius.'m).',
            'distance_m' => (int) round($distance),
            'accuracy_m' => $accuracy !== null ? (int) round($accuracy) : null,
            'fence' => null,
            'is_mocked' => false,
        ];
    }

    /**
     * Phát hiện vị trí GPS giả lập (mock provider / emulator).
     *
     * @param  array<string, mixed>  $payload
     * @return array{is_mocked: bool, reason: string}
     */
    public function detectMock(array $payload, ?float $accuracy, mixed $timestamp = null): array
    {
        // 1. Client tự báo mock (Chrome DevTools "override location",
        //    Firefox `mockLocation`, thư viện mock trên Android).
        if (! empty($payload['is_mocked'])) {
            return ['is_mocked' => true, 'reason' => 'Vị trí được giả lập — không thể dùng để điểm danh.'];
        }

        // 2. Trình duyệt báo cáo vị trí đến từ emulator.
        if (! empty($payload['is_emulator'])) {
            return ['is_mocked' => true, 'reason' => 'Thiết bị đang chạy trình mô phỏng — không thể dùng để điểm danh.'];
        }

        // 3. Vị trí trùng khớp hoàn toàn với điểm mặc định Null Island hoặc
        //    toạ độ "bản mẫu" phổ biến của mock provider.
        $latitude = (float) ($payload['latitude'] ?? 0);
        $longitude = (float) ($payload['longitude'] ?? 0);

        $knownMockPoints = [
            [0.0, 0.0],          // Null Island
            [37.4220, -122.0840], // Googleplex (mock provider mặc định)
            [1.3521, 103.8198],   // Singapore (Play Console mock)
        ];

        foreach ($knownMockPoints as [$mockLat, $mockLon]) {
            if ($this->distanceMeters($latitude, $longitude, $mockLat, $mockLon) < 1.0) {
                return ['is_mocked' => true, 'reason' => 'Vị trí trùng với điểm mô phỏng GPS — không thể dùng để điểm danh.'];
            }
        }

        // 4. Độ chính xác phi lý (quá chính xác với GPS thực tế ngoài trời).
        if ($accuracy !== null && $accuracy >= 0 && $accuracy <= self::SUSPICIOUS_ACCURACY_M) {
            return ['is_mocked' => true, 'reason' => 'Độ chính xác vị trí không khả thi ('.round($accuracy).'m) — nghi ngờ vị trí giả lập.'];
        }

        // 5. Vị trí "cũ" — client gửi timestamp quá xa thời điểm hiện tại
        //    (tính lại vị trí hoặc replay request).
        $maxAge = (int) config('attendance.geofence.max_position_age_seconds', 60);

        if ($timestamp !== null && $timestamp !== '') {
            $ts = $this->normalizeTimestamp($timestamp);

            if ($ts !== null) {
                $age = abs(now()->getTimestamp() - $ts);

                if ($age > $maxAge) {
                    return ['is_mocked' => true, 'reason' => 'Dữ liệu vị trí đã cũ ('.$age.' giây) — vui lòng lấy lại vị trí hiện tại.'];
                }
            }
        }

        return ['is_mocked' => false, 'reason' => ''];
    }

    /**
     * Chuẩn hoá timestamp về Unix timestamp (giây).
     *
     * Chấp nhận cả milliseconds (> 1e11) và seconds, hoặc chuỗi ngày giờ.
     */
    protected function normalizeTimestamp(mixed $timestamp): ?int
    {
        if (is_numeric($timestamp)) {
            $value = (int) $timestamp;

            // Giá trị > 1e11 chắc chắn là milliseconds.
            return $value > 100_000_000_000 ? intdiv($value, 1000) : $value;
        }

        $parsed = strtotime((string) $timestamp);

        return $parsed === false ? null : $parsed;
    }

    /**
     * Ghi nhận kết quả kiểm tra vị trí vào `location_checks`.
     */
    public function logCheck(
        int $organizationId,
        ?int $sessionId,
        ?int $memberId,
        array $payload,
        array $result,
    ): LocationCheck {
        return LocationCheck::query()->create([
            'organization_id' => $organizationId,
            'session_id' => $sessionId,
            'member_id' => $memberId,
            'latitude' => (float) ($payload['latitude'] ?? 0),
            'longitude' => (float) ($payload['longitude'] ?? 0),
            'accuracy_m' => $result['accuracy_m'] ?? null,
            'distance_m' => $result['distance_m'] ?? null,
            'within_radius' => (bool) ($result['ok'] ?? false),
            'is_mocked' => (bool) ($result['is_mocked'] ?? false),
            'reason' => $result['code'] ?? null,
            'checked_at' => now(),
        ]);
    }

    /**
     * @return array{ok: bool, code: string, message: string, distance_m: null, accuracy_m: null, fence: null, is_mocked: bool}
     */
    protected function reject(string $code, string $message): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'distance_m' => null,
            'accuracy_m' => null,
            'fence' => null,
            'is_mocked' => false,
        ];
    }
}
