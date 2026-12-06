<?php

namespace App\Services\Security;

use App\Models\Organization;
use App\Models\OrganizationProfile;
use App\Models\User;
use App\Models\UserLoginDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Quản lý thiết bị đăng nhập — chống gian lận điểm danh.
 *
 * Vấn đề: một tài khoản có thể đăng nhập ở nhiều thiết bị cùng lúc (đưa
 * điện thoại cho người khác chấm điểm danh hộ, hoặc dùng máy tính khác để
 * ghi điểm danh hàng loạt).
 *
 * Cách chặn:
 *  1. Mỗi lần đăng nhập, server gán cho trình duyệt một `device_id` (cookie
 *     ngẫu nhiên, 1 năm) và tính `device_hash` từ fingerprint trình duyệt.
 *  2. Ghi lại vào bảng `user_login_devices`.
 *  3. Nếu tổ chức BẬT chính sách "một thiết bị" và tài khoản đăng nhập ở
 *     thiết bị thứ 2 -> session cũ bị vô hiệu, thiết bị mới bị đẩy ra
 *     (đăng nhập lại từ thiết bị cũ) hoặc ngược lại tuỳ lựa chọn.
 *
 * Mặc định: TẮT (mọi tài khoản đều dùng được) — tổ chức tự bật khi muốn.
 */
class LoginDeviceService
{
    /**
     * Tên cookie mang `device_id`.
     */
    public const COOKIE = 'sap_device_id';

    /**
     * Số ngày giữ cookie thiết bị.
     */
    public const COOKIE_LIFETIME_DAYS = 365;

    /**
     * Số ngày mà một thiết bị không hoạt động sẽ bị coi là "cũ" và dọn.
     */
    public const STALE_AFTER_DAYS = 30;

    /**
     * Khóa cấu hình trong `organization_profiles.settings_json`.
     */
    public const SETTING_SINGLE_DEVICE = 'security_single_device_login';

    /**
     * Khóa cấu hình giới hạn số thiết bị (0 = không giới hạn).
     */
    public const SETTING_MAX_DEVICES = 'security_max_login_devices';

    /**
     * Chính sách "một thiết bị" có đang bật cho tổ chức này không?
     */
    public function singleDeviceEnabled(Organization $organization): bool
    {
        $settings = $this->settings($organization);

        return (bool) ($settings[self::SETTING_SINGLE_DEVICE] ?? false);
    }

    /**
     * Số thiết bị tối đa được đăng nhập cùng lúc (0 = không giới hạn).
     *
     * Dùng cột `organizations.max_login_sessions` — cùng cấu hình với giới hạn
     * số phiên đồng thời đã có sẵn.
     */
    public function maxDevices(Organization $organization): int
    {
        return max(0, (int) ($organization->max_login_sessions ?? 0));
    }

    /**
     * Bật/tắt chính sách "một thiết bị" cho tổ chức.
     */
    public function setSingleDeviceEnabled(Organization $organization, bool $enabled): void
    {
        $this->updateSettings($organization, [
            self::SETTING_SINGLE_DEVICE => $enabled,
        ]);
    }

    /**
     * Đặt số thiết bị tối đa (0 = không giới hạn).
     */
    public function setMaxDevices(Organization $organization, int $max): void
    {
        $organization->forceFill([
            'max_login_sessions' => max(0, $max),
        ])->save();
    }

