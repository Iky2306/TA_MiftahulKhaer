<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

use App\Services\AbsensiMapelService;
use App\Services\RankingService;

class DashboardController extends Controller
{
    protected $rankingService;

    public function __construct(RankingService $rankingService)
    {
        $this->rankingService = $rankingService;
    }

    public function index()
    {
        $hariini = date("Y-m-d");
        $bulanini = date("m") * 1; //1 atau Januari
        $tahunini = date("Y"); // 2023
        $nik = Auth::guard('karyawan')->user()->nik;
        $kode_cabang = Auth::guard('karyawan')->user()->kode_cabang;

        $kode_dept = Auth::guard('karyawan')->user()->kode_dept;

        $rekappresensi = DB::table('presensi')
            ->selectRaw('
            SUM(IF(status="h",1,0)) as jmlhadir,
            SUM(IF(status="i",1,0)) as jmlizin,
            SUM(IF(status="s",1,0)) as jmlsakit,
            SUM(IF(status="c",1,0)) as jmlcuti,
            0 as jmlterlambat

            ')
            ->leftJoin('jam_kerja', 'presensi.kode_jam_kerja', '=', 'jam_kerja.kode_jam_kerja')
            ->where('nik', $nik)
            ->whereRaw('MONTH(tgl_presensi)="' . $bulanini . '"')
            ->whereRaw('YEAR(tgl_presensi)="' . $tahunini . '"')
            ->first();

        // Hadir: 1 per tanggal bila ada presensi harian 'h' atau min. 1 absen mapel (sama dengan payroll & laporan)
        $absensiMapel = app(AbsensiMapelService::class);
        $awalBulan = date('Y-m-01');
        $rekappresensi->jmlhadir = $absensiMapel->jumlahHadir($awalBulan, date('Y-m-t', strtotime($awalBulan)), [$nik])->get($nik, 0);

        // Ringkasan absen mapel hari ini (kartu di dashboard)
        $jadwalHariIni = $absensiMapel->jadwalGuru($nik, $hariini);
        $mapelHariIni = (object) [
            'total'     => $jadwalHariIni->count(),
            'sudah'     => 0,
            'pertama'   => null, // presensi mapel pertama hari ini (jam & foto)
            'berikut'   => null, // mapel yang sedang berlangsung / berikutnya
            'berlangsung' => false,
        ];
        foreach ($jadwalHariIni as $j) {
            $info = $absensiMapel->statusJadwal($j, $hariini);
            if ($info['status'] === AbsensiMapelService::SUDAH_ABSEN) {
                $mapelHariIni->sudah++;
                $p = $info['presensi'];
                if (!$mapelHariIni->pertama || ($p->jam_absen && $p->jam_absen < $mapelHariIni->pertama->jam_absen)) {
                    $mapelHariIni->pertama = $p;
                }
            } elseif (!$mapelHariIni->berikut && in_array($info['status'], [AbsensiMapelService::BISA_ABSEN, AbsensiMapelService::BELUM_WAKTUNYA])) {
                $mapelHariIni->berikut = $j;
                $mapelHariIni->berlangsung = $info['status'] === AbsensiMapelService::BISA_ABSEN;
            }
        }


        $namabulan = ["", "Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];

        $cabang = DB::table('cabang')->where('kode_cabang', $kode_cabang)->first();
        $departemen = DB::table('departemen')->where('kode_dept', $kode_dept)->first();

        // Read active theme
        $configTema = DB::table('konfigurasi_app')->where('key', 'tema_dashboard')->first();
        $tema = $configTema ? $configTema->value : 'default';


        // Fetch Active Announcements
        $pengumuman = DB::table('pengumuman')
            ->where('status', 1)
            ->orderBy('tgl_pengumuman', 'desc')
            ->get();

        // Fetch Top Ranking Teachers & User Specific Rank
        $rankingData = $this->rankingService->getLeaderboardWithUserRank($nik, 10);
        $topTeachers = $rankingData['topTeachers'];
        $userRank = $rankingData['userRank'];
        $isPeriodActive = $rankingData['isPeriodActive'] ?? true;
        $periodMessage = $rankingData['periodMessage'] ?? '';


        // Petugas piket: absen masuk/pulang & ringkasan monitoring mapel (tanpa papan skor)
        $tipe_jabatan = Auth::guard('karyawan')->user()->isPetugasPiket() ? 'petugas_piket' : 'guru';
        $presensihariini = null;
        $ringkasanPiket = null;
        if ($tipe_jabatan === 'petugas_piket') {
            $presensihariini = DB::table('presensi')->where('nik', $nik)->where('tgl_presensi', $hariini)->first();

            $r = app(\App\Services\PiketService::class)->monitoring($kode_cabang, $hariini)['ringkasan'];
            $ringkasanPiket = (object) [
                'total' => $r['total'],
                'hadir' => $r['hadir'],
                'belum' => $r['berlangsung'] + $r['terlewat'],
            ];
        }

        // Check if current user is Wali Kelas
        $kelasWali = DB::table('master_kelas')->where('wali_kelas_nik', $nik)->get();
        $isWaliKelas = $kelasWali->isNotEmpty();

        return view('dashboard.dashboard', compact('mapelHariIni', 'namabulan', 'bulanini', 'tahunini', 'rekappresensi', 'cabang', 'departemen', 'tema', 'pengumuman', 'topTeachers', 'userRank', 'isPeriodActive', 'periodMessage', 'isWaliKelas', 'kelasWali', 'tipe_jabatan', 'presensihariini', 'ringkasanPiket'));
    }

    public function dashboardadmin()
    {


        $hariini = date("Y-m-d");

        $rekappresensi = DB::table('presensi')
            ->selectRaw('
            SUM(IF(status="h",1,0)) as jmlhadir,
            SUM(IF(status="i",1,0)) as jmlizin,
            SUM(IF(status="s",1,0)) as jmlsakit,
            SUM(IF(status="c",1,0)) as jmlcuti,
            0 as jmlterlambat

            ')
            ->leftJoin('jam_kerja', 'presensi.kode_jam_kerja', '=', 'jam_kerja.kode_jam_kerja')
            ->where('tgl_presensi', $hariini)
            ->first();

        // Hadir hari ini: min. 1 absen mapel (atau presensi harian 'h' data lama)
        $rekappresensi->jmlhadir = app(AbsensiMapelService::class)->jumlahHadir($hariini, $hariini)->count();

        // Fetch Top Ranking Teachers & Period Status
        $rankingData = $this->rankingService->getLeaderboardWithUserRank('ADMIN', 10);
        $topTeachers = $rankingData['topTeachers'];
        $isPeriodActive = $rankingData['isPeriodActive'] ?? true;
        $periodMessage = $rankingData['periodMessage'] ?? '';

        return view('dashboard.dashboardadmin', compact('rekappresensi', 'topTeachers', 'isPeriodActive', 'periodMessage'));
    }
}
