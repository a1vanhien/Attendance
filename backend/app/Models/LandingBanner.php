<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Banner (ảnh) trên trang chủ công khai.
 *
 * Ảnh lưu trên disk `public` (`storage/app/public/landing/...`) vì trang chủ
 * là trang CÔNG KHAI — browser phải tải được ảnh trực tiếp, không qua
 * controller có kiểm tra quyền.
 *
 * @property int $id
 * @property string|null $title
 * @property string|null $subtitle
 * @property string|null $link_url
 * @property string|null $image_path
 * @property string|null $fallback_image
 * @property int $sort_order
 * @property bool $is_active
 */
class LandingBanner extends BaseModel
{
    use HasFactory;
    use SoftDeletes;

    /**
     * Thư mục lưu ảnh banner trên disk `public`.
     */
    public const IMAGE_DIRECTORY = 'landing/banners';

    /**
     * Kích thước tối đa của ảnh banner (5 MB).
     */
    public const MAX_KB = 5120;

    /**
     * Kích thước tối đa của video banner (25 MB).
     */
    public const MAX_VIDEO_KB = 25600;

    /**
     * Loại media của banner.
     *
     * - `image`   : ảnh tĩnh (JPG / PNG / WEBP tĩnh).
     * - `animated`: ảnh động (GIF / WEBP động).
     * - `video`   : video (MP4 / WEBM) — tự phát, không tiếng, lặp lại.
     */
    public const MEDIA_IMAGE = 'image';

    public const MEDIA_ANIMATED = 'animated';

    public const MEDIA_VIDEO = 'video';

    protected $fillable = [
        'title',
        'subtitle',
        'link_url',
        'image_path',
        'media_type',
        'fallback_image',
        'sort_order',
        'is_active',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'media_type' => 'string',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Banner đang bật, sắp xếp theo thứ tự.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Loại media của banner (có kiểm tra giá trị hợp lệ).
     */
    public function mediaType(): string
    {
        $type = is_string($this->media_type) ? $this->media_type : self::MEDIA_IMAGE;

        return in_array($type, [self::MEDIA_IMAGE, self::MEDIA_ANIMATED, self::MEDIA_VIDEO], true)
            ? $type
            : self::MEDIA_IMAGE;
    }

    /**
     * Banner này có phải video không (để view chọn đúng thẻ render).
     */
    public function isVideo(): bool
    {
        return $this->mediaType() === self::MEDIA_VIDEO;
    }

    /**
     * Banner này có phải ảnh động không.
     */
    public function isAnimated(): bool
    {
        return $this->mediaType() === self::MEDIA_ANIMATED;
    }

    /**
     * URL hiển thị của ảnh banner.
     *
     * Ưu tiên ảnh đã upload; nếu không có thì dùng ảnh dự phòng; cuối cùng
     * là asset tĩnh đi kèm để trang không bị "vỡ" khi admin chưa upload ảnh.
     */
    public function imageUrl(): string
    {
        if (is_string($this->image_path) && $this->image_path !== '') {
            return asset('storage/'.ltrim($this->image_path, '/'));
        }

        if (is_string($this->fallback_image) && $this->fallback_image !== '') {
            return $this->fallback_image;
        }

        return asset('images/landing-banner-fallback.svg');
    }

    /**
     * Link khi bấm vào banner (null = không bấm được).
     */
    public function link(): ?string
    {
        $url = $this->link_url;

        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        return trim($url);
    }
}
