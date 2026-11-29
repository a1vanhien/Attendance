<?php

namespace App\Services\Tenant;

use App\Models\Organization;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Xác định tổ chức hiện tại từ nhiều nguồn theo thứ tự ưu tiên:
 *
 *   1. Tiền tố đường dẫn  : /org/{slug}/...
 *   2. Tiêu đề HTTP      : X-Organization: {slug}
 *   3. Subdomain         : {slug}.{root_domain}
 *   4. Ngữ cảnh đã đăng nhập (session / token)
 *
 * Giá trị trả về LUÔNG được xác thực lại qua cơ sở dữ liệu — không tin
 * trực tiếp vào dữ liệu do client gửi lên.
 */
class TenantResolver
{
    public function __construct(
        protected CacheRepository $cache,
    ) {}

    /**
     * Cố gắng xác định tổ chức từ request hiện tại.
     */
    public function resolveFromRequest(Request $request): ?Organization
    {
        foreach ($this->candidateSlugs($request) as $slug) {
            if ($slug === null) {
                continue;
            }

            $organization = $this->findBySlug($slug);

            if ($organization !== null) {
                return $organization;
            }
        }

        return null;
    }

    /**
     * Tìm tổ chức theo slug (có cache Redis).
     */
    public function findBySlug(string $slug): ?Organization
    {
        $slug = trim(mb_strtolower($slug));

        if ($slug === '') {
            return null;
        }

        $cacheKey = 'tenant:slug:'.$slug;

        $cached = $this->cache->get($cacheKey);

        if (is_array($cached)) {
            return Organization::withoutGlobalScopes()->find($cached['id']);
        }

        $organization = Organization::withoutGlobalScopes()
            ->where('slug', $slug)
            ->first();

        if ($organization === null) {
            return null;
        }

        $this->cache->put(
            $cacheKey,
            ['id' => $organization->getKey(), 'slug' => $organization->slug],
            config('tenant.cache_ttl')
        );

        return $organization;
    }

    /**
     * Tìm tổ chức theo khoá (dùng khi đã biết id từ token đã đăng nhập).
     */
    public function findById(int $id): ?Organization
    {
        $cacheKey = 'tenant:id:'.$id;

        $cached = $this->cache->get($cacheKey);

        if (is_array($cached)) {
            return Organization::withoutGlobalScopes()->find($cached['id']);
        }

        $organization = Organization::withoutGlobalScopes()->find($id);

        if ($organization !== null) {
            $this->cache->put(
                $cacheKey,
                ['id' => $organization->getKey(), 'slug' => $organization->slug],
                config('tenant.cache_ttl')
            );
        }

        return $organization;
    }

    /**
     * Xóa cache khi thông tin tổ chức thay đổi.
     */
    public function flush(?Organization $organization = null): void
    {
        if ($organization !== null) {
            $this->cache->forget('tenant:slug:'.$organization->slug);
            $this->cache->forget('tenant:id:'.$organization->getKey());
        }
    }

    /**
     * Các slug ứng viên theo thứ tự ưu tiên.
     *
     * @return array<int, string|null>
     */
    protected function candidateSlugs(Request $request): array
    {
        $order = config('tenant.resolver_order', ['path', 'header', 'subdomain', 'session']);
        $candidates = [];

        foreach ($order as $source) {
            $candidates[] = match ($source) {
                'path' => $this->slugFromPath($request),
                'header' => $request->header(config('tenant.header')),
                'subdomain' => $this->slugFromSubdomain($request),
                'session' => $this->slugFromSession($request),
                default => null,
            };
        }

        return array_values(array_filter($candidates, fn ($slug) => is_string($slug) && $slug !== ''));
    }

    /**
     * Lấy slug từ session.
     *
     * Slug được lưu kèm id người dùng (`organization_slug:{user_id}`) để tránh
     * rò tenant: khi một phiên đăng nhập chuyển sang tài khoản khác (đăng xuất
     * rồi đăng nhập lại, hoặc nhiều tài khoản dùng chung session), tenant của
     * tài khoản trước không được dùng để xác định tenant của tài khoản mới.
     */
    protected function slugFromSession(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }

        $user = $request->user();

        if ($user === null) {
            return null;
        }

        $slug = $request->session()->get('organization_slug:'.$user->getAuthIdentifier());

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    /**
     * Lấy slug từ đường dẫn /org/{slug}/...
     */
    protected function slugFromPath(Request $request): ?string
    {
        $prefix = trim((string) config('tenant.path_prefix', 'org'), '/');

        if ($prefix === '') {
            return null;
        }

        $segments = $request->path() === '/' ? [] : explode('/', $request->path());

        if (($segments[0] ?? null) !== $prefix) {
            return null;
        }

        $slug = $segments[1] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    /**
     * Lấy slug từ subdomain.
     */
    protected function slugFromSubdomain(Request $request): ?string
    {
        if (! config('tenant.use_subdomain')) {
            return null;
        }

        $host = $request->getHost();
        $root = trim((string) config('tenant.root_domain'), '.');

        if ($root === '' || $host === $root) {
            return null;
        }

        if (! str_ends_with($host, '.'.$root)) {
            return null;
        }

        $subdomain = substr($host, 0, -1 * (strlen($root) + 1));

        return $subdomain !== '' ? $subdomain : null;
    }
}
