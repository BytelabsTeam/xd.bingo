# Face detector (YuNet + photographic heuristics)

Internal CPU-only HTTP service for profile photo face gating.

Uses OpenCV **YuNet** (trained on real faces) plus light heuristics so cartoon /
Pixar / Zootopia-style faces are rejected while live-action / phone selfies pass.
Also applies EXIF orientation and retries 90°/180°/270° rotations for lying-down selfies.

## Endpoints

- `GET /health` → `{ "ok": true, "model_loaded": true }`
- `POST /v1/detect` — multipart field `file` → `{ "face_detected": bool, "face_count": int }`

## Local curl (Compose publishes `8081` in local override)

```bash
curl -s http://127.0.0.1:8081/health
curl -s -F file=@photo.jpg http://127.0.0.1:8081/v1/detect
```

From Laravel containers use `FACE_DETECTOR_URL=http://face-detector:8081`.

## Tunables

| Env | Default | Notes |
|-----|---------|--------|
| `FACE_DETECTOR_WORKERS` | `2` | Gunicorn workers |
| `FACE_DETECTOR_SCORE_THRESHOLD` | `0.60` | YuNet min score |
| `FACE_DETECTOR_CARTOON_VOTES` | `2` | Cartoon cues needed to reject a YuNet hit |
| `FACE_DETECTOR_YUNET_MODEL` | `/app/models/face_detection_yunet_2023mar.onnx` | Model path |

Scale replicas with `docker compose up --scale face-detector=N`.

Rebuild after detector changes: `docker compose build face-detector && docker compose up -d face-detector`.
