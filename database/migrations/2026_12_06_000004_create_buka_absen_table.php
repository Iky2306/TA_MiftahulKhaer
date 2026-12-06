<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pembukaan ulang absen mapel untuk satu tanggal tertentu
 * (guru terlambat lewat batas toleransi). Disetujui oleh admin atau petugas piket.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('buka_absen')) {
            Schema::create('buka_absen', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('jadwal_id');
                $table->char('nik', 18)->charset('latin1')->collation('latin1_swedish_ci');
                $table->date('tanggal');
                $table->text('alasan')->nullable();
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                // Batas akhir guru boleh absen setelah dibuka
                $table->dateTime('batas_waktu')->nullable();
                $table->string('diproses_oleh', 100)->nullable();
                $table->enum('diproses_role', ['admin', 'piket'])->nullable();
                $table->timestamp('diproses_at')->nullable();
                $table->text('catatan')->nullable();
                $table->timestamps();

                $table->index(['jadwal_id', 'tanggal']);
                $table->index(['status', 'tanggal']);

                $table->foreign('jadwal_id')
                      ->references('id')->on('jadwal_mengajar')
                      ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('buka_absen');
    }
};
