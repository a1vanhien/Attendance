<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Organization\Concerns\RedirectsToSettingsHub;
use App\Models\Organization;
use App\Services\Organization\BrandingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Thương hiệu theo tổ chức (GĐ8 — hạng mục 8.6).
 *
 * Quyền: `organization.branding.manage`.
 */
class BrandingController extends Controller
{
    use RedirectsToSettingsHub;

    public function __construct(
        protected BrandingService $branding,
    ) {}

    public function edit(Request $request): View
    {
        $organization = $this->organization($request);

        return view('organization.branding.edit', [
            'organization' => $organization,
            'profile' => $this->branding->profile($organization),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'primary_color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'notification_prefix' => ['nullable', 'string', 'max:200'],
            'notification_suffix' => ['nullable', 'string', 'max:200'],
        ], [
            'primary_color.regex' => 'Mã màu phải ở dạng #RRGGBB.',
            'secondary_color.regex' => 'Mã màu phải ở dạng #RRGGBB.',
        ]);

        $profile = $this->branding->profile($organization);

        $profile->forceFill([
            'primary_color' => $data['primary_color'] ?? $profile->primary_color,
            'secondary_color' => $data['secondary_color'] ?? $profile->secondary_color,
            'settings_json' => array_merge($profile->settings_json ?? [], [
                'notification_prefix' => $data['notification_prefix'] ?? null,
                'notification_suffix' => $data['notification_suffix'] ?? null,
            ]),
        ])->save();

        return $this->redirectAfterSave(
            $request,
            'organization.branding.edit',
            [],
            'Đã lưu thương hiệu tổ chức.'
        );
    }

    /**
     * Upload logo.
     */
    public function uploadLogo(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,svg,webp', 'max:'.BrandingService::LOGO_MAX_KB],
        ], [
            'logo.image' => 'Logo phải là tệp ảnh.',
            'logo.max' => 'Kích thước logo tối đa 2 MB.',
        ]);

        $this->branding->uploadLogo($organization, $request->file('logo'));

        return $this->redirectAfterSave(
            $request,
            'organization.branding.edit',
            [],
            'Đã cập nhật logo tổ chức.'
        );
    }

    /**
     * Xoá logo.
     */
    public function removeLogo(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $this->branding->removeLogo($organization);

        return $this->redirectAfterSave(
            $request,
            'organization.branding.edit',
            [],
            'Đã xoá logo tổ chức.'
        );
    }

    /**
     * Phục vụ logo (disk private) — route có kiểm tra quyền.
     */
    public function logo(Request $request): BinaryFileResponse
    {
        $organization = $this->organization($request);

        $profile = $this->branding->profile($organization);
        $path = $profile->logo_path;

        abort_if(! is_string($path) || $path === '', 404);

        $absolute = BrandingService::logoPath($path);

        abort_unless(is_file($absolute), 404);

        return response()->file($absolute);
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
