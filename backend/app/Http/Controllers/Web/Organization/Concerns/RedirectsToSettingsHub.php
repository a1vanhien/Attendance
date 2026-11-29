<?php

namespace App\Http\Controllers\Web\Organization\Concerns;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Quay lại đúng nơi người dùng vừa làm việc.
 *
 * Các form cấu hình tổ chức được dùng chung giữa **trang đầy đủ** và **hub
 * "Cài đặt tổ chức"** (`/organization/settings?tab=…`). Khi submit từ hub,
 * partial gửi kèm field ẩn `_return_to` → sau khi lưu, người dùng quay lại
 * đúng tab đang làm việc thay vì bị đẩy sang trang cũ.
 */
trait RedirectsToSettingsHub
{
    /**
     * Redirect về `_return_to` nếu hợp lệ, ngược lại về route dự phòng.
     *
     * @param  array<string, mixed>  $fallbackParams
     */
    protected function redirectAfterSave(
        Request $request,
        string $fallbackRoute,
        array $fallbackParams = [],
        string $message = 'Đã lưu.'
    ): RedirectResponse {
        $target = $request->input('_return_to');

        if (is_string($target) && $target !== '' && $this->isSafeReturnUrl($target)) {
            return redirect()->to($target)->with('status', $message);
        }

        return redirect()->route($fallbackRoute, $fallbackParams)->with('status', $message);
    }

    /**
     * Chỉ chấp nhận URL nội bộ của ứng dụng (chống open redirect).
     */
    protected function isSafeReturnUrl(string $url): bool
    {
        if (Str::startsWith($url, ['//', 'http://', 'https://'])) {
            // Chỉ cho phép URL cùng host với ứng dụng.
            return Str::startsWith($url, [url('/'), rtrim(config('app.url'), '/')]);
        }

        return Str::startsWith($url, '/');
    }
}
