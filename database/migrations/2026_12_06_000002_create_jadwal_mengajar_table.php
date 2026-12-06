<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jadwal mengajar mingguan: guru + kelas + mapel + hari + jam.
 * jam_mulai / jam_selesai disimpan langsung (default diambil dari jam_pelajaran,
 * tapi bisa disesuaikan, mis. hari Jumat yang lebih pendek).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('jadwal_mengajar')) {
            Schema::create('jadwal_mengajar', function (Blueprint $table) {
                $table->id();
                // Charset disamakan dengan tabel karyawan (latin1) agar join tetap memakai index
                $table->char('nik', 18)->charset('latin1')->collation('latin1_swedish_ci');
                $table->string('kode_kelas', 50);
                $table->unsignedBigInteger('mapel_kelas_id');
                $table->enum('hari', ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu']);
                $table->unsignedTinyInteger('jam_ke_mulai')->nullable();
                $table->unsignedTinyInteger('jam_ke_selesai')->nullable();
                $table->time('jam_mulai');
                $table->time('jam_selesai');
                $table->boolean('aktif')->default(true);
                $table->timestamps();

                $table->index(['nik', 'hari']);
                $table->index(['kode_kelas', 'hari']);

                $table->foreign('kode_kelas')
                      ->references('kode_kelas')->on('master_kelas')
                      ->onUpdate('cascade')->onDelete('cascade');
                $table->foreign('mapel_kelas_id')
                      ->references('id')->on('master_mapel_kelas')
                      ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jadwal_mengajar');
    }
};
