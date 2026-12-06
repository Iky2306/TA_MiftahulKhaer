<?php

namespace App\Http\Controllers;

use App\Models\JadwalMengajar;
use App\Models\KoreksiAbsenMapel;
use App\Models\PresensiMapel;
use App\Services\AbsensiMapelService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Guru: menu Jadwal Mengajar, absensi per mapel (Face ID + lokasi)
 * dan pengajuan koreksi bila lupa absen.
 */
class JadwalSayaController extends Controller
{
    public function __construct(private AbsensiMapelService $absensi)
    {
    }

    /** Daftar jadwal mengajar guru hari ini. */
    public function index()
    {
        $nik = Auth::guard('karyawan')->user()->nik;
        $tanggal = date('Y-m-d');
        $sekarang = now();

        $libur = cekHariLiburPegawai($nik, $tanggal);
        $izin = $this->absensi->izinPadaTanggal($nik, $tanggal);
        $presensiHariIni = PresensiMapel::where('nik', $nik)->where('tanggal', $tanggal)->get()->keyBy('jadwal_id');
        $koreksiHariIni = KoreksiAbsenMapel::where('nik', $nik)->where('tanggal', $tanggal)
            ->orderBy('id')->get()->keyBy('jadwal_id'); // keyBy menyimpan yang terakhir per jadwal

        $jadwalHariIni = $this->absensi->jadwalGuru($nik, $tanggal)->map(function ($jadwal) use ($tanggal, $sekarang, $presensiHariIni, $izin, $libur, $koreksiHariIni) {
            $jadwal->info = $this->absensi->statusJadwal(
                $jadwal, $tanggal, $sekarang,
                $presensiHariIni->get($jadwal->id), $izin, $libur, $koreksiHariIni->get($jadwal->id)
            );
            $jadwal->bisa_koreksi = $this->absensi->bolehAjukanKoreksi($jadwal->info);
            return $jadwal;
        });

        $namaHari = gethari(date('D'));

        return view('jadwalsaya.index', compact('jadwalHariIni', 'tanggal', 'namaHari'));
    }

    /** Halaman absen Face ID + lokasi untuk satu jadwal. */
    public function absen($id)
    {
        $karyawan = Auth::guard('karyawan')->user();
        $jadwal = $this->jadwalMilikGuru($id, $karyawan->nik);
        $tanggal = date('Y-m-d');

        $info = $this->absensi->statusJadwal($jadwal, $tanggal);
        if ($pesan = $this->pesanTidakBisaAbsen($jadwal, $tanggal, $info)) {
            return redirect('/jadwalsaya')->with('warning', $pesan);
        }

        $lok_kantor = DB::table('cabang')->where('kode_cabang', $karyawan->kode_cabang)->first();

        return view('jadwalsaya.absen', compact('jadwal', 'karyawan', 'lok_kantor', 'tanggal', 'info'));
    }

