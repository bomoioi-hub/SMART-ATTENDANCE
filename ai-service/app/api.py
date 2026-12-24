"""Titik akhir FastAPI. Seluruh rute /v1 mewajibkan tanda tangan HMAC dan setiap jawabannya ditandatangani."""
from __future__ import annotations

import hashlib
import time
from contextlib import asynccontextmanager
from typing import Annotated

from fastapi import APIRouter, Depends, FastAPI, Request
from fastapi.concurrency import run_in_threadpool
from fastapi.responses import JSONResponse, Response
from pydantic import BaseModel, Field

from analytics import engine as analytics
from app.config import settings
from app.security import require_service_signature, sign
from geospatial import geometry
from services.verification import MODEL_VERSION, VerificationError, VerificationService

service: VerificationService | None = None
started = time.time()


@asynccontextmanager
async def lifespan(_: FastAPI):
    global service
    service = VerificationService()
    yield


app = FastAPI(title="SMART ATTENDANCE AI — AI Service", version="1.0.0", lifespan=lifespan, docs_url=None, redoc_url=None, openapi_url=None)
v1 = APIRouter(prefix="/v1", dependencies=[Depends(require_service_signature)])


class OpenSession(BaseModel):
    session_id: str = Field(min_length=36, max_length=36)
    nonce: str = Field(min_length=32, max_length=128)
    purpose: str = Field(max_length=30)
    sequence: list[str] = Field(min_length=1, max_length=6)
    ttl: int = Field(ge=10, le=600)
    min_quality: float = Field(ge=0, le=1)


class Frame(BaseModel):
    t: float = Field(ge=0, le=3_600_000)
    data: str = Field(max_length=600_000)


class Frames(BaseModel):
    nonce: str
    batch: int = Field(ge=1)
    frames: list[Frame]


class Finalize(BaseModel):
    nonce: str
    templates: list[Annotated[list[float], Field(min_length=128, max_length=512)]] = Field(default=[], max_length=5)
    face_threshold: float = Field(ge=0, le=1)
    liveness_threshold: float = Field(ge=0, le=1)


class TrainLate(BaseModel):
    rows: list[dict] = Field(max_length=500_000)
    min_samples: int = Field(ge=100)
    min_days: int = Field(ge=10)


class Predict(BaseModel):
    version: str
    rows: list[dict] = Field(min_length=1, max_length=50_000)


class Rows(BaseModel):
    rows: list[dict] = Field(max_length=50_000)


class PointCheck(BaseModel):
    geometry: dict
    latitude: float = Field(ge=-90, le=90)
    longitude: float = Field(ge=-180, le=180)


@app.middleware("http")
async def sign_response(request: Request, call_next):
    response = await call_next(request)
    if not request.url.path.startswith("/v1") or len(settings.secret) < 32:
        return response
    body = b"".join([chunk async for chunk in response.body_iterator])
    signature = sign(settings.secret, request.headers.get("x-nonce", ""), str(response.status_code), hashlib.sha256(body).hexdigest())
    headers = {k: v for k, v in response.headers.items() if k.lower() != "content-length"}
    return Response(body, response.status_code, {**headers, "x-response-signature": signature}, response.media_type)


@app.exception_handler(VerificationError)
async def on_verification_error(_: Request, e: VerificationError):
    return JSONResponse({"code": e.code, "message": e.message}, e.status)


@app.exception_handler(analytics.NotEnoughData)
async def on_not_enough(_: Request, e: analytics.NotEnoughData):
    return JSONResponse({"code": "insufficient_data", "message": str(e)}, 422)


@app.get("/health")
async def health():
    return {"status": "ok" if service and len(settings.secret) >= 32 else "degraded"}


@v1.get("/status")
async def status():
    return {"status": "ok", "model_version": MODEL_VERSION, "uptime": int(time.time() - started), "active_sessions": service.active_sessions}


@v1.post("/sessions", status_code=201)
async def open_session(body: OpenSession):
    service.open(**body.model_dump())
    return {"session_id": body.session_id}


@v1.post("/sessions/{session_id}/frames")
async def frames(session_id: str, body: Frames):
    return await run_in_threadpool(service.add_frames, session_id, body.nonce, body.batch, [(f.t, f.data) for f in body.frames])


@v1.post("/sessions/{session_id}/finalize")
async def finalize(session_id: str, body: Finalize):
    return await run_in_threadpool(service.finalize, session_id, body.nonce, body.templates, body.face_threshold, body.liveness_threshold)


@v1.post("/analytics/late/train")
async def train_late(body: TrainLate):
    return await run_in_threadpool(analytics.train_late, body.rows, body.min_samples, body.min_days)


@v1.post("/analytics/late/predict")
async def predict_late(body: Predict):
    try:
        return {"predictions": await run_in_threadpool(analytics.predict_late, body.version, body.rows)}
    except FileNotFoundError:
        return JSONResponse({"code": "model_missing", "message": "Berkas model tidak ditemukan. Latih ulang model."}, 404)


@v1.post("/analytics/anomalies")
async def anomalies(body: Rows):
    return {"anomalies": await run_in_threadpool(analytics.profile_anomalies, body.rows)}


@v1.post("/analytics/clusters")
async def clusters(body: Rows):
    return await run_in_threadpool(analytics.clusters, body.rows)


@v1.post("/geo/contains")
async def geo_contains(body: PointCheck):
    return {"inside": geometry.contains(body.geometry, body.latitude, body.longitude)}


app.include_router(v1)
