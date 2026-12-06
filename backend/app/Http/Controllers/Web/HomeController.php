<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LandingPost;
use App\Models\Organization;
use App\Services\Landing\LandingContentService;
use App\Support\PostLoginRedirect;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Trang chủ công khai.
 *
 * `/` là route CÔNG KHAI cho MỌI khách — kể cả người đã đăng nhập:
 * - Khách chưa đăng nhập: thấy banner ảnh, bài viết và các lối vào
 *   (đăng nhập, đăng ký tổ chức, cổng thành viên).
 * - Người đã đăng nhập: thấy nút "Vào giao diện tài khoản" để quay lại
 *   khu vực làm việc của vai trò tương ứng.
 *
 * Việc chuyển hướng sau khi đăng nhập do `PostLoginRedirect` quyết định
 * (không phải ở đây) → người dùng vẫn vào đúng khu vực làm việc.
 */
class HomeController extends Controller
{
    public function __construct(
        protected LandingContentService $content,
        protected PostLoginRedirect $redirects,
    ) {}

    public function __invoke(Request $request): View
    {
        $user = Auth::user();

        return view('welcome', [
            'organizationTypes' => Organization::types(),
            'stats' => $this->publicStats(),
            'banners' => $this->content->banners(),
            'posts' => $this->content->posts(),
            // Route quay lại giao diện tài khoản (null khi khách).
            'workspaceRoute' => $user !== null ? $this->workspaceRoute($user) : null,
        ]);
    }

    /**
     * Route của khu vực làm việc theo vai trò.
     */
    protected function workspaceRoute($user): string
    {
        if ($user->is_platform_admin) {
            return 'platform.organizations.index';
        }

        if ($this->redirects->isMemberOnly($user)) {
            return 'member.portal.index';
        }

        return 'dashboard';
    }

    /**
     * Số liệu trang chủ (chỉ đọc, không rò rỉ dữ liệu tổ chức nào).
     *
     * @return array<string, int>
     */
    protected function publicStats(): array
    {
        return [
            'organizations' => Organization::query()->where('status', Organization::STATUS_ACTIVE)->count(),
        ];
    }
}
