<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LandingPost;
use Illuminate\Contracts\View\View;

/**
 * Trang chi tiết bài viết trên trang chủ (CÔNG KHAI).
 *
 * Chỉ hiển thị bài đã xuất bản. Bản nháp / lưu trữ trả về 404.
 */
class LandingPostController extends Controller
{
    public function show(string $slug): View
    {
        $post = LandingPost::query()
            ->published()
            ->where('slug', $slug)
            ->firstOrFail();

        $post->increment('views');

        return view('landing.post', [
            'post' => $post,
            'related' => LandingPost::query()
                ->published()
                ->whereKeyNot($post->getKey())
                ->where('category', $post->category)
                ->orderByDesc('published_at')
                ->limit(3)
                ->get(),
        ]);
    }
}
