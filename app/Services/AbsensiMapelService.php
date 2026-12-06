<?php

namespace App\Services;

use App\Models\JadwalMengajar;
use App\Models\KoreksiAbsenMapel;
use App\Models\PresensiMapel;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aturan inti absensi guru per jadwal mapel.
 * - Absen hanya bisa dilakukan selama jam mapel berlangsung (jam mulai s/d jam selesai).
 * - Lewat jam selesai tanpa absen => guru bisa mengajukan koreksi, disetujui admin.
 * Dipakai bersama oleh menu guru, admin koreksi, monitoring & rekap.
 */
class AbsensiMapelService
{
    // Status jadwal (untuk tampilan & validasi)
    public const SUDAH_ABSEN    = 'sudah_absen';
    public const BELUM_WAKTUNYA = 'belum_waktunya';
    public const BISA_ABSEN     = 'bisa_absen';
    public const TERLEWAT       = 'terlewat';   // mapel selesai tanpa absen, bisa ajukan koreksi
    public const IZIN           = 'izin';
    public const LIBUR          = 'libur';

    /** Jadwal aktif milik guru pada tanggal tertentu (berdasarkan nama hari). */
    public function jadwalGuru(string $nik, string $tanggal): Collection
    {
        return JadwalMengajar::with(['kelas', 'mapel'])
            ->where('nik', $nik)
            ->where('aktif', true)
            ->where('hari', gethari(date('D', strtotime($tanggal))))
            ->orderBy('jam_mulai')
            ->get();
    }

    /** Nama mapel yang diajar guru (dari jadwal mengajar aktif), dipisah koma. Pengganti kolom karyawan.jabatan. */
    public function mapelDiajar(string $nik): string
    {
        return DB::table('jadwal_mengajar')
            ->join('master_mapel_kelas', 'jadwal_mengajar.mapel_kelas_id', '=', 'master_mapel_kelas.id')
            ->where('jadwal_mengajar.nik', $nik)->where('jadwal_mengajar.aktif', 1)
            ->distinct()->orderBy('nama_mapel')->pluck('nama_mapel')->implode(', ');
    }

    /** Izin/sakit/cuti yang sudah disetujui dan mencakup tanggal tsb. */
    public function izinPadaTanggal(string $nik, string $tanggal)
    {
        return DB::table('pengajuan_izin')
            ->where('nik', $nik)
            ->whereDate('tgl_izin_dari', '<=', $tanggal)
            ->whereDate('tgl_izin_sampai', '>=', $tanggal)
            ->where('status_approved', 1)
            ->first();
    }

    /** Pengajuan koreksi terakhir untuk jadwal + tanggal (null bila belum pernah). */
    public function koreksiTerakhir(int $jadwalId, string $tanggal): ?KoreksiAbsenMapel
    {
        return KoreksiAbsenMapel::where('jadwal_id', $jadwalId)
            ->where('tanggal', $tanggal)
            ->latest('id')
            ->first();
    }

    /** Jendela absen sebuah jadwal di tanggal tertentu: tepat selama jam mapel. */
    public function jendelaAbsen(JadwalMengajar $jadwal, string $tanggal): array
    {
        return [
            'buka'  => Carbon::parse($tanggal . ' ' . $jadwal->jam_mulai),
            'tutup' => Carbon::parse($tanggal . ' ' . $jadwal->jam_selesai),
        ];
    }

