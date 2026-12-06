<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Web\Concerns\RendersUnpaginatedLists;
use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\PlatformNotification;
use App\Services\Notification\PlatformBroadcastService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use RendersUnpaginatedLists;

    public function __construct(
        protected PlatformBroadcastService $broadcast,
    ) {}

    public function index(Request $request): View
    {
        $notifications = PlatformNotification::query()
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->orderByDesc('published_at')
            ->orderByDesc('created_at');

        $notifications = $this->listResults($notifications);

        return view('platform.notifications.index', [
            'notifications' => $notifications,
            'organizations' => Organization::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'severity' => ['required', 'in:info,warning,critical'],
            'audience' => ['nullable', 'string', 'max:100'],
        ]);

        PlatformNotification::create($data + [
            'audience' => $data['audience'] ?? 'all',
            'status' => 'published',
            'published_at' => now(),
            'created_by' => $request->user()?->getKey(),
        ]);

        return back()->with('status', 'Đã phát thông báo tới toàn hệ thống.');
    }

    /**
     * Phát thông báo tới một nhóm tổ chức (GĐ8 — hạng mục 8.7).
     * /
     */
    public function broadcast(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'severity' => ['required', 'in:info,warning,critical'],
            'organization_ids' => ['required', 'array', 'min:1'],
            'organization_ids.*' => ['integer', 'exists:organizations,id'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'max:60'],
        ]);

        $delivered = $this->broadcast->broadcastToOrganizations(
            array_map('intval', $data['organization_ids']),
            $data['title'],
            $data['body'],
            $data['severity'],
            $data['roles'] ?? [],
        );

        return back()->with('status', 'Đã gửi thông báo tới '.$delivered.' người dùng.');
    }

    public function archive(Request $request, PlatformNotification $notification): RedirectResponse
    {
        $notification->update(['status' => 'archived']);

        return back()->with('status', 'Đã lưu trữ thông báo.');
    }
}
