/**
 * HIỆU ỨNG CHUYỂN TRANG (page transition).
 *
 * Mục tiêu: khi người dùng bấm link nội bộ, nội dung cũ mờ dần + trượt
 * nhẹ lên, trang mới hiện dần. Trải nghiệm "mượt" như app di động.
 *
 * Cách hoạt động:
 *   1. `view-transition` API nếu trình duyệt hỗ trợ (Chrome/Edge) → dùng
 *      CSS `::view-transition-old/new` để có hiệu ứng cross-fade mượt.
 *   2. Fallback cho trình duyệt khác (Firefox/Safari cũ): nội dung mờ dần
 *      + trượt lên rồi mới chuyển trang.
 *
 * Ghi chú:
 *   - Bỏ qua link tải file, `target="_blank"`, modifier keys, hash-only.
 *   - Tôn trọng `prefers-reduced-motion` (người dùng giảm chuyển động).
 *   - Form submit không bị chặn.
 */

/** Lớp CSS áp lên <body> khi đang rời trang. */
const TRANSITION_CLASS = 'sap-page-leaving';

/** Thời gian animation thoát (ms) — phải khớp với SCSS. */
const EXIT_DURATION = 180;

/**
 * Bộ đệm các trang đã xem → bấm lại trang cũ thì nội dung hiện tức thì.
 * Chỉ giữ tối đa 5 trang để không phình bộ nhớ.
 */
const CACHE_LIMIT = 5;

const pageCache = new Map();

const supportsViewTransition = typeof document.startViewTransition === 'function';

const prefersReducedMotion = () =>
    window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;

/**
 * Bật/tắt lớp "đang rời trang" trên <body> để CSS chạy animation.
 */
function markLeaving(on) {
    document.body.classList.toggle(TRANSITION_CLASS, on);
}

/**
 * Nội dung chính của trang (nội dung sẽ được animate).
 */
function getMainElement() {
    return (
        document.querySelector('.sap-content')
        ?? document.querySelector('.sap-landing main')
        ?? document.querySelector('.sap-auth-card')
        ?? document.querySelector('main')
    );
}

/**
 * Cache nội dung hiện tại.
 */
function cacheCurrentPage() {
    const key = window.location.href.split('#')[0];

    if (!key || pageCache.has(key)) {
        return;
    }

    const main = getMainElement();
    const html = main ? main.innerHTML : '';

    if (!html) {
        return;
    }

    pageCache.set(key, html);

    while (pageCache.size > CACHE_LIMIT) {
        const oldest = pageCache.keys().next().value;
        pageCache.delete(oldest);
    }
}

/**
 * Bấm link nội bộ → chuyển trang có hiệu ứng.
 */
function bindLinks() {
    document.addEventListener('click', (event) => {
        // Giữ Ctrl/Shift/Alt/Meta → mở tab mới, không chuyển trang.
        if (event.ctrlKey || event.shiftKey || event.altKey || event.metaKey) {
            return;
        }

        const link = event.target.closest('a[href]');

        if (!link) {
            return;
        }

        // Mở tab/cửa sổ mới, tải file, hoặc javascript: → để mặc định.
        if (
            (link.target && link.target !== '_self')
            || link.hasAttribute('download')
            || (link.getAttribute('href') || '').startsWith('javascript:')
        ) {
            return;
        }

        let url;

        try {
            url = new URL(link.href, window.location.href);
        } catch (error) {
            return;
        }

        // Ra ngoài site → để trình duyệt xử lý.
        if (url.origin !== window.location.origin) {
            return;
        }

        // Chỉ đổi hash trong cùng trang → không cần chuyển trang.
        if (
            url.pathname === window.location.pathname
            && url.search === window.location.search
            && url.hash
        ) {
            return;
        }

        // Cùng đường dẫn + query → không cần animation.
        if (url.pathname === window.location.pathname && url.search === window.location.search) {
            return;
        }

        // Tôn trọng thiết lập giảm chuyển động.
        if (prefersReducedMotion()) {
            return;
        }

        event.preventDefault();

        cacheCurrentPage();

        const target = url.href;

        if (supportsViewTransition) {
            document.startViewTransition(() => {
                window.location.href = target;
            });

            return;
        }

        // Fallback: mờ nội dung rồi mới chuyển trang.
        markLeaving(true);

        window.setTimeout(() => {
            window.location.href = target;
        }, EXIT_DURATION);
    });
}

/**
 * Hiệu ứng khi trang mới vừa tải xong (nội dung mờ dần + trượt lên).
 */
function playEnterAnimation() {
    if (prefersReducedMotion() || supportsViewTransition) {
        return;
    }

    const main = getMainElement();

    if (!main) {
        return;
    }

    main.classList.add('sap-page-enter');

    window.setTimeout(() => {
        main.classList.remove('sap-page-enter');
    }, 420);
}

/**
 * Khởi tạo hiệu ứng chuyển trang.
 */
function initPageTransition() {
    if (document.documentElement.dataset.sapPageTransition === 'on') {
        return;
    }

    document.documentElement.dataset.sapPageTransition = 'on';

    bindLinks();
    playEnterAnimation();

    // Quay lại bằng nút Back (khôi phục từ bfcache) → gỡ lớp "đang rời trang".
    window.addEventListener('pageshow', () => {
        markLeaving(false);
        playEnterAnimation();
    });
}

export { initPageTransition };
