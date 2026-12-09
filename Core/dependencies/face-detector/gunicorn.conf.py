import os

bind = "0.0.0.0:8081"
workers = int(os.environ.get("FACE_DETECTOR_WORKERS", "2"))
worker_class = "uvicorn.workers.UvicornWorker"
timeout = 30
graceful_timeout = 15
keepalive = 5
accesslog = "-"
errorlog = "-"
loglevel = os.environ.get("FACE_DETECTOR_LOG_LEVEL", "info")
