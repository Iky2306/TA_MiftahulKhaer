<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Jam pelajaran dibedakan per lokasi sekolah (cabang).
 * 2. "Buka absen" diganti "koreksi absen mapel": guru yang lupa absen mengajukan koreksi,
 *    admin menyetujui dan absen mapel langsung terisi.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ── 1. Jam pelajaran per cabang ─────────────────────────────────────
        if (!Schema::hasColumn('jam_pelajaran', 'kode_cabang')) {
            Schema::table('jam_pelajaran', function (Blueprint $table) {
                // Charset disamakan dengan tabel cabang (latin1)
                $table->char('kode_cabang', 3)->charset('latin1')->collation('latin1_swedish_ci')->nullable()->after('id');
            });

            // Data lama dimasukkan ke cabang Pusat (atau cabang pertama bila PST tidak ada)
            $default = DB::table('cabang')->where('kode_cabang', 'PST')->value('kode_cabang')
                ?? DB::table('cabang')->orderBy('kode_cabang')->value('kode_cabang');
            if ($default) {
                DB::table('jam_pelajaran')->whereNull('kode_cabang')->update(['kode_cabang' => $default]);
            }

            Schema::table('jam_pelajaran', function (Blueprint $table) {
                $table->dropUnique(['lembaga', 'jam_ke']);
                $table->unique(['kode_cabang', 'lembaga', 'jam_ke']);
            });
        }

        // ── 2. Koreksi absen mapel (menggantikan buka_absen yang belum pernah dipakai) ──
        Schema::dropIfExists('buka_absen');

        if (Schema::hasColumn('presensi_mapel', 'buka_absen_id')) {
            DB::statement('ALTER TABLE presensi_mapel CHANGE buka_absen_id koreksi_id BIGINT UNSIGNED NULL');
        }

        if (!Schema::hasTable('koreksi_absen_mapel')) {
            Schema::create('koreksi_absen_mapel', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('jadwal_id');
                $table->char('nik', 18)->charset('latin1')->collation('latin1_swedish_ci');
                $table->date('tanggal');
                $table->text('alasan');
                $table->string('bukti')->nullable();
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->string('diproses_oleh', 100)->nullable();
                $table->timestamp('diproses_at')->nullable();
                $table->text('catatan_admin')->nullable();
                $table->timestamps();

                $table->index(['jadwal_id', 'tanggal']);
                $table->index(['status', 'tanggal']);
                $table->index('nik');

                $table->foreign('jadwal_id')
                      ->references('id')->on('jadwal_mengajar')
                      ->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('koreksi_absen_mapel');

        if (Schema::hasColumn('presensi_mapel', 'koreksi_id')) {
            DB::statement('ALTER TABLE presensi_mapel CHANGE koreksi_id buka_absen_id BIGINT UNSIGNED NULL');
        }

        if (!Schema::hasTable('buka_absen')) {
            Schema::create('buka_absen', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('jadwal_id');
                $table->char('nik', 18)->charset('latin1')->collation('latin1_swedish_ci');
                $table->date('tanggal');
                $table->text('alasan')->nullable();
                $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
                $table->dateTime('batas_waktu')->nullable();
                $table->string('diproses_oleh', 100)->nullable();
                $table->enum('diproses_role', ['admin', 'piket'])->nullable();
                $table->timestamp('diproses_at')->nullable();
                $table->text('catatan')->nullable();
                $table->timestamps();
                $table->index(['jadwal_id', 'tanggal']);
                $table->index(['status', 'tanggal']);
                $table->foreign('jadwal_id')->references('id')->on('jadwal_mengajar')->onDelete('cascade');
            });
        }

        if (Schema::hasColumn('jam_pelajaran', 'kode_cabang')) {
            Schema::table('jam_pelajaran', function (Blueprint $table) {
                $table->dropUnique(['kode_cabang', 'lembaga', 'jam_ke']);
                $table->unique(['lembaga', 'jam_ke']);
                $table->dropColumn('kode_cabang');
            });
        }
    }
};
