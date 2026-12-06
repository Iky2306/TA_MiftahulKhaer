<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Karyawan;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;

class GuruController extends Controller
{
    public function statusProfil()
    {
        $user = Auth::guard('karyawan')->user();
        $karyawan = DB::table('karyawan')->where('nik', $user->nik)->first();
        $departemen = DB::table('departemen')->where('kode_dept', $karyawan->kode_dept)->first();
        $cabang = DB::table('cabang')->where('kode_cabang', $karyawan->kode_cabang)->first();

        // Jadwal mapel aktif per hari (dari Jadwal Mengajar)
        $hariMengajar = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $jadwalPerHari = \App\Models\JadwalMengajar::with(['kelas', 'mapel'])
            ->where('nik', $karyawan->nik)
            ->where('aktif', true)
            ->orderBy('jam_mulai')
            ->get()
            ->groupBy('hari');
        $totalHariAktif = $jadwalPerHari->count();
        $totalMapel = $jadwalPerHari->flatten()->count();

        // Ambil total jam mengajar dari data Payroll (tabel guru)
        $dataGuruPayroll = DB::table('guru')->where('karyawan_nik', $karyawan->nik)->first();
        $totalJamMengajar = $dataGuruPayroll ? $dataGuruPayroll->jam_mengajar : 0;

        return view('guru.status_profil', compact('karyawan', 'departemen', 'cabang', 'hariMengajar', 'jadwalPerHari', 'totalHariAktif', 'totalMapel', 'totalJamMengajar'));
    }
}
