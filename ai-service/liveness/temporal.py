"""Analisis temporal: apakah rangkaian frame berperilaku seperti kepala tiga dimensi yang bergerak wajar.

Tiga sinyal:
1. depth    - residu homografi landmark antara pose frontal dan menoleh. Permukaan datar (foto, layar) mengikuti
              homografi hampir sempurna; kepala nyata tidak, karena hidung dan pipi berbeda kedalaman.
2. identity - embedding wajah harus konsisten sepanjang sesi (mencegah penggantian orang di tengah verifikasi).
3. motion   - posisi wajah tidak boleh membeku atau melompat antarframe.
"""
from __future__ import annotations

import cv2
import numpy as np

PLANAR_RESIDUAL = 0.008  # foto datar yang diputar pada pengujian internal menghasilkan 0,004-0,010
SOLID_RESIDUAL = 0.020


def homography_residual(a: np.ndarray, b: np.ndarray) -> float:
    matrix, _ = cv2.findHomography(a, b, 0)
    if matrix is None:
        return 0.0
    projected = cv2.perspectiveTransform(a[None], matrix)[0]
    face_height = max(float(np.linalg.norm(b[10] - b[152])), 1e-6)
    return float(np.sqrt(((projected - b) ** 2).sum(axis=1).mean()) / face_height)


def depth_score(frontal: np.ndarray | None, turned: list[np.ndarray]) -> float | None:
    """None bila tantangan tidak memuat gerakan menoleh sehingga kedalaman tidak dapat dinilai."""
    if frontal is None or not turned:
        return None
    residual = float(np.median([homography_residual(frontal, t) for t in turned]))
    return float(np.clip((residual - PLANAR_RESIDUAL) / (SOLID_RESIDUAL - PLANAR_RESIDUAL), 0, 1))


def identity_score(embeddings: list[np.ndarray]) -> float:
    if len(embeddings) < 2:
        return 0.0
    mean = np.mean(embeddings, axis=0)
    mean /= max(float(np.linalg.norm(mean)), 1e-9)
    lowest = min(float(np.dot(e, mean)) for e in embeddings)
    return float(np.clip((lowest - 0.45) / 0.25, 0, 1))


def motion_score(centers: list[tuple[float, float, float]]) -> float:
    """centers: (x, y, lebar wajah) per frame, dalam piksel."""
    if len(centers) < 5:
        return 0.0
    c = np.array(centers, dtype=np.float32)
    step = np.linalg.norm(np.diff(c[:, :2], axis=0), axis=1) / np.maximum(c[1:, 2], 1)
    frozen = float((step < 1e-4).mean())
    jumps = float((step > 0.8).mean())
    return float(np.clip(1 - max(0.0, frozen - 0.3) / 0.7 - jumps * 4, 0, 1))


def combine(depth: float | None, identity: float, motion: float) -> float:
    parts = [(identity, 0.35), (motion, 0.25)] + ([(depth, 0.40)] if depth is not None else [])
    return round(sum(v * w for v, w in parts) / sum(w for _, w in parts), 4)
