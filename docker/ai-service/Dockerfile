# ---- AI Service (FastAPI + InsightFace) ----
# Luu y: insightface 0.7.3 chi phat hanh dang sdist nen can build Cython.
#
# NumPy: phai dung NumPy 2 vi `onnx` -> `ml_dtypes` duoc build voi NumPy 2
# C-API (nap tren NumPy 1 se nem SystemError). insightface 0.7.3 van dung
# `np.int` o `FaceAnalysis.draw_on()` va khoi demo `__main__` cua scrfd.py —
# KHONG nam tren duong chay that cua he thong. app/np_compat.py khoi phuc
# cac alias da bi NumPy 2 xoa (duoc import truoc khi insightface nap).
FROM python:3.11-slim-bookworm

ENV PYTHONUNBUFFERED=1 \
    PYTHONDONTWRITEBYTECODE=1 \
    PIP_NO_CACHE_DIR=1 \
    DEBIAN_FRONTEND=noninteractive

# build-essential: build insightface tu sdist
# cython3: insightface can Cython de build extension
# libgl1/libglib2.0-0: runtime cho opencv-python-headless
# libgomp1: ONNX Runtime can libgomp
RUN apt-get update && apt-get install -y --no-install-recommends \
        build-essential \
        cython3 \
        git \
        curl \
        libgl1 \
        libglib2.0-0 \
        libgomp1 \
        libsm6 \
        libxext6 \
        libxrender1 \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# --- Layer dependencies (cache duoc khi code khong doi) ---
COPY ai-service/requirements.txt ./requirements.txt

RUN pip install --upgrade pip setuptools wheel \
    && pip install -r requirements.txt

# --- Ma nguon ---
COPY ai-service/ ./

# Thu muc model (buffalo_l duoc mount tu host tai <MODEL_DIR>/models/<name>/)
RUN mkdir -p /app/models /app/storage \
    && useradd -m -u 1000 appuser \
    && chown -R appuser:appuser /app

USER appuser

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=10s --retries=5 --start-period=120s \
    CMD curl -fsS http://localhost:8000/health || exit 1

CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000", "--workers", "1"]
