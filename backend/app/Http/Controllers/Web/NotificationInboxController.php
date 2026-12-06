<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Hộp thư thông báo dùng chung cho MỌI vai trò (GĐ9 — bổ sung).
 *
 * - Super Admin: thông báo của chính họ trên toàn nền tảng.
 * - Quản trị tổ chức / giảng viên / sinh viên: thông báo trong tổ chức.
 *
 * Khác với `member.notifications.index` (chỉ dành cho cổng thành viên),
 * route này không yêu cầu permission cụ thể nên mọi vai trò đã đăng nhập
 * đều truy cập được.
 * /
 */
class NotificationInboxController extends Controller
{
    use RendersUnpaginatedLists;

    public function index(Request $request): View
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $organization = $request->attributes->get('organization') ?? $user->organization;

        $query = Notification::query()->where('user_id', $user->getKey());

        if ($organization === null) {
            // Super Admin nền tảng — đọc mọi thông báo của chính mình.
            abort_if(! $user->is_platform_admin, 403, 'Tài khoản không thuộc tổ chức nào.');
        } else {
            $query->where('organization_id', $organization->getKey());
        }

        $notifications = $query
            ->when($request->filled('status'), function ($query) use ($request): void {
                $status = $request->string('status')->toString();

                $status === 'unread'
                    ? $query->whereNull('read_at')
                    : $query->whereNotNull('read_at');
            })
            ->orderByDesc('created_at');

        $notifications = $this->listResults($notifications);

        return view('notifications.index', [
            'organization' => $organization,
            'notifications' => $notifications,
            'unreadCount' => (clone $query)->whereNull('read_at')->count(),
        ]);
    }

    /**
     * Đánh dấu đã đọc một thông báo.
     * /
     */
    public function markAsRead(Request $request, Notification $notification): RedirectResponse
    {
        $user = $request->user();

        abort_if($user === null, 401);
        abort_unless((int) $notification->user_id === (int) $user->getKey(), 404);

        $notification->forceFill(['read_at' => now()])->save();

        return back()->with('status', 'Đã đánh dấu thông báo là đã đọc.');
    }

    /**
     * Đánh dấu đã đọc toàn bộ.
     * /
     */
    public function markAllAsRead(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $organization = $request->attributes->get('organization') ?? $user->organization;

        $query = Notification::query()
            ->where('user_id', $user->getKey())
            ->whereNull('read_at');

        if ($organization === null) {
            abort_if(! $user->is_platform_admin, 403, 'Tài khoản không thuộc tổ chức nào.');
        } else {
            $query->where('organization_id', $organization->getKey());
        }

        $count = $query->update(['read_at' => now()]);

        return back()->with('status', $count > 0
            ? 'Đã đánh dấu '.$count.' thông báo là đã đọc.'
            : 'Không có thông báo chưa đọc nào.');
    }
}
