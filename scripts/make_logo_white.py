"""
Sinh bản logo TRẮNG (giữ alpha) từ app-logo.png.

Dùng cho các vùng nền đậm / nền teal gradient: logo ứng dụng ở góc trên
bên trái, favicon, apple-touch-icon...
"""
from PIL import Image
import os

OUT = "backend/public/images"
src = Image.open(os.path.join(OUT, "app-logo.png")).convert("RGBA")

white = Image.new("RGBA", src.size, (255, 255, 255, 0))
white.putalpha(src.getchannel("A"))

for size in (32, 64, 128, 256, 512):
    scale = (size * 0.92) / max(white.size)
    c = white.resize(
        (max(1, int(white.width * scale)), max(1, int(white.height * scale))),
        Image.LANCZOS,
    )
    canvas = Image.new("RGBA", (size, size), (0, 0, 0, 0))
    canvas.paste(c, ((size - c.width) // 2, (size - c.height) // 2), c)
    canvas.save(os.path.join(OUT, f"app-logo-white-{size}.png"))

print("Đã sinh logo trắng:")
for s in (32, 64, 128, 256, 512):
    p = os.path.join(OUT, f"app-logo-white-{s}.png")
    print(f"  app-logo-white-{s}.png  {os.path.getsize(p)} bytes")
