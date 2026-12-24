"""Sesi verifikasi: menerima rangkaian frame, menilai tantangan, lalu memutuskan hasil akhir.

Status hanya berada di memori dan dihapus setelah selesai atau kedaluwarsa. Tidak ada frame yang ditulis ke disk.
"""
from __future__ import annotations

import base64
import hashlib
import threading
import time
from collections import OrderedDict
from dataclasses import dataclass, field

import cv2
import numpy as np

from app.config import settings
from face_recognition import engine as fr
from liveness import passive, temporal
from liveness.challenge import CENTER_DEGREES, STEPS, TURN_DEGREES, ChallengeState
from liveness.landmarks import LandmarkEngine

MODEL_VERSION = f"{fr.MODEL_VERSION}|{passive.MODEL_VERSION}|mp-landmarker-1"


class VerificationError(Exception):
    def __init__(self, code: str, message: str, status: int = 422) -> None:
        super().__init__(message)
        self.code, self.message, self.status = code, message, status


@dataclass
class Session:
    id: str
    nonce_hash: str
    purpose: str
    challenge: ChallengeState
    created: float
    expires: float
    min_quality: float
    last_batch: int = 0
    last_client_ms: float = -1.0
    frames: int = 0
    no_face: int = 0
    multi_face: int = 0
    bad_light: int = 0
    low_quality: int = 0
    duplicates: int = 0
    passive_scores: list[float] = field(default_factory=list)
    qualities: list[float] = field(default_factory=list)
    embeddings: list[tuple[float, np.ndarray]] = field(default_factory=list)
    centers: list[tuple[float, float, float]] = field(default_factory=list)
    frontal_points: np.ndarray | None = None
    frontal_yaw: float = 99.0
    turned_points: list[np.ndarray] = field(default_factory=list)
    lock: threading.Lock = field(default_factory=threading.Lock)


