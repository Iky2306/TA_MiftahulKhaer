<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Role Kepala Sekolah (kepsek) untuk panel admin (guard: user).
 * Akses: dashboard, monitoring absensi (lihat), monitoring pengajuan (setujui/tolak),
 * live monitor kelas, laporan, dan pengumuman. Lihat routes/web.php & sidebar admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!DB::table('roles')->where('name', 'kepsek')->exists()) {
            DB::table('roles')->insert([
                'name'       => 'kepsek',
                'guard_name' => 'user',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $role = DB::table('roles')->where('name', 'kepsek')->first();
        if ($role) {
            DB::table('model_has_roles')->where('role_id', $role->id)->delete();
            DB::table('roles')->where('id', $role->id)->delete();
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
