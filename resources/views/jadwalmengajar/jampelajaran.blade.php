@extends('layouts.admin.tabler')

@section('content')
<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle">Data Master</div>
                <h2 class="page-title">Jam Pelajaran</h2>
            </div>
            <div class="col-auto ms-auto d-print-none">
                <a href="/panel/jadwalmengajar" class="btn btn-outline-primary">Ke Jadwal Mengajar</a>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">
        @include('jadwalmengajar._alert')

        @php $namaCabang = optional($cabang->firstWhere('kode_cabang', $kodeCabang))->nama_cabang ?? $kodeCabang; @endphp

        {{-- Pilih Lokasi Sekolah --}}
        <form method="GET" action="/panel/jampelajaran" class="row g-2 align-items-center mb-3">
            <input type="hidden" name="lembaga" value="{{ $lembaga }}">
            <div class="col-auto">
                <label class="form-label mb-0">Lokasi Sekolah</label>
            </div>
            <div class="col-md-3">
                <select name="kode_cabang" class="form-select" onchange="this.form.submit()">
                    @foreach ($cabang as $c)
                        <option value="{{ $c->kode_cabang }}" {{ $kodeCabang === $c->kode_cabang ? 'selected' : '' }}>{{ $c->nama_cabang }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        {{-- Tab Lembaga --}}
        <ul class="nav nav-tabs mb-3">
            @foreach ($daftarLembaga as $l)
                <li class="nav-item">
                    <a class="nav-link {{ $lembaga === $l ? 'active' : '' }}" href="/panel/jampelajaran?kode_cabang={{ $kodeCabang }}&lembaga={{ $l }}">{{ $l }}</a>
                </li>
            @endforeach
        </ul>

        <div class="row row-cards">
            <div class="col-md-4">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title" id="form-title">Tambah Jam Pelajaran {{ $lembaga }} &middot; {{ $namaCabang }}</h3>
                    </div>
                    <div class="card-body">
                        <form action="/panel/jampelajaran/store" method="POST" id="form-jam">
                            @csrf
                            <input type="hidden" name="kode_cabang" value="{{ $kodeCabang }}">
                            <input type="hidden" name="lembaga" value="{{ $lembaga }}">
                            <div class="mb-3">
                                <label class="form-label">Jam Ke-</label>
                                <input type="number" class="form-control" name="jam_ke" id="jam_ke" min="0" max="20"
                                       value="{{ old('jam_ke', ($jamPelajaran->max('jam_ke') ?? 0) + 1) }}" required>
                            </div>
                            <div class="row">
                                <div class="col-6 mb-3">
                                    <label class="form-label">Mulai</label>
                                    <input type="text" class="form-control jam-24" name="jam_mulai" id="jam_mulai" placeholder="07:30" maxlength="5" autocomplete="off"
                                           value="{{ old('jam_mulai', $jamPelajaran->last() ? substr($jamPelajaran->last()->jam_selesai, 0, 5) : '') }}" required>
                                </div>
                                <div class="col-6 mb-3">
                                    <label class="form-label">Selesai</label>
                                    <input type="text" class="form-control jam-24" name="jam_selesai" id="jam_selesai" placeholder="08:10" maxlength="5" autocomplete="off" value="{{ old('jam_selesai') }}" required>
                                </div>
                            </div>
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary flex-fill" id="btn-submit">Simpan</button>
                                <button type="button" class="btn d-none" id="btn-batal">Batal</button>
                            </div>
                        </form>
                    </div>
                </div>
                <div class="text-muted small mt-2">
                    Jam pelajaran dipakai sebagai template saat menyusun jadwal. Jam di jadwal tetap bisa disesuaikan
                    (misalnya hari Jumat yang lebih pendek).
                </div>
            </div>

            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Daftar Jam Pelajaran {{ $lembaga }} &middot; {{ $namaCabang }} ({{ $jamPelajaran->count() }})</h3>
                    </div>
                    <div class="table-responsive">
                        <table class="table card-table table-vcenter">
                            <thead>
                                <tr>
                                    <th>Jam Ke-</th>
                                    <th>Mulai</th>
                                    <th>Selesai</th>
                                    <th>Durasi</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($jamPelajaran as $j)
                                    <tr>
                                        <td><strong>{{ $j->jam_ke }}</strong></td>
                                        <td>{{ substr($j->jam_mulai, 0, 5) }}</td>
                                        <td>{{ substr($j->jam_selesai, 0, 5) }}</td>
                                        <td>{{ (strtotime($j->jam_selesai) - strtotime($j->jam_mulai)) / 60 }} menit</td>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-sm btn-info btn-edit"
                                                    data-id="{{ $j->id }}" data-jam_ke="{{ $j->jam_ke }}"
                                                    data-mulai="{{ substr($j->jam_mulai, 0, 5) }}" data-selesai="{{ substr($j->jam_selesai, 0, 5) }}">
                                                Edit
                                            </button>
                                            <form action="/panel/jampelajaran/{{ $j->id }}/delete" method="POST" class="d-inline"
                                                  onsubmit="return confirm('Hapus jam ke-{{ $j->jam_ke }}?');">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">Belum ada jam pelajaran untuk {{ $lembaga }} di {{ $namaCabang }}.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('myscript')
<script>
    $(function () {
        // Format jam 24 jam (HH:MM), sama seperti halaman Jam Kerja
        $('.jam-24').mask('00:00');

        const form = $('#form-jam');
        const defaults = {
            action: form.attr('action'),
            jam_ke: $('#jam_ke').val(),
            mulai: $('#jam_mulai').val(),
            selesai: $('#jam_selesai').val(),
            title: $('#form-title').text(),
        };

        $('.btn-edit').on('click', function () {
            form.attr('action', '/panel/jampelajaran/' + $(this).data('id') + '/update');
            $('#jam_ke').val($(this).data('jam_ke'));
            $('#jam_mulai').val($(this).data('mulai'));
            $('#jam_selesai').val($(this).data('selesai'));
            $('#form-title').text('Edit Jam Ke-' + $(this).data('jam_ke'));
            $('#btn-submit').text('Update');
            $('#btn-batal').removeClass('d-none');
        });

        $('#btn-batal').on('click', function () {
            form.attr('action', defaults.action);
            $('#jam_ke').val(defaults.jam_ke);
            $('#jam_mulai').val(defaults.mulai);
            $('#jam_selesai').val(defaults.selesai);
            $('#form-title').text(defaults.title);
            $('#btn-submit').text('Simpan');
            $(this).addClass('d-none');
        });
    });
</script>
@endpush
