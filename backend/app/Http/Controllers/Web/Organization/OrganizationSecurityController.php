<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\Organization\Concerns\RedirectsToSettingsHub;
use App\Models\Organization;
use App\Models\UserLoginAttempt;
use App\Services\Organization\OrganizationSecurityService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Cấu hình bảo mật của tổ chức (GĐ8 — hạng mục 8.5).
 *
 * Quyền: `organization.security.manage`.
 */
class OrganizationSecurityController extends Controller
{
    use RedirectsToSettingsHub;

    public function __construct(
        protected OrganizationSecurityService $security,
    ) {}

    public function edit(Request $request): View
    {
        $organization = $this->organization($request);

        $recentAttempts = UserLoginAttempt::query()
            ->where('organization_id', $organization->getKey())
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        return view('organization.security.edit', [
            'organization' => $organization,
            'recentAttempts' => $recentAttempts,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'mfa_required' => ['nullable', 'boolean'],
            'ip_whitelist' => ['nullable', 'string', 'max:2000'],
            'max_login_sessions' => ['nullable', 'integer', 'min:0', 'max:100'],
            'max_failed_logins' => ['nullable', 'integer', 'min:0', 'max:20'],
            'lockout_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
        ], [
            'ip_whitelist.max' => 'Danh sách IP quá dài (tối đa 2000 ký tự).',
            'max_failed_logins.max' => 'Tối đa 20 lần thử sai.',
            'lockout_minutes.max' => 'Thời gian khoá tối đa 1440 phút (1 ngày).',
        ]);

        $organization->forceFill([
            'mfa_required' => (bool) ($data['mfa_required'] ?? false),
            'ip_whitelist' => $this->parseIpWhitelist($data['ip_whitelist'] ?? null),
            'max_login_sessions' => (int) ($data['max_login_sessions'] ?? 0),
            'max_failed_logins' => (int) ($data['max_failed_logins'] ?? 0),
            'lockout_minutes' => (int) ($data['lockout_minutes'] ?? 15),
        ])->save();

        return $this->redirectAfterSave(
            $request,
            'organization.security.edit',
            [],
            'Đã lưu cấu hình bảo mật.'
        );
    }

    /**
     * Chuyển danh sách IP (mỗi dòng một địa chỉ hoặc CIDR) thành mảng.
     *
     * @return array<int, string>|null
     */
    protected function parseIpWhitelist(?string $raw): ?array
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $entries = preg_split('/[\s,;]+/', trim($raw)) ?: [];

        $entries = array_values(array_filter(array_map(
            fn (string $entry): string => trim($entry),
            $entries
        ), fn (string $entry): bool => $entry !== ''));

        return $entries === [] ? null : $entries;
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
