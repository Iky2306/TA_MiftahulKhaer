<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Karyawan;
use App\Models\Presensi;
use App\Models\Departemen;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;


class PayrollController extends Controller
{


    /** ==================== PAYROLL GURU ==================== **/

public function setingGajiGuru()
{
    $settingGaji = DB::table('setting_gaji_guru')->get();

    return view('payroll.guru.seting_gaji', compact('settingGaji'));
}

public function simpanSetingGajiGuru(Request $request)
{
    $golongan = $request->golongan ?? [];
    $transport = $request->transport ?? [];
    $simpanan_koperasi = $request->simpanan_koperasi ?? [];
    $dana_sosial = $request->dana_sosial ?? [];
    $gaji_pokok = $request->gaji_pokok ?? [];

    // Validasi apakah golongan tidak kosong
    if (empty($golongan)) {
        return redirect()->back()->with('error', 'Data golongan tidak boleh kosong!');
    }

    foreach ($golongan as $index => $g) {
        DB::table('setting_gaji_guru')->updateOrInsert(
            ['golongan' => $g],
            [
                'transport' => $this->convertToNumber($transport[$index] ?? '0'),
                'simpanan_koperasi' => $this->convertToNumber($simpanan_koperasi[$index] ?? '0'),
                'dana_sosial' => $this->convertToNumber($dana_sosial[$index] ?? '0'),
                'gaji_pokok' => $this->convertToNumber($gaji_pokok[$index] ?? '0'),
                'updated_at' => now()
            ]
        );
    }

    return redirect()->back()->with('success', 'Pengaturan gaji per golongan berhasil disimpan!');
}

// Method convertToNumber
/**
 * Jumlah hari hadir untuk payroll: 1 per tanggal bila ada presensi harian 'h'
 * atau minimal 1 absen mapel (H/K). Sama dengan hitungan laporan rekap absensi.
 */
private function jumlahHadir($nik, $dari, $sampai): int
{
    return app(\App\Services\AbsensiMapelService::class)->jumlahHadir($dari, $sampai, [$nik])->get($nik, 0);
}

private function convertToNumber($value)
{
    if (empty($value) || is_null($value)) {
        return 0;
    }
    return (int) str_replace('.', '', $value);
}

public function dataJabatanGuru()
{
        $departemen = Departemen::orderBy('nama_dept')->get();
        return view('payroll.guru.jabatan', compact('departemen'));
}

public function dataGuru(Request $request)
{
    $bulanSekarang = date('m');
    $tahunSekarang = date('Y');

    $guru = DB::table('guru')
        ->join('karyawan', 'guru.karyawan_nik', '=', 'karyawan.nik')
        ->leftJoin('setting_gaji_guru as sg', 'sg.golongan', '=', 'guru.golongan')
        ->select(
            'guru.id', 'guru.karyawan_nik', 'guru.lokasi_sekolah', 'guru.jabatan',
            'guru.golongan', 'guru.tunjangan_jabatan', 'guru.jam_mengajar', 'guru.potongan',
            'guru.created_at', 'guru.updated_at', 'karyawan.nama_lengkap',
            'sg.transport', 'sg.simpanan_koperasi', 'sg.dana_sosial', 'sg.gaji_pokok'
        )
        ->when($request->has('lokasi_filter') && $request->lokasi_filter != '', 
            fn($query) => $query->where('guru.lokasi_sekolah', $request->lokasi_filter))
        ->when(Auth::guard('user')->user()?->hasRole('staff'), function($query) {
            $kode_cabang = Auth::guard('user')->user()->kode_cabang;
            $cabang = DB::table('cabang')->where('kode_cabang', $kode_cabang)->first();
            return $query->where('guru.lokasi_sekolah', $cabang ? $cabang->nama_cabang : '');
        })
        ->orderBy('karyawan.nama_lengkap', 'asc')
        ->get();

    $guru = $guru->map(function($g) use ($bulanSekarang, $tahunSekarang) {
        $dari = "$tahunSekarang-" . str_pad($bulanSekarang, 2, '0', STR_PAD_LEFT) . "-01";
        $sampai = date("Y-m-t", strtotime($dari));
        
        // Hadir: presensi harian 'h' atau min. 1 absen mapel (H/K) per tanggal
        
        $g->kehadiran = $this->jumlahHadir($g->karyawan_nik, $dari, $sampai);
        return $g;
    });

    $karyawan = Karyawan::orderBy('nama_lengkap')->get();
    $jabatan = Departemen::orderBy('nama_dept')->get();

    return view('payroll.guru.data_guru', compact('guru', 'karyawan', 'jabatan'));
}

public function storeGuru(Request $request)
{
    $request->validate([
        'karyawan_id' => 'required',
        'lokasi_sekolah' => 'required',
        'jabatan' => 'required',
        'golongan' => 'required|numeric',
        'jam_mengajar' => 'required|numeric'
    ]);

    $existingGuru = DB::table('guru')->where('karyawan_nik', $request->karyawan_id)->first();

    if ($existingGuru) {
        return redirect()->back()->with('error', 'Guru dengan username tersebut sudah terdaftar!');
    }

    DB::table('guru')->insert([
        'karyawan_nik' => $request->karyawan_id,
        'lokasi_sekolah' => $request->lokasi_sekolah,
        'jabatan' => $request->jabatan,
        'golongan' => $request->golongan,
        'tunjangan_jabatan' => str_replace(['Rp', '.', ' '], '', $request->tunjangan_jabatan) ?: 0,
        'jam_mengajar' => $request->jam_mengajar,
        'potongan' => str_replace(['Rp', '.', ' '], '', $request->potongan) ?: 0, // ✅ tambahan
        'created_at' => now()
    ]);

    return redirect()->back()->with('success', 'Data guru berhasil ditambahkan!');
}

public function editGuru($id)
{
    $guru = DB::table('guru')
        ->join('karyawan', 'guru.karyawan_nik', '=', 'karyawan.nik')
        ->select('guru.*', 'karyawan.nama_lengkap')
        ->where('guru.id', $id)
        ->first();

    $jabatan = DB::table('departemen')->get(); // Ambil data jabatan

    return view('payroll.guru.edit', compact('guru', 'jabatan'));
}

public function updateGuru(Request $request, $id)
{
    $request->validate([
        'lokasi_sekolah'   => 'required',
        'jabatan'          => 'required',
        'golongan'         => 'required|numeric',
        'jam_mengajar'     => 'required|numeric'
    ]);

    DB::table('guru')->where('id', $id)->update([
        'lokasi_sekolah'     => $request->lokasi_sekolah,
        'jabatan'            => $request->jabatan,
        'golongan'           => $request->golongan,
        'tunjangan_jabatan'  => str_replace(['Rp', '.', ' '], '', $request->tunjangan_jabatan) ?: 0,
        'jam_mengajar'       => $request->jam_mengajar,
        'potongan'           => str_replace(['Rp', '.', ' '], '', $request->potongan) ?: 0,
        'updated_at'         => now()
    ]);

    return redirect()->route('payroll.guru.data')
                     ->with('success', 'Data guru berhasil diperbarui!');
}
public function deleteGuru($id)
    {
        DB::table('guru')->where('id', $id)->delete();
        return redirect()->back()->with('success', 'Data guru berhasil dihapus!');
}

public function rekapGajiGuru(Request $request)
{
    $bulan = (int) $request->get('bulan', date('m'));
    $tahun = (int) $request->get('tahun', date('Y'));

    $rekap = DB::table('guru')
        ->join('karyawan', 'guru.karyawan_nik', '=', 'karyawan.nik')
        ->leftJoin('setting_gaji_guru', 'guru.golongan', '=', 'setting_gaji_guru.golongan')
        ->select(
            'guru.id',
            'guru.karyawan_nik',
            'guru.lokasi_sekolah',
            'guru.jabatan',
            'guru.tunjangan_jabatan',
            'guru.jam_mengajar as tjm',
            'guru.golongan',
            'guru.potongan',
            'karyawan.nama_lengkap',
            DB::raw('COALESCE(setting_gaji_guru.gaji_pokok, 0) as gaji_pokok'),
            DB::raw('COALESCE(setting_gaji_guru.transport, 0) as transport'),
            DB::raw('COALESCE(setting_gaji_guru.simpanan_koperasi, 0) as simpanan_koperasi'),
            DB::raw('COALESCE(setting_gaji_guru.dana_sosial, 0) as dana_sosial')
        )
        ->when($request->lokasi, fn($query) => $query->where('guru.lokasi_sekolah', $request->lokasi))
        ->when(Auth::guard('user')->user()?->hasRole('staff'), function($query) {
            $kode_cabang = Auth::guard('user')->user()->kode_cabang;
            $cabang = DB::table('cabang')->where('kode_cabang', $kode_cabang)->first();
            return $query->where('guru.lokasi_sekolah', $cabang ? $cabang->nama_cabang : '');
        })
        ->when($request->golongan, fn($query) => $query->where('guru.golongan', $request->golongan))
        ->orderBy('karyawan.nama_lengkap')
        ->get();

    // SINKRONISASI: Query yang SAMA PERSIS dengan laporan rekap absensi
    $rekap = $rekap->map(function($guru) use ($bulan, $tahun) {
        $dari = "$tahun-" . str_pad($bulan, 2, '0', STR_PAD_LEFT) . "-01";
        $sampai = date("Y-m-t", strtotime($dari));
        
        // Query PERSIS SAMA dengan PresensiController->cetakrekap()
        // Hadir: presensi harian 'h' atau min. 1 absen mapel (H/K) per tanggal
        
        // Hitung hanya yang status 'h' (seperti di view rekap yang dihitung sebagai kehadiran)
        $hadir = $this->jumlahHadir($guru->karyawan_nik, $dari, $sampai);
        
        // Perhitungan gaji
        $jml_gaji_pokok = $guru->tjm * $guru->gaji_pokok;
        $jml_transport = $hadir * $guru->transport;
        $total_honor = $jml_gaji_pokok + $jml_transport + $guru->tunjangan_jabatan;
        $total_potongan = $guru->dana_sosial + $guru->simpanan_koperasi + $guru->potongan;
        $total_gaji = $total_honor - $total_potongan;
        
        $guru->hadir = $hadir;
        $guru->jml_gaji_pokok = $jml_gaji_pokok;
        $guru->jml_transport = $jml_transport;
        $guru->total_honor = $total_honor;
        $guru->total_potongan = $total_potongan;
        $guru->total_gaji = $total_gaji;
        
        return $guru;
    });

    $summary = [
        'total_jam_mengajar' => $rekap->sum('tjm'),
        'total_honor_mengajar' => $rekap->sum('jml_gaji_pokok'),
        'total_transport' => $rekap->sum('jml_transport'),
        'total_tunjangan' => $rekap->sum('tunjangan_jabatan'),
        'total_potongan' => $rekap->sum('total_potongan'),
        'total_gaji' => $rekap->sum('total_gaji')
    ];

    return view('payroll.guru.rekap_gaji', [
        'rekap' => $rekap,
        'summary' => $summary,
        'bulan' => $bulan,
        'tahun' => $tahun,
    ]);
}

public function cetakRekapGajiGuru(Request $request)
{
    $bulan = (int) $request->get('bulan', date('m'));
    $tahun = (int) $request->get('tahun', date('Y'));

    $rekap = DB::table('guru')
        ->join('karyawan', 'guru.karyawan_nik', '=', 'karyawan.nik')
        ->leftJoin('setting_gaji_guru', 'guru.golongan', '=', 'setting_gaji_guru.golongan')
        ->select(
            'guru.id',
            'guru.karyawan_nik',
            'guru.lokasi_sekolah',
            'guru.jabatan',
            'guru.tunjangan_jabatan',
            'guru.jam_mengajar as tjm',
            'guru.golongan',
            'karyawan.nama_lengkap',
            DB::raw('COALESCE(setting_gaji_guru.gaji_pokok,0) as gaji_pokok'),
            DB::raw('COALESCE(setting_gaji_guru.transport,0) as transport'),
            DB::raw('COALESCE(setting_gaji_guru.dana_sosial,0) as dana_sosial'),
            DB::raw('COALESCE(setting_gaji_guru.simpanan_koperasi,0) as simpanan_koperasi'),
            DB::raw('COALESCE(guru.potongan,0) as potongan')
        )
        ->when($request->lokasi, fn($q) => $q->where('guru.lokasi_sekolah', $request->lokasi))
        ->when(Auth::guard('user')->user()?->hasRole('staff'), function($q) {
            $kode_cabang = Auth::guard('user')->user()->kode_cabang;
            $cabang = DB::table('cabang')->where('kode_cabang', $kode_cabang)->first();
            return $q->where('guru.lokasi_sekolah', $cabang ? $cabang->nama_cabang : '');
        })
        ->when($request->golongan, fn($q) => $q->where('guru.golongan', $request->golongan))
        ->orderBy('karyawan.nama_lengkap', 'asc')
        ->get();

    $rekap = $rekap->map(function($guru) use ($bulan, $tahun) {
        $dari = "$tahun-" . str_pad($bulan, 2, '0', STR_PAD_LEFT) . "-01";
        $sampai = date("Y-m-t", strtotime($dari));
        
        // Hadir: presensi harian 'h' atau min. 1 absen mapel (H/K) per tanggal
        
        $hadir = $this->jumlahHadir($guru->karyawan_nik, $dari, $sampai);
        
        $jml_gaji_pokok = $guru->tjm * $guru->gaji_pokok;
        $jml_transport = $hadir * $guru->transport;
        $total_gaji = ($jml_gaji_pokok + $jml_transport + $guru->tunjangan_jabatan)
                    - ($guru->dana_sosial + $guru->simpanan_koperasi + $guru->potongan);
        
        $guru->hadir = $hadir;
        $guru->jml_gaji_pokok = $jml_gaji_pokok;
        $guru->jml_transport = $jml_transport;
        $guru->total_gaji = $total_gaji;
        
        return $guru;
    });

    $lokasi_name = $request->lokasi;
    if (Auth::guard('user')->user()?->hasRole('staff')) {
        $cabang = DB::table('cabang')->where('kode_cabang', Auth::guard('user')->user()->kode_cabang)->first();
        $lokasi_name = $cabang ? $cabang->nama_cabang : '';
    }

    return view('payroll.guru.cetak', [
        'rekap' => $rekap,
        'bulan' => $bulan,
        'tahun' => $tahun,
        'lokasi' => $lokasi_name,
        'golongan' => $request->golongan
    ]);
}

public function cetakSlip(Request $request)
{
    $bulan = $request->get('bulan', date('m'));
    $tahun = $request->get('tahun', date('Y'));
    
    $bulanIndo = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret',
        4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September',
        10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    ];

