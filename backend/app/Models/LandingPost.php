<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Bài viết (tin tức) trên trang chủ công khai.
 *
 * Nội dung bài viết hiển thị cho khách (chưa đăng nhập) → chỉ bài ở trạng
 * thái `published` mới hiện trên trang chủ.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string|null $body
 * @property string|null $cover_image
 * @property string $category
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $published_at
 * @property bool $is_featured
 * @property int $views
 */
class LandingPost extends BaseModel
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Thư mục lưu ảnh bìa trên disk `public`.
     */
    public const IMAGE_DIRECTORY = 'landing/posts';

    /**
     * Kích thước tối đa của ảnh bìa (5 MB).
     */
    public const MAX_KB = 5120;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
        'title',
        'slug',
        'excerpt',
        'body',
        'cover_image',
        'category',
        'status',
        'published_at',
        'is_featured',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
            'views' => 'integer',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Bài đã xuất bản.
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    /**
     * Bài nổi bật.
     */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /**
     * URL ảnh bìa (null = bài không có ảnh).
     */
    public function coverUrl(): ?string
    {
        if (! is_string($this->cover_image) || $this->cover_image === '') {
            return null;
        }

        return asset('storage/'.ltrim($this->cover_image, '/'));
    }

    /**
     * Danh sách phân loại dùng cho bộ lọc trên trang chủ.
     *
     * @return array<int, string>
     */
    public static function categories(): array
    {
        return [
            'tin-tuc' => 'Tin tức',
            'huong-dan' => 'Hướng dẫn',
            'giai-phap' => 'Giải pháp',
            'cap-nhat' => 'Cập nhật tính năng',
        ];
    }

    /**
     * Nhãn tiếng Việt của phân loại.
     */
    public static function categoryLabel(?string $category): string
    {
        return self::categories()[$category] ?? 'Tin tức';
    }

    /**
     * Sinh slug duy nhất từ tiêu đề.
     */
    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title);

        if ($base === '') {
            $base = 'bai-viet';
        }

        $slug = $base;
        $suffix = 1;

        while (static::withTrashed()->where('slug', $slug)->exists()) {
            if ($ignoreId !== null && static::withTrashed()->whereKey($ignoreId)->value('slug') === $slug) {
                break;
            }

            $suffix++;
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
