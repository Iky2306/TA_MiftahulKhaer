<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master jam pelajaran per lembaga (jam ke-1, ke-2, dst).
 * Dipakai sebagai template saat admin menyusun jadwal mengajar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('jam_pelajaran')) {
            Schema::create('jam_pelajaran', function (Blueprint $table) {
                $table->id();
                $table->enum('lembaga', ['MI', 'MTs', 'MA', 'SMK']);
                $table->unsignedTinyInteger('jam_ke');
                $table->time('jam_mulai');
                $table->time('jam_selesai');
                $table->timestamps();

                $table->unique(['lembaga', 'jam_ke']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('jam_pelajaran');
    }
};