    $rekap = DB::select("
        SELECT 
            g.id AS guru_id,
            k.nama_lengkap,
            g.lokasi_sekolah,
            g.jabatan,
            g.jam_mengajar AS tjm,
            sg.gaji_pokok,
            (g.jam_mengajar * IFNULL(sg.gaji_pokok, 0)) AS jml_gaji_pokok,
            IFNULL(p.jumlah_hadir, 0) AS hadir,
            sg.transport,
            (IFNULL(p.jumlah_hadir, 0) * IFNULL(sg.transport, 0)) AS jml_transport,
            g.tunjangan_jabatan,
            g.potongan,
            sg.dana_sosial,
            sg.simpanan_koperasi,
            (
                (g.jam_mengajar * IFNULL(sg.gaji_pokok, 0)) +
                (IFNULL(p.jumlah_hadir, 0) * IFNULL(sg.transport, 0)) +
                IFNULL(g.tunjangan_jabatan, 0)
                -
                (IFNULL(sg.dana_sosial,0) + IFNULL(sg.simpanan_koperasi,0) + IFNULL(g.potongan,0))
            ) AS total_gaji
        FROM guru g
        JOIN karyawan k ON g.karyawan_nik = k.nik
        LEFT JOIN (
            SELECT nik, COUNT(DISTINCT tgl) as jumlah_hadir
            FROM (
                SELECT nik, tgl_presensi AS tgl FROM presensi
                WHERE MONTH(tgl_presensi) = ? AND YEAR(tgl_presensi) = ? AND status = 'h'
                UNION
                SELECT nik, tanggal AS tgl FROM presensi_mapel
                WHERE MONTH(tanggal) = ? AND YEAR(tanggal) = ? AND status IN ('H', 'K')
            ) hadir
            GROUP BY nik
        ) p ON k.nik = p.nik
        LEFT JOIN setting_gaji_guru sg ON sg.golongan = g.golongan
        WHERE 1=1
            " . ($request->lokasi ? " AND g.lokasi_sekolah = '" . $request->lokasi . "'" : "") . "
            " . (Auth::guard('user')->user()?->hasRole('staff') ? " AND g.lokasi_sekolah = (SELECT nama_cabang FROM cabang WHERE kode_cabang = '" . Auth::guard('user')->user()->kode_cabang . "')" : "") . "
            " . ($request->golongan ? " AND g.golongan = '" . $request->golongan . "'" : "") . "
        ORDER BY k.nama_lengkap ASC
    ", [$bulan, $tahun, $bulan, $tahun]);

    return view('payroll.guru.cetak_slip_all', [
        'rekap' => $rekap,
        'bulan' => (int)$bulan,
        'tahun' => (int)$tahun,
        'bulanIndo' => $bulanIndo,
        'namaBulan' => $bulanIndo[(int)$bulan] ?? 'Tidak Valid',
        'lokasi' => $request->lokasi,
        'golongan' => $request->golongan
    ]);
}

public function downloadPdf(Request $request)
{
    $bulan = (int) $request->get('bulan', date('m'));
    $tahun = (int) $request->get('tahun', date('Y'));

    $namaBulan = [
        1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET',
        4 => 'APRIL', 5 => 'MEI', 6 => 'JUNI',
        7 => 'JULI', 8 => 'AGUSTUS', 9 => 'SEPTEMBER',
        10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER'
    ];

    $rekap = DB::table('guru')
        ->join('karyawan', 'guru.karyawan_nik', '=', 'karyawan.nik')
        ->leftJoin('setting_gaji_guru', 'guru.golongan', '=', 'setting_gaji_guru.golongan')
        ->select(
            'guru.id', 'guru.karyawan_nik', 'guru.lokasi_sekolah', 'guru.jabatan',
            'guru.tunjangan_jabatan', 'guru.jam_mengajar as tjm', 'guru.golongan',
            'guru.potongan', 'karyawan.nama_lengkap',
            DB::raw('COALESCE(setting_gaji_guru.gaji_pokok, 0) as gaji_pokok'),
            DB::raw('COALESCE(setting_gaji_guru.transport, 0) as transport'),
            DB::raw('COALESCE(setting_gaji_guru.simpanan_koperasi, 0) as simpanan_koperasi'),
            DB::raw('COALESCE(setting_gaji_guru.dana_sosial, 0) as dana_sosial')
        )
        ->when($request->lokasi, fn($q) => $q->where('guru.lokasi_sekolah', $request->lokasi))
        ->when(Auth::guard('user')->user()?->hasRole('staff'),
            fn($q) => $q->where('guru.lokasi_sekolah', Auth::guard('user')->user()->kode_cabang))
        ->when($request->golongan, fn($q) => $q->where('guru.golongan', $request->golongan))
        ->orderBy('karyawan.nama_lengkap')
        ->get();

    $rekap = $rekap->map(function($guru) use ($bulan, $tahun) {
        $dari = "$tahun-" . str_pad($bulan, 2, '0', STR_PAD_LEFT) . "-01";
        $sampai = date("Y-m-t", strtotime($dari));
        
        // Hadir: presensi harian 'h' atau min. 1 absen mapel (H/K) per tanggal
        
        $hadir = $this->jumlahHadir($guru->karyawan_nik, $dari, $sampai);
        
        $jml_gaji_pokok = $guru->tjm * $guru->gaji_pokok;
        $jml_transport = $hadir * $guru->transport;
        $total_gaji = ($jml_gaji_pokok + $jml_transport + $guru->tunjangan_jabatan)
                    - ($guru->dana_sosial + $guru->simpanan_koperasi + $guru->potongan);
        
        $guru->hadir = $hadir;
        $guru->jml_gaji_pokok = $jml_gaji_pokok;
        $guru->jml_transport = $jml_transport;
        $guru->total_gaji = $total_gaji;
        
        return $guru;
    });

    $lokasi_name = $request->lokasi;
    if (Auth::guard('user')->user()?->hasRole('staff')) {
        $cabang = DB::table('cabang')->where('kode_cabang', Auth::guard('user')->user()->kode_cabang)->first();
        $lokasi_name = $cabang ? $cabang->nama_cabang : '';
    }

    $pdf = PDF::loadView('payroll.guru.cetak_pdf', [
        'rekap' => $rekap,
        'bulan' => $bulan,
        'tahun' => $tahun,
        'lokasi' => $lokasi_name,
        'golongan' => $request->golongan,
        'namaBulan' => $namaBulan[$bulan] ?? ''
    ])->setPaper('a4', 'landscape');

    $filename = "REKAP HONORIUM GURU PERIODE {$namaBulan[$bulan]} $tahun.pdf";
    return $pdf->download($filename);
}

public function downloadExcel(Request $request)
{
    $bulan = (int) $request->get('bulan', date('m'));
    $tahun = (int) $request->get('tahun', date('Y'));

    $namaBulan = [
        1 => 'JANUARI', 2 => 'FEBRUARI', 3 => 'MARET',
        4 => 'APRIL', 5 => 'MEI', 6 => 'JUNI',
        7 => 'JULI', 8 => 'AGUSTUS', 9 => 'SEPTEMBER',
        10 => 'OKTOBER', 11 => 'NOVEMBER', 12 => 'DESEMBER'
    ];

    $rekap = DB::table('guru')
        ->join('karyawan', 'guru.karyawan_nik', '=', 'karyawan.nik')
        ->join('setting_gaji_guru', 'guru.golongan', '=', 'setting_gaji_guru.golongan')
        ->select(
            'guru.id', 'guru.karyawan_nik', 'guru.lokasi_sekolah', 'guru.jabatan',
            'guru.tunjangan_jabatan', 'guru.jam_mengajar as tjm', 'guru.golongan',
            'guru.potongan', 'karyawan.nama_lengkap',
            'setting_gaji_guru.gaji_pokok', 'setting_gaji_guru.transport',
            'setting_gaji_guru.dana_sosial'
        )
        ->when($request->lokasi, fn($q) => $q->where('guru.lokasi_sekolah', $request->lokasi))
        ->when(Auth::guard('user')->user()?->hasRole('staff'),
            fn($q) => $q->where('guru.lokasi_sekolah', Auth::guard('user')->user()->kode_cabang))
        ->when($request->golongan, fn($q) => $q->where('guru.golongan', $request->golongan))
        ->get();

    $rekap = $rekap->map(function($guru) use ($bulan, $tahun) {
        $dari = "$tahun-" . str_pad($bulan, 2, '0', STR_PAD_LEFT) . "-01";
        $sampai = date("Y-m-t", strtotime($dari));
        
        // Hadir: presensi harian 'h' atau min. 1 absen mapel (H/K) per tanggal
        
        $hadir = $this->jumlahHadir($guru->karyawan_nik, $dari, $sampai);
        
        $jml_gaji_pokok = $guru->tjm * $guru->gaji_pokok;
        $jml_transport = $hadir * $guru->transport;
        $total_gaji = ($jml_gaji_pokok + $jml_transport + $guru->tunjangan_jabatan)
                    - ($guru->dana_sosial + ($guru->potongan ?? 0));
        
        $guru->hadir = $hadir;
        $guru->jml_gaji_pokok = $jml_gaji_pokok;
        $guru->jml_transport = $jml_transport;
        $guru->total_gaji = $total_gaji;
        
        return $guru;
    });

    $data = $rekap->map(function ($g, $i) {
        return [
            'No' => $i + 1,
            'Nama' => $g->nama_lengkap,
            'Tunjangan' => $g->tunjangan_jabatan,
            'Wkt' => $g->tjm,
            'Stn' => $g->gaji_pokok,
            'Jml' => $g->jml_gaji_pokok,
            'Wkt2' => $g->hadir,
            'Stn2' => $g->transport,
            'Jml2' => $g->jml_transport,
            'Dansos' => $g->dana_sosial,
            'Potongan' => $g->potongan,
            'Diterima' => $g->total_gaji,
            'Paraf' => $i + 1,
        ];
    });

    $filename = "REKAP HONORIUM GURU PERIODE {$namaBulan[$bulan]} $tahun.xlsx";

    return Excel::download(new class($data) implements 
        \Maatwebsite\Excel\Concerns\FromCollection, 
        \Maatwebsite\Excel\Concerns\WithHeadings,
        \Maatwebsite\Excel\Concerns\WithStyles,
        \Maatwebsite\Excel\Concerns\WithColumnWidths
    {
        private $data;
        public function __construct($data) { $this->data = $data; }
        public function collection() { return $this->data; }
        public function headings(): array {
            return [
                ['No','Nama','Tunjangan','Honorarium','','','Kehadiran','','','Dansos','Potongan','Diterima','Paraf'],
                ['','','','Wkt','Stn','Jml','Wkt','Stn','Jml','','','','']
            ];
        }
        public function styles(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet) {
            $totalRows = count($this->data) + 2;
            $sheet->getStyle('A1:M' . $totalRows)->getBorders()->getAllBorders()
                ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
            $sheet->getStyle('A1:M2')->getFont()->setBold(true);
            $sheet->getStyle('A1:M2')->getAlignment()->setHorizontal('center')->setVertical('center');
            $sheet->getStyle('A1:M2')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FFE0E0E0');
            $sheet->mergeCells('A1:A2'); $sheet->mergeCells('B1:B2'); $sheet->mergeCells('C1:C2');
            $sheet->mergeCells('D1:F1'); $sheet->mergeCells('G1:I1');
            $sheet->mergeCells('J1:J2'); $sheet->mergeCells('K1:K2'); 
            $sheet->mergeCells('L1:L2'); $sheet->mergeCells('M1:M2');
            $sheet->getStyle('A3:A' . $totalRows)->getAlignment()->setHorizontal('center');
            $sheet->getStyle('D3:D' . $totalRows)->getAlignment()->setHorizontal('center');
            $sheet->getStyle('G3:G' . $totalRows)->getAlignment()->setHorizontal('center');
        }

        public function columnWidths(): array {
            return [
                'A' => 5, 'B' => 25, 'C' => 15, 'D' => 6, 'E' => 12, 'F' => 15,
                'G' => 6, 'H' => 12, 'I' => 15, 'J' => 12, 'K' => 12, 'L' => 15, 'M' => 8
            ];
        }
    }, $filename);
}

}
