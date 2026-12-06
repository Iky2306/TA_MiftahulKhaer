<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class JadwalMengajar extends Model
{
    use HasFactory;

    protected $table = 'jadwal_mengajar';
    protected $guarded = [];

    protected $casts = [
        'aktif' => 'boolean',
    ];

    public function guru()
    {
        return $this->belongsTo(Karyawan::class, 'nik', 'nik');
    }

    public function kelas()
    {
        return $this->belongsTo(MasterKelas::class, 'kode_kelas', 'kode_kelas');
    }

    public function mapel()
    {
        return $this->belongsTo(MasterMapelKelas::class, 'mapel_kelas_id');
    }

    public function presensi()
    {
        return $this->hasMany(PresensiMapel::class, 'jadwal_id');
    }
}
