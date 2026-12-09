"""CPU-only face detection that prefers real photographic faces over cartoons."""

from __future__ import annotations

import io
import logging
import os
from pathlib import Path
from typing import Annotated, Iterator

import cv2
import numpy as np
from fastapi import FastAPI, File, HTTPException, UploadFile
from PIL import Image, ImageOps
from pydantic import BaseModel

logger = logging.getLogger("face-detector")

MAX_EDGE = 640
# YuNet alone already rejects most cartoons; keep threshold moderate for selfies/posters.
YUNET_SCORE_THRESHOLD = float(os.environ.get("FACE_DETECTOR_SCORE_THRESHOLD", "0.60"))
YUNET_NMS_THRESHOLD = 0.3
# How many cartoon signals must fire before we reject a YuNet hit (2 = strict-ish).
CARTOON_REJECT_VOTES = int(os.environ.get("FACE_DETECTOR_CARTOON_VOTES", "2"))
MODEL_PATH = Path(os.environ.get(
    "FACE_DETECTOR_YUNET_MODEL",
    str(Path(__file__).resolve().parent.parent / "models" / "face_detection_yunet_2023mar.onnx"),
))

app = FastAPI(title="Nahsenas Face Detector", version="1.1.2")

_yunet: cv2.FaceDetectorYN | None = None


class HealthResponse(BaseModel):
    ok: bool = True
    model_loaded: bool = False


class DetectResponse(BaseModel):
    face_detected: bool
    face_count: int


def _load_yunet() -> cv2.FaceDetectorYN:
    global _yunet
    if _yunet is not None:
        return _yunet
    if not MODEL_PATH.is_file():
        raise RuntimeError(f"YuNet model missing at {MODEL_PATH}")
    _yunet = cv2.FaceDetectorYN.create(
        str(MODEL_PATH),
        "",
        (320, 320),
        YUNET_SCORE_THRESHOLD,
        YUNET_NMS_THRESHOLD,
        5000,
    )
    logger.info(
        "yunet_loaded path=%s score_threshold=%.2f cartoon_votes=%s",
        MODEL_PATH,
        YUNET_SCORE_THRESHOLD,
        CARTOON_REJECT_VOTES,
    )
    return _yunet


def _decode_image(data: bytes) -> np.ndarray:
    """Decode image bytes and apply EXIF orientation when present (common on phone selfies)."""
    try:
        with Image.open(io.BytesIO(data)) as pil:
            pil = ImageOps.exif_transpose(pil)
            rgb = pil.convert("RGB")
            return cv2.cvtColor(np.asarray(rgb), cv2.COLOR_RGB2BGR)
    except Exception:
        arr = np.frombuffer(data, dtype=np.uint8)
        image = cv2.imdecode(arr, cv2.IMREAD_COLOR)
        if image is None:
            raise HTTPException(status_code=400, detail="invalid_image") from None
        return image


def _downscale(image: np.ndarray, max_edge: int = MAX_EDGE) -> np.ndarray:
    height, width = image.shape[:2]
    longest = max(height, width)
    if longest <= max_edge:
        return image
    scale = max_edge / float(longest)
    new_size = (max(1, int(width * scale)), max(1, int(height * scale)))
    return cv2.resize(image, new_size, interpolation=cv2.INTER_AREA)


def _orientation_variants(image: np.ndarray) -> Iterator[np.ndarray]:
    """
    YuNet is weak on large in-plane rotations (e.g. lying-down selfies).
    Try upright + 90/180/270; stop early once a face is found upstream.
    """
    yield image
    yield cv2.rotate(image, cv2.ROTATE_90_CLOCKWISE)
    yield cv2.rotate(image, cv2.ROTATE_90_COUNTERCLOCKWISE)
    yield cv2.rotate(image, cv2.ROTATE_180)


def _clip_box(x: int, y: int, w: int, h: int, width: int, height: int) -> tuple[int, int, int, int] | None:
    # Slight pad — helps skin/texture metrics on tight YuNet boxes.
    pad_x = int(w * 0.08)
    pad_y = int(h * 0.08)
    x1 = max(0, x - pad_x)
    y1 = max(0, y - pad_y)
    x2 = min(width, x + w + pad_x)
    y2 = min(height, y + h + pad_y)
    if x2 - x1 < 24 or y2 - y1 < 24:
        return None
    return x1, y1, x2 - x1, y2 - y1


