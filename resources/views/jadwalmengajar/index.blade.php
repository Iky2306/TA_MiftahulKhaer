@extends('layouts.admin.tabler')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Data Master</div>
                <h2 class="page-title">Jadwal Mengajar</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <div class="btn-list">
                    <a href="/panel/jampelajaran" class="btn btn-outline-primary">Atur Jam Pelajaran</a>
                    <button type="button" class="btn btn-primary" id="btn-tambah">Tambah Jadwal</button>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        @include('jadwalmengajar._alert')

        {{-- Filter --}}
        <div class="card mb-3">
            <div class="card-body">
                <form action="/panel/jadwalmengajar" method="GET" class="row g-2">
                    <div class="col-md-2">
                        <select name="kode_cabang" class="form-select">
                            <option value="">Semua Lokasi</option>
                            @foreach ($cabang as $c)
                                <option value="{{ $c->kode_cabang }}" {{ request('kode_cabang') == $c->kode_cabang ? 'selected' : '' }}>{{ $c->nama_cabang }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="lembaga" class="form-select">
                            <option value="">Semua Lembaga</option>
                            @foreach ($daftarLembaga as $l)
                                <option value="{{ $l }}" {{ request('lembaga') == $l ? 'selected' : '' }}>{{ $l }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="kode_kelas" class="form-select">
                            <option value="">Semua Kelas</option>
                            @foreach ($kelas as $k)
                                <option value="{{ $k->kode_kelas }}" {{ request('kode_kelas') == $k->kode_kelas ? 'selected' : '' }}>{{ $k->nama_kelas }} ({{ $k->lembaga }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="nik" class="form-select">
                            <option value="">Semua Guru</option>
                            @foreach ($gurus as $g)
                                <option value="{{ $g->nik }}" {{ request('nik') == $g->nik ? 'selected' : '' }}>{{ $g->nama_lengkap }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="hari" class="form-select">
                            <option value="">Semua Hari</option>
                            @foreach ($daftarHari as $h)
                                <option value="{{ $h }}" {{ request('hari') == $h ? 'selected' : '' }}>{{ $h }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">Filter</button>
                        <a href="/panel/jadwalmengajar" class="btn">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        {{-- Tabel Jadwal --}}
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">Daftar Jadwal ({{ $jadwal->count() }})</h3>
            </div>
            <div class="table-responsive">
                <table class="table card-table table-vcenter">
                    <thead>
                        <tr>
                            <th>Hari</th>
                            <th>Jam</th>
                            <th>Kelas</th>
                            <th>Mata Pelajaran</th>
                            <th>Guru</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($jadwal as $j)
                            <tr class="{{ $j->aktif ? '' : 'text-muted' }}">
                                <td><strong>{{ $j->hari }}</strong></td>
                                <td>
                                    {{ substr($j->jam_mulai, 0, 5) }} - {{ substr($j->jam_selesai, 0, 5) }}
                                    @if ($j->jam_ke_mulai)
                                        <div class="small text-muted">
                                            Jam ke-{{ $j->jam_ke_mulai }}{{ $j->jam_ke_selesai && $j->jam_ke_selesai != $j->jam_ke_mulai ? '-' . $j->jam_ke_selesai : '' }}
                                        </div>
                                    @endif
                                </td>
                                <td>{{ $j->kelas->nama_kelas ?? $j->kode_kelas }} <span class="small text-muted">({{ $j->kelas->lembaga ?? '-' }})</span></td>
                                <td>{{ $j->mapel->nama_mapel ?? '-' }}</td>
                                <td>{{ $j->guru->nama_lengkap ?? $j->nik }}</td>
                                <td>
                                    @if ($j->aktif)
                                        <span class="badge bg-success">Aktif</span>
                                    @else
                                        <span class="badge bg-secondary">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-sm btn-info btn-edit"
                                            data-id="{{ $j->id }}"
                                            data-nik="{{ $j->nik }}"
                                            data-kode_kelas="{{ $j->kode_kelas }}"
                                            data-mapel_kelas_id="{{ $j->mapel_kelas_id }}"
                                            data-hari="{{ $j->hari }}"
                                            data-jam_ke_mulai="{{ $j->jam_ke_mulai }}"
                                            data-jam_ke_selesai="{{ $j->jam_ke_selesai }}"
                                            data-jam_mulai="{{ substr($j->jam_mulai, 0, 5) }}"
                                            data-jam_selesai="{{ substr($j->jam_selesai, 0, 5) }}">
                                        Edit
                                    </button>
                                    <form action="/panel/jadwalmengajar/{{ $j->id }}/toggle" method="POST" class="d-inline">
                                        @csrf
                                        <button type="submit" class="btn btn-sm {{ $j->aktif ? 'btn-warning' : 'btn-success' }}">
                                            {{ $j->aktif ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                    <form action="/panel/jadwalmengajar/{{ $j->id }}/delete" method="POST" class="d-inline"
                                          onsubmit="return confirm('Hapus jadwal ini?');">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-4">Belum ada jadwal mengajar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Modal Tambah / Edit Jadwal --}}
<div class="modal modal-blur fade" id="modal-jadwal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-title">Tambah Jadwal</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form action="/panel/jadwalmengajar/store" method="POST" id="form-jadwal">
                @csrf
                <input type="hidden" name="_jadwal_id" id="f_jadwal_id" value="">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Guru</label>
                        <select name="nik" id="f_nik" class="form-select" required>
                            <option value="">Pilih Guru</option>
                            @foreach ($gurus as $g)
                                <option value="{{ $g->nik }}">{{ $g->nama_lengkap }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label">Kelas</label>
                            <select name="kode_kelas" id="f_kode_kelas" class="form-select" required>
                                <option value="">Pilih Kelas</option>
                                @foreach ($kelas as $k)
                                    <option value="{{ $k->kode_kelas }}">{{ $k->nama_kelas }} ({{ $k->lembaga }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label">Mata Pelajaran</label>
                            <select name="mapel_kelas_id" id="f_mapel" class="form-select" required>
                                <option value="">Pilih kelas dulu</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Hari</label>
                        <select name="hari" id="f_hari" class="form-select" required>
                            @foreach ($daftarHari as $h)
                                <option value="{{ $h }}">{{ $h }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2" id="pilih-jam-ke">
                        <label class="form-label">Jam Pelajaran</label>
                        <div class="input-group">
                            <select name="jam_ke_mulai" id="f_jam_ke_mulai" class="form-select" aria-label="Dari jam ke">
                                <option value="">-</option>
                            </select>
                            <span class="input-group-text">s/d</span>
                            <select name="jam_ke_selesai" id="f_jam_ke_selesai" class="form-select" aria-label="Sampai jam ke">
                                <option value="">-</option>
                            </select>
                        </div>
                    </div>
                    <div class="small text-muted mb-2" id="ringkas-jam">
                        Waktu mengajar: <strong class="text-body" id="txt-jam">-</strong>
                        &middot; <a href="#" id="btn-ubah-jam">Ubah manual</a>
                    </div>
                    <div class="mb-2" id="manual-jam" style="display: none;">
                        <label class="form-label">Waktu Mengajar</label>
                        <div class="input-group">
                            <input type="text" name="jam_mulai" id="f_jam_mulai" class="form-control jam-24" placeholder="07:30" maxlength="5" autocomplete="off" required aria-label="Jam mulai">
                            <span class="input-group-text">s/d</span>
                            <input type="text" name="jam_selesai" id="f_jam_selesai" class="form-control jam-24" placeholder="08:10" maxlength="5" autocomplete="off" required aria-label="Jam selesai">
                        </div>
                    </div>
                    <div class="small text-muted" id="info-jam" style="display: none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn me-auto" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary" id="btn-simpan">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('myscript')
<script>
    $(function () {
        // Format jam 24 jam (HH:MM), sama seperti halaman Jam Kerja
        $('.jam-24').mask('00:00');

        const modal ={ show: () => $('#modal-jadwal').modal('show') };
        let jamPelajaran = [];

        function loadMapel(kodeKelas, selected) {
            const select = $('#f_mapel').html('<option value="">Memuat...</option>');
            if (!kodeKelas) {
                select.html('<option value="">Pilih kelas dulu</option>');
                return $.Deferred().resolve();
            }
            return $.getJSON('/panel/jadwalmengajar/mapel/' + encodeURIComponent(kodeKelas), function (data) {
                let html = '<option value="">' + (data.length ? 'Pilih Mapel' : 'Kelas belum punya mapel') + '</option>';
                data.forEach(m => html += `<option value="${m.id}">${$('<div>').text(m.nama_mapel).html()}</option>`);
                select.html(html).val(selected || '');
            });
        }

        function loadJamPelajaran(kodeKelas, selMulai, selSelesai) {
            $('#f_jam_ke_mulai, #f_jam_ke_selesai').html('<option value="">-</option>');
            jamPelajaran = [];
            if (!kodeKelas) {
                aturTampilanJam();
                return $.Deferred().resolve();
            }
            return $.getJSON('/panel/jampelajaran/by-kelas/' + encodeURIComponent(kodeKelas), function (data) {
                jamPelajaran = data;
                let htmlMulai = '<option value="">Dari jam ke-</option>';
                let htmlSelesai = '<option value="">Sampai jam ke-</option>';
                data.forEach(j => {
                    htmlMulai += `<option value="${j.jam_ke}">Jam ke-${j.jam_ke} (${j.jam_mulai.substr(0,5)})</option>`;
                    htmlSelesai += `<option value="${j.jam_ke}">Jam ke-${j.jam_ke} (${j.jam_selesai.substr(0,5)})</option>`;
                });
                $('#f_jam_ke_mulai').html(htmlMulai).val(selMulai || '');
                $('#f_jam_ke_selesai').html(htmlSelesai).val(selSelesai || '');
            }).always(aturTampilanJam);
        }

        // Tampilan jam: pilih jam ke- + ringkasan waktu; input manual hanya bila perlu
        let manualDibuka = false;
        function aturTampilanJam() {
            const adaJamPelajaran = jamPelajaran.length > 0;
            const mulai = $('#f_jam_mulai').val(), selesai = $('#f_jam_selesai').val();
            const pMulai = jamPelajaran.find(j => j.jam_ke == $('#f_jam_ke_mulai').val());
            const pSelesai = jamPelajaran.find(j => j.jam_ke == $('#f_jam_ke_selesai').val());
            // jam disesuaikan manual (beda dari jam pelajaran) -> tampilkan input agar terlihat
            const beda = (mulai && pMulai && mulai !== pMulai.jam_mulai.substr(0, 5))
                || (selesai && pSelesai && selesai !== pSelesai.jam_selesai.substr(0, 5));
            const manual = !adaJamPelajaran || manualDibuka || beda;

            $('#pilih-jam-ke').toggle(adaJamPelajaran);
            $('#manual-jam').toggle(manual);
            $('#ringkas-jam').toggle(adaJamPelajaran && !manual);
            $('#txt-jam').text(mulai && selesai ? mulai + ' - ' + selesai : 'pilih jam pelajaran');
            $('#info-jam').toggle(!adaJamPelajaran && !!$('#f_kode_kelas').val())
                .text('Jam Pelajaran untuk lokasi & lembaga kelas ini belum diatur. Isi waktu mengajar manual.');
        }
        $('#btn-ubah-jam').on('click', function (e) {
            e.preventDefault();
            manualDibuka = true;
            aturTampilanJam();
            $('#f_jam_mulai').focus();
        });
        $('#f_jam_mulai, #f_jam_selesai').on('input', function () { $('#txt-jam').text($('#f_jam_mulai').val() + ' - ' + $('#f_jam_selesai').val()); });
        // Waktu belum terisi saat simpan -> tampilkan input dulu agar validasi browser terlihat
        $('#btn-simpan').on('click', function () {
            if (!$('#f_jam_mulai').val() || !$('#f_jam_selesai').val()) {
                manualDibuka = true;
                aturTampilanJam();
            }
        });

        // Isi otomatis jam mulai/selesai dari jam pelajaran yang dipilih
        function syncJam() {
            const mulai = jamPelajaran.find(j => j.jam_ke == $('#f_jam_ke_mulai').val());
            let selesai = jamPelajaran.find(j => j.jam_ke == $('#f_jam_ke_selesai').val());
            if (mulai && !selesai) {
                selesai = mulai;
                $('#f_jam_ke_selesai').val(mulai.jam_ke);
            }
            if (mulai) $('#f_jam_mulai').val(mulai.jam_mulai.substr(0, 5));
            if (selesai) $('#f_jam_selesai').val(selesai.jam_selesai.substr(0, 5));
            aturTampilanJam();
        }

        $('#f_kode_kelas').on('change', function () {
            loadMapel(this.value);
            loadJamPelajaran(this.value);
        });
        $('#f_jam_ke_mulai, #f_jam_ke_selesai').on('change', syncJam);

        $('#btn-tambah').on('click', function () {
            $('#form-jadwal').attr('action', '/panel/jadwalmengajar/store')[0].reset();
            $('#f_jadwal_id').val('');
            $('#modal-title').text('Tambah Jadwal');
            $('#btn-simpan').text('Simpan');
            manualDibuka = false;
            loadMapel('');
            loadJamPelajaran('');
            modal.show();
        });

        $('.btn-edit').on('click', function () {
            const d = $(this).data();
            $('#form-jadwal').attr('action', '/panel/jadwalmengajar/' + d.id + '/update');
            $('#f_jadwal_id').val(d.id);
            $('#modal-title').text('Edit Jadwal');
            $('#btn-simpan').text('Update');
            manualDibuka = false;
            $('#f_nik').val(d.nik);
            $('#f_kode_kelas').val(d.kode_kelas);
            $('#f_hari').val(d.hari);
            $('#f_jam_mulai').val(d.jam_mulai);
            $('#f_jam_selesai').val(d.jam_selesai);
            loadMapel(d.kode_kelas, d.mapel_kelas_id);
            loadJamPelajaran(d.kode_kelas, d.jam_ke_mulai, d.jam_ke_selesai);
            modal.show();
        });

        // Buka kembali modal jika simpan gagal (validasi / bentrok) saat tambah/edit
        @if (($errors->any() || session('warning')) && old('kode_kelas'))
            @if (old('_jadwal_id'))
                $('#form-jadwal').attr('action', '/panel/jadwalmengajar/' + @json(old('_jadwal_id')) + '/update');
                $('#f_jadwal_id').val(@json(old('_jadwal_id')));
                $('#modal-title').text('Edit Jadwal');
                $('#btn-simpan').text('Update');
            @endif
            $('#f_nik').val(@json(old('nik')));
            $('#f_kode_kelas').val(@json(old('kode_kelas')));
            $('#f_hari').val(@json(old('hari')));
            $('#f_jam_mulai').val(@json(old('jam_mulai')));
            $('#f_jam_selesai').val(@json(old('jam_selesai')));
            loadMapel(@json(old('kode_kelas')), @json(old('mapel_kelas_id')));
            loadJamPelajaran(@json(old('kode_kelas')), @json(old('jam_ke_mulai')), @json(old('jam_ke_selesai')));
            modal.show();
        @endif
    });
</script>
@endpush
