"""Titik masuk AI service: python main.py"""
import os

import uvicorn

from app.api import app
from app.config import settings

if __name__ == "__main__":
    # PID dipakai scripts/windows/stop-ai.bat agar hanya proses ini yang dihentikan.
    pid_file = settings.storage_dir / "ai-service.pid"
    settings.storage_dir.mkdir(parents=True, exist_ok=True)
    pid_file.write_text(str(os.getpid()))
    try:
        # Satu worker: status sesi verifikasi berada di memori proses.
        uvicorn.run(app, host=settings.host, port=settings.port, workers=1, access_log=False)
    finally:
        pid_file.unlink(missing_ok=True)
