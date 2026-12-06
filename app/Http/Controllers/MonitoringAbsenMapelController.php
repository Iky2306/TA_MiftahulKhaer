<?php

namespace App\Http\Controllers;

use App\Services\AbsensiMapelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Monitoring absensi guru per mapel (tab "Guru" di halaman Monitoring Absensi).
 * Guru dihitung hadir bila minimal 1 mapel pada hari itu diabsen (H/K).
 */
class MonitoringAbsenMapelController extends Controller
{
    public function __construct(private AbsensiMapelService $absensi)
    {
    }

    /** Daftar guru + rincian absen per mapel (HTML partial, dimuat via AJAX). */
    public function data(Request $request)
    {
        $request->validate(['tanggal' => 'required|date_format:Y-m-d']);

        $filter = [
            'kode_cabang' => $request->kode_cabang,
            'lembaga'     => $request->lembaga,
            'nama'        => trim((string) $request->nama),
        ];

        $admin = Auth::guard('user')->user();
        if ($admin->hasRole('staff')) {
            $filter['kode_cabang'] = $admin->kode_cabang;
        }

        $rekap = $this->absensi->rekapHarian($request->tanggal, $filter);

        $ringkasan = [
            'total' => $rekap->count(),
            'hadir' => $rekap->where('status_hari', AbsensiMapelService::HARI_HADIR)->count(),
            'belum' => $rekap->where('status_hari', AbsensiMapelService::HARI_BELUM)->count(),
            'alpa'  => $rekap->where('status_hari', AbsensiMapelService::HARI_ALPA)->count(),
            'izin'  => $rekap->whereIn('status_hari', [AbsensiMapelService::HARI_IZIN, AbsensiMapelService::HARI_LIBUR])->count(),
        ];

        return view('presensi.monitoring_mapel', [
            'rekap'     => $rekap,
            'ringkasan' => $ringkasan,
            'tanggal'   => $request->tanggal,
        ]);
    }

    /** Admin menandai satu mapel sebagai Hadir (K) dengan catatan. */
    public function tandaiHadir(Request $request)
    {
        $request->validate([
            'jadwal_id' => 'required|integer',
            'tanggal'   => 'required|date_format:Y-m-d',
            'catatan'   => 'required|string|max:500',
        ], ['catatan.required' => 'Catatan wajib diisi.']);

        $error = $this->absensi->tandaiHadirOlehAdmin(
            (int) $request->jadwal_id, $request->tanggal, $this->namaAdmin(), $request->catatan
        );

        return $this->hasil($error, 'Mapel ditandai hadir.');
    }

    /** Admin membatalkan absen mapel yang salah. */
    public function batalkan(Request $request)
    {
        $request->validate([
            'presensi_id' => 'required|integer',
            'catatan'     => 'required|string|max:500',
        ], ['catatan.required' => 'Alasan pembatalan wajib diisi.']);

        $error = $this->absensi->batalkanAbsenOlehAdmin((int) $request->presensi_id, $this->namaAdmin(), $request->catatan);

        return $this->hasil($error, 'Absen mapel dibatalkan.');
    }

    /** Setujui pengajuan koreksi guru langsung dari monitoring. */
    public function approveKoreksi(Request $request, $id)
    {
        $request->validate(['catatan' => 'nullable|string|max:500']);

        $error = $this->absensi->setujuiKoreksi((int) $id, $this->namaAdmin(), $request->catatan);

        return $this->hasil($error, 'Koreksi disetujui, mapel tercatat hadir.');
    }

    /** Tolak pengajuan koreksi guru langsung dari monitoring. */
    public function rejectKoreksi(Request $request, $id)
    {
        $request->validate(['catatan' => 'required|string|max:500'], ['catatan.required' => 'Alasan penolakan wajib diisi.']);

        $error = $this->absensi->tolakKoreksi((int) $id, $this->namaAdmin(), $request->catatan);

        return $this->hasil($error, 'Koreksi ditolak.');
    }

    private function namaAdmin(): string
    {
        return Auth::guard('user')->user()->name;
    }

    private function hasil(?string $error, string $pesanSukses)
    {
        return $error
            ? response()->json(['success' => false, 'message' => $error], 422)
            : response()->json(['success' => true, 'message' => $pesanSukses]);
    }
}