class VerificationService:
    def __init__(self) -> None:
        self.detector = fr.FaceDetector()
        self.recognizer = fr.FaceRecognizer()
        self.passive = passive.PassiveLiveness()
        self.landmarks = LandmarkEngine()
        self._sessions: dict[str, Session] = {}
        self._frame_hashes: OrderedDict[str, str] = OrderedDict()
        self._lock = threading.Lock()

    # -- siklus hidup ---------------------------------------------------------------------------------------------

    def open(self, session_id: str, nonce: str, purpose: str, sequence: list[str], ttl: int, min_quality: float) -> None:
        if not sequence or any(s not in STEPS for s in sequence):
            raise VerificationError("invalid_sequence", "Urutan tantangan tidak dikenal.")
        now = time.time()
        with self._lock:
            self._purge(now)
            if session_id in self._sessions:
                raise VerificationError("session_exists", "Sesi sudah dibuka.", 409)
            if len(self._sessions) >= settings.max_sessions:
                raise VerificationError("busy", "Layanan sedang penuh. Coba beberapa saat lagi.", 503)
            self._sessions[session_id] = Session(
                id=session_id, nonce_hash=_digest(nonce), purpose=purpose, challenge=ChallengeState(list(sequence)),
                created=now, expires=now + ttl, min_quality=min_quality,
            )

    def _get(self, session_id: str, nonce: str) -> Session:
        with self._lock:
            session = self._sessions.get(session_id)
        if session is None or session.nonce_hash != _digest(nonce):
            raise VerificationError("session_not_found", "Sesi verifikasi tidak ditemukan.", 404)
        if time.time() > session.expires:
            self._drop(session_id)
            raise VerificationError("timeout", "Batas waktu verifikasi habis.", 410)
        return session

    def _drop(self, session_id: str) -> None:
        with self._lock:
            self._sessions.pop(session_id, None)

    def _purge(self, now: float) -> None:
        for key in [k for k, s in self._sessions.items() if now > s.expires + 5]:
            del self._sessions[key]

    @property
    def active_sessions(self) -> int:
        return len(self._sessions)

    # -- frame ----------------------------------------------------------------------------------------------------

    def add_frames(self, session_id: str, nonce: str, batch: int, frames: list[tuple[float, str]]) -> dict:
        session = self._get(session_id, nonce)
        if not 1 <= len(frames) <= settings.max_frames_per_batch:
            raise VerificationError("batch_size", "Jumlah frame per kiriman tidak sesuai.")
        with session.lock:
            if batch <= session.last_batch:
                raise VerificationError("replay", "Kiriman frame berulang ditolak.", 409)
            session.last_batch = batch
            feedback: dict = {}
            for client_ms, data in frames:
                if session.frames >= settings.max_frames_per_session:
                    raise VerificationError("too_many_frames", "Terlalu banyak frame dalam satu sesi.")
                if client_ms <= session.last_client_ms:
                    raise VerificationError("frame_order", "Urutan waktu frame tidak wajar.")
                session.last_client_ms = client_ms
                feedback = self._process(session, _decode(data), client_ms)
            return {
                **feedback,
                "step": session.challenge.current,
                "step_index": session.challenge.index,
                "steps_total": len(session.challenge.sequence),
                "challenge_done": session.challenge.done,
                "ready": session.challenge.done and len(session.embeddings) >= self._needed(session),
                "seconds_left": max(0, int(session.expires - time.time())),
            }

    @staticmethod
    def _needed(session: Session) -> int:
        return 6 if session.purpose == "enrollment" else 3

    def _process(self, s: Session, item: tuple[np.ndarray, str], t: float) -> dict:
        image, digest = item
        s.frames += 1
        owner = self._frame_hashes.get(digest)
        if owner is not None:  # frame yang identik bit per bit tidak pernah dihasilkan kamera hidup
            s.duplicates += 1
        with self._lock:
            self._frame_hashes[digest] = s.id
            while len(self._frame_hashes) > 20000:
                self._frame_hashes.popitem(last=False)

        h, w = image.shape[:2]
        out: dict = {"faces": 0, "box": None, "frame": [w, h], "lighting": None, "quality": 0.0, "centered": False, "yaw": None, "liveness": None}
        faces = self.detector.detect(image)
        out["faces"] = len(faces)
        if not faces:
            s.no_face += 1
            return out
        face = faces[0]
        out["box"] = [round(v, 1) for v in face.box]
        if len(faces) > 1:
            s.multi_face += 1
            return out
        q = fr.quality(image, face)
        out.update(lighting=q["lighting"], quality=q["score"], centered=q["centered"], size=q["size"])
        s.qualities.append(q["score"])
        if q["lighting"] in ("dark", "bright"):
            s.bad_light += 1
        x, y, fw, fh = face.box
        s.centers.append((x + fw / 2, y + fh / 2, fw))
        head = self.landmarks.analyze(image)
        if head is None:
            return out
        out["yaw"] = round(head.yaw, 1)
        s.challenge.update(head.yaw, head.blink, t)

        if abs(head.yaw) <= CENTER_DEGREES and head.blink < 0.4:
            if q["score"] < s.min_quality:
                s.low_quality += 1
            else:
                score = self.passive.score(image, face.box)
                s.passive_scores.append(score)
                s.embeddings.append((q["score"], self.recognizer.embed(image, face)))
                if abs(head.yaw) < abs(s.frontal_yaw):
                    s.frontal_yaw, s.frontal_points = head.yaw, head.points
        elif abs(head.yaw) >= TURN_DEGREES and len(s.turned_points) < 12:
            s.turned_points.append(head.points)
        if s.passive_scores:
            out["liveness"] = round(float(np.median(s.passive_scores)), 3)
        return out

    # -- keputusan ------------------------------------------------------------------------------------------------

    def finalize(self, session_id: str, nonce: str, templates: list[list[float]], face_threshold: float, liveness_threshold: float) -> dict:
        try:
            session = self._get(session_id, nonce)
        except VerificationError as e:
            if e.code == "timeout":
                return {"session_id": session_id, "result": "verification_timeout", "passed": False, "model_version": MODEL_VERSION}
            raise
        self._drop(session_id)  # sekali pakai, apa pun hasilnya
        with session.lock:
            return self._decide(session, templates, face_threshold, liveness_threshold)

    def _decide(self, s: Session, templates: list[list[float]], face_threshold: float, liveness_threshold: float) -> dict:
        vectors = [e for _, e in s.embeddings]
        passive_score = float(np.median(s.passive_scores)) if s.passive_scores else 0.0
        depth = temporal.depth_score(s.frontal_points, s.turned_points)
        identity = temporal.identity_score(vectors)
        motion = temporal.motion_score(s.centers)
        temporal_score = temporal.combine(depth, identity, motion)
        active = s.challenge.index / len(s.challenge.sequence)
        liveness = round(0.6 * passive_score + 0.4 * temporal_score, 4)
        mean_quality = float(np.mean(s.qualities)) if s.qualities else 0.0
        similarity = None
        embedding = None
        if vectors:
            best = [e for _, e in sorted(s.embeddings, key=lambda p: -p[0])[:8]]
            embedding = np.mean(best, axis=0)
            embedding /= max(float(np.linalg.norm(embedding)), 1e-9)
            if templates:
                similarity = max(fr.cosine(embedding, np.asarray(t, dtype=np.float32)) for t in templates)

        n = max(s.frames, 1)
        if s.duplicates / n > 0.2:
            result = "liveness_failed"
        elif s.multi_face / n > 0.25:
            result = "multiple_faces"
        elif s.no_face / n > 0.6 or not s.qualities:
            result = "face_not_detected"
        elif not s.passive_scores and s.bad_light / n > 0.4:
            result = "poor_lighting"
        elif len(vectors) < self._needed(s) and s.low_quality:
            result = "low_quality"
        elif not s.challenge.done:
            result = "challenge_incomplete"
        elif len(vectors) < self._needed(s):
            result = "low_quality"
        elif passive_score < 0.5 or (depth is not None and depth < 0.25) or identity <= 0 or liveness < liveness_threshold:
            result = "liveness_failed"
        elif s.purpose != "enrollment" and (similarity is None or similarity < face_threshold):
            result = "face_mismatch"
        else:
            result = "passed"

        out = {
            "session_id": s.id,
            "purpose": s.purpose,
            "result": result,
            "passed": result == "passed",
            "similarity": None if similarity is None else round(similarity, 4),
            "liveness_score": liveness,
            "passive_score": round(passive_score, 4),
            "temporal_score": temporal_score,
            "active_score": round(active, 4),
            "quality_score": round(mean_quality, 4),
            "frames": s.frames,
            "frames_used": len(vectors),
            "details": {
                "depth": None if depth is None else round(depth, 4), "identity": round(identity, 4), "motion": round(motion, 4),
                "duplicates": s.duplicates, "no_face": s.no_face, "multiple_faces": s.multi_face, "duration_ms": int(max(s.last_client_ms, 0)),
            },
            "model_version": MODEL_VERSION,
        }
        if s.purpose == "enrollment" and result == "passed":
            out["embedding"] = [round(float(v), 6) for v in embedding]
            out["dimension"] = fr.EMBEDDING_DIM
        return out


def _digest(value: str) -> str:
    return hashlib.sha256(value.encode()).hexdigest()


def _decode(data: str) -> tuple[np.ndarray, str]:
    try:
        raw = base64.b64decode(data, validate=True)
    except ValueError as e:
        raise VerificationError("bad_frame", "Frame tidak dapat dibaca.") from e
    if len(raw) > settings.max_frame_bytes or raw[:2] != b"\xff\xd8":
        raise VerificationError("bad_frame", "Frame harus JPEG dengan ukuran wajar.")
    image = cv2.imdecode(np.frombuffer(raw, np.uint8), cv2.IMREAD_COLOR)
    if image is None or min(image.shape[:2]) < 200 or max(image.shape[:2]) > 1920:
        raise VerificationError("bad_frame", "Resolusi frame tidak didukung.")
    if max(image.shape[:2]) > 800:
        scale = 800 / max(image.shape[:2])
        image = cv2.resize(image, None, fx=scale, fy=scale, interpolation=cv2.INTER_AREA)
    return image, hashlib.sha256(raw).hexdigest()
