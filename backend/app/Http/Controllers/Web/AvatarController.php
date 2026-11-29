<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\OrganizationMember;
use App\Services\Organization\AvatarService;
use App\Services\Organization\MemberScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phục vụ ảnh đại diện.
 *
 * Ảnh nằm trên disk `local` (private) nên PHẢI qua route có kiểm soát:
 *  - `account.avatar`  — ảnh của chính người đang đăng nhập (chỉ cần `auth`).
 *  - `organization.members.avatar` — ảnh của thành viên khác, kiểm tra
 *    tenant + phạm vi xem thành viên (`MemberScope`).
 */
class AvatarController extends Controller
{
    public function __construct(
        protected AvatarService $avatars,
        protected MemberScope $scope,
    ) {}

    /**
     * Ảnh đại diện của chính người đang đăng nhập.
     */
    public function show(Request $request): BinaryFileResponse|Response
    {
        $user = $request->user();

        abort_if($user === null, 401);

        // Nạp lại từ DB để thấy ảnh vừa cập nhật (instance trong session có thể cũ).
        $path = $user->fresh()?->avatar_path;

        if (! is_string($path) || $path === '' || ! Storage::disk('local')->exists($path)) {
            return $this->placeholder();
        }

        return $this->file($path);
    }

    /**
     * Ảnh đại diện của một thành viên trong tổ chức.
     */
    public function member(Request $request, OrganizationMember $member): BinaryFileResponse|Response
    {
        $user = $request->user();

        abort_if($user === null, 401);

        $organization = $request->attributes->get('organization') ?? $user->organization;

        abort_if($organization === null, 404);

        // Chặn truy cập chéo tenant.
        abort_if(
            (int) $member->organization_id !== (int) $organization->getKey(),
            404
        );

        abort_unless($this->scope->canView($user, $member, $organization), 403);

        $path = $member->avatar_path;

        if (! is_string($path) || $path === '' || ! Storage::disk('local')->exists($path)) {
            return $this->placeholder();
        }

        return $this->file($path);
    }

    /**
     * Trả về file ảnh từ disk private.
     */
    protected function file(string $path): BinaryFileResponse
    {
        $response = response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => $this->mimeType($path),
            'Cache-Control' => 'private, max-age=300',
        ]);

        return $response;
    }

    /**
     * Ảnh placeholder 1x1 (PNG trong suốt) khi chưa có avatar.
     */
    protected function placeholder(): Response
    {
        $png = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
        );

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * Đoán mime type theo đuôi file.
     */
    protected function mimeType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/jpeg',
        };
    }
}