    /**
     * Tentukan status satu jadwal untuk ditampilkan / divalidasi.
     * $presensi, $izin, $libur, $koreksi boleh dikirim dari luar (batch query) agar tidak query berulang;
     * nilai false berarti "belum diambil".
     */
    public function statusJadwal(
        JadwalMengajar $jadwal,
        string $tanggal,
        ?Carbon $sekarang = null,
        $presensi = false,
        $izin = false,
        $libur = false,
        $koreksi = false
    ): array {
        $sekarang = $sekarang ?: now();

        if ($presensi === false) {
            $presensi = PresensiMapel::where('jadwal_id', $jadwal->id)->where('tanggal', $tanggal)->first();
        }
        if ($presensi && $presensi->status !== 'A') {
            return ['status' => self::SUDAH_ABSEN, 'presensi' => $presensi];
        }
        // Alpa (A, dicatat otomatis oleh sistem) diperlakukan seperti mapel terlewat:
        // tetap bisa dikoreksi / dikonfirmasi, dan izin/libur yang disetujui belakangan tetap didahulukan.
        $alpa = $presensi ?: null;

        if ($libur === false) {
            $libur = cekHariLiburPegawai($jadwal->nik, $tanggal);
        }
        if ($libur) {
            return ['status' => self::LIBUR, 'keterangan' => $libur->keterangan ?? 'Hari Libur'];
        }

        if ($izin === false) {
            $izin = $this->izinPadaTanggal($jadwal->nik, $tanggal);
        }
        if ($izin) {
            return ['status' => self::IZIN, 'keterangan' => $izin->keterangan ?? null, 'jenis' => $izin->status];
        }

        $jendela = $this->jendelaAbsen($jadwal, $tanggal);

        if ($sekarang->lt($jendela['buka'])) {
            return ['status' => self::BELUM_WAKTUNYA] + $jendela;
        }
        if ($sekarang->lte($jendela['tutup'])) {
            return ['status' => self::BISA_ABSEN] + $jendela;
        }

        if ($koreksi === false) {
            $koreksi = $this->koreksiTerakhir($jadwal->id, $tanggal);
        }

        return ['status' => self::TERLEWAT, 'koreksi' => $koreksi, 'alpa' => $alpa] + $jendela;
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  ALPA OTOMATIS (dijalankan scheduler)
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Catat Alpa (status A, sumber 'sistem') untuk setiap jadwal mapel pada tanggal tsb yang
     * jamnya sudah selesai tetapi tidak diabsen. Dilewati bila: hari libur, guru izin/sakit/cuti
     * yang disetujui, jadwal belum dibuat pada tanggal itu, atau sudah ada data absen.
     * Aman dijalankan berulang. Mengembalikan jumlah baris Alpa yang dibuat.
     */
    public function tandaiAlpa(string $tanggal, ?Carbon $sekarang = null): int
    {
        $sekarang = $sekarang ?: now();

        $jadwal = JadwalMengajar::where('aktif', true)
            ->where('hari', gethari(date('D', strtotime($tanggal))))
            ->whereDate('created_at', '<=', $tanggal)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('presensi_mapel')
                ->whereColumn('presensi_mapel.jadwal_id', 'jadwal_mengajar.id')
                ->where('presensi_mapel.tanggal', $tanggal))
            ->get()
            ->filter(fn ($j) => $sekarang->gt(Carbon::parse($tanggal . ' ' . $j->jam_selesai)));

        $dibuat = 0;
        foreach ($jadwal->groupBy('nik') as $nik => $items) {
            if (cekHariLiburPegawai($nik, $tanggal) || $this->izinPadaTanggal($nik, $tanggal)) {
                continue;
            }

            foreach ($items as $j) {
                $dibuat += DB::table('presensi_mapel')->insertOrIgnore([
                    'jadwal_id'  => $j->id,
                    'nik'        => $nik,
                    'tanggal'    => $tanggal,
                    'status'     => 'A',
                    'sumber'     => 'sistem',
                    'keterangan' => 'Tidak absen (dicatat otomatis oleh sistem)',
                    'created_at' => $sekarang,
                    'updated_at' => $sekarang,
                ]);
            }
        }

        return $dibuat;
    }

