<?php

namespace App\Http\Controllers;

use App\Models\JadwalMengajar;
use App\Models\JamPelajaran;
use App\Models\Karyawan;
use App\Models\MasterKelas;
use App\Models\MasterMapelKelas;
use App\Models\PresensiMapel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Admin: Master Jam Pelajaran & Jadwal Mengajar guru per mapel.
 */
class JadwalMengajarController extends Controller
{
    public const LEMBAGA = ['MI', 'MTs', 'MA', 'SMK'];
    public const HARI = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    // ═══════════════════════════════════════════════════════════════════════
    //  JAM PELAJARAN
    // ═══════════════════════════════════════════════════════════════════════

    public function jamPelajaran(Request $request)
    {
        $cabang = DB::table('cabang')->orderBy('kode_cabang')->get();
        $kodeCabang = $cabang->contains('kode_cabang', $request->kode_cabang)
            ? $request->kode_cabang
            : ($cabang->first()->kode_cabang ?? null);
        $lembaga = in_array($request->lembaga, self::LEMBAGA) ? $request->lembaga : self::LEMBAGA[0];

        $jamPelajaran = JamPelajaran::where('kode_cabang', $kodeCabang)
            ->where('lembaga', $lembaga)
            ->orderBy('jam_ke')
            ->get();
        $daftarLembaga = self::LEMBAGA;

        return view('jadwalmengajar.jampelajaran', compact('jamPelajaran', 'cabang', 'kodeCabang', 'lembaga', 'daftarLembaga'));
    }

    public function storeJamPelajaran(Request $request)
    {
        $data = $this->validateJamPelajaran($request);

        if ($this->jamPelajaranDuplikat($data)) {
            return back()->withInput()->with('warning', "Jam ke-{$data['jam_ke']} untuk {$data['lembaga']} di lokasi ini sudah ada.");
        }

        JamPelajaran::create($data);

        return redirect($this->urlJamPelajaran($data))->with('success', 'Jam pelajaran berhasil ditambahkan.');
    }

    public function updateJamPelajaran(Request $request, $id)
    {
        $jam = JamPelajaran::findOrFail($id);
        $data = $this->validateJamPelajaran($request);

        if ($this->jamPelajaranDuplikat($data, $jam->id)) {
            return back()->withInput()->with('warning', "Jam ke-{$data['jam_ke']} untuk {$data['lembaga']} di lokasi ini sudah ada.");
        }

        $jam->update($data);

        return redirect($this->urlJamPelajaran($data))->with('success', 'Jam pelajaran berhasil diperbarui.');
    }

    public function deleteJamPelajaran($id)
    {
        $jam = JamPelajaran::findOrFail($id);
        $url = $this->urlJamPelajaran($jam->only(['kode_cabang', 'lembaga']));
        $jam->delete();

        return redirect($url)->with('success', 'Jam pelajaran berhasil dihapus.');
    }

    /** AJAX: daftar jam pelajaran sesuai lokasi & lembaga kelas yang dipilih. */
    public function getJamPelajaranByKelas($kode_kelas)
    {
        $kelas = MasterKelas::where('kode_kelas', $kode_kelas)->first();
        if (!$kelas) {
            return response()->json([]);
        }

        $jam = JamPelajaran::where('kode_cabang', $kelas->kode_cabang)
            ->where('lembaga', $kelas->lembaga)
            ->orderBy('jam_ke')
            ->get(['jam_ke', 'jam_mulai', 'jam_selesai']);

        return response()->json($jam);
    }

    private function jamPelajaranDuplikat(array $data, $exceptId = null): bool
    {
        return JamPelajaran::where('kode_cabang', $data['kode_cabang'])
            ->where('lembaga', $data['lembaga'])
            ->where('jam_ke', $data['jam_ke'])
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists();
    }

    private function urlJamPelajaran(array $data): string
    {
        return '/panel/jampelajaran?' . http_build_query([
            'kode_cabang' => $data['kode_cabang'],
            'lembaga'     => $data['lembaga'],
        ]);
    }