def _looks_photographic(face_bgr: np.ndarray) -> bool:
    """
    Soft cartoon veto on top of YuNet.

    A single weak signal is not enough (real cinematic posters can look flat /
    low-unique after quantization). Reject only when several cartoon cues agree —
    e.g. Zootopia / Pixar / hard cel-shade anime.
    """
    if face_bgr.size == 0:
        return False

    face = cv2.resize(face_bgr, (96, 96), interpolation=cv2.INTER_AREA)

    gray = cv2.cvtColor(face, cv2.COLOR_BGR2GRAY)
    lap_var = float(cv2.Laplacian(gray, cv2.CV_64F).var())

    # Coarse palette size (//48). Photos usually keep more bins than cel animation.
    quantized = (face // 48) * 48
    unique_ratio = len(np.unique(quantized.reshape(-1, 3), axis=0)) / float(face.shape[0] * face.shape[1])

    ycrcb = cv2.cvtColor(face, cv2.COLOR_BGR2YCrCb)
    cr = ycrcb[:, :, 1]
    cb = ycrcb[:, :, 2]
    # Broad skin-ish band (includes cooler cinematic grading + pink filters).
    skin = (cr >= 120) & (cr <= 185) & (cb >= 65) & (cb <= 140)
    skin_ratio = float(np.mean(skin))

    hsv = cv2.cvtColor(face, cv2.COLOR_BGR2HSV)
    sat = hsv[:, :, 1].astype(np.float32)
    sat_mean = float(np.mean(sat))
    sat_std = float(np.std(sat))

    votes = 0
    # Very flat fills (true cartoons); real faces almost never go this low.
    if lap_var < 12.0:
        votes += 1
    # Extremely posterized palette.
    if unique_ratio < 0.0025:
        votes += 1
    # Little/no human skin-like chroma (fox/rabbit/neon characters).
    if skin_ratio < 0.04:
        votes += 1
    # Neon cel: high saturation, almost no variation.
    if sat_mean > 155 and sat_std < 22:
        votes += 1

    return votes < CARTOON_REJECT_VOTES


def _detect_on_oriented_image(image_bgr: np.ndarray) -> int:
    detector = _load_yunet()
    height, width = image_bgr.shape[:2]
    detector.setInputSize((width, height))
    _retval, faces = detector.detect(image_bgr)

    if faces is None or len(faces) == 0:
        return 0

    real = 0
    for row in faces:
        x, y, w, h = int(row[0]), int(row[1]), int(row[2]), int(row[3])
        score = float(row[-1])
        if score < YUNET_SCORE_THRESHOLD:
            continue
        box = _clip_box(x, y, w, h, width, height)
        if box is None:
            continue
        x1, y1, bw, bh = box
        crop = image_bgr[y1 : y1 + bh, x1 : x1 + bw]
        if _looks_photographic(crop):
            real += 1

    return real


def detect_real_faces(image_bgr: np.ndarray) -> int:
    """Count real faces; try rotated copies when the subject is not upright."""
    best = 0
    for oriented in _orientation_variants(image_bgr):
        count = _detect_on_oriented_image(oriented)
        if count > best:
            best = count
        if best > 0:
            return best
    return best


@app.on_event("startup")
def _startup() -> None:
    try:
        _load_yunet()
    except Exception:
        logger.exception("failed to load YuNet at startup")


@app.get("/health", response_model=HealthResponse)
def health() -> HealthResponse:
    loaded = False
    try:
        _load_yunet()
        loaded = True
    except Exception:
        loaded = False
    return HealthResponse(ok=loaded, model_loaded=loaded)


@app.post("/v1/detect", response_model=DetectResponse)
async def detect(
    file: Annotated[UploadFile, File(description="Image bytes (jpeg/png/webp)")],
) -> DetectResponse:
    data = await file.read()
    if not data:
        raise HTTPException(status_code=400, detail="empty_file")

    try:
        image = _decode_image(data)
        image = _downscale(image)
        count = detect_real_faces(image)
    except HTTPException:
        raise
    except Exception:
        logger.exception("face detection failed")
        raise HTTPException(status_code=500, detail="detection_failed") from None

    return DetectResponse(face_detected=count > 0, face_count=count)
