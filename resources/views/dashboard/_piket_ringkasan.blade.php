{{-- Dashboard Petugas Piket: ringkasan monitoring absen mapel hari ini --}}
        {{-- Widget Ringkasan Piket (Gantikan Leaderboard) --}}
        <div class="divider mt-4" style="display: flex; align-items: center; text-align: center; padding: 0 16px;">
            <div style="flex: 1; height: 1px; background: linear-gradient(to right, transparent, #cbd5e1);"></div>
            <span style="padding: 0 15px; color: #64748b; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.5px; white-space: nowrap;">
                Monitoring Piket Hari Ini
            </span>
            <div style="flex: 1; height: 1px; background: linear-gradient(to left, transparent, #cbd5e1);"></div>
        </div>

        <div class="section mt-2">
            <a href="/piket/monitoring" style="text-decoration: none;">
                <div class="card" style="border-radius: 15px; background: linear-gradient(135deg, #1e3a5f 0%, #2563eb 100%); border: none; box-shadow: 0 4px 20px rgba(30, 58, 138, 0.25); overflow: hidden;">
                    <div class="card-body" style="padding: 18px 15px;">
                        <div class="d-flex align-items-center mb-3">
                            <div style="flex-shrink: 0; width: 45px; height: 45px; background: rgba(255,255,255,0.2); backdrop-filter: blur(10px); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-right: 12px; border: 1px solid rgba(255,255,255,0.3);">
                                <ion-icon name="eye-outline" style="font-size: 22px; color: white;"></ion-icon>
                            </div>
                            <div>
                                <div style="font-size: 14px; font-weight: 700; color: white;">Monitoring Mapel Hari Ini</div>
                                <div style="font-size: 11px; color: rgba(255,255,255,0.7);">Status absen mapel guru per jam pelajaran</div>
                            </div>
                        </div>
                        @if($ringkasanPiket)
                        <div class="row text-center" style="margin: 0 -4px;">
                            <div class="col-4" style="padding: 0 4px;">
                                <div style="background: rgba(255,255,255,0.15); border-radius: 10px; padding: 10px 4px;">
                                    <div style="font-size: 20px; font-weight: 800; color: white;">{{ $ringkasanPiket->total }}</div>
                                    <div style="font-size: 9px; color: rgba(255,255,255,0.7); text-transform: uppercase; letter-spacing: 0.5px;">Jadwal</div>
                                </div>
                            </div>
                            <div class="col-4" style="padding: 0 4px;">
                                <div style="background: rgba(34,197,94,0.3); border-radius: 10px; padding: 10px 4px;">
                                    <div style="font-size: 20px; font-weight: 800; color: #86efac;">{{ $ringkasanPiket->hadir }}</div>
                                    <div style="font-size: 9px; color: rgba(255,255,255,0.7); text-transform: uppercase; letter-spacing: 0.5px;">Hadir</div>
                                </div>
                            </div>
                            <div class="col-4" style="padding: 0 4px;">
                                <div style="background: rgba(239,68,68,0.3); border-radius: 10px; padding: 10px 4px;">
                                    <div style="font-size: 20px; font-weight: 800; color: #fca5a5;">{{ $ringkasanPiket->belum }}</div>
                                    <div style="font-size: 9px; color: rgba(255,255,255,0.7); text-transform: uppercase; letter-spacing: 0.5px;">Belum</div>
                                </div>
                            </div>
                        </div>
                        @endif
                        <div style="text-align: center; margin-top: 12px;">
                            <span style="font-size: 11px; color: rgba(255,255,255,0.8); font-weight: 600;">Tap untuk detail <ion-icon name="arrow-forward-outline" style="vertical-align: middle;"></ion-icon></span>
                        </div>
                    </div>
                </div>
            </a>
        </div>