    /**
     * Đăng ký / cập nhật thiết bị đang đăng nhập.
     *
     * Trả về mảng `['blocked' => bool, 'reason' => ?string, 'device' => ?UserLoginDevice]`.
     *
     * - `blocked = true` nghĩa là tài khoản đã đăng nhập ở nơi khác và
     *   thiết bị này KHÔNG được phép tiếp tục (để tránh gian lận).
     */
    public function register(Request $request, User $user, string $deviceHash): array
    {
        $organization = $this->organizationOf($user);

        $deviceId = $this->deviceId($request);
        $now = now();

        $device = UserLoginDevice::query()->firstOrNew([
            'user_id' => $user->getKey(),
            'device_id' => $deviceId,
        ]);

        $device->fill([
            'organization_id' => $organization?->getKey(),
            'device_hash' => $deviceHash,
            'device_name' => $this->deviceName($request),
            'platform' => $this->platform($request),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'last_used_at' => $now,
        ]);

        if (! $device->exists) {
            $device->first_used_at = $now;
        }

        $device->save();

        // Dọn thiết bị quá cũ (không hoạt động > 30 ngày).
        $this->pruneStaleDevices($user);

        $blocked = false;
        $reason = null;

        $limit = $organization ? $this->maxDevices($organization) : 0;

        if ($organization && $this->singleDeviceEnabled($organization)) {
            $limit = max(1, $limit);
        }

        if ($limit > 0) {
            // Lấy danh sách thiết bị đang hoạt động, mới nhất trước.
            $activeDevices = UserLoginDevice::query()
                ->where('user_id', $user->getKey())
                ->where('device_id', '!=', $deviceId)
                ->where('last_used_at', '>=', $now->copy()->subDays(self::STALE_AFTER_DAYS))
                ->orderByDesc('last_used_at')
                ->get();

            if ($activeDevices->count() >= $limit) {
                $blocked = true;
                $reason = 'Tài khoản đang đăng nhập ở một thiết bị khác. '
                    .'Vì lý do tránh gian lận, bạn không thể đăng nhập song song nhiều thiết bị.';

                // Phiên KHÔNG được tạo -> gỡ bản ghi thiết bị này, nếu không nó
                // sẽ "chiếm" một suất trong giới hạn dù người dùng chưa hề
                // đăng nhập được.
                $device->delete();
            }
        }

        return [
            'blocked' => $blocked,
            'reason' => $reason,
            'device' => $device,
            'device_id' => $deviceId,
        ];
    }

    /**
     * Gỡ đăng ký thiết bị (khi đăng xuất).
     */
    public function forget(Request $request, User $user): void
    {
        $deviceId = $request->cookie(self::COOKIE);

        if (! is_string($deviceId) || $deviceId === '') {
            return;
        }

        UserLoginDevice::query()
            ->where('user_id', $user->getKey())
            ->where('device_id', $deviceId)
            ->delete();
    }

    /**
     * Danh sách thiết bị đang đăng nhập của tài khoản (mới nhất trước).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, UserLoginDevice>
     */
    public function devicesFor(User $user)
    {
        return UserLoginDevice::query()
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_used_at')
            ->get();
    }

    /**
     * Đẩy các thiết bị KHÁC ra khỏi hệ thống (giữ lại thiết bị hiện tại).
     *
     * Dùng cho thao tác "đăng xuất khỏi mọi thiết bị khác".
     */
    public function revokeOthers(Request $request, User $user): int
    {
        $deviceId = $this->deviceId($request);

        return UserLoginDevice::query()
            ->where('user_id', $user->getKey())
            ->where('device_id', '!=', $deviceId)
            ->delete();
    }

    /**
     * Lấy (hoặc tạo mới) `device_id` của trình duyệt.
     */
    public function deviceId(Request $request): string
    {
        $deviceId = $request->cookie(self::COOKIE);

        if (is_string($deviceId) && preg_match('/^[a-f0-9]{64}$/', $deviceId) === 1) {
            return $deviceId;
        }

        return hash('sha256', bin2hex(random_bytes(32)));
    }

    /**
     * Gắn cookie `device_id` vào response (1 năm).
     */
    public function attachDeviceCookie($response, string $deviceId)
    {
        return $response->withCookie(cookie(
            self::COOKIE,
            $deviceId,
            self::COOKIE_LIFETIME_DAYS * 24 * 60,
            '/',
            null,
            (bool) config('session.secure'),
            (bool) config('session.http_only', true),
            false,
            'lax'
        ));
    }

