"""Autentikasi antarlayanan: HMAC-SHA256 atas metode, path, waktu, nonce, dan isi permintaan."""
from __future__ import annotations

import hashlib
import hmac
import threading
import time
from collections import OrderedDict

from fastapi import HTTPException, Request

from app.config import settings


def sign(secret: str, *parts: str) -> str:
    return hmac.new(secret.encode(), "\n".join(parts).encode(), hashlib.sha256).hexdigest()


class NonceCache:
    """Menolak nonce yang sudah pernah dipakai dalam jendela waktu tanda tangan."""

    def __init__(self, ttl: int) -> None:
        self._ttl = ttl
        self._seen: OrderedDict[str, float] = OrderedDict()
        self._lock = threading.Lock()

    def add(self, nonce: str) -> bool:
        now = time.time()
        with self._lock:
            while self._seen and next(iter(self._seen.values())) < now - self._ttl:
                self._seen.popitem(last=False)
            if nonce in self._seen:
                return False
            self._seen[nonce] = now
            return True


_nonces = NonceCache(ttl=settings.clock_skew_seconds * 3)


async def require_service_signature(request: Request) -> None:
    if len(settings.secret) < 32:
        raise HTTPException(503, "AI_SERVICE_SECRET belum dikonfigurasi (minimal 32 karakter).")
    ts = request.headers.get("x-timestamp", "")
    nonce = request.headers.get("x-nonce", "")
    given = request.headers.get("x-signature", "")
    if not ts.isdigit() or abs(time.time() - int(ts)) > settings.clock_skew_seconds or not 16 <= len(nonce) <= 64:
        raise HTTPException(401, "Permintaan kedaluwarsa atau tidak lengkap.")
    body = await request.body()
    expected = sign(settings.secret, request.method, request.url.path, ts, nonce, hashlib.sha256(body).hexdigest())
    if not hmac.compare_digest(expected, given):
        raise HTTPException(401, "Tanda tangan layanan tidak valid.")
    if not _nonces.add(nonce):
        raise HTTPException(409, "Nonce sudah dipakai.")