    /**
     * Setujui koreksi absen: absen mapel terisi status K (sumber: koreksi).
     * Absen yang sudah ada tidak ditimpa, kecuali status Alpa (A) yang diubah menjadi K.
     * Mengembalikan pesan error, atau null bila berhasil.
     */
    public function setujuiKoreksi(int $koreksiId, string $diprosesOleh, ?string $catatan = null): ?string
    {
        return DB::transaction(function () use ($koreksiId, $diprosesOleh, $catatan) {
            $koreksi = KoreksiAbsenMapel::lockForUpdate()->find($koreksiId);
            if (!$koreksi || $koreksi->status !== 'pending') {
                return 'Pengajuan tidak ditemukan atau sudah diproses.';
            }

            $presensi = PresensiMapel::where('jadwal_id', $koreksi->jadwal_id)
                ->where('tanggal', $koreksi->tanggal)
                ->lockForUpdate()
                ->first();

            $dataKoreksi = [
                'status'     => 'K',
                'sumber'     => 'koreksi',
                'koreksi_id' => $koreksi->id,
                'keterangan' => $koreksi->alasan,
            ];

            if (!$presensi) {
                PresensiMapel::create($dataKoreksi + [
                    'jadwal_id' => $koreksi->jadwal_id,
                    'nik'       => $koreksi->nik,
                    'tanggal'   => $koreksi->tanggal,
                ]);
            } elseif ($presensi->status === 'A') {
                $presensi->update($dataKoreksi);
            }

            $koreksi->update([
                'status'        => 'approved',
                'diproses_oleh' => $diprosesOleh,
                'diproses_at'   => now(),
                'catatan_admin' => $catatan,
            ]);

            return null;
        });
    }

