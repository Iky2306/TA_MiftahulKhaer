<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengajuan koreksi absen mapel: guru mengajar tetapi lupa absen.
 * Disetujui admin => presensi_mapel terisi status K (sumber: koreksi).
 */
class KoreksiAbsenMapel extends Model
{
    use HasFactory;

    protected $table = 'koreksi_absen_mapel';
    protected $guarded = [];

    protected $casts = [
        'diproses_at' => 'datetime',
    ];

    public function jadwal()
    {
        return $this->belongsTo(JadwalMengajar::class, 'jadwal_id');
    }

    public function guru()
    {
        return $this->belongsTo(Karyawan::class, 'nik', 'nik');
    }
}
