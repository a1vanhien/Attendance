<?php

namespace App\Services\Organization;

use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\OrganizationProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Quản lý ảnh đại diện của thành viên.
 *
 * Nguồn ảnh (3):
 *  1. Upload thủ công từ Hồ sơ của tôi (đã crop 256x256 ở client).
 *  2. Tự động lấy từ ảnh chụp khuôn mặt khi đăng ký sinh trắc học.
 *  3. Không có — hiển thị chữ cái đầu của tên.
 *
 * Lưu ý bảo mật:
 *  - Ảnh lưu trên disk `local` (private), phục vụ qua route có kiểm tra
 *    tenant + quyền — KHÔNG đặt trong `public/`.
 *  - Ảnh avatar là dữ liệu cá nhân, tách hoàn toàn khỏi `face_templates`
 *    (chỉ chứa vector đặc trưng đã mã hoá).
 */
class AvatarService
{
    /**
     * Thư mục lưu ảnh đại diện trên disk.
     */
    public const DIRECTORY = 'avatars';

    /**
     * Kích thước tối đa khi upload thủ công (2 MB).
     */
    public const MAX_UPLOAD_KB = 2048;

    /**
     * Đường dẫn tương đối của ảnh đại diện trên disk.
     */
    public function relativePath(OrganizationMember $member, string $extension = 'jpg'): string
    {
        return self::DIRECTORY.'/'.$member->organization_id.'/'.$member->getKey().'.'.$extension;
    }

    /**
     * Đường dẫn tương đối cho tài khoản KHÔNG thuộc thành viên nào
     * (Super Admin, chủ tổ chức chưa gán member record...).
     */
    public function relativePathForUser(User $user, string $extension = 'jpg'): string
    {
        return self::DIRECTORY.'/users/'.$user->getKey().'.'.$extension;
    }

    /**
     * Đường dẫn tuyệt đối của ảnh trên disk.
     */
    public function absolutePath(string $relativePath): string
    {
        return Storage::disk('local')->path($relativePath);
    }

    /**
     * Lưu ảnh từ chuỗi base64 (data URL hoặc payload thuần).
     *
     * Dùng cho ảnh chụp từ camera — KHÔNG cần extension GD vì ảnh đã được
     * crop/resize ở client trước khi gửi lên.
     */
    public function storeBase64(OrganizationMember $member, string $base64): ?string
    {
        $binary = $this->decodeBase64($base64);

        if ($binary === null) {
            return null;
        }

        $relative = $this->relativePath($member, 'jpg');

        Storage::disk('local')->put($relative, $binary);

        $this->syncColumns($member, $relative);

        return $relative;
    }

    /**
     * Lưu ảnh upload thủ công.
     */
    public function storeUpload(OrganizationMember $member, UploadedFile $file): string
    {
        $relative = $this->relativePath($member, $file->getClientOriginalExtension() ?: 'jpg');

        Storage::disk('local')->put($relative, file_get_contents($file->getRealPath()));

        $this->syncColumns($member, $relative);

        return $relative;
    }

    /**
     * Lưu ảnh đại diện cho tài khoản không gắn với thành viên nào.
     */
    public function storeForUser(User $user, string $base64): ?string
    {
        $binary = $this->decodeBase64($base64);

        if ($binary === null) {
            return null;
        }

        $relative = $this->relativePathForUser($user, 'jpg');

        Storage::disk('local')->put($relative, $binary);

        $user->forceFill(['avatar_path' => $relative])->save();

        return $relative;
    }

    /**
     * Lưu ảnh upload thủ công cho tài khoản không gắn với thành viên nào.
     */
    public function storeUploadForUser(User $user, UploadedFile $file): string
    {
        $relative = $this->relativePathForUser($user, $file->getClientOriginalExtension() ?: 'jpg');

        Storage::disk('local')->put($relative, file_get_contents($file->getRealPath()));

        $user->forceFill(['avatar_path' => $relative])->save();

        return $relative;
    }

    /**
     * Xoá ảnh đại diện của tài khoản không gắn với thành viên nào.
     */
    public function removeForUser(User $user): void
    {
        $old = $user->avatar_path;

        if (is_string($old) && $old !== '') {
            Storage::disk('local')->delete($old);
        }

        $user->forceFill(['avatar_path' => null])->save();
    }

