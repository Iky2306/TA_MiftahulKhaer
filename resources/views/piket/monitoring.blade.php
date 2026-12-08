@extends('layouts.presensi')
@section('content')
    <style>
        .pk-header { background: linear-gradient(135deg, #1e3a5f 0%, #2563eb 100%); padding: 20px 16px 30px; color: #fff; position: relative; }
        .pk-header .pk-back { position: absolute; top: 18px; left: 16px; color: #fff; font-size: 24px; }
        .pk-header .pk-judul { text-align: center; font-size: 16px; font-weight: 700; }
        .pk-header .pk-sub { text-align: center; font-size: 12px; opacity: .85; }

        .pk-ringkasan { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; padding: 0 16px; margin-top: -18px; position: relative; z-index: 2; }
        .pk-kartu { background: #fff; border-radius: 14px; padding: 12px 6px; text-align: center; box-shadow: 0 4px 12px rgba(0,0,0,.06); border-top: 4px solid #3b82f6; }
        .pk-kartu .v { font-size: 20px; font-weight: 800; line-height: 1; margin-bottom: 4px; }
        .pk-kartu .l { font-size: 9px; font-weight: 700; text-transform: uppercase; color: #64748b; letter-spacing: .4px; }
        .k-hadir { border-top-color: #22c55e; } .k-hadir .v { color: #16a34a; }
        .k-belum { border-top-color: #ef4444; } .k-belum .v { color: #dc2626; }
        .k-izin { border-top-color: #f59e0b; } .k-izin .v { color: #d97706; }

        .pk-peringatan { margin: 12px 16px 0; padding: 10px 12px; border-radius: 10px; background: #fff7ed; color: #9a3412; font-size: 12px; border: 1px solid #fed7aa; }

        .pk-filter { display: flex; gap: 8px; padding: 14px 16px 6px; overflow-x: auto; }
        .pk-filter button { border: 1px solid #e2e8f0; background: #fff; color: #64748b; padding: 7px 14px; border-radius: 20px; font-size: 11px; font-weight: 600; white-space: nowrap; }
        .pk-filter button.active { background: #2563eb; color: #fff; border-color: #2563eb; }

        .pk-daftar { padding: 4px 16px 110px; }
        .pk-grup { margin-top: 12px; }
        .pk-grup-judul { display: flex; justify-content: space-between; font-size: 12px; font-weight: 700; color: #1e3a5f; padding: 4px 2px 6px; border-bottom: 2px solid #dbeafe; margin-bottom: 8px; }
        .pk-grup-jam { color: #2563eb; }
        .pk-item { display: flex; align-items: center; gap: 10px; background: #fff; border-radius: 12px; padding: 10px 12px; margin-bottom: 8px; box-shadow: 0 1px 6px rgba(0,0,0,.05); border-left: 5px solid #cbd5e1; }
        .pk-item.st-hadir { border-left-color: #22c55e; }
        .pk-item.st-berlangsung { border-left-color: #ef4444; }
        .pk-item.st-terlewat { border-left-color: #991b1b; }
        .pk-item.st-izin, .pk-item.st-libur { border-left-color: #f59e0b; }
        .pk-info { flex: 1; min-width: 0; }
        .pk-nama { font-size: 13px; font-weight: 700; color: #1e293b; }
        .pk-mapel { font-size: 11px; color: #64748b; margin-bottom: 4px; }
        .pk-badge { display: inline-block; font-size: 10px; font-weight: 700; padding: 2px 8px; border-radius: 6px; margin-right: 4px; }
        .bg-hadir { background: #dcfce7; color: #166534; }
        .bg-belum { background: #fee2e2; color: #b91c1c; }
        .bg-terlewat { background: #7f1d1d; color: #fff; }
        .bg-nanti { background: #f1f5f9; color: #475569; }
        .bg-izin { background: #fef3c7; color: #92400e; }
        .bg-info { background: #dbeafe; color: #1e40af; }
        .pk-ket { font-size: 10px; color: #92400e; }
        .pk-btn-wa { border: none; background: #22c55e; color: #fff; font-size: 12px; font-weight: 700; padding: 8px 12px; border-radius: 10px; display: inline-flex; align-items: center; gap: 4px; }
        .pk-btn-wa.nonaktif { background: #cbd5e1; }
        .pk-btn-wa ion-icon { font-size: 16px; }
        .pk-wa-terkirim { font-size: 11px; color: #16a34a; font-weight: 700; display: inline-flex; align-items: center; gap: 3px; }
        .pk-kosong { text-align: center; color: #94a3b8; padding: 40px 0; }
        .pk-kosong ion-icon { font-size: 48px; }
        .pk-update { text-align: center; font-size: 10px; color: #94a3b8; margin-top: 6px; }
    </style>

    <div class="pk-header">
        <a href="/dashboard" class="pk-back"><ion-icon name="chevron-back-outline"></ion-icon></a>
        <div class="pk-judul">Monitoring Mapel Hari Ini</div>
        <div class="pk-sub">{{ $namaHari }}, {{ date('d-m-Y', strtotime($tanggal)) }} · {{ $cabang->nama_cabang ?? '' }}</div>
    </div>

    <div class="pk-ringkasan">
        <div class="pk-kartu"><div class="v" id="r-total">{{ $ringkasan['total'] }}</div><div class="l">Jadwal</div></div>
        <div class="pk-kartu k-hadir"><div class="v" id="r-hadir">{{ $ringkasan['hadir'] }}</div><div class="l">Hadir</div></div>
        <div class="pk-kartu k-belum"><div class="v" id="r-belum">{{ $ringkasan['berlangsung'] + $ringkasan['terlewat'] }}</div><div class="l">Belum Absen</div></div>
        <div class="pk-kartu k-izin"><div class="v" id="r-izin">{{ $ringkasan['izin'] }}</div><div class="l">Izin/Libur</div></div>
    </div>

    @unless ($bertugas)
        <div class="pk-peringatan">
            Anda tidak memiliki jadwal piket hari ini. Monitoring tetap bisa dilihat, tetapi tombol WA tidak dapat dipakai.
        </div>
    @endunless

    <div class="pk-filter">
        <button type="button" class="active" data-filter="semua">Semua</button>
        <button type="button" data-filter="belum">Belum Absen</button>
        <button type="button" data-filter="hadir">Hadir</button>
        <button type="button" data-filter="izin">Izin/Libur</button>
        <button type="button" data-filter="nanti">Belum Dimulai</button>
    </div>

    <div class="pk-daftar">
        <div id="pk-isi">
            @include('piket._daftar')
        </div>
        <div class="pk-update">Diperbarui otomatis tiap 1 menit · terakhir <span id="pk-jam">{{ date('H:i') }}</span></div>
    </div>
@endsection

@push('myscript')
    <script>
        $(function() {
            var filterAktif = 'semua';
            var bertugas = {{ $bertugas ? 'true' : 'false' }};

            function terapkanFilter() {
                $('#pk-isi .pk-item').each(function() {
                    var tampil = filterAktif === 'semua' || $(this).data('status') === filterAktif;
                    $(this).toggle(tampil);
                });
                // Sembunyikan judul jam yang tidak punya baris tampil
                $('#pk-isi .pk-grup').each(function() {
                    $(this).toggle($(this).find('.pk-item:visible').length > 0);
                });
            }

            $('.pk-filter button').on('click', function() {
                $('.pk-filter button').removeClass('active');
                $(this).addClass('active');
                filterAktif = $(this).data('filter');
                terapkanFilter();
            });

            function muatUlang() {
                $.get('/piket/monitoring-data', function(res) {
                    $('#pk-isi').html(res.html);
                    $('#r-total').text(res.ringkasan.total);
                    $('#r-hadir').text(res.ringkasan.hadir);
                    $('#r-belum').text(res.ringkasan.berlangsung + res.ringkasan.terlewat);
                    $('#r-izin').text(res.ringkasan.izin);
                    $('#pk-jam').text(res.jam);
                    terapkanFilter();
                });
            }
            setInterval(muatUlang, 60000);

            $(document).on('click', '.pk-btn-wa', function() {
                var btn = $(this);
                if (!bertugas) {
                    Swal.fire('Tidak bisa mengirim', 'Anda tidak memiliki jadwal piket hari ini.', 'warning');
                    return;
                }
                Swal.fire({
                    title: 'Kirim WA pengingat?',
                    html: 'Ke <b>' + $('<div>').text(btn.data('nama')).html() + '</b><br>Mapel: ' + $('<div>').text(btn.data('mapel')).html(),
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Kirim',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#22c55e'
                }).then(function(r) {
                    if (!r.isConfirmed) return;
                    btn.prop('disabled', true).html('Mengirim...');
                    $.post('/piket/kirim-wa', {
                        _token: '{{ csrf_token() }}',
                        jadwal_id: btn.data('jadwal')
                    }, function(res) {
                        Swal.fire(res.success ? 'Terkirim' : 'Gagal', res.message, res.success ? 'success' : 'error');
                        muatUlang();
                    }).fail(function() {
                        Swal.fire('Gagal', 'Terjadi kesalahan, coba lagi.', 'error');
                        muatUlang();
                    });
                });
            });
        });
    </script>
@endpush
