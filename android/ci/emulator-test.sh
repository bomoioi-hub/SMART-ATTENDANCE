#!/usr/bin/env bash
# Dijalankan di dalam emulator oleh .github/workflows/android.yml. Argumen: nomor API.
set -uo pipefail
API="$1"
APP=id.smartattendance.app
OUT=hasil; mkdir -p "$OUT"
LOG="$OUT/server.jsonl"; : > "$LOG"
python3 ci/server.py "$LOG" & SERVER=$!
trap 'kill $SERVER' EXIT
fail() { echo "GAGAL: $1"; adb logcat -d -t 400 > "$OUT/logcat.txt"; adb exec-out screencap -p > "$OUT/gagal.png"; cat "$LOG"; grep -E 'AndroidRuntime|FATAL' "$OUT/logcat.txt" | head -40; exit 1; }
seen() { for _ in $(seq 1 "$2"); do grep -q "$1" "$LOG" && return 0; sleep 1; done; return 1; }

adb install -r app/build/outputs/apk/debug/app-debug.apk || fail 'pemasangan'
adb logcat -c

# 1. Layar pertama: meminta alamat server.
adb shell am start -W -n $APP/.MainActivity
sleep 8
adb shell pidof $APP >/dev/null 2>&1 || adb shell ps | grep -q $APP || fail 'aplikasi berhenti saat dibuka'
adb shell uiautomator dump /sdcard/ui.xml >/dev/null 2>&1; adb shell cat /sdcard/ui.xml > "$OUT/ui.xml"
adb exec-out screencap -p > "$OUT/awal.png"
grep -q 'Hubungkan' "$OUT/ui.xml" || fail 'layar alamat server tidak tampil'
adb shell am force-stop $APP

# 2. Halaman server: kamera, lokasi, cookie, unduhan.
if [ "$API" -ge 23 ]; then
  for p in CAMERA ACCESS_FINE_LOCATION ACCESS_COARSE_LOCATION; do adb shell pm grant $APP android.permission.$p; done
  [ "$API" -le 28 ] && adb shell pm grant $APP android.permission.WRITE_EXTERNAL_STORAGE
fi
adb shell settings put secure location_mode 3 >/dev/null 2>&1
adb shell settings put secure location_providers_allowed +gps >/dev/null 2>&1
adb reverse tcp:8000 tcp:8000 || fail 'adb reverse'
adb shell am start -W -n $APP/.MainActivity --es server http://localhost:8000
if ! seen '"page"' 20; then
  # WebView bawaan emulator lama memunculkan saran pembaruan; pilih "Tetap lanjutkan".
  adb shell uiautomator dump /sdcard/ui.xml >/dev/null 2>&1; adb shell cat /sdcard/ui.xml > "$OUT/ui2.xml"
  grep -q 'Tetap lanjutkan' "$OUT/ui2.xml" || fail 'halaman server tidak dibuka'
  adb exec-out screencap -p > "$OUT/webview-lama.png"
  echo 'Peringatan WebView lama tampil sebagaimana mestinya.'
  B=$(sed 's/></>\n</g' "$OUT/ui2.xml" | grep 'Tetap lanjutkan' | sed -E 's/.*bounds="\[([0-9]+),([0-9]+)\]\[([0-9]+),([0-9]+)\]".*/\1 \2 \3 \4/')
  read -r a b c d <<< "$B"
  adb shell input tap $(((a + c) / 2)) $(((b + d) / 2))
  seen '"page"' 20 || fail 'halaman server tidak dibuka setelah peringatan'
fi
for _ in 1 2 3 4 5 6; do adb emu geo fix 98.6722 3.5952 >/dev/null; sleep 2; done
seen '"bridge"' 20 || fail 'JavaScript tidak berjalan'
grep -q '"function"' "$LOG" || fail 'jembatan cetak tidak ada'
seen '"camera' 20 || fail 'kamera tidak menjawab'
adb exec-out screencap -p > "$OUT/halaman.png"
seen '"gps"' 40 || fail 'lokasi tidak diterima'
if [ "$API" -ge 28 ]; then grep -q '"camera",' "$LOG" || fail 'kamera tidak dapat dibuka'; fi
grep -q '"mic","diberikan"' "$LOG" && fail 'mikrofon seharusnya ditolak'
seen '"download"' 40 || fail 'unduhan tidak diminta'
for _ in $(seq 1 25); do adb shell ls /sdcard/Download 2>/dev/null | grep -q laporan-uji && break; sleep 1; done
adb shell ls /sdcard/Download | grep -q laporan-uji || fail 'berkas unduhan tidak tersimpan'
grep '"download"' "$LOG" | tail -1 | grep -q '"cookie": true' || fail 'unduhan tidak membawa sesi'

# 3. Server mati: layar galat, bukan halaman kosong.
adb shell am force-stop $APP
adb reverse --remove-all
adb shell am start -W -n $APP/.MainActivity --es server http://localhost:8000
sleep 8
adb shell uiautomator dump /sdcard/ui.xml >/dev/null 2>&1; adb shell cat /sdcard/ui.xml > "$OUT/ui3.xml"
grep -q 'Tidak dapat terhubung' "$OUT/ui3.xml" || fail 'layar galat tidak tampil'
adb exec-out screencap -p > "$OUT/luring.png"
adb logcat -d | grep -A25 'FATAL EXCEPTION' | grep -q $APP && fail 'ada crash di logcat'
echo "LULUS pada API $API"; cat "$LOG"
