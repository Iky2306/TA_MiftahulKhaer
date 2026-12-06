@extends('layouts.presensi')

@section('header')
<div class="appHeader text-light" style="background: linear-gradient(135deg, #092c9f 0%, #004aad 100%);">
    <div class="left">
        <a href="/dashboard" class="headerButton">
            <ion-icon name="chevron-back-outline"></ion-icon>
        </a>
    </div>
    <div class="pageTitle">Jadwal Mengajar</div>
    <div class="right"></div>
</div>
@endsection

@section('content')
@php
    use App\Services\AbsensiMapelService as S;
    // Catatan: jangan pakai nama variabel $tema (dipakai layout presensi)
    $gayaStatus = [
        S::SUDAH_ABSEN    => ['#16a34a', '#dcfce7', 'checkmark-circle', 'Hadir'],
        S::BISA_ABSEN     => ['#2563eb', '#dbeafe', 'radio-button-on', 'Berlangsung'],
        S::BELUM_WAKTUNYA => ['#64748b', '#f1f5f9', 'time', 'Belum Dimulai'],
        S::TERLEWAT       => ['#dc2626', '#fee2e2', 'alert-circle', 'Belum Absen'],
        S::IZIN           => ['#7c3aed', '#ede9fe', 'document-text', 'Izin'],
        S::LIBUR          => ['#0891b2', '#cffafe', 'sunny', 'Libur'],
    ];
    $bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $totalJadwal = $jadwalHariIni->count();
    $totalSudah = $jadwalHariIni->where('info.status', S::SUDAH_ABSEN)->count();
