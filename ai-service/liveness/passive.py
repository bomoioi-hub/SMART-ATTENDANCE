"""Liveness pasif: MiniFASNet (Silent-Face-Anti-Spoofing, Minivision, Apache-2.0), dua skala potongan wajah.

Bobot asli .pth dikonversi ke ONNX tanpa mengubah nilainya (selisih keluaran < 1e-6).
Kelas keluaran: 0 = serangan 2D, 1 = wajah asli, 2 = serangan 3D/layar.
"""
from __future__ import annotations

import cv2
import numpy as np
import onnxruntime as ort

from app.config import settings

MODEL_VERSION = "minifasnet-v2+v1se"
_MODELS = (("minifasnet_v2_scale2.7.onnx", 2.7), ("minifasnet_v1se_scale4.0.onnx", 4.0))


class PassiveLiveness:
    def __init__(self) -> None:
        options = ort.SessionOptions()
        options.intra_op_num_threads = 1
        self._nets = [(ort.InferenceSession(str(settings.models_dir / name), options, providers=["CPUExecutionProvider"]), scale) for name, scale in _MODELS]

    def score(self, image: np.ndarray, box: tuple[float, float, float, float]) -> float:
        """Probabilitas wajah asli, rata-rata dua model (0..1)."""
        total = 0.0
        for net, scale in self._nets:
            crop = _crop(image, box, scale).astype(np.float32).transpose(2, 0, 1)[None]
            logits = net.run(None, {"input": crop})[0][0]
            exp = np.exp(logits - logits.max())
            total += float(exp[1] / exp.sum())
        return total / len(self._nets)


def _crop(image: np.ndarray, box: tuple[float, float, float, float], scale: float) -> np.ndarray:
    ih, iw = image.shape[:2]
    x, y, w, h = box
    scale = min((ih - 1) / h, (iw - 1) / w, scale)
    nw, nh, cx, cy = w * scale, h * scale, x + w / 2, y + h / 2
    x0, y0, x1, y1 = cx - nw / 2, cy - nh / 2, cx + nw / 2, cy + nh / 2
    if x0 < 0:
        x1, x0 = x1 - x0, 0
    if y0 < 0:
        y1, y0 = y1 - y0, 0
    if x1 > iw - 1:
        x0, x1 = x0 - (x1 - iw + 1), iw - 1
    if y1 > ih - 1:
        y0, y1 = y0 - (y1 - ih + 1), ih - 1
    x0, y0 = max(0, int(x0)), max(0, int(y0))
    return cv2.resize(image[y0 : int(y1) + 1, x0 : int(x1) + 1], (80, 80))
