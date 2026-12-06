<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use App\Services\AbsensiMapelService;

class SendDailyRecap extends Command
{
    protected $signature = 'send:daily-recap';
    protected $description = 'Send daily attendance summary recap via WhatsApp to Admin 4';

    /**
     * Konversi nama hari dari format 'D' ke nama Indonesia
     */
    private function getNamaHari(string $dayCode): string
    {
        $map = [
            'Sun' => 'Minggu',
            'Mon' => 'Senin',
            'Tue' => 'Selasa',
            'Wed' => 'Rabu',
            'Thu' => 'Kamis',
            'Fri' => 'Jumat',
            'Sat' => 'Sabtu',
        ];
        return $map[$dayCode] ?? $dayCode;
    }

    public function handle()
    {
        $today = date('Y-m-d');

        // A. Cek hari libur sekolah
        $isHoliday = DB::table('harilibur')
            ->where('tanggal_libur', '<=', $today)
            ->where('tanggal_libur_akhir', '>=', $today)
            ->exists();

        if ($isHoliday) {
            $this->info('Hari Libur Sekolah: Pengiriman rekap harian dibatalkan (Libur KBM).');
            return 0;
        }

        // B. Rekap absen mapel hari ini (hanya guru yang punya jadwal mengajar hari ini)
        $rekap = app(AbsensiMapelService::class)->rekapHarian($today)
            ->filter(fn ($r) => $r->status_hari !== AbsensiMapelService::HARI_LIBUR)
            ->values();

        $totalGuru = $rekap->count();

        if ($totalGuru == 0) {
            $this->info('Tidak ada guru yang memiliki jadwal mengajar hari ini: Pengiriman rekap dibatalkan.');
            return 0;
        }

        // 1. Jumlah hadir (minimal 1 mapel diabsen)
        $guruHadir = $rekap->where('status_hari', AbsensiMapelService::HARI_HADIR);
        $hadir = $guruHadir->count();

        // C. Batalkan jika tidak ada satu pun yang hadir (libur mendadak)
        if ($hadir == 0) {
            $this->info('Tidak ada guru yang absen mapel hari ini: Pengiriman rekap harian dibatalkan (Tidak ada KBM).');
            return 0;
        }

        $totalMapel = $rekap->sum('jumlah_jadwal');
        $mapelDiabsen = $rekap->sum('jumlah_hadir');

        // 2-5. Izin / Sakit / Cuti (pengajuan disetujui)
        $guruIzin = $rekap->where('status_hari', AbsensiMapelService::HARI_IZIN);
        $sakit = $guruIzin->filter(fn ($r) => $r->izin->status == 's')->count();
        $izin  = $guruIzin->filter(fn ($r) => $r->izin->status == 'i')->count();
        $cuti  = $guruIzin->filter(fn ($r) => $r->izin->status == 'c')->count();

        // 6. Alpa: punya jadwal tapi tidak ada satu pun mapel diabsen dan tidak izin
        $guruAlpa = $rekap->whereIn('status_hari', [AbsensiMapelService::HARI_ALPA, AbsensiMapelService::HARI_BELUM]);
        $alpa = $guruAlpa->count();

        // 7. Persentase kehadiran
        $persentase = $totalGuru > 0 ? round(($hadir / $totalGuru) * 100) : 0;

        // 8. Daftar Guru Izin/Sakit/Cuti
        $leaveLines = "";
        if ($guruIzin->count() > 0) {
            foreach ($guruIzin as $l) {
                $type = $l->izin->status == 's' ? 'Sakit' : ($l->izin->status == 'i' ? 'Izin' : 'Cuti');
                $leaveLines .= "- " . $l->guru->nama_lengkap . " (" . $type . ")\n";
            }
        } else {
            $leaveLines = "- Tidak ada\n";
        }

        // 9. Daftar Guru Alpa
        $alphaLines = "";
        if ($alpa > 0) {
            foreach ($guruAlpa as $a) {
                $alphaLines .= "- " . $a->guru->nama_lengkap . " (0/" . $a->jumlah_jadwal . " mapel)\n";
            }
        } else {
            $alphaLines = "- Tidak ada\n";
        }

        // 10. Ambil nomor HP Admin 4 (fallback ke Admin 1)
        $adminConfig = DB::table('konfigurasi_app')->where('key', 'wa_gateway_admins')->first();
        $targetNumber = null;
        if ($adminConfig) {
            $admins = explode(',', $adminConfig->value);
            if (isset($admins[3]) && !empty(trim($admins[3]))) {
                $targetNumber = trim($admins[3]);
            } elseif (isset($admins[0]) && !empty(trim($admins[0]))) {
                $targetNumber = trim($admins[0]);
            }
        }

        if (empty($targetNumber)) {
            $this->error('Nomor HP Admin tidak ditemukan pada konfigurasi wa_gateway_admins.');
            return 1;
        }

        // 11. Susun nama hari Indonesia
        $hariIndo = $this->getNamaHari(date('D'));

        // 12. Susun pesan WhatsApp
        $message = "*LAPORAN REKAPITULASI HARIAN PRESENSI GURU*\n"
            . "Hari/Tanggal: " . $hariIndo . ", " . date('d-m-Y') . "\n"
            . "Waktu Laporan: 17:00 WIB\n"
            . "--------------------------------------\n\n"
            . "*RINGKASAN KEHADIRAN*\n"
            . "- Guru Bertugas Hari Ini: " . $totalGuru . " Orang\n"
            . "- Hadir: " . $hadir . " Orang (min. 1 mapel diabsen)\n"
            . "- Mapel Diabsen: " . $mapelDiabsen . " dari " . $totalMapel . " Mapel\n"
            . "- Tidak Hadir: " . ($totalGuru - $hadir) . " Orang\n\n"
            . "*RINCIAN TIDAK HADIR*\n"
            . "- Sakit: " . $sakit . " Orang\n"
            . "- Izin: " . $izin . " Orang\n"
            . "- Cuti: " . $cuti . " Orang\n"
            . "- Tanpa Keterangan (Alpa): " . $alpa . " Orang\n\n"
            . "*DAFTAR GURU IZIN/SAKIT/CUTI*\n"
            . $leaveLines . "\n"
            . "*DAFTAR GURU ALPA*\n"
            . $alphaLines . "\n"
            . "*Persentase Kehadiran Hari Ini: " . $persentase . "%*\n\n"
            . "Laporan ini dibuat otomatis oleh sistem absensi SiGuru.";

        // 13. Kirim via sendWaNotification
        try {
            sendWaNotification($targetNumber, $message);
            $this->info('Rekap harian presensi berhasil dikirim ke Admin: ' . $targetNumber);
            return 0;
        } catch (\Exception $e) {
            $this->error('Gagal mengirim WA rekap harian: ' . $e->getMessage());
            return 1;
        }
    }
}