<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PresensiMapel extends Model
{
    use HasFactory;

    protected $table = 'presensi_mapel';
    protected $guarded = [];

    /**
     * Status: H = Hadir (absen Face ID), K = Koreksi/konfirmasi disetujui admin,
     *         A = Alpa, I = Izin, S = Sakit, C = Cuti
     * Status yang dihitung sebagai hadir (untuk payroll & rekap).
     */
    public const STATUS_HADIR = ['H', 'K'];

    public function jadwal()
    {
        return $this->belongsTo(JadwalMengajar::class, 'jadwal_id');
    }

    public function guru()
    {
        return $this->belongsTo(Karyawan::class, 'nik', 'nik');
    }
}
