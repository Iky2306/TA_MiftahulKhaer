<?php

namespace App\Services;

use App\Models\Karyawan;
use App\Models\PresensiMapel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Petugas Piket (departemen PPT):
 * - jam kerja untuk absen masuk/pulang,
 * - data monitoring absen mapel guru per hari (per jam pelajaran) di cabangnya.
 */
class PiketService
{
    // Status baris monitoring (satu jadwal mapel)
    public const HADIR       = 'hadir';        // sudah absen (H / K)
    public const BERLANGSUNG = 'berlangsung';  // jam mapel sedang berjalan, belum absen
    public const TERLEWAT    = 'terlewat';     // jam mapel selesai tanpa absen (termasuk Alpa)
    public const BELUM_MULAI = 'belum_mulai';
    public const IZIN        = 'izin';         // izin / sakit / cuti disetujui
    public const LIBUR       = 'libur';

    public function __construct(private AbsensiMapelService $absensi)
    {
    }

    /**
     * Jam kerja karyawan pada tanggal tertentu.
     * Prioritas: per tanggal → per hari (personal) → departemen/cabang.
     */
    public function jamKerja(string $nik, ?string $kode_dept, ?string $kode_cabang, string $tanggal): ?object
    {
        $namahari = gethari(date('D', strtotime($tanggal)));

        $jamkerja = DB::table('konfigurasi_jamkerja_by_date')
            ->join('jam_kerja', 'konfigurasi_jamkerja_by_date.kode_jam_kerja', '=', 'jam_kerja.kode_jam_kerja')
            ->where('nik', $nik)
            ->where('tanggal', $tanggal)
            ->first();

        if ($jamkerja == null) {
            $jamkerja = DB::table('konfigurasi_jamkerja')
                ->join('jam_kerja', 'konfigurasi_jamkerja.kode_jam_kerja', '=', 'jam_kerja.kode_jam_kerja')
                ->where('nik', $nik)->where('hari', $namahari)->first();
        }

        if ($jamkerja == null) {
            $jamkerja = DB::table('konfigurasi_jk_dept_detail')
                ->join('konfigurasi_jk_dept', 'konfigurasi_jk_dept_detail.kode_jk_dept', '=', 'konfigurasi_jk_dept.kode_jk_dept')
                ->join('jam_kerja', 'konfigurasi_jk_dept_detail.kode_jam_kerja', '=', 'jam_kerja.kode_jam_kerja')
                ->where('kode_dept', $kode_dept)
                ->where('kode_cabang', $kode_cabang)
                ->where('hari', $namahari)->first();
        }

        return $jamkerja;
    }

    /** Petugas piket bertugas pada tanggal ini: punya jam kerja dan bukan hari liburnya. */
    public function bertugas(Karyawan $piket, string $tanggal): bool
    {
        return $this->jamKerja($piket->nik, $piket->kode_dept, $piket->kode_cabang, $tanggal) !== null
            && cekHariLiburPegawai($piket->nik, $tanggal) === null;
    }

    /**
     * Semua jadwal mapel di cabang pada tanggal ini, dikelompokkan per jam pelajaran.
     * Tiap baris: jadwal, guru, kelas, mapel, status monitoring, jam absen, info WA.
     */
    public function monitoring(string $kode_cabang, string $tanggal): array
    {
        $rekap = $this->absensi->rekapHarian($tanggal, ['kode_cabang' => $kode_cabang]);

        $waLog = DB::table('piket_wa_log')
            ->where('tanggal', $tanggal)
            ->whereNotNull('jadwal_id')
            ->where('status', 'success')
            ->orderBy('id')
            ->get()
            ->keyBy('jadwal_id'); // log terakhir per jadwal

        $baris = collect();
        foreach ($rekap as $r) {
            foreach ($r->jadwal as $j) {
                $info = $j->info;
                $status = match ($info['status']) {
                    AbsensiMapelService::SUDAH_ABSEN    => in_array($info['presensi']->status, PresensiMapel::STATUS_HADIR) ? self::HADIR : self::IZIN,
                    AbsensiMapelService::BISA_ABSEN     => self::BERLANGSUNG,
                    AbsensiMapelService::BELUM_WAKTUNYA => self::BELUM_MULAI,
                    AbsensiMapelService::TERLEWAT       => self::TERLEWAT,
                    AbsensiMapelService::IZIN           => self::IZIN,
                    default                             => self::LIBUR,
                };

                $presensi = $info['presensi'] ?? null;
                $wa = $waLog->get($j->id);

                $baris->push((object) [
                    'jadwal_id'   => $j->id,
                    'nik'         => $j->nik,
                    'nama_guru'   => $j->guru->nama_lengkap ?? $j->nik,
                    'foto'        => $j->guru->foto ?? null,
                    'no_hp'       => $j->guru->no_hp ?? null,
                    'mapel'       => $j->mapel->nama_mapel ?? '-',
                    'kelas'       => $j->kelas->nama_kelas ?? $j->kode_kelas,
                    'jam_ke'      => $j->jam_ke_mulai
                        ? $j->jam_ke_mulai . ($j->jam_ke_selesai && $j->jam_ke_selesai != $j->jam_ke_mulai ? '-' . $j->jam_ke_selesai : '')
                        : null,
                    'jam_mulai'   => substr($j->jam_mulai, 0, 5),
                    'jam_selesai' => substr($j->jam_selesai, 0, 5),
                    'status'      => $status,
                    'jam_absen'   => $presensi && $presensi->jam_absen ? substr($presensi->jam_absen, 0, 5) : null,
                    'keterangan'  => $info['keterangan'] ?? ($presensi && !in_array($presensi->status, PresensiMapel::STATUS_HADIR) ? $presensi->keterangan : null),
                    'jenis_izin'  => $info['jenis'] ?? ($presensi->status ?? null),
                    'koreksi'     => ($info['koreksi'] ?? null)?->status,
                    'wa_dikirim'  => $wa ? date('H:i', strtotime($wa->created_at)) : null,
                    'boleh_wa'    => in_array($status, [self::BERLANGSUNG, self::TERLEWAT]) && !$wa,
                ]);
            }
        }

        $baris = $baris->sortBy([['jam_mulai', 'asc'], ['nama_guru', 'asc']])->values();

        $ringkasan = [
            'total'       => $baris->count(),
            'hadir'       => $baris->where('status', self::HADIR)->count(),
            'berlangsung' => $baris->where('status', self::BERLANGSUNG)->count(),
            'terlewat'    => $baris->where('status', self::TERLEWAT)->count(),
            'belum_mulai' => $baris->where('status', self::BELUM_MULAI)->count(),
            'izin'        => $baris->whereIn('status', [self::IZIN, self::LIBUR])->count(),
        ];

        return [
            'kelompok'  => $baris->groupBy(fn ($b) => $b->jam_mulai . '|' . $b->jam_selesai . '|' . $b->jam_ke),
            'baris'     => $baris,
            'ringkasan' => $ringkasan,
        ];
    }
}
