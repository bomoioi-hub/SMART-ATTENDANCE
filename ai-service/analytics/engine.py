"""Analitik kehadiran: prediksi keterlambatan, deteksi pola menyimpang, dan pengelompokan pola.

Prinsip: baseline statistik dihitung lebih dulu, dan model hanya diaktifkan bila mengalahkan baseline pada data
yang lebih baru dari data latihnya (pembagian menurut waktu, bukan acak).
"""
from __future__ import annotations

import re
import uuid
from datetime import datetime
from pathlib import Path

import joblib
import numpy as np
from sklearn.cluster import KMeans
from sklearn.ensemble import HistGradientBoostingClassifier, IsolationForest, RandomForestClassifier
from sklearn.inspection import permutation_importance
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import average_precision_score, brier_score_loss, f1_score, roc_auc_score, silhouette_score
from sklearn.pipeline import make_pipeline
from sklearn.preprocessing import StandardScaler

from app.config import settings

FEATURES = {
    "late_rate_30": "Rasio terlambat 30 hari terakhir",
    "late_rate_7": "Rasio terlambat 7 hari terakhir",
    "avg_late_minutes": "Rata-rata menit terlambat",
    "days_since_late": "Hari sejak keterlambatan terakhir",
    "weekday": "Hari dalam pekan",
    "is_monday": "Hari Senin",
    "after_holiday": "Setelah libur",
    "start_minute": "Jam masuk terjadwal",
    "prev_work_minutes": "Durasi kerja hari sebelumnya",
    "prev_overtime": "Lembur hari sebelumnya",
    "unit_late_rate": "Rasio terlambat unit",
}
NAMES = list(FEATURES)


class NotEnoughData(Exception):
    pass


def _matrix(rows: list[dict]) -> np.ndarray:
    return np.array([[float(r.get(n) or 0) for n in NAMES] for r in rows], dtype=float)


def _metrics(y: np.ndarray, p: np.ndarray, cut: float) -> dict:
    return {
        "roc_auc": round(float(roc_auc_score(y, p)), 4),
        "average_precision": round(float(average_precision_score(y, p)), 4),
        "f1": round(float(f1_score(y, p >= cut, zero_division=0)), 4),
        "brier": round(float(brier_score_loss(y, np.clip(p, 0, 1))), 4),
    }


def _best_cut(y: np.ndarray, p: np.ndarray) -> float:
    grid = np.linspace(0.05, 0.9, 35)
    return float(grid[int(np.argmax([f1_score(y, p >= g, zero_division=0) for g in grid]))])


def _path(version: str) -> Path:
    if not re.fullmatch(r"late-\d{14}-[0-9a-f]{6}", version):
        raise ValueError("Versi model tidak valid")
    folder = settings.storage_dir / "analytics"
    folder.mkdir(parents=True, exist_ok=True)
    return folder / f"{version}.joblib"


def train_late(rows: list[dict], min_samples: int, min_days: int) -> dict:
    """rows: fitur + 'date' (YYYY-MM-DD) + 'late' (0/1), satu baris per pegawai per hari kerja."""
    days = sorted({r["date"] for r in rows})
    positives = sum(int(r["late"]) for r in rows)
    if len(rows) < min_samples or len(days) < min_days:
        raise NotEnoughData(f"Data belum mencukupi: {len(rows)} sampel dalam {len(days)} hari (minimum {min_samples} sampel dan {min_days} hari).")
    if positives < 30 or len(rows) - positives < 30:
        raise NotEnoughData(f"Kelas tidak seimbang ekstrem: hanya {min(positives, len(rows) - positives)} contoh pada kelas terkecil (minimum 30).")

    # 60% hari pertama untuk latih, 20% untuk memilih model dan ambang, 20% terakhir untuk uji akhir.
    d1, d2 = days[int(len(days) * 0.6)], days[int(len(days) * 0.8)]
    parts = ([r for r in rows if r["date"] < d1], [r for r in rows if d1 <= r["date"] < d2], [r for r in rows if r["date"] >= d2])
    (xt, xv, xs), (yt, yv, ys) = (map(_matrix, parts), (np.array([int(r["late"]) for r in p]) for p in parts))
    if any(len(np.unique(y)) < 2 for y in (yt, yv, ys)):
        raise NotEnoughData("Salah satu periode hanya berisi satu kelas sehingga evaluasi tidak bermakna.")

    base_v, base_s = xv[:, 0], xs[:, 0]  # baseline: rasio terlambat 30 hari milik pegawai itu sendiri
    baseline = _metrics(ys, base_s, _best_cut(yv, base_v))
    candidates = {
        "Logistic Regression": make_pipeline(StandardScaler(), LogisticRegression(max_iter=1000)),
        "Random Forest": RandomForestClassifier(n_estimators=250, min_samples_leaf=8, random_state=42, n_jobs=-1),
        "Gradient Boosting": HistGradientBoostingClassifier(max_depth=4, learning_rate=0.06, max_iter=150, random_state=42),
    }
    leaderboard = {}
    for name, model in candidates.items():
        model.fit(xt, yt)
        leaderboard[name] = round(float(roc_auc_score(yv, model.predict_proba(xv)[:, 1])), 4)
    winner = max(leaderboard, key=leaderboard.get)
    model = candidates[winner]
    cut = _best_cut(yv, model.predict_proba(xv)[:, 1])
    metrics = _metrics(ys, model.predict_proba(xs)[:, 1], cut)
    importance = permutation_importance(model, xs, ys, scoring="roc_auc", n_repeats=5, random_state=42)

    version = f"late-{datetime.now():%Y%m%d%H%M%S}-{uuid.uuid4().hex[:6]}"
    joblib.dump({"model": model, "median": np.median(xt, axis=0), "cut": cut, "features": NAMES}, _path(version))
    return {
        "version": version,
        "algorithm": winner,
        "samples": len(rows),
        "days": len(days),
        "test_samples": len(ys),
        "metrics": {**metrics, "threshold": round(cut, 3), "validation_auc": leaderboard},
        "baseline_metrics": baseline,
        "beats_baseline": metrics["roc_auc"] > baseline["roc_auc"] and metrics["brier"] <= baseline["brier"] + 0.005,
        "feature_importance": sorted(
            ({"feature": FEATURES[n], "importance": round(float(v), 4)} for n, v in zip(NAMES, importance.importances_mean)), key=lambda d: -d["importance"]
        ),
    }