    private function validateJamPelajaran(Request $request): array
    {
        return $request->validate([
            'kode_cabang' => 'required|exists:cabang,kode_cabang',
            'lembaga'     => 'required|in:' . implode(',', self::LEMBAGA),
            'jam_ke'      => 'required|integer|min:0|max:20',
            'jam_mulai'   => 'required|date_format:H:i',
            'jam_selesai' => 'required|date_format:H:i|after:jam_mulai',
        ], [
            'jam_selesai.after'       => 'Jam selesai harus setelah jam mulai.',
            'jam_mulai.date_format'   => 'Format jam mulai harus 24 jam (HH:MM), contoh 07:30.',
            'jam_selesai.date_format' => 'Format jam selesai harus 24 jam (HH:MM), contoh 13:00.',
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  JADWAL MENGAJAR
    // ═══════════════════════════════════════════════════════════════════════

    public function index(Request $request)
    {
        $query = JadwalMengajar::with(['guru', 'kelas', 'mapel'])
            ->join('master_kelas', 'jadwal_mengajar.kode_kelas', '=', 'master_kelas.kode_kelas')
            ->select('jadwal_mengajar.*');

        if ($request->filled('kode_cabang')) {
            $query->where('master_kelas.kode_cabang', $request->kode_cabang);
        }
        if ($request->filled('lembaga')) {
            $query->where('master_kelas.lembaga', $request->lembaga);
        }
        if ($request->filled('kode_kelas')) {
            $query->where('jadwal_mengajar.kode_kelas', $request->kode_kelas);
        }
        if ($request->filled('nik')) {
            $query->where('jadwal_mengajar.nik', $request->nik);
        }
        if ($request->filled('hari')) {
            $query->where('jadwal_mengajar.hari', $request->hari);
        }

        $jadwal = $query
            ->orderByRaw("FIELD(jadwal_mengajar.hari, '" . implode("','", self::HARI) . "')")
            ->orderBy('jadwal_mengajar.jam_mulai')
            ->orderBy('master_kelas.nama_kelas')
            ->get();

        $cabang = DB::table('cabang')->orderBy('kode_cabang')->get();
        $kelas = MasterKelas::orderBy('nama_kelas')->get();
        $gurus = $this->daftarGuru();
        $daftarLembaga = self::LEMBAGA;
        $daftarHari = self::HARI;

        return view('jadwalmengajar.index', compact('jadwal', 'cabang', 'kelas', 'gurus', 'daftarLembaga', 'daftarHari'));
    }

    public function store(Request $request)
    {
        $data = $this->validateJadwal($request);

        if ($pesan = $this->cekBentrok($data)) {
            return back()->withInput()->with('warning', $pesan);
        }

        JadwalMengajar::create($data);

        return back()->with('success', 'Jadwal mengajar berhasil ditambahkan.');
    }

    public function update(Request $request, $id)
    {
        $jadwal = JadwalMengajar::findOrFail($id);
        $data = $this->validateJadwal($request);

        if ($pesan = $this->cekBentrok($data, $jadwal->id)) {
            return back()->withInput()->with('warning', $pesan);
        }

        $jadwal->update($data);

        return back()->with('success', 'Jadwal mengajar berhasil diperbarui.');
    }

    public function toggleAktif($id)
    {
        $jadwal = JadwalMengajar::findOrFail($id);

        // Saat diaktifkan kembali, pastikan tidak bentrok dengan jadwal aktif lain
        if (!$jadwal->aktif) {
            $pesan = $this->cekBentrok($jadwal->only(['nik', 'kode_kelas', 'hari', 'jam_mulai', 'jam_selesai']), $jadwal->id);
            if ($pesan) {
                return back()->with('warning', $pesan);
            }
        }

        $jadwal->update(['aktif' => !$jadwal->aktif]);

        return back()->with('success', $jadwal->aktif ? 'Jadwal diaktifkan.' : 'Jadwal dinonaktifkan.');
    }

    public function delete($id)
    {
        $jadwal = JadwalMengajar::findOrFail($id);

        if (PresensiMapel::where('jadwal_id', $jadwal->id)->exists()) {
            return back()->with('warning', 'Jadwal ini sudah memiliki riwayat absensi sehingga tidak bisa dihapus. Nonaktifkan saja jadwalnya.');
        }

        $jadwal->delete();

        return back()->with('success', 'Jadwal mengajar berhasil dihapus.');
    }

    /** AJAX: daftar mapel milik kelas. */
    public function getMapelByKelas($kode_kelas)
    {
        $mapel = MasterMapelKelas::where('kode_kelas', $kode_kelas)
            ->orderBy('nama_mapel')
            ->get(['id', 'nama_mapel']);

        return response()->json($mapel);
    }

    // ─── Helpers ───────────────────────────────────────────────────────────

    /** Daftar guru (semua pegawai). */
    private function daftarGuru()
    {
        return Karyawan::orderBy('nama_lengkap')->get(['nik', 'nama_lengkap', 'kode_cabang']);
    }

    private function validateJadwal(Request $request): array
    {
        $data = $request->validate([
            'nik'            => 'required|exists:karyawan,nik',
            'kode_kelas'     => 'required|exists:master_kelas,kode_kelas',
            'mapel_kelas_id' => 'required|integer',
            'hari'           => 'required|in:' . implode(',', self::HARI),
            'jam_ke_mulai'   => 'nullable|integer|min:0|max:20',
            'jam_ke_selesai' => 'nullable|integer|min:0|max:20|gte:jam_ke_mulai',
            'jam_mulai'      => 'required|date_format:H:i',
            'jam_selesai'    => 'required|date_format:H:i|after:jam_mulai',
        ], [
            'jam_selesai.after'       => 'Jam selesai harus setelah jam mulai.',
            'jam_mulai.date_format'   => 'Format jam mulai harus 24 jam (HH:MM), contoh 07:30.',
            'jam_selesai.date_format' => 'Format jam selesai harus 24 jam (HH:MM), contoh 13:00.',
            'jam_ke_selesai.gte' => 'Jam ke- selesai tidak boleh lebih kecil dari jam ke- mulai.',
        ]);

        // Mapel harus milik kelas yang dipilih
        $mapelValid = MasterMapelKelas::where('id', $data['mapel_kelas_id'])
            ->where('kode_kelas', $data['kode_kelas'])
            ->exists();
        if (!$mapelValid) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'mapel_kelas_id' => 'Mata pelajaran tidak terdaftar pada kelas yang dipilih.',
            ]);
        }


        return $data;
    }

