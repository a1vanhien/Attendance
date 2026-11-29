<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Organization\Concerns\RedirectsToSettingsHub;
use App\Models\Organization;
use App\Models\OrganizationProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Hồ sơ tổ chức: thông tin mở rộng, thương hiệu, thông tin liên hệ.
 */
class OrganizationProfileController extends Controller
{
    use RedirectsToSettingsHub;
    public function edit(Request $request)
    {
        $organization = $this->organization($request);

        return view('organization.profile.edit', [
            'organization' => $organization,
            'profile' => $organization->profile ?? new OrganizationProfile([
                'organization_id' => $organization->getKey(),
                'primary_color' => '#1e3a8a',
                'secondary_color' => '#2563eb',
            ]),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'description' => ['nullable', 'string', 'max:1000'],
            'primary_color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'secondary_color' => ['nullable', 'string', 'max:20', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'support_email' => ['nullable', 'email', 'max:190'],
            'support_phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'url', 'max:190'],
            'attendance_notice' => ['nullable', 'string', 'max:1000'],
        ], [
            'primary_color.regex' => 'Mã màu phải ở dạng #RRGGBB.',
            'secondary_color.regex' => 'Mã màu phải ở dạng #RRGGBB.',
        ]);

        $profile = OrganizationProfile::query()
            ->where('organization_id', $organization->getKey())
            ->first();

        if ($profile === null) {
            $profile = new OrganizationProfile([
                'organization_id' => $organization->getKey(),
                'primary_color' => '#1e3a8a',
                'secondary_color' => '#2563eb',
            ]);
        }

        $profile->forceFill($data)->save();

        return $this->redirectAfterSave($request, 'organization.profile.edit', [], 'Đã lưu hồ sơ tổ chức.');
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