def predict_late(version: str, rows: list[dict]) -> list[dict]:
    """Probabilitas terlambat berikut penjelasan lokal: pengaruh tiap fitur bila diganti nilai tengah populasi."""
    path = _path(version)
    if not path.is_file():
        raise FileNotFoundError(version)
    bundle = joblib.load(path)  # hanya berkas buatan layanan ini sendiri
    model, median, x = bundle["model"], bundle["median"], _matrix(rows)
    p = model.predict_proba(x)[:, 1]
    effect = np.zeros_like(x)
    for j in range(x.shape[1]):
        swapped = x.copy()
        swapped[:, j] = median[j]
        effect[:, j] = p - model.predict_proba(swapped)[:, 1]
    out = []
    for i, row in enumerate(rows):
        top = [j for j in np.argsort(-np.abs(effect[i]))[:3] if abs(effect[i, j]) >= 0.005]
        out.append({
            "employee_id": row["employee_id"],
            "probability": round(float(p[i]), 4),
            "confidence": round(float(abs(p[i] - 0.5) * 2), 4),
            "flag": bool(p[i] >= bundle["cut"]),
            "explanation": [{"feature": FEATURES[NAMES[j]], "value": round(float(x[i, j]), 3), "effect": round(float(effect[i, j]), 4)} for j in top],
        })
    return out


PROFILE = {
    "late_rate": "rasio terlambat", "absent_rate": "rasio alpa", "early_rate": "rasio pulang cepat", "avg_late_minutes": "rata-rata menit terlambat",
    "avg_work_minutes": "rata-rata jam kerja", "std_in_minutes": "variasi jam masuk", "correction_count": "jumlah koreksi", "failed_verifications": "verifikasi gagal",
}


def profile_anomalies(rows: list[dict]) -> list[dict]:
    """Isolation Forest atas profil per pegawai; hanya melaporkan yang benar-benar terpisah dari populasi."""
    if len(rows) < 30:
        raise NotEnoughData(f"Butuh minimal 30 pegawai dengan riwayat, tersedia {len(rows)}.")
    names = list(PROFILE)
    x = np.array([[float(r.get(n) or 0) for n in names] for r in rows])
    mid = np.median(x, axis=0)
    spread = np.maximum(np.percentile(x, 75, axis=0) - np.percentile(x, 25, axis=0), np.maximum(x.std(axis=0) * 0.5, 1e-6))
    z = (x - mid) / spread
    raw = -IsolationForest(n_estimators=300, random_state=42).fit(z).score_samples(z)
    limit = max(0.62, float(np.median(raw) + 3 * np.median(np.abs(raw - np.median(raw))) * 1.4826))
    out = []
    for i in np.argsort(-raw):
        if raw[i] < limit:
            break
        top = np.argsort(-np.abs(z[i]))[:3]
        out.append({
            "employee_id": rows[i]["employee_id"],
            "score": round(float(raw[i]), 4),
            "risk": "high" if raw[i] > 0.75 else "medium" if raw[i] > 0.68 else "low",
            "reasons": [{"feature": PROFILE[names[j]], "value": round(float(x[i, j]), 3), "typical": round(float(mid[j]), 3)} for j in top],
        })
    return out


def clusters(rows: list[dict]) -> dict:
    """K-Means; jumlah kelompok dipilih dengan silhouette score."""
    if len(rows) < 30:
        raise NotEnoughData(f"Butuh minimal 30 pegawai dengan riwayat, tersedia {len(rows)}.")
    names = ["late_rate", "absent_rate", "early_rate", "avg_work_minutes", "std_in_minutes"]
    x = np.array([[float(r.get(n) or 0) for n in names] for r in rows])
    z = StandardScaler().fit_transform(x)
    best = None
    for k in range(2, min(6, len(rows) // 8) + 1):
        model = KMeans(n_clusters=k, n_init=10, random_state=42).fit(z)
        if len(set(model.labels_)) < 2:
            continue
        score = float(silhouette_score(z, model.labels_))
        if best is None or score > best[0]:
            best = (score, model)
    if best is None:
        raise NotEnoughData("Data terlalu seragam untuk dikelompokkan.")
    score, model = best
    groups = []
    for c in range(model.n_clusters):
        mask = model.labels_ == c
        groups.append({
            "size": int(mask.sum()),
            "center": {PROFILE[n]: round(float(x[mask, j].mean()), 3) for j, n in enumerate(names)},
            "employee_ids": [rows[i]["employee_id"] for i in np.flatnonzero(mask)],
        })
    return {"silhouette": round(score, 3), "groups": sorted(groups, key=lambda g: -g["size"])}
