<?php

namespace App\Http\Controllers\Web\Member;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use App\Services\Notification\NotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Trang thông báo của thành viên (GĐ6 — hạng mục 6.6).
 * /
 */
class MemberNotificationController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected NotificationService $notifications,
    ) {}

    public function index(Request $request): View
    {
        $organization = $this->organization($request);
        $user = $this->user($request);

        $notifications = Notification::query()
            ->where('organization_id', $organization->getKey())
            ->where('user_id', $user->getKey())
            ->when($request->filled('status'), function ($query) use ($request): void {
                $status = $request->input('status');

                $status === 'unread'
                    ? $query->whereNull('read_at')
                    : $query->whereNotNull('read_at');
            })
            ->orderByDesc('created_at');

        $notifications = $this->listResults($notifications);

        return view('member.notifications.index', [
            'organization' => $organization,
            'notifications' => $notifications,
            'unreadCount' => $this->notifications->unreadCount($organization, (int) $user->getKey()),
        ]);
    }

    /**
     * Đánh dấu đã đọc một thông báo.
     * /
     */
    public function markAsRead(Request $request, Notification $notification): JsonResponse
    {
        $organization = $this->organization($request);
        $user = $this->user($request);

        abort_unless((int) $notification->organization_id === (int) $organization->getKey(), 404);
        abort_unless((int) $notification->user_id === (int) $user->getKey(), 404);

        $this->notifications->markAsRead($organization, (int) $user->getKey(), (int) $notification->getKey());

        return response()->json([
            'success' => true,
            'data' => [
                'unread_count' => $this->notifications->unreadCount($organization, (int) $user->getKey()),
            ],
        ]);
    }

    /**
     * Đánh dấu đã đọc toàn bộ.
     * /
     */
    public function markAllAsRead(Request $request): RedirectResponse
    {
        $organization = $this->organization($request);
        $user = $this->user($request);

        $count = $this->notifications->markAllAsRead($organization, (int) $user->getKey());

        return back()->with('status', $count > 0
            ? 'Đã đánh dấu '.$count.' thông báo là đã đọc.'
            : 'Không có thông báo chưa đọc nào.');
    }

    protected function user(Request $request): User
    {
        $user = $request->user();

        abort_if($user === null, 401);

        return $user;
    }

    protected function organization(Request $request): Organization
    {
        $organization = $request->attributes->get('organization');

        abort_if($organization === null, 404);

        return $organization;
    }
}
