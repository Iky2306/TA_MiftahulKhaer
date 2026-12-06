@php
    use App\Services\AbsensiMapelService as S;

    // Status hari per guru: [label, warna teks, warna latar]
    $gayaHari = [
        S::HARI_HADIR => ['Hadir', '#15803d', '#dcfce7'],
        S::HARI_BELUM => ['Belum Absen', '#475569', '#f1f5f9'],
        S::HARI_ALPA  => ['Tidak Hadir', '#b91c1c', '#fee2e2'],
        S::HARI_IZIN  => ['Izin', '#6d28d9', '#ede9fe'],
        S::HARI_LIBUR => ['Libur', '#0e7490', '#cffafe'],
    ];
    $labelIzin = ['i' => 'Izin', 's' => 'Sakit', 'c' => 'Cuti'];
    // Tandai Hadir / Batalkan absen hanya untuk administrator (kepsek: lihat & setujui koreksi)
    $bolehUbahAbsen = Auth::guard('user')->user()?->hasRole('administrator');
@endphp

{{-- Ringkasan --}}
<div class="mm-summary">
    <div class="mm-sum"><b>{{ $ringkasan['total'] }}</b><span>Guru terjadwal</span></div>
    <div class="mm-sum hadir"><b>{{ $ringkasan['hadir'] }}</b><span>Hadir</span></div>
    <div class="mm-sum belum"><b>{{ $ringkasan['belum'] }}</b><span>Belum absen</span></div>
    <div class="mm-sum alpa"><b>{{ $ringkasan['alpa'] }}</b><span>Tidak hadir</span></div>
    <div class="mm-sum izin"><b>{{ $ringkasan['izin'] }}</b><span>Izin / Libur</span></div>
</div>

