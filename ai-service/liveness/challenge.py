"""Mesin challenge-response. Urutan langkah ditentukan server Laravel; penilaiannya hanya di sini.

Satu langkah baru dinilai setelah langkah sebelumnya selesai, sehingga gerakan yang tidak diminta tidak dihitung.
"""
from __future__ import annotations

from dataclasses import dataclass, field

BLINK_CLOSED = 0.50
BLINK_OPEN = 0.30
TURN_DEGREES = 18.0
CENTER_DEGREES = 12.0
STEPS = ("blink", "turn_left", "turn_right", "center")


@dataclass
class ChallengeState:
    sequence: list[str]
    index: int = 0
    _phase: int = 0
    _hold: int = 0
    completed_at: list[float] = field(default_factory=list)

    @property
    def done(self) -> bool:
        return self.index >= len(self.sequence)

    @property
    def current(self) -> str | None:
        return None if self.done else self.sequence[self.index]

    def update(self, yaw: float, blink: float, t: float) -> None:
        step = self.current
        if step is None:
            return
        if step == "blink":
            # Harus terbuka -> tertutup -> terbuka, sambil menghadap kamera.
            if abs(yaw) > 25:
                return
            if self._phase == 0 and blink < BLINK_OPEN:
                self._phase = 1
            elif self._phase == 1 and blink > BLINK_CLOSED:
                self._phase = 2
            elif self._phase == 2 and blink < BLINK_OPEN:
                self._advance(t)
        elif step in ("turn_left", "turn_right"):
            direction = 1 if step == "turn_left" else -1
            if self._phase == 0:
                if yaw * direction < TURN_DEGREES * 0.6:  # mulai dari posisi yang belum menoleh ke arah itu
                    self._phase = 1
                return
            self._hold = self._hold + 1 if yaw * direction >= TURN_DEGREES else 0
            if self._hold >= 2:
                self._advance(t)
        elif step == "center":
            self._hold = self._hold + 1 if abs(yaw) <= CENTER_DEGREES else 0
            if self._hold >= 3:
                self._advance(t)

    def _advance(self, t: float) -> None:
        self.completed_at.append(t)
        self.index += 1
        self._phase = 0
        self._hold = 0
