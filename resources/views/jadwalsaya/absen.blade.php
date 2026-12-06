@extends('layouts.presensi')

@section('header')
<div class="appHeader text-light" style="background: linear-gradient(135deg, #092c9f 0%, #004aad 100%);">
    <div class="left">
        <a href="/jadwalsaya" class="headerButton">
            <ion-icon name="chevron-back-outline"></ion-icon>
        </a>
    </div>
    <div class="pageTitle">Absen Mapel</div>
    <div class="right"></div>
</div>

<style>
    .webcam-capture, .webcam-capture video {
        display: inline-block; width: 100% !important; margin: auto; height: auto !important; border-radius: 15px;
    }
    .webcam-capture { position: relative; }
    #map { height: 240px; border-radius: 12px; border: 2px solid #edebe9; margin-bottom: 90px; }
    .info-mapel {
        background-color: #27272783; position: absolute; top: 65px; right: 10px; z-index: 9999;
        max-width: 170px; border-radius: 10px; padding: 6px 8px;
    }
    .info-mapel p { color: #fff; font-size: 13px; margin: 0; line-height: 1.35; }
    .face-status {
        position: absolute; top: 10px; left: 10px; padding: 5px 10px; border-radius: 5px; z-index: 100;
        font-weight: bold; background-color: rgba(255, 193, 7, 0.7); color: white;
    }
    #takeabsen:disabled { opacity: 0.6; cursor: not-allowed; }
    .face-tips {
        background: linear-gradient(135deg, #1e3a8a, #3b82f6); color: white; padding: 8px 14px; border-radius: 10px;
        font-size: 12px; margin-top: 8px; display: none; align-items: center; gap: 8px;
    }
    .face-tips.show { display: flex; }
    .pulsing-blue-dot {
        width: 14px; height: 14px; border-radius: 50%; background-color: #1e74fd; border: 2px solid #fff;
        box-shadow: 0 0 4px rgba(0, 0, 0, 0.4); position: relative;
    }
    .pulsing-blue-dot::after {
        content: ''; width: 30px; height: 30px; border-radius: 50%; background-color: rgba(30, 116, 253, 0.4);
        position: absolute; top: -10px; left: -10px; animation: pulse-dot-location 1.8s infinite ease-in-out;
    }
    @keyframes pulse-dot-location { 0% { transform: scale(0.6); opacity: 1; } 100% { transform: scale(1.6); opacity: 0; } }
</style>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.3/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.3/dist/leaflet.js"></script>
{{-- face-api & model disimpan lokal (versi 1.7.15) agar tidak bergantung CDN yang lambat --}}
<script src="{{ asset('assets/face-api/face-api.js') }}"></script>
@endsection

@section('content')
<div class="row" style="margin-top: 60px">
    <div class="col">
        <input type="hidden" id="lokasi">
        <div class="webcam-capture"></div>
        <canvas id="faceOverlayCanvas" style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; border-radius: 15px; pointer-events: none; z-index: 50;"></canvas>
        <div class="face-status">Memuat sistem verifikasi...</div>
        <div class="face-tips" id="faceTips"><span>💡</span><span id="tipText"></span></div>
    </div>
</div>

<div class="info-mapel">
    <p id="jam"></p>
    <p><strong>{{ $jadwal->mapel->nama_mapel ?? '-' }}</strong></p>
    <p>Kelas {{ $jadwal->kelas->nama_kelas ?? $jadwal->kode_kelas }}</p>
    <p style="font-size: 12px; font-weight: 600; color: #fbbf24;">
        {{ substr($jadwal->jam_mulai, 0, 5) }} - {{ substr($jadwal->jam_selesai, 0, 5) }}
    </p>
</div>

<div class="row">
    <div class="col">
        <button id="takeabsen" class="btn btn-primary btn-block" disabled>
            <ion-icon name="hourglass-outline"></ion-icon>
            <span class="btn-text">Memuat Sistem...</span>
        </button>
    </div>
</div>

<div class="row mt-2">
    <div class="col">
        <div id="map"></div>
    </div>
</div>

<audio id="notifikasi_in"><source src="{{ asset('assets/sound/notifikasi_in.mp3') }}" type="audio/mpeg"></audio>
<audio id="radius_sound"><source src="{{ asset('assets/sound/radius.mp3') }}" type="audio/mpeg"></audio>
@endsection

@push('myscript')
<script>
    const statusFaceId = {{ (int) ($karyawan->status_face_id ?? 1) }};
    const masterDescriptor = {!! $karyawan->face_descriptor ?: 'null' !!};
    const takeabsenBtn = document.getElementById('takeabsen');
    const faceStatus = document.querySelector('.face-status');

    const lokKantor = "{{ $lok_kantor->lokasi_cabang ?? '0,0' }}".split(',').map(parseFloat);
    const radiusKantor = parseFloat("{{ $lok_kantor->radius_cabang ?? 0 }}");

    const MODEL_URL = "{{ asset('assets/face-api/model') }}/";
    const detectorOptions = new faceapi.TinyFaceDetectorOptions({ inputSize: 224, scoreThreshold: 0.3 });

    // Model AI dimuat dari server sendiri, lalu SEMUA jaringan (detektor, landmark, pengenal wajah)
    // "dipanaskan" sekali di canvas kosong. Tanpa ini, GPU baru mengompilasi jaringan landmark &
    // pengenal saat wajah pertama kali muncul sehingga layar tertahan lama di "Mendeteksi wajah...".
    const aiReadyPromise = (async () => {
        await Promise.all([
            faceapi.nets.tinyFaceDetector.loadFromUri(MODEL_URL),
            faceapi.nets.faceLandmark68Net.loadFromUri(MODEL_URL),
            faceapi.nets.faceRecognitionNet.loadFromUri(MODEL_URL)
        ]);
        if (statusFaceId != 0) {
            faceStatus.textContent = 'Menyiapkan AI pengenal wajah...';
        }
        const dummy = document.createElement('canvas');
        dummy.width = dummy.height = 160;
        try {
            await faceapi.detectSingleFace(dummy, detectorOptions);
            await faceapi.detectFaceLandmarks(dummy);
            await faceapi.computeFaceDescriptor(dummy);
        } catch (e) {
            console.log('Warm-up error:', e);
        }
    })();

    let faceVerified = (statusFaceId == 0);
    let locationFetched = false;
    let lastSuccessTime = 0;
    let isProcessing = false;
    let isSubmitting = false;

    function setButton(icon, text, enabled) {
        takeabsenBtn.querySelector('ion-icon').setAttribute('name', icon);
        takeabsenBtn.querySelector('.btn-text').textContent = text;
        if (enabled) takeabsenBtn.removeAttribute('disabled'); else takeabsenBtn.setAttribute('disabled', 'disabled');
    }

    function updateButtonState() {
        if (isSubmitting) return;
        if (faceVerified && locationFetched) setButton('camera-outline', 'Absen & Mulai Mengajar', true);
        else if (!locationFetched) setButton('hourglass-outline', 'Mendapatkan GPS...', false);
        else setButton('hourglass-outline', 'Memverifikasi Wajah...', false);
    }

    async function initFaceMatching() {
        if (statusFaceId == 0) {
            faceStatus.textContent = 'Verifikasi Face ID Dinonaktifkan';
            faceStatus.style.backgroundColor = 'rgba(13, 110, 253, 0.85)';
            updateButtonState();
            return;
        }
        if (!masterDescriptor) {
            faceStatus.textContent = 'Face ID belum terdaftar! Silakan daftarkan di menu Profil.';
            faceStatus.style.backgroundColor = 'rgba(220, 53, 69, 0.7)';
            setButton('ban-outline', 'Face ID Diperlukan', false);
            return;
        }

        faceStatus.textContent = 'Memuat AI pengenal wajah...';
        const [, video] = await Promise.all([
            aiReadyPromise,
            new Promise((resolve) => {
                const check = setInterval(() => {
                    const v = document.querySelector('.webcam-capture video');
                    if (v && !v.paused && v.readyState >= 2) { clearInterval(check); resolve(v); }
                }, 100);
            })
        ]);

        updateButtonState();
        faceStatus.textContent = 'Mendeteksi wajah...';

        const faceCanvas = document.getElementById('faceOverlayCanvas');
        const faceCtx = faceCanvas.getContext('2d');
        const faceTips = document.getElementById('faceTips');
        const tipText = document.getElementById('tipText');
        const tips = [
            'Pastikan ruangan cukup terang',
            'Hadap ke kamera secara langsung',
            'Hindari posisi membelakangi cahaya (backlight)',
            'Coba mendekat sedikit ke kamera',
            'Lepaskan kacamata hitam atau masker jika ada',
            'Pastikan lensa kamera tidak terhalang atau kotor'
        ];
        let failCount = 0;
        let errorCount = 0;

        function gagalDeteksi(text) {
            if (Date.now() - lastSuccessTime <= 1500) return; // grace period agar tidak berkedip
            faceStatus.textContent = text;
            faceStatus.style.backgroundColor = text.startsWith('⚠') ? 'rgba(220, 53, 69, 0.7)' : 'rgba(255, 193, 7, 0.7)';
            faceVerified = false;
            updateButtonState();
            failCount++;
            if (failCount >= 3) {
                tipText.textContent = tips[Math.floor(failCount / 5) % tips.length];
                faceTips.classList.add('show');
            }
        }

        const runDetection = async () => {
            if (isProcessing) return;
            isProcessing = true;
            if (video.videoWidth && video.videoHeight) {
                faceCanvas.width = video.videoWidth;
                faceCanvas.height = video.videoHeight;
            }
            faceCtx.clearRect(0, 0, faceCanvas.width, faceCanvas.height);

            try {
                const det = await faceapi.detectSingleFace(video, detectorOptions).withFaceLandmarks().withFaceDescriptor();
                if (det) {
                    const isMatch = faceapi.euclideanDistance(det.descriptor, masterDescriptor) < 0.55;
                    const { x, y, width: w, height: h } = det.detection.box;
                    const c = 25;
                    faceCtx.strokeStyle = isMatch ? '#28a745' : '#dc3545';
                    faceCtx.lineWidth = 3;
                    faceCtx.beginPath();
                    faceCtx.moveTo(x, y + c); faceCtx.lineTo(x, y); faceCtx.lineTo(x + c, y);
                    faceCtx.moveTo(x + w - c, y); faceCtx.lineTo(x + w, y); faceCtx.lineTo(x + w, y + c);
                    faceCtx.moveTo(x + w, y + h - c); faceCtx.lineTo(x + w, y + h); faceCtx.lineTo(x + w - c, y + h);
                    faceCtx.moveTo(x + c, y + h); faceCtx.lineTo(x, y + h); faceCtx.lineTo(x, y + h - c);
                    faceCtx.stroke();

                    if (isMatch) {
                        lastSuccessTime = Date.now();
                        faceStatus.textContent = '✓ Identitas Terverifikasi';
                        faceStatus.style.backgroundColor = 'rgba(40, 167, 69, 0.7)';
                        faceVerified = true;
                        updateButtonState();
                        faceTips.classList.remove('show');
                        failCount = 0;
                    } else {
                        gagalDeteksi('⚠ Wajah Tidak Cocok');
                    }
                } else {
                    gagalDeteksi('Posisikan Wajah ke Kamera');
                }
                errorCount = 0;
            } catch (e) {
                console.log('Detection error:', e);
                // Jangan diam-diam macet: tampilkan bila error terus berulang
                if (++errorCount >= 5) {
                    faceStatus.textContent = 'Gagal memproses kamera. Muat ulang halaman.';
                    faceStatus.style.backgroundColor = 'rgba(220, 53, 69, 0.7)';
                }
            }
            isProcessing = false;
            setTimeout(runDetection, 150);
        };
        runDetection();
    }

    Webcam.set({ height: 480, width: 640, image_format: 'jpeg', jpeg_quality: 80 });
    Webcam.attach('.webcam-capture');
    initFaceMatching();

    // Jam digital
    (function tick() {
        const d = new Date(), p = n => String(n).padStart(2, '0');
        document.getElementById('jam').textContent = p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
        setTimeout(tick, 1000);
    })();

    // Peta & GPS
    let map, marker, circle;

    function calculateDistance(lat1, lon1, lat2, lon2) {
        const R = 6371e3, toRad = v => v * Math.PI / 180;
        const a = Math.sin(toRad(lat2 - lat1) / 2) ** 2 +
                  Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(toRad(lon2 - lon1) / 2) ** 2;
        return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function initMap() {
        map = L.map('map').setView(lokKantor, 17);
        L.tileLayer('http://{s}.google.com/vt/lyrs=m&x={x}&y={y}&z={z}', { maxZoom: 20, subdomains: ['mt0', 'mt1', 'mt2', 'mt3'] }).addTo(map);
        marker = L.marker([0, 0], {
            icon: L.divIcon({ className: 'custom-div-icon', html: "<div class='pulsing-blue-dot'></div>", iconSize: [30, 30], iconAnchor: [15, 15] })
        }).addTo(map);
        L.marker(lokKantor).addTo(map).bindPopup('<b>Lokasi Sekolah</b>');
        circle = L.circle(lokKantor, { color: '#ef4444', fillColor: '#ef4444', fillOpacity: 0.15, radius: radiusKantor }).addTo(map);
        setTimeout(() => map.invalidateSize(), 500);
    }

    function updatePosition(position) {
        const lat = position.coords.latitude, lng = position.coords.longitude;
        document.getElementById('lokasi').value = lat + ',' + lng;
        locationFetched = true;
        updateButtonState();

        const distance = calculateDistance(lat, lng, lokKantor[0], lokKantor[1]);
        const inside = distance <= radiusKantor;
        if (map) {
            map.invalidateSize();
            marker.setLatLng([lat, lng]).bindPopup('<b>Lokasi Anda</b><br>Jarak: ' + Math.round(distance) + 'm dari sekolah').openPopup();
            const color = inside ? '#10b981' : '#ef4444';
            circle.setStyle({ color: color, fillColor: color, fillOpacity: inside ? 0.25 : 0.15 });
            map.setView([lat, lng], 17);
        }
    }

    if (navigator.geolocation) {
        initMap();
        navigator.geolocation.watchPosition(updatePosition, e => console.log('GPS error: ' + e.message), {
            enableHighAccuracy: true, timeout: 5000, maximumAge: 0
        });
    }

    // Kirim absen
    $('#takeabsen').on('click', function () {
        if (takeabsenBtn.hasAttribute('disabled') || isSubmitting) return;
        isSubmitting = true;
        const btn = $(this);
        btn.prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Memproses...');

        Webcam.snap(function (uri) {
            $.ajax({
                type: 'POST',
                url: '/jadwalsaya/{{ $jadwal->id }}/store',
                data: { _token: "{{ csrf_token() }}", image: uri, lokasi: $('#lokasi').val() },
                dataType: 'json',
                success: function (res) {
                    document.getElementById('notifikasi_in').play();
                    Swal.fire({ title: 'Berhasil!', text: res.message, icon: 'success' });
                    setTimeout(() => location.href = '/jadwalsaya', 2500);
                },
                error: function (xhr) {
                    const res = xhr.responseJSON || {};
                    if (res.type === 'radius') document.getElementById('radius_sound').play();
                    Swal.fire({ title: 'Gagal!', text: res.message || 'Terjadi kesalahan jaringan. Silakan coba lagi.', icon: 'error' });
                    isSubmitting = false;
                    btn.html('<ion-icon name="camera-outline"></ion-icon> <span class="btn-text">Absen & Mulai Mengajar</span>');
                    updateButtonState();
                }
            });
        });
    });
</script>
@endpush