    /**
     * Lấy ảnh chụp khuôn mặt làm ảnh đại diện.
     *
     * Chỉ gọi khi tổ chức BẬT cờ `avatar_auto_from_face` — quản trị có thể
     * tắt để không lưu ảnh mặt gốc.
     */
    public function fromFaceCapture(Organization $organization, OrganizationMember $member, string $base64): bool
    {
        if (! $this->autoFromFaceEnabled($organization)) {
            return false;
        }

        $relative = $this->storeBase64($member, $base64);

        if ($relative === null) {
            return false;
        }

        // Đánh dấu nguồn gốc để khi thu hồi sinh trắc học ta biết xoá avatar.
        $metadata = $member->metadata_json ?? [];
        $metadata['avatar_source'] = 'face';

        $member->forceFill(['metadata_json' => $metadata])->save();

        // Ghi log để có dấu vết (dữ liệu sinh trắc học nhạy cảm).
        $this->logAccess($organization, $member);

        return true;
    }

    /**
     * Ảnh đại diện hiện tại có lấy từ ảnh chụp khuôn mặt không?
     */
    public function isFromFace(OrganizationMember $member): bool
    {
        return ($member->metadata_json['avatar_source'] ?? null) === 'face';
    }

    /**
     * Xoá ảnh đại diện (gỡ file + clear cột).
     */
    public function remove(OrganizationMember $member): void
    {
        $old = $member->avatar_path;

        if (is_string($old) && $old !== '') {
            Storage::disk('local')->delete($old);
        }

        $metadata = $member->metadata_json ?? [];
        unset($metadata['avatar_source']);

        $member->forceFill([
            'avatar_path' => null,
            'metadata_json' => $metadata,
        ])->save();

        $user = $member->user;

        if ($user !== null) {
            $user->forceFill(['avatar_path' => null])->save();
        }
    }

    /**
     * Cờ cho phép tự động lấy ảnh khuôn mặt làm ảnh đại diện.
     */
    public function autoFromFaceEnabled(Organization $organization): bool
    {
        $settings = $this->profileSettings($organization);

        return (bool) ($settings['avatar_auto_from_face'] ?? true);
    }

    /**
     * Bật/tắt cờ tự động lấy ảnh khuôn mặt.
     */
    public function setAutoFromFace(Organization $organization, bool $enabled): void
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
        $settings['avatar_auto_from_face'] = $enabled;

        $profile->settings_json = $settings;
        $profile->save();
    }

    /**
     * Cài đặt của hồ sơ tổ chức (đọc trực tiếp qua quan hệ để tránh cache cũ).
     *
     * @return array<string, mixed>
     */
    protected function profileSettings(Organization $organization): array
    {
        $settings = $organization->profile()->first()?->settings_json ?? [];

        return is_array($settings) ? $settings : [];
    }

    /**
     * Đồng bộ cột avatar_path của member + user.
     */
    protected function syncColumns(OrganizationMember $member, string $relative): void
    {
        $member->forceFill(['avatar_path' => $relative])->save();

        $user = $member->user;

        if ($user !== null) {
            $user->forceFill(['avatar_path' => $relative])->save();
        }
    }

    /**
     * Giải mã chuỗi base64 (hỗ trợ cả data URL).
     */
    protected function decodeBase64(string $base64): ?string
    {
        // Bỏ tiền tố data:image/jpeg;base64,
        if (str_contains($base64, ',')) {
            $base64 = substr($base64, strpos($base64, ',') + 1);
        }

        $binary = base64_decode($base64, true);

        if ($binary === false || $binary === '') {
            return null;
        }

        // Chỉ chấp nhận ảnh JPEG (client đã xuất JPEG qua canvas).
        if (! str_starts_with($binary, "\xFF\xD8")) {
            return null;
        }

        return $binary;
    }

    /**
     * Ghi log truy cập sinh trắc học khi ảnh mặt được dùng làm avatar.
     */
    protected function logAccess(Organization $organization, OrganizationMember $member): void
    {
        \Illuminate\Support\Facades\DB::table('biometric_access_logs')->insert([
            'organization_id' => $organization->getKey(),
            'member_id' => $member->getKey(),
            'actor_type' => 'member',
            'actor_id' => $member->getKey(),
            'action' => 'avatar_from_face',
            'result' => 'success',
            'metadata_json' => json_encode(['source' => 'face_enroll'], JSON_UNESCAPED_UNICODE),
            'created_at' => now(),
        ]);
    }
}
