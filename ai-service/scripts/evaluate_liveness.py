"""Kinerja liveness pasif: APCER (serangan yang lolos) dan BPCER (orang asli yang ditolak), mengikuti istilah ISO/IEC 30107-3.

Struktur data (hanya data yang izin pemakaiannya jelas):
    dataset/live/*          video atau gambar wajah asli
    dataset/spoof/<jenis>/* serangan per jenis, misalnya cetak, layar_ponsel, layar_laptop, video_replay

    python -m scripts.evaluate_liveness path/ke/dataset --threshold 0.5
"""
from __future__ import annotations

import argparse
import json
import time
from pathlib import Path

import cv2
import numpy as np

from face_recognition.engine import FaceDetector
from liveness.passive import MODEL_VERSION, PassiveLiveness

IMAGES = {".jpg", ".jpeg", ".png", ".bmp"}
VIDEOS = {".mp4", ".avi", ".mov", ".mkv", ".webm"}


def frames(path: Path, count: int = 15):
    if path.suffix.lower() in IMAGES:
        image = cv2.imdecode(np.fromfile(path, np.uint8), cv2.IMREAD_COLOR)
        if image is not None:
            yield image
        return
    cap = cv2.VideoCapture(str(path))
    total = max(1, int(cap.get(cv2.CAP_PROP_FRAME_COUNT)))
    for i in np.linspace(0, total - 1, min(count, total)).astype(int):
        cap.set(cv2.CAP_PROP_POS_FRAMES, int(i))
        ok, image = cap.read()
        if ok:
            yield image
    cap.release()


def main() -> None:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("dataset", type=Path)
    ap.add_argument("--threshold", type=float, default=0.5)
    a = ap.parse_args()
    detector, passive, latency = FaceDetector(), PassiveLiveness(), []

    def score(path: Path) -> float | None:
        values = []
        for image in frames(path):
            if max(image.shape[:2]) > 800:
                image = cv2.resize(image, None, fx=800 / max(image.shape[:2]), fy=800 / max(image.shape[:2]))
            found = detector.detect(image)
            if found:
                t = time.perf_counter()
                values.append(passive.score(image, found[0].box))
                latency.append((time.perf_counter() - t) * 1000)
        return float(np.median(values)) if values else None

    def folder(p: Path) -> list[float]:
        files = [f for f in sorted(p.rglob("*")) if f.suffix.lower() in IMAGES | VIDEOS]
        return [s for s in map(score, files) if s is not None]

    live = folder(a.dataset / "live")
    attacks = {p.name: folder(p) for p in sorted((a.dataset / "spoof").iterdir()) if p.is_dir()}
    if not live or not any(attacks.values()):
        raise SystemExit("Butuh minimal satu sampel pada live/ dan spoof/<jenis>/.")
    apcer = {k: round(float(np.mean([s >= a.threshold for s in v])), 4) for k, v in attacks.items() if v}
    bpcer = round(float(np.mean([s < a.threshold for s in live])), 4)
    print(json.dumps({
        "model": MODEL_VERSION, "threshold": a.threshold, "live_samples": len(live), "attack_samples": {k: len(v) for k, v in attacks.items()},
        "apcer_per_attack": apcer, "apcer_max": max(apcer.values()), "bpcer": bpcer, "acer": round((max(apcer.values()) + bpcer) / 2, 4),
        "latency_ms_median": round(float(np.median(latency)), 1),
        "note": "Hanya mengukur komponen pasif. Uji juga alur lengkap dengan tantangan gerak pada perangkat sesungguhnya.",
    }, indent=2, ensure_ascii=False))


if __name__ == "__main__":
    main()
