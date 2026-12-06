<?php

namespace App\Console\Commands;

use App\Services\AbsensiMapelService;
use Illuminate\Console\Command;

/**
 * Catat Alpa otomatis untuk jadwal mapel yang sudah selesai tanpa absen.
 * Default memproses hari ini dan kemarin (agar tetap tercatat bila jadwal sebelumnya terlewat).
 */
class TandaiAlpaMapel extends Command
{
    protected $signature = 'absen:tandai-alpa
                            {--tanggal= : Tanggal yang diproses (Y-m-d), default hari ini}
                            {--hari=2 : Jumlah hari ke belakang yang diproses, termasuk tanggal tsb}';

    protected $description = 'Catat status Alpa (A) untuk jadwal mapel yang sudah selesai tetapi tidak diabsen';

    public function handle(AbsensiMapelService $absensi)
    {
        $tanggal = $this->option('tanggal') ?: date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !strtotime($tanggal)) {
            $this->error('Format tanggal harus Y-m-d.');
            return 1;
        }
        $hari = max(1, (int) $this->option('hari'));

        $total = 0;
        for ($i = $hari - 1; $i >= 0; $i--) {
            $tgl = date('Y-m-d', strtotime("$tanggal -$i day"));
            $jumlah = $absensi->tandaiAlpa($tgl);
            $total += $jumlah;
            $this->info("$tgl: $jumlah mapel dicatat Alpa.");
        }

        if ($total) {
            \Illuminate\Support\Facades\Log::info('Alpa otomatis dicatat', ['sampai' => $tanggal, 'hari' => $hari, 'jumlah' => $total]);
        }

        return 0;
    }
}
