<?php

namespace App\Services\Landing;

use App\Models\LandingBanner;
use App\Models\LandingPost;
use Illuminate\Support\Facades\Cache;

/**
 * Đọc dữ liệu trang chủ công khai (banner + bài viết).
 *
 * Trang chủ là trang CÔNG KHAI nên được cache để không query DB mỗi lượt
 * truy cập. Cache bị xoá (invalidate) mỗi khi Super Admin lưu/xoá banner
 * hoặc bài viết.
 *
 * Không rò rỉ dữ liệu tổ chức nào — chỉ đọc bảng nền tảng.
 */
class LandingContentService
{
    /**
     * Khoá cache banner.
     */
    public const BANNER_CACHE_KEY = 'landing.banners';

    /**
     * Khoá cache danh sách bài viết.
     */
    public const POSTS_CACHE_KEY = 'landing.posts';

    /**
     * Thời gian cache (giây).
     */
    public const TTL = 600;

    /**
     * Danh sách banner đang bật (đã sắp xếp).
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, LandingBanner>
     */
    public function banners()
    {
        return Cache::remember(self::BANNER_CACHE_KEY, self::TTL, fn () => LandingBanner::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get());
    }

    /**
     * Danh sách bài viết đã xuất bản.
     *
     * @param  int|null  $limit  null = lấy tất cả
     * @return \Illuminate\Database\Eloquent\Collection<int, LandingPost>
     */
    public function posts(?int $limit = null)
    {
        $query = LandingPost::query()
            ->published()
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        return Cache::remember(
            self::POSTS_CACHE_KEY.':'.$limit,
            self::TTL,
            fn () => $query->get(),
        );
    }

    /**
     * Bài viết theo phân loại.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, LandingPost>
     */
    public function postsByCategory(?string $category = null)
    {
        $query = LandingPost::query()
            ->published()
            ->when($category !== null && $category !== '', fn ($q) => $q->where('category', $category))
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
            ->orderByDesc('id');

        return $query->get();
    }

    /**
     * Bài viết nổi bật (dùng cho thẻ lớn đầu trang chủ).
     */
    public function featuredPost(): ?LandingPost
    {
        return $this->posts(1)->first();
    }

    /**
     * Xoá cache trang chủ — gọi sau mỗi lần admin sửa nội dung.
     */
    public function forget(): void
    {
        Cache::forget(self::BANNER_CACHE_KEY);
        Cache::forget(self::POSTS_CACHE_KEY.':'.null);

        // Xoá các biến thể theo limit.
        foreach (range(1, 24) as $limit) {
            Cache::forget(self::POSTS_CACHE_KEY.':'.$limit);
        }
    }
}
