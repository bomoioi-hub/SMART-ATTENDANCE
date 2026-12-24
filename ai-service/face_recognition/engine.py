"""Deteksi wajah (YuNet, MIT) dan embedding wajah (SFace, Apache-2.0) melalui OpenCV.

SFace dipakai sebagai pengganti bobot ArcFace dari InsightFace karena bobot tersebut hanya boleh dipakai
untuk riset nonkomersial. Model lain dapat dipasang dengan mengganti kelas FaceRecognizer.
"""
from __future__ import annotations

import threading
from dataclasses import dataclass

import cv2
import numpy as np

from app.config import settings

MODEL_VERSION = "yunet-2023mar+sface-2021dec"
EMBEDDING_DIM = 128


@dataclass
class Face:
    row: np.ndarray  # keluaran mentah YuNet: x, y, w, h, 5 landmark, skor
    score: float

    @property
    def box(self) -> tuple[float, float, float, float]:
        return tuple(float(v) for v in self.row[:4])  # type: ignore[return-value]


class FaceDetector:
    def __init__(self) -> None:
        self._net = cv2.FaceDetectorYN.create(str(settings.models_dir / "face_detection_yunet_2023mar.onnx"), "", (320, 320), 0.75, 0.3, 50)
        self._lock = threading.Lock()

    def detect(self, image: np.ndarray) -> list[Face]:
        h, w = image.shape[:2]
        with self._lock:
            self._net.setInputSize((w, h))
            _, rows = self._net.detect(image)
        faces = [Face(row=r, score=float(r[14])) for r in (rows if rows is not None else [])]
        # Wajah sangat kecil di latar belakang diabaikan (< 5% lebar bingkai).
        faces = [f for f in faces if f.row[2] >= 0.05 * w]
        return sorted(faces, key=lambda f: -f.row[2] * f.row[3])


class FaceRecognizer:
    def __init__(self) -> None:
        self._net = cv2.FaceRecognizerSF.create(str(settings.models_dir / "face_recognition_sface_2021dec.onnx"), "")
        self._lock = threading.Lock()

    def embed(self, image: np.ndarray, face: Face) -> np.ndarray:
        with self._lock:
            aligned = self._net.alignCrop(image, face.row)
            vector = self._net.feature(aligned).flatten().astype(np.float32).copy()
        return vector / max(float(np.linalg.norm(vector)), 1e-9)


def cosine(a: np.ndarray, b: np.ndarray) -> float:
    return float(np.dot(a, b) / max(float(np.linalg.norm(a) * np.linalg.norm(b)), 1e-9))


def quality(image: np.ndarray, face: Face) -> dict:
    """Penilaian mutu wajah berbasis aturan: pencahayaan, kontras, ketajaman, ukuran, dan posisi."""
    ih, iw = image.shape[:2]
    x, y, w, h = face.box
    x0, y0, x1, y1 = max(0, int(x)), max(0, int(y)), min(iw, int(x + w)), min(ih, int(y + h))
    crop = image[y0:y1, x0:x1]
    if crop.size == 0:
        return {"score": 0.0, "lighting": "poor", "brightness": 0.0, "sharpness": 0.0, "size": 0.0, "centered": False}
    gray = cv2.cvtColor(crop, cv2.COLOR_BGR2GRAY)
    brightness, contrast = float(gray.mean()), float(gray.std())
    sharpness = float(cv2.Laplacian(cv2.resize(gray, (160, 160)), cv2.CV_64F).var())
    size = w / iw
    s_bright = float(np.clip(1 - abs(brightness - 125) / 95, 0, 1))
    s_contrast = float(np.clip(contrast / 35, 0, 1))
    s_sharp = float(np.clip(sharpness / 120, 0, 1))
    s_size = float(np.clip((size - 0.10) / 0.18, 0, 1))
    cx, cy = (x + w / 2) / iw, (y + h / 2) / ih
    lighting = "dark" if brightness < 55 else "bright" if brightness > 215 else "flat" if contrast < 14 else "good"
    return {
        "score": round(0.35 * s_bright + 0.15 * s_contrast + 0.25 * s_sharp + 0.25 * s_size, 4),
        "lighting": lighting,
        "brightness": round(brightness, 1),
        "sharpness": round(sharpness, 1),
        "size": round(size, 3),
        "centered": bool(abs(cx - 0.5) < 0.2 and abs(cy - 0.5) < 0.25),
    }
