"""
Sinh bộ FAVICON / PWA icon từ logo ứng dụng (app-logo.png — xanh ngọc #1D906F).

Cũ: pwa/icon-192.svg & icon-512.svg là logo "scan" màu navy cũ → tab trình
duyệt hiện icon cũ. Nay thay bằng logo teal mới.

Logo gốc màu teal → bản favicon dùng BẢN TRẮNG đặt trên nền teal gradient
(đọc dễ, nét, giống icon app của iOS/Android).

Xuất:
  - backend/public/favicon.svg
  - backend/public/favicon.ico        (16/32/48)
  - backend/public/apple-touch-icon.png (180)
  - backend/public/pwa/icon-192.{png,svg}
  - backend/public/pwa/icon-512.{png,svg}
  - backend/public/pwa/icon-maskable.{png,svg}
"""
from PIL import Image, ImageDraw
import base64
import io
import os

OUT = "backend/public"
PWA = os.path.join(OUT, "pwa")

TEAL = (29, 144, 111)       # #1D906F — xanh ngọc thương hiệu
TEAL_DARK = (18, 104, 78)
TEAL_LIGHT = (52, 190, 148)

os.makedirs(PWA, exist_ok=True)

src = Image.open(os.path.join(OUT, "images", "app-logo.png")).convert("RGBA")

# --- Bản trắng: giữ alpha, đổi màu RGB thành trắng ---
white = Image.new("RGBA", src.size, (255, 255, 255, 0))
white.putalpha(src.getchannel("A"))
logo = white


def rounded_teal(size: int, logo_ratio: float = 0.68, radius_ratio: float = 0.22,
                 full_bg: bool = False) -> Image.Image:
    """Logo trắng canh giữa trên nền teal gradient bo góc."""
    canvas = Image.new("RGBA", (size, size), (0, 0, 0, 0))

    grad = Image.new("RGBA", (size, size))
    d = ImageDraw.Draw(grad)
    for i in range(size):
        t = i / max(1, size - 1)
        col = tuple(int(TEAL_LIGHT[k] * (1 - t) + TEAL_DARK[k] * t) for k in range(3))
        d.line([(0, i), (size, i)], fill=col + (255,))
    canvas.alpha_composite(grad)

    if not full_bg:
        mask = Image.new("L", (size, size), 0)
        ImageDraw.Draw(mask).rounded_rectangle(
            [0, 0, size - 1, size - 1], radius=int(size * radius_ratio), fill=255
        )
        canvas.putalpha(mask)

    scale = (size * logo_ratio) / max(logo.size)
    lg = logo.resize((max(1, int(logo.width * scale)), max(1, int(logo.height * scale))),
                     Image.LANCZOS)
    canvas.alpha_composite(lg, ((size - lg.width) // 2, (size - lg.height) // 2))

    return canvas


# --- PNG ---
rounded_teal(192).save(os.path.join(PWA, "icon-192.png"))
rounded_teal(512).save(os.path.join(PWA, "icon-512.png"))
rounded_teal(512, logo_ratio=0.48, full_bg=True).save(os.path.join(PWA, "icon-maskable.png"))
rounded_teal(180, logo_ratio=0.70, full_bg=True).save(os.path.join(OUT, "apple-touch-icon.png"))
rounded_teal(64, logo_ratio=0.74).save(os.path.join(OUT, "favicon.ico"),
                                       sizes=[(16, 16), (32, 32), (48, 48)])


# --- SVG (nhúng PNG logo nhỏ gọn để file không bị phình) ---
def svg_with_logo(size: int, logo_ratio: float = 0.68, radius_ratio: float = 0.22,
                  full_bg: bool = False) -> str:
    inner = int(size * logo_ratio)
    scale = inner / max(logo.size)
    w = max(1, int(logo.width * scale))
    h = max(1, int(logo.height * scale))
    x = (size - w) // 2
    y = (size - h) // 2

    # Nhúng bản logo nhỏ (tối đa 256px) — SVG vẫn nhẹ.
    # PHẢI encode thành FILE PNG bytes (BytesIO), không dùng tobytes() thô —
    # nếu không trình duyệt sẽ không decode được → icon vỡ.
    lg = logo.resize((w, h), Image.LANCZOS)
    buf = io.BytesIO()
    lg.save(buf, format="PNG", optimize=True)
    b64 = base64.b64encode(buf.getvalue()).decode()

    grad = (
        '<defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1">'
        f'<stop offset="0%" stop-color="#{TEAL_LIGHT[0]:02X}{TEAL_LIGHT[1]:02X}{TEAL_LIGHT[2]:02X}"/>'
        f'<stop offset="100%" stop-color="#{TEAL_DARK[0]:02X}{TEAL_DARK[1]:02X}{TEAL_DARK[2]:02X}"/>'
        '</linearGradient></defs>'
    )

    if full_bg:
        bg = f'<rect width="{size}" height="{size}" fill="url(#g)"/>'
    else:
        r = int(size * radius_ratio)
        bg = f'<rect width="{size}" height="{size}" rx="{r}" fill="url(#g)"/>'

    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '
        f'viewBox="0 0 {size} {size}" width="{size}" height="{size}" role="img" '
        f'aria-label="Smart Attendance">{grad}{bg}'
        f'<image x="{x}" y="{y}" width="{w}" height="{h}" '
        f'xlink:href="data:image/png;base64,{b64}"/></svg>'
    )


with open(os.path.join(PWA, "icon-192.svg"), "w", encoding="utf-8") as f:
    f.write(svg_with_logo(192))

with open(os.path.join(PWA, "icon-512.svg"), "w", encoding="utf-8") as f:
    f.write(svg_with_logo(512))

with open(os.path.join(PWA, "icon-maskable.svg"), "w", encoding="utf-8") as f:
    f.write(svg_with_logo(512, logo_ratio=0.48, full_bg=True))

with open(os.path.join(OUT, "favicon.svg"), "w", encoding="utf-8") as f:
    f.write(svg_with_logo(64, logo_ratio=0.74))

print("Đã sinh favicon:")
for p in ["favicon.svg", "favicon.ico", "apple-touch-icon.png",
          "pwa/icon-192.png", "pwa/icon-192.svg", "pwa/icon-512.png",
          "pwa/icon-512.svg", "pwa/icon-maskable.png", "pwa/icon-maskable.svg"]:
    fp = os.path.join(OUT, p)
    print(f"  {p:28s} {os.path.getsize(fp):>8d} bytes")