    /** Simpan absen mapel. Semua validasi diulang di server memakai jam server. */
    public function store(Request $request, $id)
    {
        $karyawan = Auth::guard('karyawan')->user();
        $nik = $karyawan->nik;
        $tanggal = date('Y-m-d');
        $sekarang = now();

        $jadwal = JadwalMengajar::with(['kelas', 'mapel'])->where('id', $id)->where('nik', $nik)->first();
        if (!$jadwal) {
            return $this->gagal('Jadwal tidak ditemukan.');
        }

        $info = $this->absensi->statusJadwal($jadwal, $tanggal, $sekarang);
        if ($pesan = $this->pesanTidakBisaAbsen($jadwal, $tanggal, $info)) {
            return $this->gagal($pesan);
        }

        // Face ID wajib terdaftar kecuali dinonaktifkan admin
        if (($karyawan->status_face_id ?? 1) != 0 && empty($karyawan->face_descriptor)) {
            return $this->gagal('Face ID belum terdaftar. Silakan daftarkan di menu Profil.');
        }

        // Validasi lokasi (sama dengan absen lama: radius dicek jika lokasi dikunci)
        $lokasi = (string) $request->lokasi;
        $koordinat = explode(',', $lokasi);
        if (count($koordinat) !== 2 || !is_numeric($koordinat[0]) || !is_numeric($koordinat[1])) {
            return $this->gagal('Lokasi tidak terdeteksi. Aktifkan GPS lalu coba lagi.');
        }
        $lok_kantor = DB::table('cabang')->where('kode_cabang', $karyawan->kode_cabang)->first();
        if ($karyawan->status_location == 1 && $lok_kantor) {
            [$latKantor, $lngKantor] = explode(',', $lok_kantor->lokasi_cabang);
            $jarak = round($this->jarakMeter($latKantor, $lngKantor, $koordinat[0], $koordinat[1]));
            if ($jarak > $lok_kantor->radius_cabang) {
                return $this->gagal("Maaf, Anda berada di luar radius. Jarak Anda {$jarak} meter dari sekolah.", 'radius');
            }
        }

        // Foto absen
        $image_parts = explode(';base64,', (string) $request->image);
        $image_base64 = isset($image_parts[1]) ? base64_decode($image_parts[1], true) : false;
        if (!$image_base64) {
            return $this->gagal('Foto absen tidak terbaca. Silakan coba lagi.');
        }
        $fileName = $nik . '-' . $tanggal . '-mapel' . $jadwal->id . '.png';

        try {
            PresensiMapel::create([
                'jadwal_id' => $jadwal->id,
                'nik'       => $nik,
                'tanggal'   => $tanggal,
                'jam_absen' => $sekarang->format('H:i:s'),
                'status'    => 'H',
                'sumber'    => 'faceid',
                'foto'      => $fileName,
                'lokasi'    => $lokasi,
            ]);
        } catch (QueryException $e) {
            // Unique (jadwal_id, tanggal): absen ganda dari klik/request bersamaan
            if (($e->errorInfo[1] ?? null) == 1062) {
                return $this->gagal('Anda sudah melakukan absen untuk jadwal ini.');
            }
            throw $e;
        }

        Storage::put('public/uploads/absensi/' . $fileName, $image_base64);

        $mapel = $jadwal->mapel->nama_mapel ?? 'mapel';
        $kelas = $jadwal->kelas->nama_kelas ?? $jadwal->kode_kelas;

        return response()->json([
            'status'  => 'success',
            'message' => "Selamat mengajar {$mapel} di kelas {$kelas}.",
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  KOREKSI ABSEN (lupa absen)
    // ═══════════════════════════════════════════════════════════════════════

    public function koreksi($id)
    {
        $nik = Auth::guard('karyawan')->user()->nik;
        $jadwal = $this->jadwalMilikGuru($id, $nik);
        $tanggal = date('Y-m-d');

        if ($pesan = $this->pesanTidakBisaKoreksi($jadwal, $tanggal)) {
            return redirect('/jadwalsaya')->with('warning', $pesan);
        }

        return view('jadwalsaya.koreksi', compact('jadwal', 'tanggal'));
    }

    public function storeKoreksi(Request $request, $id)
    {
        $nik = Auth::guard('karyawan')->user()->nik;
        $jadwal = $this->jadwalMilikGuru($id, $nik);
        $tanggal = date('Y-m-d');

        $request->validate([
            'alasan' => 'required|string|min:10|max:500',
            'bukti'  => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ], [
            'alasan.required' => 'Alasan wajib diisi.',
            'alasan.min'      => 'Alasan minimal 10 karakter.',
            'bukti.image'     => 'Bukti harus berupa gambar (jpg/png).',
            'bukti.max'       => 'Ukuran bukti maksimal 2MB.',
        ]);

        if ($pesan = $this->pesanTidakBisaKoreksi($jadwal, $tanggal)) {
            return redirect('/jadwalsaya')->with('warning', $pesan);
        }

        $bukti = null;
        if ($request->hasFile('bukti')) {
            $bukti = $nik . '-' . $tanggal . '-koreksi' . $jadwal->id . '-' . time() . '.' . $request->file('bukti')->getClientOriginalExtension();
            $request->file('bukti')->storeAs('public/uploads/koreksi_absen', $bukti);
        }

        KoreksiAbsenMapel::create([
            'jadwal_id' => $jadwal->id,
            'nik'       => $nik,
            'tanggal'   => $tanggal,
            'alasan'    => $request->alasan,
            'bukti'     => $bukti,
            'status'    => 'pending',
        ]);

        return redirect('/jadwalsaya')->with('success', 'Pengajuan koreksi absen terkirim. Menunggu persetujuan admin.');
    }

    // ─── Helpers ───────────────────────────────────────────────────────────

    private function jadwalMilikGuru($id, $nik): JadwalMengajar
    {
        return JadwalMengajar::with(['kelas', 'mapel'])->where('id', $id)->where('nik', $nik)->firstOrFail();
    }

    private function pesanTidakBisaKoreksi(JadwalMengajar $jadwal, string $tanggal): ?string
    {
        if ($jadwal->hari !== gethari(date('D', strtotime($tanggal)))) {
            return "Jadwal ini untuk hari {$jadwal->hari}, bukan hari ini.";
        }

        $info = $this->absensi->statusJadwal($jadwal, $tanggal);
        if ($this->absensi->bolehAjukanKoreksi($info)) {
            return null;
        }

        if ($info['status'] === AbsensiMapelService::TERLEWAT && $info['koreksi']) {
            return $info['koreksi']->status === 'pending'
                ? 'Pengajuan koreksi untuk jadwal ini masih menunggu persetujuan admin.'
                : 'Koreksi untuk jadwal ini sudah disetujui.';
        }

        return 'Koreksi hanya bisa diajukan setelah jam mapel selesai dan belum ada absen.';
    }

    /** Pesan penolakan bila jadwal tidak bisa diabsen sekarang, null bila boleh. */
    private function pesanTidakBisaAbsen(JadwalMengajar $jadwal, string $tanggal, array $info): ?string
    {
        if (!$jadwal->aktif) {
            return 'Jadwal ini sudah tidak aktif.';
        }
        if ($jadwal->hari !== gethari(date('D', strtotime($tanggal)))) {
            return "Jadwal ini untuk hari {$jadwal->hari}, bukan hari ini.";
        }

        switch ($info['status']) {
            case AbsensiMapelService::BISA_ABSEN:
                return null;
            case AbsensiMapelService::SUDAH_ABSEN:
                return 'Anda sudah melakukan absen untuk jadwal ini.';
            case AbsensiMapelService::BELUM_WAKTUNYA:
                return 'Belum waktunya absen. Absen bisa dilakukan mulai pukul ' . $info['buka']->format('H:i') . '.';
            case AbsensiMapelService::LIBUR:
                return 'Hari ini libur: ' . $info['keterangan'] . '.';
            case AbsensiMapelService::IZIN:
                return 'Anda tercatat izin/sakit/cuti pada hari ini.';
            default:
                return 'Jam mapel sudah berakhir pukul ' . $info['tutup']->format('H:i')
                    . '. Jika Anda mengajar tetapi lupa absen, silakan ajukan koreksi.';
        }
    }

    private function gagal(string $pesan, string $tipe = 'error')
    {
        return response()->json(['status' => 'error', 'type' => $tipe, 'message' => $pesan], 422);
    }

    /** Jarak dua koordinat dalam meter (rumus yang sama dengan PresensiController::distance). */
    private function jarakMeter($lat1, $lon1, $lat2, $lon2): float
    {
        $theta = $lon1 - $lon2;
        $miles = (sin(deg2rad($lat1)) * sin(deg2rad($lat2))) + (cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * cos(deg2rad($theta)));
        $miles = rad2deg(acos(min(1, max(-1, $miles))));

        return $miles * 60 * 1.1515 * 1.609344 * 1000;
    }
}
