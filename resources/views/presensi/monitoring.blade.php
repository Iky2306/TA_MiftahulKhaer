@extends('layouts.admin.tabler')
@section('content')
    <style>
        .mm-summary { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
        .mm-sum { flex: 1 1 120px; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 12px; background: #fff; }
        .mm-sum b { display: block; font-size: 20px; line-height: 1.2; color: #0f172a; }
        .mm-sum span { font-size: 12px; color: #64748b; }
        .mm-sum.hadir { border-left: 4px solid #16a34a; }
        .mm-sum.belum { border-left: 4px solid #94a3b8; }
        .mm-sum.alpa { border-left: 4px solid #dc2626; }
        .mm-sum.izin { border-left: 4px solid #7c3aed; }
        .mm-table > tbody > tr.mm-row { cursor: pointer; }
        .mm-table > tbody > tr.mm-row:hover { background: #f8fafc; }
        .mm-table > tbody > tr.mm-row.open { background: #eff6ff; }
        .mm-toggle { display: inline-flex; align-items: flex-start; gap: 6px; }
        .mm-chevron { display: inline-block; color: #94a3b8; transition: transform .15s; }
        .mm-row.open .mm-chevron { transform: rotate(90deg); color: #1d4ed8; }
        .mm-name { display: block; font-weight: 600; color: #0f172a; }
        .mm-nik { display: block; font-size: 11px; color: #94a3b8; }
        .mm-badge { display: inline-block; font-size: 11.5px; font-weight: 600; border-radius: 20px; padding: 2px 9px; white-space: nowrap; }
        .mm-progress-text { font-size: 12.5px; font-weight: 600; }
        .mm-progress { width: 110px; height: 5px; background: #e2e8f0; border-radius: 4px; overflow: hidden; margin-top: 3px; }
        .mm-progress > div { height: 100%; background: #16a34a; }
        .mm-detail > td { background: #f8fafc; padding-top: 4px !important; padding-bottom: 12px !important; }
        .mm-subtable { background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; }
        .mm-subtable th { font-size: 11px; text-transform: uppercase; color: #64748b; background: #f1f5f9; }
        .mm-subtable td { font-size: 13px; vertical-align: middle; }
        .mm-muted { font-size: 11px; color: #94a3b8; }
        .mm-ket { max-width: 220px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .mm-foto { width: 36px; height: 36px; object-fit: cover; border-radius: 6px; }
        .mm-loading { text-align: center; color: #94a3b8; padding: 24px; }
    </style>

    <div class="page-header d-print-none">
        <div class="container-fluid">
            <div class="row g-2 align-items-center">
                <div class="col">
                    <h2 class="page-title">
                        Monitoring absensi
                    </h2>
                </div>
            </div>
        </div>
    </div>
    <div class="page-body">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <div class="card">

                        <div class="card-body">
                            <div class="row">
                                <div class="col-12">
                                    @if (Session::get('success'))
                                        <div class="alert alert-success">
                                            {{ Session::get('success') }}
                                        </div>
                                    @endif

                                    @if (Session::get('warning'))
                                        <div class="alert alert-warning">
                                            {{ Session::get('warning') }}
                                        </div>
                                    @endif
                                </div>
                            </div>

                            {{-- Filter --}}
                            <div class="row">
                                <div class="col-md-3">
                                    <div class="input-icon mb-3">
                                        <span class="input-icon-addon">
                                            <svg xmlns="http://www.w3.org/2000/svg"
                                                class="icon icon-tabler icon-tabler-calendar-event" width="24"
                                                height="24" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"
                                                fill="none" stroke-linecap="round" stroke-linejoin="round">
                                                <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                                                <path
                                                    d="M4 5m0 2a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v12a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2z">
                                                </path>
                                                <path d="M16 3l0 4"></path>
                                                <path d="M8 3l0 4"></path>
                                                <path d="M4 11l16 0"></path>
                                                <path d="M8 15h2v2h-2z"></path>
                                            </svg>
                                        </span>
                                        <input type="text" id="tanggal" value="{{ date('Y-m-d') }}" name="tanggal"
                                            class="form-control" placeholder="Tanggal Absensi" autocomplete="off">
                                    </div>
                                </div>
                                @if (Auth::guard('user')->user()?->hasAnyRole(['administrator', 'kepsek']))
                                    <div class="col-md-3">
                                        <div class="form-group mb-3">
                                            <select name="kode_cabang" id="kode_cabang" class="form-select">
                                                <option value="">Semua lokasi sekolah</option>
                                                @foreach ($cabang as $d)
                                                    <option value="{{ $d->kode_cabang }}">
                                                        {{ strtoupper($d->nama_cabang) }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                @endif
                                <div class="col-md-3">
                                    <div class="form-group mb-3">
                                        <select id="lembaga" class="form-select">
                                            <option value="">Semua lembaga</option>
                                            @foreach (\App\Http\Controllers\JadwalMengajarController::LEMBAGA as $l)
                                                <option value="{{ $l }}">{{ $l }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="form-group mb-3">
                                        <input type="text" id="cari_nama" class="form-control" placeholder="Cari nama guru" autocomplete="off">
                                    </div>
                                </div>
                            </div>

                            {{-- Absensi guru per mapel --}}
                            <div id="loadmapel"><div class="mm-loading">Memuat data...</div></div>
                            <div class="text-muted small mt-2">
                                Klik nama guru untuk melihat absen tiap mapel. Guru dihitung hadir bila minimal 1 mapel diabsen.
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
@push('myscript')
    <script>
        $(function() {
            const csrf = "{{ csrf_token() }}";

            $("#tanggal").datepicker({
                autoclose: true,
                todayHighlight: true,
                format: 'yyyy-mm-dd'
            });

            // ── Data absensi per mapel ─────────────────────────────
            function loadmapel() {
                // simpan baris yang sedang terbuka agar tetap terbuka setelah dimuat ulang
                const terbuka = $("#loadmapel tr.mm-row.open").map(function() {
                    return $(this).data('nik');
                }).get();

                $.ajax({
                    type: 'POST',
                    url: '/presensi/monitoring/mapel',
                    data: {
                        _token: csrf,
                        tanggal: $("#tanggal").val(),
                        kode_cabang: $("#kode_cabang").val(),
                        lembaga: $("#lembaga").val(),
                        nama: $("#cari_nama").val()
                    },
                    cache: false,
                    success: function(respond) {
                        $("#loadmapel").html(respond);
                        terbuka.forEach(function(nik) {
                            $('#loadmapel tr.mm-row[data-nik="' + nik + '"]').addClass('open');
                            $('#loadmapel tr.mm-detail[data-nik="' + nik + '"]').show();
                        });
                    },
                    error: function() {
                        $("#loadmapel").html('<div class="mm-loading">Gagal memuat data.</div>');
                    }
                });
            }

            $("#loadmapel").on('click', 'tr.mm-row', function() {
                const nik = $(this).data('nik');
                $(this).toggleClass('open');
                $('#loadmapel tr.mm-detail[data-nik="' + nik + '"]').toggle();
            });

            // Aksi admin per mapel: tandai hadir, batalkan, setujui / tolak koreksi
            const aksiMapel = {
                hadir: {
                    judul: 'Tandai Hadir',
                    teks: 'Mapel akan tercatat hadir (koreksi admin).',
                    label: 'Catatan (wajib), mis. guru mengajar tapi HP rusak',
                    wajib: true,
                    tombol: 'Tandai Hadir',
                    url: () => '/presensi/monitoring/mapel/hadir',
                    data: (b) => ({ jadwal_id: b.data('jadwal'), tanggal: b.data('tanggal') })
                },
                batal: {
                    judul: 'Batalkan Absen',
                    teks: 'Absen mapel ini akan dihapus dan guru dianggap belum absen.',
                    label: 'Alasan pembatalan (wajib)',
                    wajib: true,
                    tombol: 'Batalkan Absen',
                    url: () => '/presensi/monitoring/mapel/batal',
                    data: (b) => ({ presensi_id: b.data('id') })
                },
                approve: {
                    judul: 'Setujui Koreksi',
                    teks: 'Mapel akan tercatat hadir sesuai pengajuan guru.',
                    label: 'Catatan (opsional)',
                    wajib: false,
                    tombol: 'Setujui',
                    url: (b) => '/presensi/monitoring/mapel/koreksi/' + b.data('id') + '/approve',
                    data: () => ({})
                },
                reject: {
                    judul: 'Tolak Koreksi',
                    teks: 'Guru dapat mengajukan koreksi ulang.',
                    label: 'Alasan penolakan (wajib)',
                    wajib: true,
                    tombol: 'Tolak',
                    url: (b) => '/presensi/monitoring/mapel/koreksi/' + b.data('id') + '/reject',
                    data: () => ({})
                }
            };

            $("#loadmapel").on('click', '.mm-aksi', function(e) {
                e.stopPropagation();
                const btn = $(this);
                const aksi = aksiMapel[btn.data('aksi')];
                const berbahaya = ['batal', 'reject'].includes(btn.data('aksi'));

                Swal.fire({
                    title: aksi.judul,
                    html: '<b>' + $('<div>').text(btn.data('mapel')).html() + '</b><br><small>' + aksi.teks + '</small>',
                    input: 'textarea',
                    inputPlaceholder: aksi.label,
                    inputAttributes: { maxlength: 500 },
                    showCancelButton: true,
                    confirmButtonText: aksi.tombol,
                    cancelButtonText: 'Batal',
                    confirmButtonColor: berbahaya ? '#dc2626' : '#16a34a',
                    inputValidator: (v) => aksi.wajib && !v.trim() ? 'Catatan wajib diisi.' : undefined,
                    showLoaderOnConfirm: true,
                    preConfirm: (catatan) => $.ajax({
                        type: 'POST',
                        url: aksi.url(btn),
                        data: Object.assign({ _token: csrf, catatan: catatan }, aksi.data(btn))
                    }).catch(function(xhr) {
                        const r = xhr.responseJSON || {};
                        const pesan = r.errors ? Object.values(r.errors)[0][0] : (r.message || 'Terjadi kesalahan.');
                        Swal.showValidationMessage(pesan);
                    }),
                    allowOutsideClick: () => !Swal.isLoading()
                }).then(function(hasil) {
                    if (hasil.isConfirmed && hasil.value) {
                        Swal.fire({ icon: 'success', title: hasil.value.message, timer: 1500, showConfirmButton: false });
                        loadmapel();
                    }
                });
            });

            // ── Filter ─────────────────────────────────────────────
            $("#tanggal, #kode_cabang, #lembaga").change(loadmapel);


            let jedaCari;
            $("#cari_nama").on('input', function() {
                clearTimeout(jedaCari);
                jedaCari = setTimeout(loadmapel, 400);
            });

            loadmapel();
        });
    </script>
@endpush
