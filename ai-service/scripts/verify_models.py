"""Memeriksa keutuhan berkas model terhadap models/SHA256SUMS."""
import hashlib
import sys
from pathlib import Path

folder = Path(__file__).resolve().parent.parent / "models"
bad = 0
for line in (folder / "SHA256SUMS").read_text().splitlines():
    digest, name = line.split()
    path = folder / name
    ok = path.is_file() and hashlib.sha256(path.read_bytes()).hexdigest() == digest
    print(f"  {'OK   ' if ok else 'RUSAK'} {name}")
    bad += not ok
sys.exit(1 if bad else 0)
