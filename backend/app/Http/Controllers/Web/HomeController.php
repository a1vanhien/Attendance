<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Trang chủ công khai (trước khi đăng nhập).
 *
 * `/` là route CÔNG KHAI: khách chưa đăng nhập thấy trang giới thiệu với
 * các lối vào (đăng nhập, đăng ký tổ chức, cổng thành viên). Người đã đăng
 * nhập thì được chuyển thẳng tới khu vực làm việc của vai trò tương ứng.
 */
class HomeController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('welcome', [
            'organizationTypes' => Organization::types(),
            'stats' => $this->publicStats(),
        ]);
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
