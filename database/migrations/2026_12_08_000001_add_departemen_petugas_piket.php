<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Departemen "Petugas Piket" (PPT). Karyawan di departemen ini memakai absen masuk/pulang
 * (jam kerja) dan membuka halaman monitoring piket, bukan absen per mapel.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('departemen')->insertOrIgnore([
            'kode_dept' => 'PPT',
            'nama_dept' => 'Petugas Piket',
        ]);
    }

    public function down(): void
    {
        // Hanya dihapus bila tidak ada karyawan yang masih memakainya
        if (!DB::table('karyawan')->where('kode_dept', 'PPT')->exists()) {
            DB::table('departemen')->where('kode_dept', 'PPT')->delete();
        }
    }
};
