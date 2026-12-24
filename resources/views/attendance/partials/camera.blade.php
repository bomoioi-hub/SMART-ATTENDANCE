{{-- Bingkai kamera bersama untuk absensi dan registrasi wajah --}}
<div class="cam" id="camera-box">
    <video id="video" playsinline muted aria-label="Pratinjau kamera"></video>
    <canvas id="overlay" aria-hidden="true"></canvas>
    <div class="idle" id="idle"><i class="bi bi-camera-video"></i><p>{{ $idle }}</p></div>
    <div id="live" hidden><div class="bar" id="bar"></div><div class="left" id="left"></div>
        <div class="prompt" aria-live="assertive"><i id="step-icon" class="bi bi-person-bounding-box" aria-hidden="true"></i><div><b id="step-title">Hadap kamera</b><span id="step-help">Posisikan wajah di tengah bingkai.</span></div></div>
    </div>
</div>