    /**
     * Cek bentrok dengan jadwal AKTIF lain di hari yang sama:
     * - guru yang sama mengajar di dua tempat pada jam yang beririsan, atau
     * - kelas yang sama memiliki dua mapel pada jam yang beririsan.
     * Mengembalikan pesan bentrok, atau null bila aman.
     */
    private function cekBentrok(array $data, $exceptId = null): ?string
    {
        $bentrok = JadwalMengajar::with(['guru', 'kelas', 'mapel'])
            ->where('aktif', true)
            ->where('hari', $data['hari'])
            ->where('jam_mulai', '<', $data['jam_selesai'])
            ->where('jam_selesai', '>', $data['jam_mulai'])
            ->where(function ($q) use ($data) {
                $q->where('nik', $data['nik'])->orWhere('kode_kelas', $data['kode_kelas']);
            })
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->first();

        if (!$bentrok) {
            return null;
        }

        $jam = substr($bentrok->jam_mulai, 0, 5) . '-' . substr($bentrok->jam_selesai, 0, 5);
        $info = ($bentrok->mapel->nama_mapel ?? '-') . ' di ' . ($bentrok->kelas->nama_kelas ?? $bentrok->kode_kelas)
            . ' oleh ' . ($bentrok->guru->nama_lengkap ?? $bentrok->nik) . " ({$bentrok->hari} {$jam})";

        return $bentrok->nik === $data['nik']
            ? "Jadwal bentrok: guru sudah mengajar {$info}."
            : "Jadwal bentrok: kelas sudah terisi {$info}.";
    }
}
