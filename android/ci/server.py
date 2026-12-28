"""Server uji untuk emulator: mencatat apa yang benar-benar dilakukan aplikasi. Halamannya memakai JavaScript lama
supaya tetap berjalan pada WebView bawaan emulator Android 5."""
import http.server
import json
import sys

LOG = open(sys.argv[1], 'a', buffering=1)
PAGE = b"""<!doctype html><meta name=viewport content="width=device-width"><title>Uji</title><body><h1>Uji aplikasi</h1><video id=v muted playsinline></video><script>
function send(k, v) { var x = new XMLHttpRequest(); x.open('POST', '/result'); x.send(JSON.stringify([k, v])); }
send('engine', navigator.userAgent);
send('bridge', typeof AndroidApp !== 'undefined' && typeof AndroidApp.print);
if (navigator.geolocation) navigator.geolocation.watchPosition(function (p) { if (!window.ada) { window.ada = 1; setTimeout(function () { location.href = '/laporan'; }, 12000); send('gps', [p.coords.latitude, p.coords.longitude]); } }, function (e) { send('gps_error', e.code + ' ' + e.message); }, { enableHighAccuracy: true, timeout: 60000 });
if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: 'user' } }).then(function (s) {
  var v = document.getElementById('v'); v.srcObject = s; v.play();
  v.onplaying = function () { send('camera', [v.videoWidth, v.videoHeight]); };
}, function (e) { send('camera_error', e.name); }); else send('camera_error', 'mediaDevices tidak ada');
navigator.mediaDevices && navigator.mediaDevices.getUserMedia && navigator.mediaDevices.getUserMedia({ audio: true }).then(function () { send('mic', 'diberikan'); }, function (e) { send('mic', e.name); });
</script>"""


class Handler(http.server.BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def reply(self, body, kind='text/html', extra=()):
        self.send_response(200)
        self.send_header('Content-Type', kind)
        self.send_header('Content-Length', str(len(body)))
        for k, v in extra:
            self.send_header(k, v)
        self.end_headers()
        self.wfile.write(body)

    def do_GET(self):
        if self.path == '/laporan':
            agent = self.headers.get('User-Agent', '')
            LOG.write(json.dumps(['download', {'cookie': 'sesi=uji' in (self.headers.get('Cookie') or ''), 'app': 'SmartAttendanceAndroid' in agent}]) + '\n')
            return self.reply(b'%PDF-1.4 uji', 'application/pdf', [('Content-Disposition', 'attachment; filename="laporan-uji.pdf"')])
        if self.path == '/':
            LOG.write(json.dumps(['page', True]) + '\n')
            return self.reply(PAGE, extra=[('Set-Cookie', 'sesi=uji; HttpOnly; Path=/')])
        self.send_error(404)

    def do_POST(self):
        body = self.rfile.read(int(self.headers.get('Content-Length', 0)))
        LOG.write(body.decode() + '\n')
        self.reply(b'ok')


http.server.ThreadingHTTPServer(('127.0.0.1', 8000), Handler).serve_forever()
