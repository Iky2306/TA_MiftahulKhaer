<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Absensi guru per jadwal mapel.
 * status: H = Hadir, T = Terlambat (via buka absen), K = Konfirmasi kehadiran,
 *         A = Alpa, I = Izin, S = Sakit, C = Cuti
 * sumber: faceid | buka_absen | konfirmasi | sistem
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('presensi_mapel')) {
            Schema::create('presensi_mapel', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('jadwal_id');
                $table->char('nik', 18)->charset('latin1')->collation('latin1_swedish_ci');
                $table->date('tanggal');
                $table->time('jam_absen')->nullable();
                $table->char('status', 1);
                $table->string('sumber', 20)->default('faceid');
                $table->string('foto')->nullable();
                $table->text('lokasi')->nullable();
                $table->unsignedBigInteger('buka_absen_id')->nullable();
                $table->unsignedInteger('konfirmasi_id')->nullable();
                $table->text('keterangan')->nullable();
                $table->timestamps();

                // Satu jadwal hanya boleh diabsen sekali per tanggal
                $table->unique(['jadwal_id', 'tanggal']);
                $table->index(['nik', 'tanggal']);

                // Restrict: jadwal yang sudah punya riwayat absen tidak boleh dihapus (nonaktifkan saja)
                $table->foreign('jadwal_id')
                      ->references('id')->on('jadwal_mengajar')
                      ->onDelete('restrict');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('presensi_mapel');
    }
};
