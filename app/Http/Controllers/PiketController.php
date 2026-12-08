<?php

namespace App\Http\Controllers;

use App\Models\JadwalMengajar;
use App\Services\PiketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Halaman Petugas Piket: monitoring absen mapel guru hari ini (per jam pelajaran)
 * di cabang petugas, dan tombol WA untuk guru yang belum absen.
 */
class PiketController extends Controller
{
    public function __construct(private PiketService $piket)
    {
    }

    /** Hanya karyawan departemen Petugas Piket (PPT) yang boleh membuka halaman ini. */
    private function petugas()
    {
        $user = Auth::guard('karyawan')->user();
        abort_unless($user && $user->isPetugasPiket(), 403, 'Halaman ini khusus Petugas Piket.');
        return $user;
    }

    public function monitoring()
    {
        $petugas = $this->petugas();
        $tanggal = date('Y-m-d');

        $data = $this->piket->monitoring($petugas->kode_cabang, $tanggal);
        $cabang = DB::table('cabang')->where('kode_cabang', $petugas->kode_cabang)->first();
        $bertugas = $this->piket->bertugas($petugas, $tanggal);
        $namaHari = gethari(date('D', strtotime($tanggal)));

        return view('piket.monitoring', $data + compact('cabang', 'bertugas', 'tanggal', 'namaHari'));
    }

    /** AJAX auto-refresh: daftar jadwal (HTML) + ringkasan. */
    public function monitoringData()
    {
        $petugas = $this->petugas();
        $tanggal = date('Y-m-d');

        $data = $this->piket->monitoring($petugas->kode_cabang, $tanggal);
        $bertugas = $this->piket->bertugas($petugas, $tanggal);

        return response()->json([
            'html'      => view('piket._daftar', $data + compact('bertugas'))->render(),
            'ringkasan' => $data['ringkasan'],
            'jam'       => date('H:i'),
        ]);
    }

    /** AJAX: kirim WA pengingat ke guru untuk satu jadwal mapel hari ini. */
    public function kirimWaReminder(Request $request)
    {
        $petugas = $this->petugas();
        $request->validate(['jadwal_id' => 'required|integer']);
        $tanggal = date('Y-m-d');

        if (!$this->piket->bertugas($petugas, $tanggal)) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak memiliki jadwal piket hari ini, sehingga tidak dapat mengirim WA.',
            ]);
        }

        $jadwal = JadwalMengajar::with(['guru', 'kelas', 'mapel'])->find($request->jadwal_id);
        if (!$jadwal || !$jadwal->guru || $jadwal->guru->kode_cabang !== $petugas->kode_cabang
            || $jadwal->hari !== gethari(date('D', strtotime($tanggal)))) {
            return response()->json(['success' => false, 'message' => 'Jadwal tidak ditemukan untuk hari ini.']);
        }

        // Status terkini jadwal: WA hanya untuk mapel yang sedang berlangsung / terlewat tanpa absen
        $baris = $this->piket->monitoring($petugas->kode_cabang, $tanggal)['baris']->firstWhere('jadwal_id', $jadwal->id);
        if (!$baris || !in_array($baris->status, [PiketService::BERLANGSUNG, PiketService::TERLEWAT])) {
            return response()->json(['success' => false, 'message' => 'Guru sudah absen atau mapel belum dimulai / sedang izin.']);
        }
        if ($baris->wa_dikirim) {
            return response()->json(['success' => false, 'message' => 'WA untuk jadwal ini sudah dikirim hari ini (' . $baris->wa_dikirim . ').']);
        }

        $guru = $jadwal->guru;
        if (!formatPhoneNumber($guru->no_hp)) {
            return response()->json(['success' => false, 'message' => 'Nomor HP guru tidak valid atau belum dicantumkan.']);
        }

        $cabang = DB::table('cabang')->where('kode_cabang', $petugas->kode_cabang)->first();
        $jam = $baris->jam_mulai . ' - ' . $baris->jam_selesai;
        $mapel = "*{$baris->mapel}* kelas *{$baris->kelas}* (jam {$jam})";

        $pesan = "Assalamu'alaikum Bapak/Ibu *{$guru->nama_lengkap}*,\n\n"
            . "Ini pesan dari Petugas Piket *{$petugas->nama_lengkap}* (" . ($cabang->nama_cabang ?? $petugas->kode_cabang) . ").\n\n"
            . ($baris->status === PiketService::BERLANGSUNG
                ? "Jadwal mengajar {$mapel} hari ini ({$this->tglIndo($tanggal)}) sedang berlangsung, tetapi belum ada absen.\n"
                  . "Mohon segera absen melalui menu Jadwal Mengajar di SiGuru, atau kabari piket bila berhalangan.\n\n"
                : "Jadwal mengajar {$mapel} hari ini ({$this->tglIndo($tanggal)}) sudah selesai, tetapi belum ada absen.\n"
                  . "Bila Bapak/Ibu tetap mengajar, silakan ajukan koreksi absen di SiGuru. Bila berhalangan, mohon kabari piket.\n\n")
            . "Terima kasih.\n"
            . "_— SiGuru Piket_";

        $response = sendWaNotification($guru->no_hp, $pesan);

        DB::table('piket_wa_log')->insert([
            'nik_piket'  => $petugas->nik,
            'nik_guru'   => $guru->nik,
            'jadwal_id'  => $jadwal->id,
            'tanggal'    => $tanggal,
            'pesan'      => $pesan,
            'status'     => $response ? 'success' : 'failed',
            'response'   => is_string($response) ? $response : null,
            'created_at' => now(),
        ]);

        return response()->json([
            'success'   => (bool) $response,
            'message'   => $response
                ? 'WA pengingat terkirim ke ' . $guru->nama_lengkap
                : 'Gagal mengirim WA. Periksa konfigurasi WA Gateway atau nomor HP guru.',
            'jam_kirim' => date('H:i'),
        ]);
    }

    private function tglIndo(string $tanggal): string
    {
        return date('d-m-Y', strtotime($tanggal));
    }
}
