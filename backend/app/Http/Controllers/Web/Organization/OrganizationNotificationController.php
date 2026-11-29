<?php

namespace App\Http\Controllers\Web\Organization;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Services\Notification\OrganizationNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Thông báo nội bộ của tổ chức (GĐ9 — bổ sung).
 *
 * Cho phép quản trị viên tổ chức (quyền `organization.notifications.broadcast`)
 * gửi thông báo tới nhóm thành viên trong tổ chức mình.
 */
class OrganizationNotificationController extends Controller
{
    public function __construct(
        protected OrganizationNotificationService $notifications,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);

        return view('organization.notifications.index', [
            'organization' => $organization,
            'groups' => $this->notifications->audienceGroups(),
            'roles' => $this->notifications->roles($organization),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:5000'],
            'severity' => ['required', 'in:info,warning,critical'],
            'audience' => ['required', 'string', 'max:30'],
            'role_slugs' => ['nullable', 'array'],
            'role_slugs.*' => ['string', 'max:60'],
            'action_url' => ['nullable', 'string', 'max:255'],
        ], [
            'audience.required' => 'Vui lòng chọn nhóm đối tượng nhận thông báo.',
        ]);

        $groups = $this->notifications->audienceGroups();

        abort_unless(array_key_exists($data['audience'], $groups), 422, 'Nhóm đối tượng không hợp lệ.');

        $memberKinds = $groups[$data['audience']]['member_kinds'];

        $delivered = $this->notifications->broadcast(
            $organization,
            $data['title'],
            $data['body'],
            $data['severity'],
            $memberKinds,
            (array) ($data['role_slugs'] ?? []),
            $data['action_url'] ?? null,
        );

        return back()->with('status', $delivered > 0
            ? 'Đã gửi thông báo tới '.$delivered.' người dùng.'
            : 'Không có người dùng nào thuộc nhóm đối tượng đã chọn.');
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