    /** Tolak koreksi absen. Mengembalikan pesan error, atau null bila berhasil. */
    public function tolakKoreksi(int $koreksiId, string $diprosesOleh, ?string $catatan = null): ?string
    {
        $updated = KoreksiAbsenMapel::where('id', $koreksiId)->where('status', 'pending')->update([
            'status'        => 'rejected',
            'diproses_oleh' => $diprosesOleh,
            'diproses_at'   => now(),
            'catatan_admin' => $catatan,
        ]);

        return $updated ? null : 'Pengajuan tidak ditemukan atau sudah diproses.';
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  REKAP HARIAN & KOREKSI LANGSUNG OLEH ADMIN
    // ═══════════════════════════════════════════════════════════════════════

    // Status kehadiran guru dalam satu hari
    public const HARI_HADIR = 'hadir';   // minimal 1 mapel diabsen (H/K)
    public const HARI_BELUM = 'belum';   // belum absen, masih ada mapel berlangsung / belum dimulai
    public const HARI_ALPA  = 'alpa';    // semua mapel lewat tanpa absen
    public const HARI_IZIN  = 'izin';
    public const HARI_LIBUR = 'libur';

    /**
     * Rekap kehadiran per guru pada satu tanggal, beserta status tiap jadwal mapelnya.
     * Filter: kode_cabang (lokasi guru), lembaga (lembaga kelas), nama.
     */
    public function rekapHarian(string $tanggal, array $filter = []): Collection
    {
        $sekarang = now();

        $jadwal = JadwalMengajar::with(['guru', 'kelas', 'mapel'])
            ->where('aktif', true)
            ->where('hari', gethari(date('D', strtotime($tanggal))))
            ->whereHas('guru', function ($q) use ($filter) {
                if (!empty($filter['kode_cabang'])) {
                    $q->where('kode_cabang', $filter['kode_cabang']);
                }
                if (!empty($filter['nama'])) {
                    $q->where('nama_lengkap', 'like', '%' . $filter['nama'] . '%');
                }
            })
            ->when(!empty($filter['lembaga']), fn ($q) => $q->whereHas('kelas', fn ($k) => $k->where('lembaga', $filter['lembaga'])))
            ->orderBy('jam_mulai')
            ->get();

        $jadwalIds = $jadwal->pluck('id');
        $nikList = $jadwal->pluck('nik')->unique()->values();

        $presensi = PresensiMapel::where('tanggal', $tanggal)->whereIn('jadwal_id', $jadwalIds)->get()->keyBy('jadwal_id');
        $koreksi = KoreksiAbsenMapel::where('tanggal', $tanggal)->whereIn('jadwal_id', $jadwalIds)
            ->orderBy('id')->get()->keyBy('jadwal_id'); // menyimpan pengajuan terakhir per jadwal
        $izin = DB::table('pengajuan_izin')
            ->whereIn('nik', $nikList)
            ->whereDate('tgl_izin_dari', '<=', $tanggal)
            ->whereDate('tgl_izin_sampai', '>=', $tanggal)
            ->where('status_approved', 1)
            ->get()->keyBy('nik');

        return $jadwal->groupBy('nik')->map(function ($items, $nik) use ($tanggal, $sekarang, $presensi, $koreksi, $izin) {
            $libur = cekHariLiburPegawai($nik, $tanggal);
            $izinGuru = $izin->get($nik);

            foreach ($items as $j) {
                $j->info = $this->statusJadwal(
                    $j, $tanggal, $sekarang,
                    $presensi->get($j->id), $izinGuru, $libur, $koreksi->get($j->id)
                );
            }

            $hadir = $items->filter(fn ($j) => $j->info['status'] === self::SUDAH_ABSEN
                && in_array($j->info['presensi']->status, PresensiMapel::STATUS_HADIR));
            $masihBerjalan = $items->contains(fn ($j) => in_array($j->info['status'], [self::BELUM_WAKTUNYA, self::BISA_ABSEN]));

            if ($libur) {
                $statusHari = self::HARI_LIBUR;
            } elseif ($hadir->isNotEmpty()) {
                $statusHari = self::HARI_HADIR;
            } elseif ($izinGuru) {
                $statusHari = self::HARI_IZIN;
            } elseif ($masihBerjalan) {
                $statusHari = self::HARI_BELUM;
            } else {
                $statusHari = self::HARI_ALPA;
            }

            return (object) [
                'guru'            => $items->first()->guru,
                'jadwal'          => $items->values(),
                'jumlah_jadwal'   => $items->count(),
                'jumlah_hadir'    => $hadir->count(),
                'status_hari'     => $statusHari,
                'izin'            => $izinGuru,
                'absen_pertama'   => $hadir->pluck('info.presensi.jam_absen')->filter()->min(),
                'koreksi_pending' => $items->filter(fn ($j) => ($j->info['koreksi'] ?? null)?->status === 'pending')->count(),
            ];
        })->sortBy(fn ($r) => strtolower($r->guru->nama_lengkap ?? ''))->values();
    }

    /**
     * Admin menandai satu jadwal mapel sebagai Hadir (K) secara langsung, dengan catatan.
     * Tercatat di koreksi_absen_mapel (status approved) agar bisa diaudit.
     * Bila guru sudah mengajukan koreksi yang menunggu, pengajuan itu yang disetujui.
     */
    public function tandaiHadirOlehAdmin(int $jadwalId, string $tanggal, string $admin, string $catatan): ?string
    {
        $jadwal = JadwalMengajar::find($jadwalId);
        if (!$jadwal) {
            return 'Jadwal tidak ditemukan.';
        }
        if ($jadwal->hari !== gethari(date('D', strtotime($tanggal)))) {
            return "Jadwal ini untuk hari {$jadwal->hari}, tidak sesuai dengan tanggal yang dipilih.";
        }
        if (Carbon::parse($tanggal . ' ' . $jadwal->jam_mulai)->isFuture()) {
            return 'Mapel ini belum dimulai, belum bisa ditandai hadir.';
        }

        $pending = KoreksiAbsenMapel::where('jadwal_id', $jadwalId)->where('tanggal', $tanggal)
            ->where('status', 'pending')->latest('id')->first();
        if ($pending) {
            return $this->setujuiKoreksi($pending->id, $admin, $catatan);
        }

        return DB::transaction(function () use ($jadwal, $tanggal, $admin, $catatan) {
            $presensi = PresensiMapel::where('jadwal_id', $jadwal->id)->where('tanggal', $tanggal)->lockForUpdate()->first();
            if ($presensi && $presensi->status !== 'A') {
                return 'Mapel ini sudah tercatat ' . ($presensi->status === 'K' ? 'hadir (koreksi)' : 'hadir') . '.';
            }

            $koreksi = KoreksiAbsenMapel::create([
                'jadwal_id'     => $jadwal->id,
                'nik'           => $jadwal->nik,
                'tanggal'       => $tanggal,
                'alasan'        => 'Ditandai hadir oleh admin: ' . $catatan,
                'status'        => 'approved',
                'diproses_oleh' => $admin,
                'diproses_at'   => now(),
                'catatan_admin' => $catatan,
            ]);

            $data = ['status' => 'K', 'sumber' => 'koreksi', 'koreksi_id' => $koreksi->id, 'keterangan' => $koreksi->alasan];
            if ($presensi) {
                $presensi->update($data);
            } else {
                PresensiMapel::create($data + ['jadwal_id' => $jadwal->id, 'nik' => $jadwal->nik, 'tanggal' => $tanggal]);
            }

            return null;
        });
    }

    /**
     * Admin membatalkan absen mapel yang salah. Jika absen berasal dari koreksi,
     * koreksinya ditandai ditolak sehingga guru bisa mengajukan ulang.
     */
    public function batalkanAbsenOlehAdmin(int $presensiId, string $admin, string $catatan): ?string
    {
        return DB::transaction(function () use ($presensiId, $admin, $catatan) {
            $presensi = PresensiMapel::lockForUpdate()->find($presensiId);
            if (!$presensi) {
                return 'Data absen tidak ditemukan.';
            }

            if ($presensi->koreksi_id) {
                KoreksiAbsenMapel::where('id', $presensi->koreksi_id)->update([
                    'status'        => 'rejected',
                    'diproses_oleh' => $admin,
                    'diproses_at'   => now(),
                    'catatan_admin' => 'Dibatalkan admin: ' . $catatan,
                ]);
            }

            \Illuminate\Support\Facades\Log::info('Absen mapel dibatalkan admin', [
                'admin'    => $admin,
                'catatan'  => $catatan,
                'presensi' => $presensi->toArray(),
            ]);

            $presensi->delete();

            return null;
        });
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  JUMLAH HADIR (payroll)
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Jumlah hari hadir per NIK dalam rentang tanggal, dipakai payroll (transport/kehadiran).
     * Satu tanggal dihitung 1x bila ada presensi harian 'h' (data lama)
     * ATAU minimal 1 absen mapel H/K (guru). Hasil: [nik => jumlah].
     */
    public function jumlahHadir(string $dari, string $sampai, ?array $nikList = null): Collection
    {
        $lama = DB::table('presensi')->selectRaw('nik, tgl_presensi as tgl')
            ->where('status', 'h')
            ->whereBetween('tgl_presensi', [$dari, $sampai])
            ->when($nikList !== null, fn ($q) => $q->whereIn('nik', $nikList));

        $mapel = DB::table('presensi_mapel')->selectRaw('nik, tanggal as tgl')
            ->whereIn('status', PresensiMapel::STATUS_HADIR)
            ->whereBetween('tanggal', [$dari, $sampai])
            ->when($nikList !== null, fn ($q) => $q->whereIn('nik', $nikList));

        return DB::query()->fromSub($lama->union($mapel), 'hadir')
            ->selectRaw('nik, COUNT(DISTINCT tgl) as jumlah')
            ->groupBy('nik')
            ->pluck('jumlah', 'nik')
            ->map(fn ($n) => (int) $n);
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  REKAP PERIODE (laporan individu & rekap bulanan)
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Status kehadiran harian guru (berbasis absen mapel) untuk rentang tanggal.
     * Hasil: [nik => [tanggal => [status, hadir, jadwal, jam_pertama, mapel]]]
     * - status: h (min. 1 mapel H/K), i/s/c (dari presensi izin), a (ada jadwal, mapel sudah lewat tanpa absen),
     *   '' (belum waktunya / hari libur — libur ditandai oleh laporan sendiri).
     * Hanya berisi tanggal yang ada jadwal mapel berlaku atau absen mapel.
     * Tanggal di luar itu (mis. sebelum jadwal mengajar dibuat) tidak ada di hasil, sehingga laporan memakai logika lama.
     */
    public function statusHarianPeriode(array $nikList, string $dari, string $sampai): array
    {
        if (!$nikList) {
            return [];
        }

        $jadwal = JadwalMengajar::with('mapel')->whereIn('nik', $nikList)->where('aktif', true)->get()->groupBy('nik');
        // Tanggal mulai absensi per mapel tiap guru (jadwal pertama dibuat); sebelum itu laporan memakai logika lama
        $mulaiMapel = JadwalMengajar::whereIn('nik', $nikList)->groupBy('nik')
            ->selectRaw('nik, DATE(MIN(created_at)) as mulai')->pluck('mulai', 'nik');
        $presensiMapel = PresensiMapel::with('jadwal.mapel')->whereIn('nik', $nikList)
            ->whereBetween('tanggal', [$dari, $sampai])
            ->whereIn('status', PresensiMapel::STATUS_HADIR)
            ->orderBy('jam_absen')
            ->get()->groupBy(fn ($p) => $p->nik . '|' . $p->tanggal);
        $presensiLama = DB::table('presensi')->whereIn('nik', $nikList)
            ->whereBetween('tgl_presensi', [$dari, $sampai])
            ->get()->keyBy(fn ($p) => $p->nik . '|' . $p->tgl_presensi);

        $sekarang = now();
        $hasil = [];

        foreach ($nikList as $nik) {
            $jadwalGuru = $jadwal->get($nik, collect());

            for ($tgl = Carbon::parse($dari); $tgl->lte(Carbon::parse($sampai)); $tgl->addDay()) {
                $tanggal = $tgl->toDateString();
                $kunci = $nik . '|' . $tanggal;

                // Jadwal yang berlaku: hari cocok & sudah dibuat pada tanggal tsb
                $berlaku = $jadwalGuru->filter(fn ($j) => $j->hari === gethari($tgl->format('D'))
                    && (!$j->created_at || $j->created_at->toDateString() <= $tanggal));
                $absen = $presensiMapel->get($kunci, collect());

                $lama = $presensiLama->get($kunci);

                if ($berlaku->isEmpty() && $absen->isEmpty()) {
                    // Sejak memakai absen per mapel, hari tanpa jadwal mapel bukan hari mengajar (bukan alpa)
                    $mulai = $mulaiMapel->get($nik);
                    if ($mulai && $tanggal >= $mulai) {
                        $hasil[$nik][$tanggal] = [
                            'status' => $lama->status ?? '', 'hadir' => 0, 'jadwal' => 0, 'jam_pertama' => null, 'mapel' => [],
                        ];
                    }
                    continue;
                }

                $status = '';
                if ($absen->isNotEmpty()) {
                    $status = 'h';
                } elseif ($lama) {
                    $status = $lama->status;
                } elseif (!cekHariLiburPegawai($nik, $tanggal)) {
                    $selesai = Carbon::parse($tanggal . ' ' . $berlaku->max('jam_selesai'));
                    if ($sekarang->gt($selesai)) {
                        $status = 'a';
                    }
                }

                $hasil[$nik][$tanggal] = [
                    'status'      => $status,
                    'hadir'       => $absen->count(),
                    'jadwal'      => max($berlaku->count(), $absen->count()),
                    'jam_pertama' => $absen->pluck('jam_absen')->filter()->min(),
                    'mapel'       => $absen->map(fn ($p) => ($p->jadwal->mapel->nama_mapel ?? '-')
                        . ($p->status === 'K'
                            ? ($p->sumber === 'konfirmasi' ? ' (konfirmasi)' : ' (koreksi)')
                            : ($p->jam_absen ? ' (' . substr($p->jam_absen, 0, 5) . ')' : '')))->all(),
                ];
            }
        }

        return $hasil;
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  KONFIRMASI KEHADIRAN PER HARI (guru lupa absen seharian)
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Jadwal mapel guru pada tanggal tsb yang belum diabsen (akan diisi bila konfirmasi disetujui).
     * Mengembalikan ['jadwal' => semua jadwal hari itu, 'belum' => jadwal yang belum diabsen].
     */
    public function jadwalUntukKonfirmasi(string $nik, string $tanggal): array
    {
        $jadwal = $this->jadwalGuru($nik, $tanggal);
        $sudah = PresensiMapel::where('nik', $nik)->where('tanggal', $tanggal)
            ->whereIn('jadwal_id', $jadwal->pluck('id'))
            ->whereIn('status', PresensiMapel::STATUS_HADIR)
            ->pluck('jadwal_id')->all();

        return [
            'jadwal' => $jadwal,
            'belum'  => $jadwal->reject(fn ($j) => in_array($j->id, $sudah))->values(),
        ];
    }

    /**
     * Isi kehadiran dari konfirmasi kehadiran yang disetujui. Dipanggil di dalam transaksi approve.
     * - Guru: semua jadwal mapel hari itu terisi Hadir (K, sumber konfirmasi). Absen yang sudah ada tidak ditimpa,
     *   kecuali status Alpa (A).
     * - Pengajuan lama tanpa jadwal mapel pada hari itu: dicatat hadir di presensi harian (data lama) agar tetap terhitung.
     */
    public function isiKehadiranDariKonfirmasi(object $pengajuan): void
    {
        // Jadwal yang dicatat saat pengajuan; pengajuan lama (sebelum per mapel) memakai jadwal hari itu
        $jadwalIds = DB::table('konfirmasi_kehadiran_detail')->where('konfirmasi_id', $pengajuan->id)->pluck('jadwal_id');
        if ($jadwalIds->isEmpty()) {
            $jadwalIds = $this->jadwalGuru($pengajuan->nik, $pengajuan->tanggal)->pluck('id');
        }

        if ($jadwalIds->isEmpty()) {
            $sudahAbsen = DB::table('presensi')
                ->where('nik', $pengajuan->nik)
                ->where('tgl_presensi', $pengajuan->tanggal)
                ->exists();
            if (!$sudahAbsen) {
                DB::table('presensi')->insert([
                    'nik'            => $pengajuan->nik,
                    'tgl_presensi'   => $pengajuan->tanggal,
                    'jam_in'         => $pengajuan->jam_masuk,
                    'jam_out'        => $pengajuan->jam_keluar,
                    'kode_jam_kerja' => $pengajuan->kode_jam_kerja,
                    'status'         => 'h',
                ]);
            }
            return;
        }

        $data = [
            'status'        => 'K',
            'sumber'        => 'konfirmasi',
            'konfirmasi_id' => $pengajuan->id,
            'keterangan'    => 'Konfirmasi kehadiran: ' . $pengajuan->alasan,
        ];

        foreach ($jadwalIds as $jadwalId) {
            $presensi = PresensiMapel::where('jadwal_id', $jadwalId)->where('tanggal', $pengajuan->tanggal)->lockForUpdate()->first();
            if (!$presensi) {
                PresensiMapel::create($data + ['jadwal_id' => $jadwalId, 'nik' => $pengajuan->nik, 'tanggal' => $pengajuan->tanggal]);
            } elseif ($presensi->status === 'A') {
                $presensi->update($data);
            }
        }
    }

    /** Boleh mengajukan koreksi: mapel sudah lewat tanpa absen dan tidak ada koreksi yang menunggu/disetujui. */
    public function bolehAjukanKoreksi(array $info): bool
    {
        if ($info['status'] !== self::TERLEWAT) {
            return false;
        }

        return !$info['koreksi'] || $info['koreksi']->status === 'rejected';
    }
}
