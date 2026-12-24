"""Kalibrasi verifikasi wajah: FAR, FRR, EER, akurasi, dan latensi.

Struktur data (hanya data yang izin pemakaiannya jelas):
    dataset/<id_orang>/<gambar>.jpg   minimal 2 orang, minimal 2 gambar per orang

Jalankan dari folder ai-service:
    python -m scripts.evaluate_face path/ke/dataset --target-far 0.001 --output laporan.json
"""
from __future__ import annotations

import argparse
import itertools
import json
import random
import time
from pathlib import Path

import cv2
import numpy as np

from face_recognition.engine import MODEL_VERSION, FaceDetector, FaceRecognizer

IMAGES = {".jpg", ".jpeg", ".png", ".bmp"}


def main() -> None:
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument("dataset", type=Path)
    ap.add_argument("--target-far", type=float, default=0.001)
    ap.add_argument("--max-impostor", type=int, default=200_000)
    ap.add_argument("--output", type=Path)
    a = ap.parse_args()
    detector, recognizer = FaceDetector(), FaceRecognizer()
    people: dict[str, list[np.ndarray]] = {}
    skipped, latency = 0, []
    for folder in sorted(p for p in a.dataset.iterdir() if p.is_dir()):
        for f in sorted(folder.iterdir()):
            if f.suffix.lower() not in IMAGES:
                continue
            image = cv2.imdecode(np.fromfile(f, np.uint8), cv2.IMREAD_COLOR)  # aman untuk path non-ASCII di Windows
            if image is None:
                skipped += 1
                continue
            if max(image.shape[:2]) > 800:
                image = cv2.resize(image, None, fx=800 / max(image.shape[:2]), fy=800 / max(image.shape[:2]))
            t = time.perf_counter()
            faces = detector.detect(image)
            if len(faces) != 1:
                skipped += 1
                continue
            people.setdefault(folder.name, []).append(recognizer.embed(image, faces[0]))
            latency.append((time.perf_counter() - t) * 1000)
    genuine = np.array([float(x @ y) for v in people.values() for x, y in itertools.combinations(v, 2)])
    pairs = [(i, j) for i, j in itertools.combinations(people, 2)]
    random.Random(42).shuffle(pairs)
    scores: list[float] = []
    for i, j in pairs:
        scores.extend(float(x @ y) for x in people[i] for y in people[j])
        if len(scores) >= a.max_impostor:
            break
    impostor = np.array(scores)
    if len(genuine) < 1 or len(impostor) < 1:
        raise SystemExit("Data tidak cukup: butuh minimal 2 orang dan 2 gambar per orang dengan tepat satu wajah.")
    grid = np.round(np.arange(0.10, 0.90, 0.01), 2)
    table = [{"threshold": float(t), "far": float((impostor >= t).mean()), "frr": float((genuine < t).mean())} for t in grid]
    eer = min(table, key=lambda r: abs(r["far"] - r["frr"]))
    ok = [r for r in table if r["far"] <= a.target_far]
    pick = ok[0] if ok else None
    result = {
        "model": MODEL_VERSION, "people": len(people), "images": int(sum(map(len, people.values()))), "skipped": skipped,
        "genuine_pairs": int(len(genuine)), "impostor_pairs": int(len(impostor)),
        "eer": round((eer["far"] + eer["frr"]) / 2, 5), "eer_threshold": eer["threshold"],
        "target_far": a.target_far, "recommended": pick,
        "balanced_accuracy_at_recommended": None if pick is None else round(1 - (pick["far"] + pick["frr"]) / 2, 5),
        "latency_ms": {"median": round(float(np.median(latency)), 1), "p95": round(float(np.percentile(latency, 95)), 1)},
        "warnings": [w for w in (
            f"Pasangan impostor ({len(impostor)}) terlalu sedikit untuk menaksir FAR {a.target_far}." if len(impostor) < 10 / a.target_far else None,
            "Kurang dari 50 orang: hasil tidak mewakili populasi pegawai." if len(people) < 50 else None,
        ) if w],
        "curve": table,
    }
    if a.output:
        a.output.write_text(json.dumps(result, indent=2, ensure_ascii=False), encoding="utf-8")
    print(json.dumps({k: v for k, v in result.items() if k != "curve"}, indent=2, ensure_ascii=False))


if __name__ == "__main__":
    main()
