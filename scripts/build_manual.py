"""Membuat docs/buku-panduan.html dan docs/buku-panduan.pdf dari berkas docs/panduan/*.md.

    pip install markdown
    python scripts/build_manual.py

PDF dicetak dengan Chrome atau Edge yang terpasang. Bila tidak ada, buka berkas HTML lalu cetak ke PDF.
"""
import base64
import re
import shutil
import subprocess
from pathlib import Path

import markdown

ROOT = Path(__file__).resolve().parent.parent
DOCS = ROOT / "docs"
BROWSERS = ["google-chrome", "chromium", "chrome", "msedge", r"C:\Program Files\Google\Chrome\Application\chrome.exe", r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"]
CSS = """
@page { size: A4; margin: 20mm 18mm 20mm; @bottom-center { content: counter(page); font: 9pt sans-serif; color: #56635c; } }
@page cover { margin: 0; @bottom-center { content: none; } }
body { font: 10.8pt/1.6 'Plus Jakarta Sans', 'Segoe UI', sans-serif; color: #16201b; margin: 0; }
.cover { page: cover; height: 297mm; box-sizing: border-box; background: #0a5a41; color: #fff; padding: 34mm 24mm; display: flex; flex-direction: column; justify-content: space-between; }
.cover h1 { font-size: 34pt; line-height: 1.12; margin: 8mm 0 4mm; border: 0; padding: 0; color: #fff; break-before: auto; } .cover p { margin: 0; font-size: 12.5pt; max-width: 120mm; } .cover img { width: 22mm; }
h1 { font-size: 21pt; line-height: 1.2; color: #0a5a41; break-before: page; margin: 0 0 5mm; } h2 { font-size: 13.5pt; margin: 8mm 0 2mm; break-after: avoid; }
p, li { orphans: 3; widows: 3; } img { max-width: 100%; border: .3mm solid #d5ddd9; border-radius: 2mm; } figure { margin: 4mm 0 5mm; break-inside: avoid; text-align: center; } figure img { max-height: 84mm; } figure.phone img { max-height: 105mm; } figcaption { font-size: 9pt; color: #56635c; margin-top: 1.5mm; }
.toc { break-before: page; } .toc h1 { break-before: auto; } .toc ol { padding-left: 6mm; } .toc li { margin: 2.5mm 0; font-size: 12pt; } .toc a { color: inherit; text-decoration: none; } code { font-size: 9.6pt; background: #eef2f0; padding: 0 1mm; border-radius: 1mm; }
"""


def data_uri(path: Path) -> str:
    kind = {"png": "image/png", "svg": "image/svg+xml", "woff2": "font/woff2"}[path.suffix[1:]]
    return f"data:{kind};base64,{base64.b64encode(path.read_bytes()).decode()}"


chapters, toc = [], []
for i, f in enumerate(sorted((DOCS / "panduan").glob("*.md")), 1):
    html = markdown.markdown(f.read_text(encoding="utf-8"), extensions=["tables"])
    title = re.search(r"<h1>(.*?)</h1>", html)[1]
    html = html.replace("<h1>", f'<h1 id="b{i}">', 1)
    html = re.sub(r'<p><img alt="(.*?)" src="\.\./(.*?)" /></p>', lambda m: f'<figure class="{"phone" if "ponsel" in m[2] else ""}"><img src="{data_uri(DOCS / m[2])}" alt="{m[1]}"><figcaption>{m[1]}</figcaption></figure>', html)
    chapters.append(html)
    toc.append(f'<li><a href="#b{i}">{title}</a></li>')

font = data_uri(ROOT / "public/vendor/fonts/plus-jakarta-sans.woff2")
page = f"""<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Buku Panduan SMART ATTENDANCE AI</title>
<style>@font-face {{ font-family: 'Plus Jakarta Sans'; src: url({font}); font-weight: 200 800; }}{CSS}</style></head><body>
<section class="cover"><div><img src="{data_uri(ROOT / 'public/icons/icon.svg')}" alt=""><h1>Buku Panduan Pengguna</h1><p>SMART ATTENDANCE AI, sistem absensi pegawai dengan kamera langsung, verifikasi wajah, dan batas wilayah.</p></div><p>Versi 1.0.0, Desember 2026</p></section>
<section class="toc"><h1>Isi</h1><ol>{''.join(toc)}</ol><p>Tangkapan layar diambil dari aplikasi dengan data demo sintetis. Peta tampak tanpa jalan karena lingkungan pengambilan gambar tidak terhubung ke server peta. Potret pada halaman kamera adalah foto resmi NASA di domain publik.</p></section>
{''.join(chapters)}</body></html>"""
out = DOCS / "buku-panduan.html"
out.write_text(page, encoding="utf-8")
browser = next((b for b in BROWSERS if shutil.which(b) or Path(b).is_file()), None)
if browser:
    subprocess.run([browser, "--headless=new", "--no-sandbox", "--disable-gpu", "--no-pdf-header-footer", f"--print-to-pdf={DOCS / 'buku-panduan.pdf'}", out.as_uri()], check=True, capture_output=True)
    print("docs/buku-panduan.pdf dibuat")
else:
    print("Browser tidak ditemukan. Buka docs/buku-panduan.html lalu cetak ke PDF.")
