import numpy as np
from PIL import Image, ImageOps, ImageFilter
from rapidocr_onnxruntime import RapidOCR

src = r"C:\Users\admin\AppData\Roaming\Cursor\User\workspaceStorage\ba3be6cdde748f4400a947cd227d7051\images\image-c2ca165b-4f1c-40bc-bbc9-8a1991780199.png"
img = Image.open(src).convert("L")
engine = RapidOCR()

# right half of the middle-lower zone, binary threshold
for name, x0, y0, x1, y1 in [("R1",400,380,600,693),("R2",580,380,780,693),("R3",740,380,900,693)]:
    crop = img.crop((x0,y0,x1,y1)).resize(((x1-x0)*6,(y1-y0)*6), Image.LANCZOS)
    arr = np.array(crop)
    # adaptive-ish binarize
    bw = np.where(arr > 160, 255, 0).astype(np.uint8)
    for label, a in (("bin", bw), ("raw", arr)):
        res, _ = engine(a)
        if res:
            items = []
            for it in res:
                box, text = it[0], it[1]
                xs=[p[0] for p in box]; ys=[p[1] for p in box]
                items.append((min(ys)/6+y0, min(xs)/6+x0, text))
            items.sort()
            print("=== %s/%s ===" % (name, label))
            seen=set()
            for yy,xx,t in items:
                k=t.strip().lower()
                if k in seen: continue
                seen.add(k)
                print("   y=%4d x=%4d | %s" % (int(yy),int(xx),t))
