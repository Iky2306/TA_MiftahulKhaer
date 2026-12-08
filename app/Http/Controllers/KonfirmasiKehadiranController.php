<?php

namespace App\Http\Controllers;

use App\Http\Controllers\JadwalMengajarController;
use App\Services\AbsensiMapelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class KonfirmasiKehadiranController extends Controller
{
    public function __construct(private AbsensiMapelService $absensi)
    {
    }

    /** Hari-hari guru memiliki jadwal mapel aktif (urut Senin–Minggu). */
    private function getHariMengajar($nik)
    {
        $hari = DB::table('jadwal_mengajar')->where('nik', $nik)->where('aktif', 1)->distinct()->pluck('hari')->all();

        return array_values(array_intersect(JadwalMengajarController::HARI, $hari));
    }

    /** Petugas piket tidak mengajar: hari kerjanya dari konfigurasi jam kerja (personal, atau departemen/cabang). */
    private function getHariKerjaPiket($karyawan)
    {
        $hari = DB::table('konfigurasi_jamkerja')->where('nik', $karyawan->nik)->pluck('hari')->all();
        if (empty($hari)) {
            $hari = DB::table('konfigurasi_jk_dept_detail')
                ->join('konfigurasi_jk_dept', 'konfigurasi_jk_dept_detail.kode_jk_dept', '=', 'konfigurasi_jk_dept.kode_jk_dept')
                ->where('kode_dept', $karyawan->kode_dept)
                ->where('kode_cabang', $karyawan->kode_cabang)
                ->pluck('hari')->all();
        }

        return array_values(array_intersect(JadwalMengajarController::HARI, $hari));
    }

    /** Hasil cek tanggal untuk petugas piket: berdasarkan jam kerja pada tanggal tersebut. */
    private function cekJamKerjaPiket($karyawan, $tanggal, $sudah_diajukan)
    {
        $jk = app(\App\Services\PiketService::class)->jamKerja($karyawan->nik, $karyawan->kode_dept, $karyawan->kode_cabang, $tanggal);

        return [
            'jam_kerja'      => $jk ? [
                'kode_jam_kerja' => $jk->kode_jam_kerja,
                'nama_jam_kerja' => $jk->nama_jam_kerja,
                'jam_masuk'      => substr($jk->jam_masuk, 0, 5),
                'jam_pulang'     => substr($jk->jam_pulang, 0, 5),
            ] : null,
            'sudah_absen'    => false,
            'sudah_diajukan' => $sudah_diajukan,
            'hari_kerja'     => $this->getHariKerjaPiket($karyawan),
            'piket'          => true,
        ];
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  GURU – Form pengajuan
    // ═══════════════════════════════════════════════════════════════════════

    public function create()
    {
        $karyawan = Auth::guard('karyawan')->user();
        $piket = $karyawan->isPetugasPiket();
        $hari_kerja = $piket ? $this->getHariKerjaPiket($karyawan) : $this->getHariMengajar($karyawan->nik);

        return view('konfirmasikehadiran.create', compact('hari_kerja', 'piket'));
    }

    /**
     * AJAX: cek tanggal yang dipilih guru
     * Diubah: tanggal hari ini (today) diperbolehkan untuk pengajuan konfirmasi
     */
    public function cekTanggal(Request $request)
    {
        $tanggal = $request->tanggal;
        $nik = trim(Auth::guard('karyawan')->user()->nik);

        // Validasi: tanggal tidak boleh masa depan (lebih dari hari ini)
        // Hari ini (today) diperbolehkan
        $selectedDate = \Carbon\Carbon::parse($tanggal)->startOfDay();
        $today = \Carbon\Carbon::today();

        if ($selectedDate->greaterThan($today)) {
            return response()->json([
                'sudah_absen'    => false,
                'sudah_diajukan' => false,
                'jam_kerja'      => null,
                'error'          => 'Tanggal tidak boleh lebih dari hari ini.',
            ], 422);
        }

        // Cek hari libur
        $cekLibur = cekHariLiburPegawai($nik, $tanggal);
        if ($cekLibur) {
            return response()->json([
                'sudah_absen'    => false,
                'sudah_diajukan' => false,
                'jam_kerja'      => null,
                'hari_libur'     => true,
                'keterangan_libur' => $cekLibur->keterangan ?? 'Hari Libur',
            ]);
        }

        // 1. Cek tabel presensi (pencarian lebih fleksibel)
        $sudah_absen = DB::table('presensi')
            ->where('nik', 'like', '%' . $nik . '%')
            ->whereDate('tgl_presensi', $tanggal)
            ->exists();

        // 2. Cek tabel pengajuan_izin
        $sudah_izin = DB::table('pengajuan_izin')
            ->where('nik', 'like', '%' . $nik . '%')
            ->whereDate('tgl_izin_dari', '<=', $tanggal)
            ->whereDate('tgl_izin_sampai', '>=', $tanggal)
            ->where('status_approved', '!=', '2')
            ->exists();

        if ($sudah_absen || $sudah_izin) {
            return response()->json([
                'sudah_absen'    => true,
                'sudah_diajukan' => false,
                'jam_kerja'      => null
            ]);
        }

        // 3. Cek apakah sudah ada pengajuan konfirmasi
        $sudah_diajukan = DB::table('konfirmasi_kehadiran')
            ->where('nik', $nik)
            ->whereDate('tanggal', $tanggal)
            ->whereIn('status', ['pending', 'approved'])
            ->exists();

        // 4. Petugas piket: jam kerja hari itu; guru: jadwal mapel hari itu
        $karyawan = Auth::guard('karyawan')->user();
        if ($karyawan->isPetugasPiket()) {
            return response()->json($this->cekJamKerjaPiket($karyawan, $tanggal, $sudah_diajukan));
        }
        return response()->json($this->cekJadwalMapel($nik, $tanggal, $sudah_diajukan));
    }

    /**
     * Hasil cek tanggal berdasarkan jadwal mapel:
     * jam_kerja berisi rentang jam mapel pertama s/d terakhir, ditambah daftar mapel.
     */
    private function cekJadwalMapel($nik, $tanggal, $sudah_diajukan)
    {
        ['jadwal' => $jadwal, 'belum' => $belum] = $this->absensi->jadwalUntukKonfirmasi($nik, $tanggal);

        $hasil = [
            'jam_kerja'      => null,
            'sudah_absen'    => false,
            'sudah_diajukan' => $sudah_diajukan,
            'hari_kerja'     => $this->getHariMengajar($nik),
        ];

        if ($jadwal->isEmpty()) {
            return $hasil;
        }
        if ($belum->isEmpty()) {
            $hasil['sudah_absen'] = true;
            return $hasil;
        }

        $hasil['jam_kerja'] = [
            'kode_jam_kerja' => '',
            'jam_masuk'      => substr($jadwal->min('jam_mulai'), 0, 5),
            'jam_pulang'     => substr($jadwal->max('jam_selesai'), 0, 5),
        ];
        $hasil['mapel'] = $jadwal->map(fn ($j) => [
            'jam'   => substr($j->jam_mulai, 0, 5) . '–' . substr($j->jam_selesai, 0, 5),
            'mapel' => $j->mapel->nama_mapel ?? '-',
            'kelas' => $j->kelas->nama_kelas ?? $j->kode_kelas,
            'sudah' => !$belum->contains('id', $j->id),
        ])->values();

        return $hasil;
    }

    public function store(Request $request)
    {
        $request->validate([
            'tanggal'       => 'required|date|before_or_equal:today',  // ← diubah: sebelumnya 'before:today', sekarang 'before_or_equal:today'
            'alasan'        => 'required|min:10',
            'bukti'         => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ]);

        $nik = Auth::guard('karyawan')->user()->nik;

        // Validasi hari libur
        $cekLibur = cekHariLiburPegawai($nik, $request->tanggal);
        if ($cekLibur) {
            return redirect('/konfirmasikehadiran/riwayat')
                ->with('error', 'Tanggal ' . date('d-m-Y', strtotime($request->tanggal)) . ' tercatat sebagai hari libur: ' . ($cekLibur->keterangan ?? 'Hari Libur') . '. Tidak dapat mengajukan konfirmasi kehadiran.');
        }
        
        $karyawan = Auth::guard('karyawan')->user();
        $piket = $karyawan->isPetugasPiket();
        $kodeJamKerja = null;
        $jadwalBelum = collect();

        if ($piket) {
            // Petugas piket: berdasarkan jam kerja; bila disetujui, absen masuk & pulang terisi sesuai jam kerja
            $jk = app(\App\Services\PiketService::class)->jamKerja($nik, $karyawan->kode_dept, $karyawan->kode_cabang, $request->tanggal);
            if (!$jk) {
                return back()->withInput()->with('error', 'Anda tidak memiliki jadwal kerja piket pada tanggal tersebut.');
            }
            if (DB::table('presensi')->where('nik', $nik)->where('tgl_presensi', $request->tanggal)->exists()) {
                return back()->withInput()->with('error', 'Anda sudah memiliki data presensi pada tanggal tersebut.');
            }
            $kodeJamKerja = $jk->kode_jam_kerja;
            $jamMulai = $jk->jam_masuk;
            $jamSelesai = $jk->jam_pulang;
        } else {
            // Konfirmasi mencakup mapel hari itu yang belum diabsen
            ['jadwal' => $jadwal, 'belum' => $jadwalBelum] = $this->absensi->jadwalUntukKonfirmasi($nik, $request->tanggal);
            if ($jadwal->isEmpty()) {
                return back()->withInput()->with('error', 'Anda tidak memiliki jadwal mengajar pada tanggal tersebut.');
            }
            if ($jadwalBelum->isEmpty()) {
                return back()->withInput()->with('error', 'Semua mapel pada tanggal tersebut sudah tercatat hadir.');
            }
            $jamMulai = $jadwal->min('jam_mulai');
            $jamSelesai = $jadwal->max('jam_selesai');
        }

        $quick_token = bin2hex(random_bytes(20));
        // Data yang akan disimpan
        $data = [
            'nik'            => $nik,
            'tanggal'        => $request->tanggal,
            'kode_jam_kerja' => $kodeJamKerja,
            'jam_masuk'      => $jamMulai,
            'jam_keluar'     => $jamSelesai,
            'alasan'         => $request->alasan,
            'status'         => 'pending',
            'quick_approve_token' => $quick_token,
            'created_at'     => now(),
            'updated_at'     => now(),
        ];

        // Handle Upload Bukti
        if ($request->hasFile('bukti')) {
            $file = $request->file('bukti');
            $nama = $nik . '_' . time() . '.' . $file->getClientOriginalExtension();
            $file->storeAs('public/uploads/konfirmasi_kehadiran', $nama);
            $data['bukti'] = $nama;
        }

        DB::beginTransaction();
        try {
            // Cek duplikat: apakah sudah ada pengajuan untuk NIK + tanggal ini yang pending/approved
            $sudahAda = DB::table('konfirmasi_kehadiran')
                ->where('nik', $nik)
                ->where('tanggal', $request->tanggal)
                ->whereIn('status', ['pending', 'approved'])
                ->lockForUpdate()
                ->exists();
            
            if ($sudahAda) {
                DB::rollBack();
                return redirect('/konfirmasikehadiran/riwayat')
                    ->with('error', 'Anda sudah mengajukan konfirmasi kehadiran untuk tanggal ini.');
            }

            $konfirmasiId = DB::table('konfirmasi_kehadiran')->insertGetId($data);

            // Catat mapel yang akan diisi saat disetujui
            foreach ($jadwalBelum as $j) {
                DB::table('konfirmasi_kehadiran_detail')->insert([
                    'konfirmasi_id' => $konfirmasiId,
                    'jadwal_id'     => $j->id,
                    'created_at'    => now(),
                    'updated_at'    => now(),
                ]);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to save data. Please contact administrator.');
        }

        // Kirim notifikasi WA ke Admin/Kepsek (setelah commit)
        try {
            $adminsConfig = DB::table('konfigurasi_app')->where('key', 'wa_gateway_admins')->first();
            $adminNumbers = $adminsConfig ? $adminsConfig->value : env('FONNTE_ADMIN_NUMBERS');
            if (!empty($adminNumbers)) {
                $nama_lengkap = Auth::guard('karyawan')->user()->nama_lengkap;
                $kode_cabang = Auth::guard('karyawan')->user()->kode_cabang;
                $cabang = DB::table('cabang')->where('kode_cabang', $kode_cabang)->first();
                $nama_cabang = $cabang ? $cabang->nama_cabang : '-';

                $targets = explode(',', $adminNumbers);
                foreach ($targets as $index => $target) {
                    // Skip Admin 4 (khusus rekap, tidak menerima notifikasi pengajuan)
                    if ($index === 3) {
                        continue;
                    }
                    $admNum = $index + 1;
                    $quickLink = url("/quick-approve/kehadiran/{$quick_token}?adm={$admNum}");

                    $message = "*NOTIFIKASI KONFIRMASI KEHADIRAN BARU*\n\n"
                        . "Terdapat pengajuan konfirmasi kehadiran baru dari " . ($piket ? "petugas piket" : "guru") . ":\n"
                        . "Nama: " . $nama_lengkap . "\n"
                        . "Unit: " . $nama_cabang . "\n"
                        . "Tanggal: " . date('d-m-Y', strtotime($request->tanggal)) . "\n"
                        . ($piket
                            ? "Jam Kerja: " . substr($jamMulai, 0, 5) . " s/d " . substr($jamSelesai, 0, 5) . "\n"
                            : "Mapel: " . $jadwalBelum->count() . " mapel (" . substr($jamMulai, 0, 5) . " s/d " . substr($jamSelesai, 0, 5) . ")\n")
                        . "Alasan: " . $request->alasan . "\n\n"
                        . "Mohon pemeriksaan dan verifikasi di panel administrator SiGuru.\n"
                        . "Terima kasih.\n\n"
                        . "----------------------------------\n"
                        . "*AKSI PERSETUJUAN CEPAT (WA)*\n\n"
                        . "👉 *Detail & Persetujuan:*\n" . $quickLink;

                    sendWaNotification(trim($target), $message);
                }
            }
        } catch (\Exception $e) {
            Log::error("Gagal mengirim notifikasi baru konfirmasi kehadiran WA: " . $e->getMessage());
        }

        return redirect('/konfirmasikehadiran/riwayat')->with('success', 'Attendance confirmation request submitted successfully.');
    }

    // ─── Riwayat milik guru yang login ─────────────────────────────────────
    public function riwayat(Request $request)
    {
        $nik = Auth::guard('karyawan')->user()->nik;
        
        $bulan = $request->bulan;
        $tahun = $request->tahun;

        $query = DB::table('konfirmasi_kehadiran')
            ->where('nik', $nik);

        if ($bulan) {
            $query->whereMonth('tanggal', $bulan);
        }
        if ($tahun) {
            $query->whereYear('tanggal', $tahun);
        }

        $data = $query->orderBy('tanggal', 'desc')->get();

        $namabulan = ["", "Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];

        return view('konfirmasikehadiran.riwayat', compact('data', 'namabulan'));
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  ADMIN – List & Aksi
    // ═══════════════════════════════════════════════════════════════════════

    public function adminIndex(Request $request)
    {
        $query = DB::table('konfirmasi_kehadiran')
            ->join('karyawan', 'konfirmasi_kehadiran.nik', '=', 'karyawan.nik')
            ->select('konfirmasi_kehadiran.*', 'karyawan.nama_lengkap', 'karyawan.jabatan');

        if ($request->filled('status')) {
            $query->where('konfirmasi_kehadiran.status', $request->status);
        }
        if ($request->filled('dari')) {
            $query->where('konfirmasi_kehadiran.tanggal', '>=', $request->dari);
        }
        if ($request->filled('sampai')) {
            $query->where('konfirmasi_kehadiran.tanggal', '<=', $request->sampai);
        }
        if ($request->filled('nama')) {
            $query->where('karyawan.nama_lengkap', 'like', '%' . $request->nama . '%');
        }

        $data = $query->orderBy('konfirmasi_kehadiran.created_at', 'desc')->paginate(20);
        $data->appends($request->all());

        return view('konfirmasikehadiran.admin_index', compact('data'));
    }

    public function approve(Request $request, $id)
    {
        $pengajuan = DB::table('konfirmasi_kehadiran')->where('id', $id)->first();
        if (!$pengajuan || $pengajuan->status !== 'pending') {
            return back()->with('error', 'Pengajuan tidak ditemukan atau sudah diproses.');
        }

        DB::beginTransaction();
        try {
            // Semua mapel hari itu terisi hadir
            $this->absensi->isiKehadiranDariKonfirmasi($pengajuan);

            DB::table('konfirmasi_kehadiran')->where('id', $id)->update([
                'status'       => 'approved',
                'approved_by'  => Auth::guard('user')->user()->name,
                'catatan_admin'=> $request->catatan_admin ?? null,
                'updated_at'   => now(),
            ]);

            DB::commit();

            // Kirim notifikasi WA status ke Guru/Karyawan
            try {
                $karyawan = DB::table('karyawan')->where('nik', $pengajuan->nik)->first();
                if ($karyawan && !empty($karyawan->no_hp)) {
                    $catatan = $request->catatan_admin ?? '-';
                    $message = "*NOTIFIKASI STATUS KONFIRMASI KEHADIRAN*\n\n"
                        . "Halo " . $karyawan->nama_lengkap . ",\n"
                        . "Pengajuan konfirmasi kehadiran Anda telah selesai diproses oleh Administrator:\n\n"
                        . "Tanggal: " . date('d-m-Y', strtotime($pengajuan->tanggal)) . "\n"
                        . "Status: DISETUJUI\n"
                        . "Catatan: " . $catatan . "\n\n"
                        . "Terima kasih atas konfirmasi Anda.";
                    
                    sendWaNotification($karyawan->no_hp, $message);
                }
            } catch (\Exception $e) {
                Log::error("Gagal mengirim notifikasi status konfirmasi kehadiran WA: " . $e->getMessage());
            }

            return back()->with('success', 'Pengajuan disetujui dan presensi berhasil ditambahkan.');
        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Gagal memproses: ' . $e->getMessage());
        }
    }

    public function reject(Request $request, $id)
    {
        $pengajuan = DB::table('konfirmasi_kehadiran')->where('id', $id)->first();
        if (!$pengajuan || $pengajuan->status !== 'pending') {
            return back()->with('error', 'Pengajuan tidak ditemukan atau sudah diproses.');
        }

        DB::table('konfirmasi_kehadiran')->where('id', $id)->update([
            'status'        => 'rejected',
            'approved_by'   => Auth::guard('user')->user()->name,
            'catatan_admin' => $request->catatan_admin,
            'updated_at'    => now(),
        ]);

        // Kirim notifikasi WA status ke Guru/Karyawan
        try {
            $karyawan = DB::table('karyawan')->where('nik', $pengajuan->nik)->first();
            if ($karyawan && !empty($karyawan->no_hp)) {
                $catatan = $request->catatan_admin ?? '-';
                $message = "*NOTIFIKASI STATUS KONFIRMASI KEHADIRAN*\n\n"
                    . "Halo " . $karyawan->nama_lengkap . ",\n"
                    . "Pengajuan konfirmasi kehadiran Anda telah selesai diproses oleh Administrator:\n\n"
                    . "Tanggal: " . date('d-m-Y', strtotime($pengajuan->tanggal)) . "\n"
                    . "Status: DITOLAK\n"
                    . "Catatan: " . $catatan . "\n\n"
                    . "Terima kasih atas konfirmasi Anda.";
                
                sendWaNotification($karyawan->no_hp, $message);
            }
        } catch (\Exception $e) {
            Log::error("Gagal mengirim notifikasi status konfirmasi kehadiran WA: " . $e->getMessage());
        }

        return back()->with('success', 'Pengajuan ditolak.');
    }
}