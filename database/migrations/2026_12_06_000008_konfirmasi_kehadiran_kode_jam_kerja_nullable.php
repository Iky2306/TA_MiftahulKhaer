<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Konfirmasi kehadiran guru kini berbasis jadwal mapel (tanpa jam kerja),
 * sehingga kode_jam_kerja boleh kosong. Petugas piket tetap mengisinya.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE konfirmasi_kehadiran MODIFY kode_jam_kerja VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL');
    }

    public function down(): void
    {
        DB::statement("UPDATE konfirmasi_kehadiran SET kode_jam_kerja = '' WHERE kode_jam_kerja IS NULL");
        DB::statement('ALTER TABLE konfirmasi_kehadiran MODIFY kode_jam_kerja VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL');
    }
};
