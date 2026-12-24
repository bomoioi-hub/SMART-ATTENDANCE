"""Landmark wajah, kedipan, dan arah kepala memakai MediaPipe Face Landmarker (Apache-2.0)."""
from __future__ import annotations

import math
import threading
from dataclasses import dataclass

import mediapipe as mp
import numpy as np
from mediapipe.tasks.python import BaseOptions, vision

from app.config import settings


@dataclass
class HeadState:
    yaw: float  # derajat; positif = pegawai menoleh ke KIRI-nya sendiri
    pitch: float
    blink: float  # 0 = mata terbuka, 1 = tertutup
    points: np.ndarray  # 478 x 2, piksel


class LandmarkEngine:
    def __init__(self) -> None:
        # Dibaca sebagai buffer: path non-ASCII di Windows tidak didukung oleh pembaca berkas MediaPipe.
        buffer = (settings.models_dir / "face_landmarker.task").read_bytes()
        self._task = vision.FaceLandmarker.create_from_options(
            vision.FaceLandmarkerOptions(
                base_options=BaseOptions(model_asset_buffer=buffer),
                running_mode=vision.RunningMode.IMAGE,
                num_faces=1,
                output_face_blendshapes=True,
                output_facial_transformation_matrixes=True,
            )
        )
        self._lock = threading.Lock()

    def analyze(self, image_bgr: np.ndarray) -> HeadState | None:
        rgb = np.ascontiguousarray(image_bgr[:, :, ::-1])
        with self._lock:
            result = self._task.detect(mp.Image(image_format=mp.ImageFormat.SRGB, data=rgb))
        if not result.face_landmarks:
            return None
        h, w = image_bgr.shape[:2]
        points = np.array([(p.x * w, p.y * h) for p in result.face_landmarks[0]], dtype=np.float32)
        shapes = {c.category_name: c.score for c in result.face_blendshapes[0]}
        m = result.facial_transformation_matrixes[0]
        yaw = math.degrees(math.atan2(m[0][2], m[2][2]))
        pitch = math.degrees(math.asin(max(-1.0, min(1.0, -m[1][2]))))
        return HeadState(yaw=yaw, pitch=pitch, blink=(shapes.get("eyeBlinkLeft", 0) + shapes.get("eyeBlinkRight", 0)) / 2, points=points)