    /**
     * Tính hash fingerprint trình duyệt.
     *
     * Ưu tiên fingerprint do client gửi (ổn định hơn); nếu không có thì dùng
     * User-Agent + Accept-Language (kém ổn định hơn nhưng vẫn giúp phát hiện
     * đăng nhập từ máy khác).
     */
    public function deviceHash(Request $request): string
    {
        $fingerprint = $request->input('device_fingerprint');

        if (is_string($fingerprint) && $fingerprint !== '') {
            return hash('sha256', 'fp:'.$fingerprint);
        }

        $fallback = ($request->userAgent() ?? '').'|'.($request->header('Accept-Language') ?? '');

        return hash('sha256', 'ua:'.$fallback);
    }

    /**
     * Tên thiết bị hiển thị cho quản trị.
     */
    protected function deviceName(Request $request): string
    {
        $ua = (string) $request->userAgent();

        $browser = 'Trình duyệt';

        foreach ([
            'Edg' => 'Edge',
            'OPR' => 'Opera',
            'Chrome' => 'Chrome',
            'Firefox' => 'Firefox',
            'Safari' => 'Safari',
        ] as $needle => $label) {
            if (str_contains($ua, $needle)) {
                $browser = $label;

                break;
            }
        }

        $os = 'Hệ điều hành khác';

        foreach ([
            'Windows' => 'Windows',
            'Android' => 'Android',
            'iPhone' => 'iPhone',
            'iPad' => 'iPad',
            'Mac OS' => 'macOS',
            'Linux' => 'Linux',
        ] as $needle => $label) {
            if (str_contains($ua, $needle)) {
                $os = $label;

                break;
            }
        }

        return $browser.' · '.$os;
    }

    /**
     * Nền tảng thiết bị.
     */
    protected function platform(Request $request): string
    {
        $ua = (string) $request->userAgent();

        foreach ([
            'Windows' => 'Windows',
            'Android' => 'Android',
            'iPhone' => 'iOS',
            'iPad' => 'iOS',
            'Mac OS' => 'macOS',
            'Linux' => 'Linux',
        ] as $needle => $label) {
            if (str_contains($ua, $needle)) {
                return $label;
            }
        }

        return 'Khác';
    }

    /**
     * Tổ chức của tài khoản (null với super admin).
     */
    protected function organizationOf(User $user): ?Organization
    {
        if ($user->organization_id === null) {
            return null;
        }

        return Organization::query()->find($user->organization_id);
    }

    /**
     * Cấu hình bảo mật của tổ chức.
     *
     * @return array<string, mixed>
     */
    protected function settings(Organization $organization): array
    {
        $settings = $organization->profile()->first()?->settings_json ?? [];

        return is_array($settings) ? $settings : [];
    }

    /**
     * Ghi cấu hình bảo mật vào hồ sơ tổ chức.
     *
     * @param  array<string, mixed>  $values
     */
    protected function updateSettings(Organization $organization, array $values): void
    {
        $profile = $organization->profile()->first();

        if ($profile === null) {
            $profile = new OrganizationProfile([
                'organization_id' => $organization->getKey(),
                'primary_color' => '#1e3a8a',
                'secondary_color' => '#2563eb',
            ]);
        }

        $settings = $profile->settings_json ?? [];
        $settings = is_array($settings) ? $settings : [];

        foreach ($values as $key => $value) {
            $settings[$key] = $value;
        }

        $profile->settings_json = $settings;
        $profile->save();
    }

    /**
     * Xoá các thiết bị không hoạt động quá lâu.
     */
    protected function pruneStaleDevices(User $user): void
    {
        UserLoginDevice::query()
            ->where('user_id', $user->getKey())
            ->where('last_used_at', '<', now()->subDays(self::STALE_AFTER_DAYS))
            ->delete();
    }
}