<div class="table-responsive">
    <table class="table table-vcenter mm-table mb-0">
        <thead>
            <tr>
                <th style="width: 40px">No.</th>
                <th>Nama Guru</th>
                <th>Lokasi</th>
                <th>Mapel Diabsen</th>
                <th>Absen Pertama</th>
                <th>Status Hari Ini</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rekap as $r)
                @php
                    [$labelHari, $warnaHari, $latarHari] = $gayaHari[$r->status_hari];
                    if ($r->status_hari === S::HARI_IZIN && $r->izin) {
                        $labelHari = $labelIzin[$r->izin->status] ?? 'Izin';
                    }
                    $persen = $r->jumlah_jadwal ? round($r->jumlah_hadir / $r->jumlah_jadwal * 100) : 0;
                    $tampilAksi = $bolehUbahAbsen || $r->koreksi_pending;
                @endphp
                <tr class="mm-row" data-nik="{{ $r->guru->nik }}">
                    <td>{{ $loop->iteration }}</td>
                    <td>
                        <span class="mm-toggle">
                            <span class="mm-chevron">&#9656;</span>
                            <span>
                                <span class="mm-name">{{ $r->guru->nama_lengkap }}</span>
                                <span class="mm-nik">{{ $r->guru->nik }}</span>
                            </span>
                        </span>
                        @if ($r->koreksi_pending)
                            <span class="mm-badge" style="color:#b45309;background:#fef3c7" title="Pengajuan koreksi menunggu persetujuan">
                                {{ $r->koreksi_pending }} koreksi menunggu
                            </span>
                        @endif
                    </td>
                    <td>{{ $r->guru->kode_cabang }}</td>
                    <td>
                        <div class="mm-progress-text">{{ $r->jumlah_hadir }}/{{ $r->jumlah_jadwal }} mapel</div>
                        <div class="mm-progress"><div style="width: {{ $persen }}%"></div></div>
                    </td>
                    <td>{{ $r->absen_pertama ? substr($r->absen_pertama, 0, 5) : '-' }}</td>
                    <td>
                        <span class="mm-badge" style="color:{{ $warnaHari }};background:{{ $latarHari }}">{{ $labelHari }}</span>
                    </td>
                </tr>
                <tr class="mm-detail" data-nik="{{ $r->guru->nik }}" style="display: none">
                    <td></td>
                    <td colspan="5">
                        <table class="table table-sm mm-subtable mb-0">
                            <thead>
                                <tr>
                                    <th>Jam</th>
                                    <th>Kelas</th>
                                    <th>Mapel</th>
                                    <th>Status</th>
                                    <th>Jam Absen</th>
                                    <th>Foto</th>
                                    <th>Lokasi</th>
                                    @if ($tampilAksi)
                                        <th class="text-end">Aksi</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($r->jadwal as $j)
                                    @php
                                        $info = $j->info;
                                        $status = $info['status'];
                                        $presensi = $info['presensi'] ?? null;
                                        $koreksi = $info['koreksi'] ?? null;
                                        $keterangan = null;

                                        switch ($status) {
                                            case S::SUDAH_ABSEN:
                                                [$label, $warna, $latar] = match ($presensi->status) {
                                                    'H' => ['Hadir (Face ID)', '#15803d', '#dcfce7'],
                                                    'K' => [$presensi->sumber === 'konfirmasi' ? 'Hadir (Konfirmasi)' : 'Hadir (Koreksi)', '#0f766e', '#ccfbf1'],
                                                    'A' => ['Tidak Hadir', '#b91c1c', '#fee2e2'],
                                                    default => [$labelIzin[strtolower($presensi->status)] ?? $presensi->status, '#6d28d9', '#ede9fe'],
                                                };
                                                $keterangan = $presensi->status === 'K' ? $presensi->keterangan : null;
                                                break;
                                            case S::BISA_ABSEN:
                                                [$label, $warna, $latar] = ['Berlangsung', '#1d4ed8', '#dbeafe'];
                                                break;
                                            case S::BELUM_WAKTUNYA:
                                                [$label, $warna, $latar] = ['Belum Dimulai', '#475569', '#f1f5f9'];
                                                break;
                                            case S::TERLEWAT:
                                                if ($koreksi && $koreksi->status === 'pending') {
                                                    [$label, $warna, $latar] = ['Koreksi Menunggu', '#b45309', '#fef3c7'];
                                                    $keterangan = $koreksi->alasan;
                                                } elseif ($koreksi && $koreksi->status === 'rejected') {
                                                    [$label, $warna, $latar] = ['Koreksi Ditolak', '#b91c1c', '#fee2e2'];
                                                    $keterangan = $koreksi->catatan_admin;
                                                } else {
                                                    [$label, $warna, $latar] = [!empty($info['alpa']) ? 'Alpa' : 'Tidak Absen', '#b91c1c', '#fee2e2'];
                                                }
                                                break;
                                            case S::IZIN:
                                                [$label, $warna, $latar] = [$labelIzin[$info['jenis'] ?? ''] ?? 'Izin', '#6d28d9', '#ede9fe'];
                                                $keterangan = $info['keterangan'] ?? null;
                                                break;
                                            default: // LIBUR
                                                [$label, $warna, $latar] = ['Libur', '#0e7490', '#cffafe'];
                                                $keterangan = $info['keterangan'] ?? null;
                                        }

                                        $pending = $status === S::TERLEWAT && $koreksi && $koreksi->status === 'pending';
                                        $bisaTandaiHadir = $bolehUbahAbsen && !$pending && (
                                            in_array($status, [S::BISA_ABSEN, S::TERLEWAT])
                                            || ($status === S::SUDAH_ABSEN && $presensi->status === 'A')
                                        );
                                        $bisaBatalkan = $bolehUbahAbsen && $status === S::SUDAH_ABSEN && in_array($presensi->status, ['H', 'K']);
                                        $namaMapel = ($j->mapel->nama_mapel ?? '-') . ' · ' . ($j->kelas->nama_kelas ?? $j->kode_kelas);
                                    @endphp
                                    <tr>
                                        <td class="text-nowrap">
                                            {{ substr($j->jam_mulai, 0, 5) }}–{{ substr($j->jam_selesai, 0, 5) }}
                                            @if ($j->jam_ke_mulai)
                                                <div class="mm-muted">Jam ke-{{ $j->jam_ke_mulai }}{{ $j->jam_ke_selesai && $j->jam_ke_selesai != $j->jam_ke_mulai ? '–' . $j->jam_ke_selesai : '' }}</div>
                                            @endif
                                        </td>
                                        <td>
                                            {{ $j->kelas->nama_kelas ?? $j->kode_kelas }}
                                            <div class="mm-muted">{{ $j->kelas->lembaga ?? '' }}</div>
                                        </td>
                                        <td>{{ $j->mapel->nama_mapel ?? '-' }}</td>
                                        <td>
                                            <span class="mm-badge" style="color:{{ $warna }};background:{{ $latar }}">{{ $label }}</span>
                                            @if ($keterangan)
                                                <div class="mm-muted mm-ket" title="{{ $keterangan }}">{{ $keterangan }}</div>
                                            @endif
                                            @if ($pending && $koreksi->bukti)
                                                <a href="{{ Storage::url('uploads/koreksi_absen/' . $koreksi->bukti) }}" target="_blank" class="mm-muted">Lihat bukti</a>
                                            @endif
                                        </td>
                                        <td>{{ $presensi && $presensi->jam_absen ? substr($presensi->jam_absen, 0, 5) : '-' }}</td>
                                        <td>
                                            @if ($presensi && $presensi->foto)
                                                <a href="{{ url(Storage::url('uploads/absensi/' . $presensi->foto)) }}" target="_blank">
                                                    <img src="{{ url(Storage::url('uploads/absensi/' . $presensi->foto)) }}" class="mm-foto" alt="Foto absen">
                                                </a>
                                            @else
                                                <span class="mm-muted">-</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($presensi && $presensi->lokasi)
                                                <a href="https://www.google.com/maps?q={{ urlencode($presensi->lokasi) }}" target="_blank" rel="noopener">Lihat peta</a>
                                            @else
                                                <span class="mm-muted">-</span>
                                            @endif
                                        </td>
                                        @if ($tampilAksi)
                                        <td class="text-end text-nowrap">
                                            @if ($pending)
                                                <button type="button" class="btn btn-sm btn-success mm-aksi" data-aksi="approve"
                                                    data-id="{{ $koreksi->id }}" data-mapel="{{ $namaMapel }}">Setujui</button>
                                                <button type="button" class="btn btn-sm btn-outline-danger mm-aksi" data-aksi="reject"
                                                    data-id="{{ $koreksi->id }}" data-mapel="{{ $namaMapel }}">Tolak</button>
                                            @elseif ($bisaTandaiHadir)
                                                <button type="button" class="btn btn-sm btn-outline-success mm-aksi" data-aksi="hadir"
                                                    data-jadwal="{{ $j->id }}" data-tanggal="{{ $tanggal }}" data-mapel="{{ $namaMapel }}">Tandai Hadir</button>
                                            @elseif ($bisaBatalkan)
                                                <button type="button" class="btn btn-sm btn-outline-danger mm-aksi" data-aksi="batal"
                                                    data-id="{{ $presensi->id }}" data-mapel="{{ $namaMapel }}">Batalkan</button>
                                            @else
                                                <span class="mm-muted">-</span>
                                            @endif
                                        </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">Tidak ada guru yang memiliki jadwal mengajar pada tanggal ini.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
