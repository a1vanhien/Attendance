<?php

namespace App\Services\Organization;

use App\Models\Organization;
use App\Models\OrganizationProfile;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Thương hiệu theo tổ chức (GĐ8 — hạng mục 8.6).
 *
 * Mỗi tổ chức có thể đặt:
 *  - Logo (upload, lưu trên disk private & phục vụ qua route có kiểm tra quyền).
 *  - Màu chủ đạo / màu phụ.
 *  - Mẫu thông báo (tiền tố / hậu tố) dùng khi gửi thông báo hệ thống.
 *
 * Logo được lưu trên disk `local` (private) — không đặt trong `public/` để tránh
 * rò rỉ tổ chức chưa duyệt; frontend dùng route `organization.branding.logo`.
 */
class BrandingService
{
    /**
     * Thư mục lưu logo.
     */
    public const LOGO_DIRECTORY = 'branding';

    /**
     * Kích thước tối đa của logo (2 MB).
     */
    public const LOGO_MAX_KB = 2048;

    /**
     * Lấy hồ sơ thương hiệu của tổ chức (tạo mới nếu chưa có).
     */
    public function profile(Organization $organization): OrganizationProfile
    {
        $profile = OrganizationProfile::query()
            ->where('organization_id', $organization->getKey())
            ->first();

        if ($profile !== null) {
            return $profile;
        }

        return new OrganizationProfile([
            'organization_id' => $organization->getKey(),
            'primary_color' => '#1e3a8a',
            'secondary_color' => '#2563eb',
        ]);
    }

    /**
     * Lưu màu sắc & thông tin thương hiệu.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateColors(Organization $organization, array $data): OrganizationProfile
    {
        $profile = $this->profile($organization);

        $profile->forceFill(array_intersect_key($data, array_flip([
            'primary_color',
            'secondary_color',
        ])))->save();

        return $profile->fresh();
    }

    /**
     * Upload logo mới (thay thế logo cũ).
     */
    public function uploadLogo(Organization $organization, UploadedFile $file): OrganizationProfile
    {
        $profile = $this->profile($organization);

        $oldPath = $profile->logo_path;

        $path = $file->store(self::LOGO_DIRECTORY.'/'.$organization->getKey(), 'local');

        $profile->forceFill(['logo_path' => $path])->save();

        if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        return $profile->fresh();
    }

    /**
     * Xoá logo.
     */
    public function removeLogo(Organization $organization): OrganizationProfile
    {
        $profile = $this->profile($organization);

        if (is_string($profile->logo_path) && $profile->logo_path !== '') {
            Storage::disk('local')->delete($profile->logo_path);
        }

        $profile->forceFill(['logo_path' => null])->save();

        return $profile->fresh();
    }

    /**
     * Đường dẫn tuyệt đối của logo trên disk.
     */
    public static function logoPath(string $path): string
    {
        return Storage::disk('local')->path($path);
    }

    /**
     * Mẫu thông báo của tổ chức — ghép tiền tố / hậu tố vào nội dung gốc.
     */
    public function applyTemplate(Organization $organization, string $body): string
    {
        $settings = $this->profile($organization)->settings_json ?? [];

        $prefix = (string) ($settings['notification_prefix'] ?? '');
        $suffix = (string) ($settings['notification_suffix'] ?? '');

        $parts = array_filter([$prefix, $body, $suffix]);

        // Dùng "\n" cố định (không phụ thuộc hệ điều hành) để nội dung thông báo
        // nhất quán giữa web / email / PWA.
        return implode("\n", $parts);
    }

    /**
     * Biến CSS cho màu thương hiệu — nhúng vào layout.
     */
    public function cssVariables(Organization $organization): array
    {
        $profile = $this->profile($organization);

        return [
            '--sap-primary' => $profile->primary_color ?? '#1e3a8a',
            '--sap-secondary' => $profile->secondary_color ?? '#2563eb',
        ];
    }
}
