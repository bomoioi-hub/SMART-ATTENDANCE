"""Pengujian AI service.

Gambar uji: potret Eileen Collins (NASA, domain publik) dari scikit-image. Gambar diam ini mewakili SERANGAN foto,
sehingga pengujian ujung ke ujung memastikan rangkaian frame dari foto DITOLAK. Pengujian penerimaan orang hidup
memerlukan perekaman berizin dan dilakukan lewat scripts/evaluate_*.py.
"""
import base64
import hashlib
import json
import os
import random
import secrets
import time
import uuid

os.environ["AI_SERVICE_SECRET"] = "s" * 40

import cv2
import numpy as np
import pytest
from fastapi.testclient import TestClient

from analytics import engine as analytics
from app.api import app
from app.security import sign
from geospatial import geometry
from liveness import temporal
from liveness.challenge import ChallengeState

SECRET = "s" * 40


@pytest.fixture(scope="module")
def client():
    with TestClient(app) as c:
        yield c


def call(client, method, path, body=None, secret=SECRET, ts=None, nonce=None):
    raw = b"" if body is None else json.dumps(body).encode()
    ts, nonce = str(ts or int(time.time())), nonce or secrets.token_hex(16)
    headers = {"x-timestamp": ts, "x-nonce": nonce, "content-type": "application/json",
               "x-signature": sign(secret, method, path, ts, nonce, hashlib.sha256(raw).hexdigest())}
    r = client.request(method, path, content=raw, headers=headers)
    if r.status_code != 401 and "x-response-signature" in r.headers and secret == SECRET:
        assert r.headers["x-response-signature"] == sign(SECRET, nonce, str(r.status_code), hashlib.sha256(r.content).hexdigest())
    return r


@pytest.fixture(scope="module")
def portrait():
    data = pytest.importorskip("skimage.data")
    return cv2.cvtColor(data.astronaut(), cv2.COLOR_RGB2BGR)


def jpeg(image, quality=92):
    return base64.b64encode(cv2.imencode(".jpg", image, [cv2.IMWRITE_JPEG_QUALITY, quality])[1].tobytes()).decode()


def open_session(client, sequence=("center",), purpose="check_in", ttl=60):
    sid, nonce = str(uuid.uuid4()), secrets.token_hex(24)
    r = call(client, "POST", "/v1/sessions", {"session_id": sid, "nonce": nonce, "purpose": purpose, "sequence": list(sequence), "ttl": ttl, "min_quality": 0.3})
    assert r.status_code == 201
    return sid, nonce


