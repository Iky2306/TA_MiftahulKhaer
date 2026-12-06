@extends('layouts.presensi')

@section('header')
<div class="appHeader text-light" style="background: linear-gradient(135deg, #092c9f 0%, #004aad 100%);">
    <div class="left">
        <a href="/jadwalsaya" class="headerButton">
            <ion-icon name="chevron-back-outline"></ion-icon>
        </a>
    </div>
    <div class="pageTitle">Koreksi Absen</div>
    <div class="right"></div>
</div>
@endsection

@section('content')
<style>
    .kr-wrap { margin-top: 70px; margin-bottom: 110px; padding: 0 6px; }
    .kr-card { background: #fff; border-radius: 16px; box-shadow: 0 2px 12px rgba(15, 23, 42, .06); padding: 16px; margin-bottom: 12px; }
    .kr-label { font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .4px; margin-bottom: 6px; }
    .kr-mapel { font-size: 16px; font-weight: 700; color: #0f172a; }
    .kr-sub { font-size: 12.5px; color: #475569; margin-top: 3px; }
    .kr-info { background: #fffbeb; border: 1px solid #fde68a; color: #92400e; border-radius: 12px; padding: 10px 12px; font-size: 12px; line-height: 1.45; margin-bottom: 12px; }
    .kr-textarea { width: 100%; min-height: 110px; border: 1px solid #cbd5e1; border-radius: 12px; padding: 10px 12px; font-size: 14px; resize: vertical; }
    .kr-file { width: 100%; font-size: 13px; }
    .kr-hint { font-size: 11px; color: #94a3b8; margin-top: 4px; }
    .kr-btn { height: 46px; border-radius: 12px; font-weight: 700; display: flex; align-items: center; justify-content: center; gap: 6px; }
</style>

<div class="kr-wrap">
    @if ($errors->any())
        <div class="alert alert-danger mb-2">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="kr-card">
        <div class="kr-label">Jadwal</div>
        <div class="kr-mapel">{{ $jadwal->mapel->nama_mapel ?? '-' }}</div>
        <div class="kr-sub">Kelas {{ $jadwal->kelas->nama_kelas ?? $jadwal->kode_kelas }} &middot; {{ $jadwal->kelas->lembaga ?? '-' }}</div>
        <div class="kr-sub">
            {{ $jadwal->hari }}, {{ date('d-m-Y', strtotime($tanggal)) }} &middot;
            {{ substr($jadwal->jam_mulai, 0, 5) }} - {{ substr($jadwal->jam_selesai, 0, 5) }}
            @if ($jadwal->jam_ke_mulai)
                (Jam ke-{{ $jadwal->jam_ke_mulai }}{{ $jadwal->jam_ke_selesai && $jadwal->jam_ke_selesai != $jadwal->jam_ke_mulai ? '-' . $jadwal->jam_ke_selesai : '' }})
            @endif
        </div>
    </div>

    <div class="kr-info">
        Ajukan koreksi jika Anda <strong>mengajar di jam ini tetapi lupa absen</strong>.
        Setelah disetujui admin, absen mapel ini otomatis tercatat hadir.
    </div>

    <form action="/jadwalsaya/{{ $jadwal->id }}/koreksi" method="POST" enctype="multipart/form-data" id="frmKoreksi">
        @csrf
        <div class="kr-card">
            <div class="kr-label">Alasan</div>
            <textarea name="alasan" class="kr-textarea" maxlength="500" required
                      placeholder="Contoh: Saya mengajar di kelas ini sesuai jadwal, tetapi lupa melakukan absen karena langsung memulai pelajaran.">{{ old('alasan') }}</textarea>
            <div class="kr-hint">Minimal 10 karakter.</div>
        </div>

        <div class="kr-card">
            <div class="kr-label">Bukti (opsional)</div>
            <input type="file" name="bukti" class="kr-file" accept="image/png, image/jpeg">
            <div class="kr-hint">Foto kegiatan mengajar, jurnal, atau bukti lain. Maksimal 2MB.</div>
        </div>

        <button type="submit" class="btn btn-warning btn-block kr-btn" id="btnKirim">
            <ion-icon name="send-outline"></ion-icon> Kirim Pengajuan Koreksi
        </button>
    </form>
</div>
@endsection

@push('myscript')
<script>
    // Cegah kirim ganda
    $('#frmKoreksi').on('submit', function () {
        $('#btnKirim').prop('disabled', true).html('<span class="spinner-border spinner-border-sm"></span> Mengirim...');
    });
</script>
@endpush
