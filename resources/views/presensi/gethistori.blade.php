<style>
    .excel-table-container {
        width: 100%;
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        background: #ffffff;
        border: 1px solid #d2d0ce;
        border-radius: 8px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        margin-top: 10px;
    }
    .excel-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 11px;
        font-family: 'Segoe UI', Arial, sans-serif;
        color: #323130;
        min-width: 600px;
    }
    .excel-table th {
        background-color: #1e74fd; /* SiGuru Blue */
        color: #ffffff;
        font-weight: 600;
        padding: 10px 8px;
        border: 1px solid #0e65e6;
        text-align: center;
        text-transform: uppercase;
        font-size: 10px;
        letter-spacing: 0.5px;
    }
    .excel-table td {
        padding: 8px 6px;
        border: 1px solid #edebe9;
        text-align: center;
        vertical-align: middle;
    }
    .excel-table tbody tr:nth-child(even) {
        background-color: #faf9f8;
    }
    .excel-table tbody tr:hover {
        background-color: #e8f1ff;
        outline: 1px solid #1e74fd;
    }
    /* Status styles matching conditional formatting */
    .status-badge {
        display: inline-block;
        padding: 2px 8px;
        font-weight: bold;
        font-size: 10px;
        border-radius: 3px;
        text-transform: uppercase;
    }
    .badge-h { background-color: #e2f0d9; color: #385723; }
    .badge-i { background-color: #fff2cc; color: #7f6000; }
    .badge-s { background-color: #ddebf7; color: #1f4e78; }
    .badge-c { background-color: #e8f8f5; color: #117864; }
    .badge-libur { background-color: #c6efce; color: #006100; }
    .badge-a { background-color: #fde2e2; color: #9b1c1c; }
    .badge-belum { background-color: #edebe9; color: #605e5c; }
    .mapel-list { margin: 0; padding-left: 14px; text-align: left; }
    .mapel-list li { line-height: 1.5; }    
    .text-left { text-align: left !important; }
    .text-bold { font-weight: bold; }
    .text-danger { color: #c00000 !important; }
    .text-success { color: #385723 !important; }
    .empty-cell { color: #a19f9d; font-style: italic; }
</style>
@if ($histori->isEmpty())
    <div class="alert alert-outline-warning">
        <p class="m-0">Tidak ada data presensi untuk periode ini.</p>
    </div>
@else
    <div class="excel-table-container">
        <table class="excel-table">
            <thead>
                <tr>
                    <th style="width: 5%">No</th>
                    <th style="width: 14%">Tanggal</th>
                    <th style="width: 11%">{{ !empty($piket) ? 'Jam Masuk' : 'Mapel' }}</th>
                    <th style="width: 12%">{{ !empty($piket) ? 'Jam Pulang' : 'Absen Pertama' }}</th>
                    <th style="width: 11%">Status</th>
                    <th style="width: 47%">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($histori as $d)
                    <tr>
                        <td class="text-bold" style="background-color: #f3f2f1; color: #605e5c;">{{ $loop->iteration }}</td>
                        <td class="text-bold">{{ date('d-m-Y', strtotime($d->tanggal)) }}</td>
                        @if (!empty($piket))
                            {{-- Petugas piket: jam masuk & jam pulang --}}
                            <td class="{{ $d->jam_pertama ? 'text-bold text-success' : 'empty-cell' }}">
                                {{ $d->jam_pertama ? date('H:i', strtotime($d->jam_pertama)) : '-' }}
                            </td>
                            <td class="{{ $d->jam_out ? 'text-bold text-success' : 'empty-cell' }}">
                                {{ $d->jam_out ? date('H:i', strtotime($d->jam_out)) : ($d->status == 'h' ? 'Belum absen' : '-') }}
                            </td>
                        @else
                        <td class="{{ $d->jadwal ? 'text-bold' : 'empty-cell' }}">
                            {{ $d->jadwal ? $d->hadir . '/' . $d->jadwal : '-' }}
                        </td>
                        <td class="{{ $d->jam_pertama ? 'text-bold text-success' : 'empty-cell' }}">
                            {{ $d->jam_pertama ? date('H:i', strtotime($d->jam_pertama)) : '-' }}
                        </td>
                        @endif

                        @if ($d->status == 'h')
                            <td><span class="status-badge badge-h">Hadir</span></td>
                            <td class="text-left">
                                @if (count($d->mapel))
                                    <ul class="mapel-list">
                                        @foreach ($d->mapel as $m)
                                            <li>{{ $m }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    <span class="text-success" style="font-weight: 600;">Hadir</span>
                                @endif
                            </td>
                        @elseif ($d->status == 'i')
                            <td><span class="status-badge badge-i">Izin</span></td>
                            <td class="text-left text-bold">IZIN - {{ $d->keterangan }}</td>
                        @elseif ($d->status == 's')
                            <td><span class="status-badge badge-s">Sakit</span></td>
                            <td class="text-left text-bold">
                                SAKIT - {{ $d->keterangan }}
                                @if (!empty($d->doc_sid))
                                    <span style="color: #0f4c81; font-size: 10px;">(Surat Dokter Dilampirkan)</span>
                                @endif
                            </td>
                        @elseif ($d->status == 'c')
                            <td><span class="status-badge badge-c">Cuti</span></td>
                            <td class="text-left text-bold">CUTI - {{ $d->keterangan }}</td>
                        @elseif ($d->status == 'libur')
                            <td><span class="status-badge badge-libur">Libur</span></td>
                            <td class="text-left text-success" style="font-weight: 600;">HARI LIBUR - {{ $d->keterangan }}</td>
                        @elseif ($d->status == 'a')
                            <td><span class="status-badge badge-a">Alpa</span></td>
                            <td class="text-left text-danger" style="font-weight: 600;">Tidak ada mapel yang diabsen</td>
                        @else
                            <td><span class="status-badge badge-belum">Belum</span></td>
                            <td class="text-left empty-cell">Mapel belum selesai / belum diabsen</td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
