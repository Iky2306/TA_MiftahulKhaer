<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WA pengingat piket kini per jadwal mapel: satu guru bisa di-WA untuk beberapa mapel di hari yang sama.
 * Unique lama (nik_guru, tanggal) diganti index biasa (jadwal_id, tanggal).
 * Pembatasan "satu WA terkirim per jadwal per hari" dijaga di aplikasi (PiketController).
 */
return new class extends Migration
{
    private function punyaIndex(string $nama): bool
    {
        return collect(DB::select('SHOW INDEX FROM piket_wa_log'))->contains('Key_name', $nama);
    }

    public function up(): void
    {
        // Index pengganti dibuat lebih dulu: foreign key nik_guru memakai index unique lama
        Schema::table('piket_wa_log', function (Blueprint $table) {
            if (!$this->punyaIndex('idx_piket_wa_guru_tanggal')) {
                $table->index(['nik_guru', 'tanggal'], 'idx_piket_wa_guru_tanggal');
            }
            if (!$this->punyaIndex('idx_piket_wa_jadwal_tanggal')) {
                $table->index(['jadwal_id', 'tanggal'], 'idx_piket_wa_jadwal_tanggal');
            }
        });
        if ($this->punyaIndex('uk_piket_wa_guru_tanggal')) {
            Schema::table('piket_wa_log', function (Blueprint $table) {
                $table->dropUnique('uk_piket_wa_guru_tanggal');
            });
        }
    }

    public function down(): void
    {
        // Unique lama hanya dipasang kembali bila datanya masih memenuhi (1 baris per guru per hari)
        $dobel = DB::table('piket_wa_log')->select('nik_guru', 'tanggal')->groupBy('nik_guru', 'tanggal')
            ->havingRaw('COUNT(*) > 1')->exists();
        if (!$dobel && !$this->punyaIndex('uk_piket_wa_guru_tanggal')) {
            Schema::table('piket_wa_log', function (Blueprint $table) {
                $table->unique(['nik_guru', 'tanggal'], 'uk_piket_wa_guru_tanggal');
            });
        }

        Schema::table('piket_wa_log', function (Blueprint $table) {
            if ($this->punyaIndex('idx_piket_wa_jadwal_tanggal')) {
                $table->dropIndex('idx_piket_wa_jadwal_tanggal');
            }
            // Index nik_guru dibiarkan bila unique lama tidak bisa dipasang (masih dipakai foreign key)
            if ($this->punyaIndex('uk_piket_wa_guru_tanggal') && $this->punyaIndex('idx_piket_wa_guru_tanggal')) {
                $table->dropIndex('idx_piket_wa_guru_tanggal');
            }
        });
    }
};
