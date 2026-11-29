<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API nhẹ cho badge thông báo chưa đọc trên thanh đầu (GĐ9 — bổ sung).
 *
 * Trả về số thông báo chưa đọc của người dùng hiện tại. Dùng chung cho mọi
 * vai trò: Super Admin (đọc trên toàn nền tảng), quản trị tổ chức,
 * giảng viên và sinh viên.
 */
class NotificationBadgeController extends Controller
{
    /**
     * Số thông báo chưa đọc.
     */
    public function unread(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['success' => true, 'data' => ['unread_count' => 0]]);
        }

        return response()->json([
            'success' => true,
            'data' => ['unread_count' => $this->unreadQuery($request, $user)->count()],
        ]);
    }

    /**
     * Danh sách thông báo gần đây của người dùng (cho dropdown nhanh).
     */
    public function recent(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user === null) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $notifications = $this->unreadQuery($request, $user)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn (Notification $notification): array => [
                'id' => $notification->getKey(),
                'title' => $notification->title,
                'body' => str($notification->body)->limit(120)->toString(),
                'severity' => $notification->severity,
                'action_url' => $notification->action_url,
                'read_at' => $notification->read_at?->toIso8601String(),
                'created_at' => $notification->created_at?->toIso8601String(),
            ])->all();

        return response()->json(['success' => true, 'data' => $notifications]);
    }

    /**
     * Truy vấn thông báo chưa đọc, giới hạn theo phạm vi tổ chức của người dùng.
     *
     * @return Builder<Notification>
     */
    protected function unreadQuery(Request $request, User $user)
    {
        $query = Notification::query()
            ->where('user_id', $user->getKey())
            ->whereNull('read_at');

        $organization = $request->attributes->get('organization') ?? $user->organization;

        // Super Admin nền tảng không gắn tổ chức -> đọc mọi thông báo của mình.
        if ($organization === null) {
            return $user->is_platform_admin
                ? $query
                : $query->whereRaw('1 = 0');
        }

        return $query->where('organization_id', $organization->getKey());
    }
}