def stream(client, sid, nonce, images, start=1):
    out, t = None, 0
    for i in range(0, len(images), 4):
        batch = []
        for im in images[i : i + 4]:
            t += 120
            batch.append({"t": t, "data": jpeg(im)})
        out = call(client, "POST", f"/v1/sessions/{sid}/frames", {"nonce": nonce, "batch": start + i // 4, "frames": batch})
        assert out.status_code == 200, out.text
    return out.json()


def shaken(image, n, seed=0):
    rng = np.random.default_rng(seed)
    h, w = image.shape[:2]
    return [cv2.add(cv2.warpAffine(image, np.float32([[1, 0, rng.uniform(-6, 6)], [0, 1, rng.uniform(-6, 6)]]), (w, h), borderMode=cv2.BORDER_REPLICATE),
                    rng.integers(0, 4, image.shape, dtype=np.uint8)) for _ in range(n)]


# -- keamanan layanan ----------------------------------------------------------------------------------------------

def test_rejects_unsigned_wrong_secret_expired_and_replayed(client):
    assert client.get("/v1/status").status_code == 401
    assert call(client, "GET", "/v1/status", secret="x" * 40).status_code == 401
    assert call(client, "GET", "/v1/status", ts=int(time.time()) - 600).status_code == 401
    nonce = secrets.token_hex(16)
    assert call(client, "GET", "/v1/status", nonce=nonce).status_code == 200
    assert call(client, "GET", "/v1/status", nonce=nonce).status_code == 409


def test_batch_replay_and_wrong_nonce_are_rejected(client, portrait):
    sid, nonce = open_session(client)
    frame = {"t": 1, "data": jpeg(portrait)}
    assert call(client, "POST", f"/v1/sessions/{sid}/frames", {"nonce": nonce, "batch": 1, "frames": [frame]}).status_code == 200
    assert call(client, "POST", f"/v1/sessions/{sid}/frames", {"nonce": nonce, "batch": 1, "frames": [{**frame, "t": 2}]}).status_code == 409
    assert call(client, "POST", f"/v1/sessions/{sid}/frames", {"nonce": "0" * 48, "batch": 2, "frames": [{**frame, "t": 3}]}).status_code == 404


# -- wajah dan liveness --------------------------------------------------------------------------------------------

def test_photo_cannot_pass_turn_challenge(client, portrait):
    """Foto yang dimiringkan tidak mengubah arah kepala, sehingga tantangan menoleh tidak pernah selesai."""
    h, w = portrait.shape[:2]
    images = []
    for a in np.linspace(0, 0.28, 16):
        src = np.float32([[0, 0], [w, 0], [w, h], [0, h]])
        dst = np.float32([[w * a, h * a / 3], [w * (1 - a / 3), 0], [w * (1 - a / 3), h], [w * a, h * (1 - a / 3)]])
        images.append(cv2.warpPerspective(portrait, cv2.getPerspectiveTransform(src, dst), (w, h), borderMode=cv2.BORDER_REPLICATE))
    sid, nonce = open_session(client, ("turn_left", "center"))
    state = stream(client, sid, nonce, images)
    assert state["challenge_done"] is False
    result = call(client, "POST", f"/v1/sessions/{sid}/finalize", {"nonce": nonce, "templates": [], "face_threshold": 0.4, "liveness_threshold": 0.7}).json()
    assert result["passed"] is False and "embedding" not in result


def test_repeated_identical_frames_are_treated_as_replay(client, portrait):
    sid, nonce = open_session(client)
    stream(client, sid, nonce, [portrait] * 12)
    result = call(client, "POST", f"/v1/sessions/{sid}/finalize", {"nonce": nonce, "templates": [[0.1] * 128], "face_threshold": 0.2, "liveness_threshold": 0.3}).json()
    assert result["result"] == "liveness_failed" and result["details"]["duplicates"] >= 10


def test_multiple_faces_no_face_and_mismatch(client, portrait):
    fin = {"face_threshold": 0.45, "liveness_threshold": 0.3}
    double = np.hstack([portrait[:, 90:400], portrait[:, 90:400]])
    sid, nonce = open_session(client)
    assert stream(client, sid, nonce, shaken(double, 8))["faces"] == 2
    assert call(client, "POST", f"/v1/sessions/{sid}/finalize", {"nonce": nonce, "templates": [], **fin}).json()["result"] == "multiple_faces"

    sid, nonce = open_session(client)
    stream(client, sid, nonce, shaken(np.full((480, 640, 3), 120, np.uint8), 8))
    assert call(client, "POST", f"/v1/sessions/{sid}/finalize", {"nonce": nonce, "templates": [], **fin}).json()["result"] == "face_not_detected"

    sid, nonce = open_session(client)
    stream(client, sid, nonce, shaken(portrait, 12, seed=5))
    other = np.random.default_rng(1).normal(size=128).tolist()
    result = call(client, "POST", f"/v1/sessions/{sid}/finalize", {"nonce": nonce, "templates": [other], **fin}).json()
    assert result["passed"] is False and abs(result["similarity"]) < 0.4


def test_session_is_single_use(client, portrait):
    sid, nonce = open_session(client)
    stream(client, sid, nonce, shaken(portrait, 4, seed=9))
    body = {"nonce": nonce, "templates": [], "face_threshold": 0.4, "liveness_threshold": 0.7}
    assert call(client, "POST", f"/v1/sessions/{sid}/finalize", body).status_code == 200
    assert call(client, "POST", f"/v1/sessions/{sid}/finalize", body).status_code == 404


def test_challenge_requires_order_and_full_blink():
    c = ChallengeState(["blink", "turn_left", "center"])
    c.update(30, 0.0, 1), c.update(30, 0.0, 2)  # menoleh lebih dulu tidak dihitung
    assert c.current == "blink"
    for i, b in enumerate((0.1, 0.8)):
        c.update(0, b, 3 + i)
    assert c.current == "blink"  # mata belum terbuka kembali
    c.update(0, 0.1, 5)
    assert c.current == "turn_left"
    for i, y in enumerate((0, -30, -30, 25, 25)):
        c.update(y, 0, 6 + i)
    assert c.current == "center"
    for i in range(3):
        c.update(2, 0, 12 + i)
    assert c.done


def test_depth_separates_flat_surface_from_head():
    rng = np.random.default_rng(3)
    flat = rng.uniform(100, 300, (478, 2)).astype(np.float32)
    flat[10], flat[152] = (200, 100), (200, 300)
    depth = (60 * np.exp(-((flat[:, 0] - 200) ** 2 + (flat[:, 1] - 200) ** 2) / 4000)).astype(np.float32)
    a = np.radians(25)

    def view(z):
        x = (flat[:, 0] - 200) * np.cos(a) - z * np.sin(a)
        d = 900 + (flat[:, 0] - 200) * np.sin(a) + z * np.cos(a)
        return np.stack([200 + x * 900 / d, 200 + (flat[:, 1] - 200) * 900 / d], 1).astype(np.float32)

    assert temporal.depth_score(flat, [view(np.zeros(478, np.float32))]) < 0.05
    assert temporal.depth_score(flat, [view(depth)]) > 0.9


# -- geospasial dan analitik ---------------------------------------------------------------------------------------

def test_geometry():
    square = {"type": "Polygon", "coordinates": [[[98, 3], [99, 3], [99, 4], [98, 4], [98, 3]], [[98.4, 3.4], [98.6, 3.4], [98.6, 3.6], [98.4, 3.6], [98.4, 3.4]]]}
    assert geometry.contains(square, 3.2, 98.2) and not geometry.contains(square, 3.5, 98.5) and not geometry.contains(square, 98.2, 3.2)
    assert geometry.haversine_m(3.5952, 98.6722, -6.2, 106.816) == pytest.approx(1_415_000, rel=0.02)


def rows(days=60, people=40, seed=1):
    rng = random.Random(seed)
    out = []
    for e in range(people):
        base = 0.75 if e % 5 == 0 else 0.08
        for d in range(days):
            monday = d % 7 == 0
            p = min(0.95, base + (0.35 if monday else 0))
            out.append({"employee_id": e, "date": f"2026-{1 + d // 28:02d}-{1 + d % 28:02d}", "late": int(rng.random() < p),
                        "late_rate_30": base, "late_rate_7": base, "is_monday": int(monday), "weekday": d % 7})
    return out


def test_training_gates_and_explains(tmp_path, monkeypatch):
    with pytest.raises(analytics.NotEnoughData):
        analytics.train_late(rows(5, 10), 500, 20)
    result = analytics.train_late(rows(), 500, 20)
    assert {"roc_auc", "brier"} <= result["metrics"].keys() and result["beats_baseline"] is True
    preds = analytics.predict_late(result["version"], [{"employee_id": 1, "late_rate_30": 0.75, "late_rate_7": 0.75, "is_monday": 1}, {"employee_id": 2, "late_rate_30": 0.08, "late_rate_7": 0.08}])
    assert preds[0]["probability"] > preds[1]["probability"] and preds[0]["explanation"]
    with pytest.raises(ValueError):
        analytics.predict_late("../../etc/passwd", [{}])


def test_profile_anomaly_and_clusters():
    rng = np.random.default_rng(0)
    people = [{"employee_id": i, "late_rate": float(rng.normal(0.1, 0.02)), "avg_work_minutes": float(rng.normal(470, 8)), "std_in_minutes": float(rng.normal(9, 1))} for i in range(60)]
    people.append({"employee_id": 99, "late_rate": 0.9, "absent_rate": 0.5, "avg_work_minutes": 200, "std_in_minutes": 90, "correction_count": 12})
    found = analytics.profile_anomalies(people)
    assert found[0]["employee_id"] == 99 and len(found) <= 6
    assert sum(g["size"] for g in analytics.clusters(people)["groups"]) == 61
