FROM python:3.11-slim-bookworm

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    FACE_DETECTOR_WORKERS=2 \
    FACE_DETECTOR_SCORE_THRESHOLD=0.72 \
    PIP_DISABLE_PIP_VERSION_CHECK=1

WORKDIR /app

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        libglib2.0-0 \
        libgl1 \
        libgomp1 \
    && rm -rf /var/lib/apt/lists/*

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

# OpenCV Zoo YuNet — real-face detector (rejects most cartoons / Pixar / Zootopia).
RUN mkdir -p /app/models \
    && curl -fsSL -o /app/models/face_detection_yunet_2023mar.onnx \
        https://github.com/opencv/opencv_zoo/raw/main/models/face_detection_yunet/face_detection_yunet_2023mar.onnx \
    && test -s /app/models/face_detection_yunet_2023mar.onnx

COPY gunicorn.conf.py .
COPY app ./app

ENV FACE_DETECTOR_YUNET_MODEL=/app/models/face_detection_yunet_2023mar.onnx

EXPOSE 8081

CMD ["gunicorn", "-c", "gunicorn.conf.py", "app.main:app"]
