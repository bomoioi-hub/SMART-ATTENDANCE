"""Konfigurasi AI service, dibaca dari environment atau ai-service/.env."""
from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent.parent


def _load_env_file(path: Path) -> None:
    if not path.is_file():
        return
    for line in path.read_text(encoding="utf-8").splitlines():
        line = line.strip()
        if line and not line.startswith("#") and "=" in line:
            key, value = line.split("=", 1)
            os.environ.setdefault(key.strip(), value.strip().strip("'\""))


_load_env_file(BASE_DIR / ".env")


@dataclass(frozen=True)
class Settings:
    secret: str = os.getenv("AI_SERVICE_SECRET", "")
    host: str = os.getenv("AI_SERVICE_HOST", "127.0.0.1")
    port: int = int(os.getenv("AI_SERVICE_PORT", "8100"))
    models_dir: Path = BASE_DIR / "models"
    storage_dir: Path = Path(os.getenv("AI_STORAGE_DIR", str(BASE_DIR / "storage")))
    clock_skew_seconds: int = 60
    max_frames_per_batch: int = 8
    max_frame_bytes: int = 400_000
    max_frames_per_session: int = 3000
    max_sessions: int = 500


settings = Settings()
