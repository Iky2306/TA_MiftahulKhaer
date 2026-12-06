<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daftar jadwal mapel yang dicentang guru pada satu pengajuan konfirmasi kehadiran.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('konfirmasi_kehadiran_detail')) {
            Schema::create('konfirmasi_kehadiran_detail', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('konfirmasi_id');
                $table->unsignedBigInteger('jadwal_id');
                $table->timestamps();

                $table->unique(['konfirmasi_id', 'jadwal_id']);

                $table->foreign('konfirmasi_id')
                      ->references('id')->on('konfirmasi_kehadiran')
                      ->onDelete('cascade');
                $table->foreign('jadwal_id')
                      ->references('id')->on('jadwal_mengajar')
                      ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('konfirmasi_kehadiran_detail');
    }
};