@endphp
<style>
    .js-wrap { margin-top: 64px; margin-bottom: 110px; padding: 0 4px; }

    /* Ringkasan hari ini */
    .js-summary { background: linear-gradient(135deg, #1e40af, #3b82f6); color: #fff; border-radius: 12px; padding: 9px 12px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; }
    .js-summary-date { font-size: 13px; font-weight: 700; }
    .js-summary-date span { font-weight: 400; opacity: .85; }
    .js-summary-count { font-size: 12px; font-weight: 700; background: rgba(255, 255, 255, .18); border-radius: 20px; padding: 2px 10px; white-space: nowrap; }

    /* Kartu jadwal (ringkas, satu baris) */
    .js-card { background: #fff; border-radius: 12px; box-shadow: 0 1px 6px rgba(15, 23, 42, .06); margin-bottom: 8px; display: flex; align-items: center; gap: 10px; padding: 9px 10px 9px 0; border-left: 4px solid #cbd5e1; }
    .js-time { width: 50px; flex-shrink: 0; text-align: center; padding-left: 8px; }
    .js-time-start { font-size: 14px; font-weight: 800; color: #0f172a; line-height: 1.1; }
    .js-time-end { font-size: 11px; color: #94a3b8; line-height: 1.2; }
    .js-body { flex: 1; min-width: 0; }
    .js-mapel { font-size: 13.5px; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.25; }
    .js-kelas { font-size: 11px; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.35; }
    .js-status { display: flex; align-items: center; gap: 6px; margin-top: 3px; min-width: 0; }
    .js-chip { display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 700; border-radius: 20px; padding: 1px 7px; white-space: nowrap; flex-shrink: 0; }
    .js-chip ion-icon { font-size: 11px; }
    .js-note { font-size: 10.5px; color: #94a3b8; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .js-actions { display: flex; gap: 6px; flex-shrink: 0; }
    .js-act { width: 34px; height: 34px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 17px; text-decoration: none !important; }
    .js-act.absen { background: #2563eb; color: #fff; }
    .js-act.koreksi { background: #f59e0b; color: #fff; }
    .js-act.off { pointer-events: none; background: #f1f5f9 !important; color: #cbd5e1 !important; }

    .js-empty { text-align: center; color: #94a3b8; font-size: 13px; padding: 28px 16px; background: #fff; border-radius: 12px; }
    .js-empty ion-icon { font-size: 34px; color: #cbd5e1; display: block; margin: 0 auto 6px; }
    .js-info { font-size: 10.5px; color: #94a3b8; text-align: center; padding: 4px 10px; line-height: 1.4; }
    .js-legend { display: flex; justify-content: center; gap: 12px; font-size: 10.5px; color: #64748b; margin-top: 2px; }
    .js-legend i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; vertical-align: -1px; margin-right: 3px; }
</style>

<div class="js-wrap">
    @if (Session::get('warning'))
        <div class="alert alert-warning mb-2">{{ Session::get('warning') }}</div>
    @endif
    @if (Session::get('success'))
        <div class="alert alert-success mb-2">{{ Session::get('success') }}</div>
    @endif

    <div class="js-summary">
        <div class="js-summary-date">
            <span>{{ $namaHari }},</span>
            {{ (int) date('d', strtotime($tanggal)) }} {{ $bulan[(int) date('m', strtotime($tanggal))] }} {{ date('Y', strtotime($tanggal)) }}
        </div>
        <div class="js-summary-count">{{ $totalSudah }}/{{ $totalJadwal }} absen</div>
    </div>

    @forelse ($jadwalHariIni as $j)
        @php
            $info = $j->info;
            $status = $info['status'];
            [$warna, $latar, $ikon, $label] = $gayaStatus[$status];
            $koreksi = $info['koreksi'] ?? null;

            if ($status === S::SUDAH_ABSEN && $info['presensi']->status === 'K') {
                $label = 'Hadir (Koreksi)';
            } elseif ($status === S::TERLEWAT && $koreksi && $koreksi->status === 'pending') {
                [$warna, $latar, $ikon, $label] = ['#d97706', '#fef3c7', 'hourglass', 'Koreksi Diproses'];
            } elseif ($status === S::TERLEWAT && $koreksi && $koreksi->status === 'rejected') {
                $label = 'Koreksi Ditolak';
            } elseif ($status === S::TERLEWAT && !empty($info['alpa'])) {
                $label = 'Alpa';
            }

            // Keterangan singkat di samping status
            switch ($status) {
                case S::SUDAH_ABSEN:
                    $catatan = $info['presensi']->jam_absen ? 'pukul ' . substr($info['presensi']->jam_absen, 0, 5) : '';
                    break;
                case S::BISA_ABSEN:
                    $catatan = 's/d ' . $info['tutup']->format('H:i');
                    break;
                case S::BELUM_WAKTUNYA:
                    $catatan = 'mulai ' . $info['buka']->format('H:i');
                    break;
                case S::TERLEWAT:
                    $catatan = $koreksi && $koreksi->status === 'rejected'
                        ? ($koreksi->catatan_admin ?: 'ajukan ulang')
                        : ($koreksi ? 'menunggu admin' : 'lupa? ajukan koreksi');
                    break;
                default:
                    $catatan = $info['keterangan'] ?? '';
            }

            $bisaAbsen = $status === S::BISA_ABSEN;
            $bisaKoreksi = $j->bisa_koreksi;
            $jamKe = $j->jam_ke_mulai
                ? 'Jam ' . $j->jam_ke_mulai . ($j->jam_ke_selesai && $j->jam_ke_selesai != $j->jam_ke_mulai ? '-' . $j->jam_ke_selesai : '')
                : null;
        @endphp
        <div class="js-card" style="border-left-color: {{ $warna }}">
            <div class="js-time">
                <div class="js-time-start">{{ substr($j->jam_mulai, 0, 5) }}</div>
                <div class="js-time-end">{{ substr($j->jam_selesai, 0, 5) }}</div>
            </div>
            <div class="js-body">
                <div class="js-mapel">{{ $j->mapel->nama_mapel ?? '-' }}</div>
                <div class="js-kelas">
                    {{ $j->kelas->nama_kelas ?? $j->kode_kelas }} &middot; {{ $j->kelas->lembaga ?? '-' }}{{ $jamKe ? ' · ' . $jamKe : '' }}
                </div>
                <div class="js-status">
                    <span class="js-chip" style="color: {{ $warna }}; background: {{ $latar }}">
                        <ion-icon name="{{ $ikon }}"></ion-icon> {{ $label }}
                    </span>
                    @if ($catatan)
                        <span class="js-note">{{ $catatan }}</span>
                    @endif
                </div>
            </div>
            <div class="js-actions">
                <a href="{{ $bisaAbsen ? '/jadwalsaya/' . $j->id . '/absen' : 'javascript:void(0)' }}"
                   class="js-act absen {{ $bisaAbsen ? '' : 'off' }}" title="Absen" aria-label="Absen">
                    <ion-icon name="scan-outline"></ion-icon>
                </a>
                <a href="{{ $bisaKoreksi ? '/jadwalsaya/' . $j->id . '/koreksi' : 'javascript:void(0)' }}"
                   class="js-act koreksi {{ $bisaKoreksi ? '' : 'off' }}" title="Ajukan Koreksi" aria-label="Ajukan Koreksi">
                    <ion-icon name="create-outline"></ion-icon>
                </a>
            </div>
        </div>
    @empty
        <div class="js-empty">
            <ion-icon name="calendar-clear-outline"></ion-icon>
            Tidak ada jadwal mengajar hari ini.
        </div>
    @endforelse

    @if ($totalJadwal)
        <div class="js-legend">
            <span><i style="background: #2563eb"></i>Absen</span>
            <span><i style="background: #f59e0b"></i>Koreksi (lupa absen)</span>
        </div>
        <div class="js-info">Absen hanya bisa selama jam mapel berlangsung.</div>
    @endif
</div>
@endsection
