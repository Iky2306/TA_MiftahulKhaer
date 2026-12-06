<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom jadwal_id (nullable) untuk menghubungkan jurnal & log WA piket ke jadwal mapel.
 * Data lama tetap valid karena kolom boleh NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('jurnal_mengajar', 'jadwal_id')) {
            Schema::table('jurnal_mengajar', function (Blueprint $table) {
                $table->unsignedBigInteger('jadwal_id')->nullable()->after('nik');
                $table->index('jadwal_id');
            });
        }

        if (!Schema::hasColumn('piket_wa_log', 'jadwal_id')) {
            Schema::table('piket_wa_log', function (Blueprint $table) {
                $table->unsignedBigInteger('jadwal_id')->nullable()->after('nik_guru');
                $table->index('jadwal_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('jurnal_mengajar', 'jadwal_id')) {
            Schema::table('jurnal_mengajar', function (Blueprint $table) {
                $table->dropIndex(['jadwal_id']);
                $table->dropColumn('jadwal_id');
            });
        }

        if (Schema::hasColumn('piket_wa_log', 'jadwal_id')) {
            Schema::table('piket_wa_log', function (Blueprint $table) {
                $table->dropIndex(['jadwal_id']);
                $table->dropColumn('jadwal_id');
            });
        }
    }
};
