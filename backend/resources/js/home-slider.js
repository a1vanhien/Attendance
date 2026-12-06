/**
 * SLIDE BANNER trang chủ công khai.
 *
 * Chỉ chạy khi có phần tử `#sap-home-slider` (tức là admin đã cấu hình
 * ít nhất một banner). Tự chuyển ảnh, có nút mũi tên + chấm điều hướng,
 * dừng khi rê chuột vào hoặc khi tab bị ẩn.
 */
export function initHomeSlider() {
    const slider = document.getElementById('sap-home-slider');

    if (!slider) {
        return;
    }

    const track = document.getElementById('sap-home-track');
    const slides = track ? Array.from(track.children) : [];

    if (slides.length < 2) {
        return;
    }

    const prevBtn = slider.querySelector('[data-slider-prev]');
    const nextBtn = slider.querySelector('[data-slider-next]');
    const dots = Array.from(slider.querySelectorAll('[data-slider-dot]'));

    const interval = 6000;
    let index = 0;
    let timer = null;

    function render() {
        track.style.transform = `translateX(-${index * 100}%)`;

        dots.forEach((dot, i) => {
            dot.classList.toggle('is-active', i === index);
        });
    }

    function goTo(target) {
        index = (target + slides.length) % slides.length;
        render();
    }

    function start() {
        stop();
        timer = window.setInterval(() => goTo(index + 1), interval);
    }

    function stop() {
        if (timer !== null) {
            window.clearInterval(timer);
            timer = null;
        }
    }

    if (prevBtn) {
        prevBtn.addEventListener('click', () => {
            goTo(index - 1);
            start();
        });
    }

    if (nextBtn) {
        nextBtn.addEventListener('click', () => {
            goTo(index + 1);
            start();
        });
    }

    dots.forEach((dot, i) => {
        dot.addEventListener('click', () => {
            goTo(i);
            start();
        });
    });

    // Dừng tự chuyển khi rê chuột vào banner.
    slider.addEventListener('mouseenter', stop);
    slider.addEventListener('mouseleave', start);

    // Dừng khi người dùng chuyển tab.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stop();
        } else {
            start();
        }
    });

    // Hỗ trợ vuốt ngang trên mobile.
    let touchStartX = null;

    track.addEventListener('touchstart', (event) => {
        touchStartX = event.touches[0].clientX;
    }, { passive: true });

    track.addEventListener('touchend', (event) => {
        if (touchStartX === null) {
            return;
        }

        const delta = event.changedTouches[0].clientX - touchStartX;

        if (Math.abs(delta) > 45) {
            goTo(index + (delta < 0 ? 1 : -1));
            start();
        }

        touchStartX = null;
    }, { passive: true });

    // Dừng khi rê chuột vào phần tử khác trong trang.
    document.addEventListener('mouseover', (event) => {
        if (!slider.contains(event.target)) {
            stop();
        } else {
            start();
        }
    });

    render();
    start();
}
