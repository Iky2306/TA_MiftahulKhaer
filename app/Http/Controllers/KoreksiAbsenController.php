<?php

namespace App\Http\Controllers;

use App\Services\AbsensiMapelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Admin: persetujuan koreksi absen mapel (guru mengajar tetapi lupa absen).
 * Daftar koreksi ditampilkan di Monitoring Pengajuan (tab Koreksi Absen Mapel).
 */
class KoreksiAbsenController extends Controller
{
    public function __construct(private AbsensiMapelService $absensi)
    {
    }

    public function approve(Request $request, $id)
    {
        $request->validate(['catatan_admin' => 'nullable|string|max:500']);

        $error = $this->absensi->setujuiKoreksi((int) $id, Auth::guard('user')->user()->name, $request->catatan_admin);

        return back()->with($error ? 'warning' : 'success', $error ?? 'Koreksi disetujui. Absen mapel guru tercatat hadir.');
    }

    public function reject(Request $request, $id)
    {
        $request->validate(['catatan_admin' => 'required|string|max:500'], [
            'catatan_admin.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $error = $this->absensi->tolakKoreksi((int) $id, Auth::guard('user')->user()->name, $request->catatan_admin);

        return back()->with($error ? 'warning' : 'success', $error ?? 'Koreksi ditolak.');
    }
}
