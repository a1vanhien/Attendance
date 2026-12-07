<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Models\LandingBanner;
use App\Models\LandingPost;
use App\Services\Landing\LandingContentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Quản lý nội dung trang chủ công khai (Super Admin).
 *
 * Gồm 2 phần:
 * - Banner: ảnh + tiêu đề + phụ đề + liên kết, hiển thị dạng slide ở đầu
 *   trang chủ.
 * - Bài viết: tin tức / hướng dẫn, có ảnh bìa, phân loại, trạng thái.
 *
 * Ảnh lưu trên disk `public` để trang chủ công khai tải được trực tiếp.
 */
class LandingContentController extends Controller
{
    public function __construct(
        protected LandingContentService $content,
    ) {}

    /**
     * Danh sách banner.
     */
    public function banners(): View
    {
        $banners = LandingBanner::query()
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get();

        return view('platform.landing.banners', [
            'banners' => $banners,
            'maxKb' => LandingBanner::MAX_KB,
            'maxVideoKb' => LandingBanner::MAX_VIDEO_KB,
        ]);
    }

    /**
     * Lưu banner (tạo mới hoặc cập nhật).
     */
    public function saveBanner(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'banner_id' => ['nullable', 'integer', 'exists:landing_banners,id'],
            'title' => ['nullable', 'string', 'max:200'],
            'subtitle' => ['nullable', 'string', 'max:300'],
            'link_url' => ['nullable', 'string', 'max:500'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.LandingBanner::MAX_KB],
            'video' => ['nullable', 'file', 'mimes:mp4,webm', 'max:'.LandingBanner::MAX_VIDEO_KB],
            'fallback_image' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'image.max' => 'Ảnh banner không được vượt quá 5 MB.',
            'image.mimes' => 'Ảnh banner phải là JPG, PNG, WEBP hoặc GIF.',
            'video.max' => 'Video banner không được vượt quá 25 MB.',
            'video.mimes' => 'Video banner phải là MP4 hoặc WEBM.',
            'link_url.max' => 'Đường dẫn liên kết quá dài (tối đa 500 ký tự).',
        ]);

        /** @var LandingBanner $banner */
        $banner = isset($data['banner_id']) && $data['banner_id'] !== null
            ? LandingBanner::query()->findOrFail($data['banner_id'])
            : new LandingBanner();

        $banner->fill([
            'title' => $data['title'] ?? null,
            'subtitle' => $data['subtitle'] ?? null,
            'link_url' => $data['link_url'] ?? null,
            'fallback_image' => $data['fallback_image'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ]);

        if ($request->hasFile('video')) {
            // Xoá media cũ trước khi ghi media mới.
            $this->deleteBannerMedia($banner);

            $path = $request->file('video')->store(LandingBanner::IMAGE_DIRECTORY, 'public');
            $banner->image_path = $path;
            $banner->media_type = LandingBanner::MEDIA_VIDEO;
        } elseif ($request->hasFile('image')) {
            // Xoá media cũ trước khi ghi media mới.
            $this->deleteBannerMedia($banner);

            $file = $request->file('image');
            $path = $file->store(LandingBanner::IMAGE_DIRECTORY, 'public');
            $banner->image_path = $path;
            $banner->media_type = $this->detectImageMediaType($file);
        }

        $banner->created_by_user_id ??= $request->user()?->getKey();
        $banner->save();

        $this->content->forget();

        return back()->with('status', 'Đã lưu banner trang chủ.');
    }

    /**
     * Xoá file media đang gắn với banner (nếu có).
     */
    private function deleteBannerMedia(LandingBanner $banner): void
    {
        if (is_string($banner->image_path) && $banner->image_path !== '') {
            Storage::disk('public')->delete($banner->image_path);
            $banner->image_path = null;
        }
    }

    /**
     * Nhận diện loại media khi admin upload ảnh.
     *
     * - File `.gif` luôn được coi là ảnh động.
     * - File `.webp` có thể là ảnh động → kiểm tra bằng `getimagesize()`
     *   (WEBP động có nhiều frame, `getimagesize` trả về `frames`).
     * - JPG / PNG luôn là ảnh tĩnh.
     */
    private function detectImageMediaType(UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if ($extension === 'gif') {
            return LandingBanner::MEDIA_ANIMATED;
        }

        if ($extension === 'webp') {
            // WEBP dong co nhieu frame; anh tinh chi co 1 frame.
            $size = @getimagesize($file->getRealPath());
            $frames = is_array($size) ? (int) ($size['frames'] ?? 1) : 1;

            return $frames > 1 ? LandingBanner::MEDIA_ANIMATED : LandingBanner::MEDIA_IMAGE;
        }

        return LandingBanner::MEDIA_IMAGE;
    }

    /**
     * Xoá banner.
     */
    public function destroyBanner(Request $request, LandingBanner $banner): RedirectResponse
    {
        $this->deleteBannerMedia($banner);

        $banner->delete();

        $this->content->forget();

        return back()->with('status', 'Đã xoá banner trang chủ.');
    }

    /**
     * Bật / tắt banner.
     */
    public function toggleBanner(Request $request, LandingBanner $banner): RedirectResponse
    {
        $banner->update(['is_active' => ! $banner->is_active]);

        $this->content->forget();

        return back()->with('status', $banner->is_active
            ? 'Đã bật banner.'
            : 'Đã tắt banner.');
    }

    /**
     * Danh sách bài viết.
     */
    public function posts(Request $request): View
    {
        $posts = LandingPost::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->string('category')))
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        return view('platform.landing.posts', [
            'posts' => $posts,
            'categories' => LandingPost::categories(),
            'maxKb' => LandingPost::MAX_KB,
        ]);
    }

    /**
     * Lưu bài viết (tạo mới hoặc cập nhật).
     */
    public function savePost(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'post_id' => ['nullable', 'integer', 'exists:landing_posts,id'],
            'title' => ['required', 'string', 'max:250'],
            'slug' => ['nullable', 'string', 'max:250'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:50000'],
            'cover_image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.LandingPost::MAX_KB],
            'category' => ['required', 'string', 'in:'.implode(',', array_keys(LandingPost::categories()))],
            'status' => ['required', 'in:draft,published,archived'],
            'published_at' => ['nullable', 'date'],
            'is_featured' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'Vui lòng nhập tiêu đề bài viết.',
            'cover_image.max' => 'Ảnh bìa không được vượt quá 5 MB.',
            'cover_image.mimes' => 'Ảnh bìa phải là JPG, PNG, WEBP hoặc GIF.',
            'category.required' => 'Vui lòng chọn phân loại.',
            'status.required' => 'Vui lòng chọn trạng thái.',
        ]);

        $postId = $data['post_id'] ?? null;

        /** @var LandingPost $post */
        $post = $postId !== null
            ? LandingPost::query()->findOrFail($postId)
            : new LandingPost();

        $slug = $data['slug'] ?? null;
        $slug = is_string($slug) && trim($slug) !== ''
            ? Str::slug($slug)
            : LandingPost::uniqueSlug($data['title'], $post->exists ? $post->getKey() : null);

        // Slug đã tồn tại ở bài khác → sinh slug mới.
        if ($post->exists && $slug !== $post->slug) {
            $slug = LandingPost::uniqueSlug($slug, $post->getKey());
        } elseif (! $post->exists) {
            $slug = LandingPost::uniqueSlug($slug);
        }

        $post->fill([
            'title' => $data['title'],
            'slug' => $slug,
            'excerpt' => $data['excerpt'] ?? null,
            'body' => $data['body'] ?? null,
            'category' => $data['category'],
            'status' => $data['status'],
            'is_featured' => $request->boolean('is_featured'),
        ]);

        if ($request->filled('published_at')) {
            $post->published_at = \Illuminate\Support\Carbon::parse($data['published_at']);
        } elseif ($post->status === LandingPost::STATUS_PUBLISHED && $post->published_at === null) {
            $post->published_at = now();
        }

        if ($request->hasFile('cover_image')) {
            if (is_string($post->cover_image) && $post->cover_image !== '') {
                Storage::disk('public')->delete($post->cover_image);
            }

            $post->cover_image = $request->file('cover_image')->store(LandingPost::IMAGE_DIRECTORY, 'public');
        }

        $post->created_by_user_id ??= $request->user()?->getKey();
        $post->save();

        $this->content->forget();

        return back()->with('status', 'Đã lưu bài viết.');
    }

    /**
     * Xoá bài viết.
     */
    public function destroyPost(Request $request, LandingPost $post): RedirectResponse
    {
        if (is_string($post->cover_image) && $post->cover_image !== '') {
            Storage::disk('public')->delete($post->cover_image);
        }

        $post->delete();

        $this->content->forget();

        return back()->with('status', 'Đã xoá bài viết.');
    }

    /**
     * Bật / tắt xuất bản bài viết.
     */
    public function togglePost(Request $request, LandingPost $post): RedirectResponse
    {
        if ($post->status === LandingPost::STATUS_PUBLISHED) {
            $post->update(['status' => LandingPost::STATUS_DRAFT]);
        } else {
            $post->update([
                'status' => LandingPost::STATUS_PUBLISHED,
                'published_at' => $post->published_at ?? now(),
            ]);
        }

        $this->content->forget();

        return back()->with('status', $post->status === LandingPost::STATUS_PUBLISHED
            ? 'Đã xuất bản bài viết.'
            : 'Đã chuyển bài viết về bản nháp.');
    }
}
