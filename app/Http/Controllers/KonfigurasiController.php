<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;

class KonfigurasiController extends Controller
{
    public function lokasikantor()
    {
        $lok_kantor = DB::table('konfigurasi_lokasi')->where('id', 1)->first();
        return view('konfigurasi.lokasikantor', compact('lok_kantor'));
    }

    public function updatelokasikantor(Request $request)
    {
        $lokasi_kantor = $request->lokasi_kantor;
        $radius = $request->radius;

        $update = DB::table('konfigurasi_lokasi')->where('id', 1)->update([
            'lokasi_kantor' => $lokasi_kantor,
            'radius' => $radius
        ]);

        if ($update) {
            return Redirect::back()->with(['success' => 'Data Berhasil Diupdate']);
        } else {
            return Redirect::back()->with(['warning' => 'Data Gagal Diupdate']);
        }
    }

    public function temaDashboard()
    {
        $config = DB::table('konfigurasi_app')->where('key', 'tema_dashboard')->first();
        $tema = $config ? $config->value : 'default';
        return view('konfigurasi.temadashboard', compact('tema'));
    }

    public function waGateway()
    {
        $tokenConfig = DB::table('konfigurasi_app')->where('key', 'wa_gateway_token')->first();
        $wa_token = $tokenConfig ? $tokenConfig->value : '';

        $adminsConfig = DB::table('konfigurasi_app')->where('key', 'wa_gateway_admins')->first();
        $wa_admins_raw = $adminsConfig ? $adminsConfig->value : '';
        $wa_admins = explode(',', $wa_admins_raw);

        $admin1 = isset($wa_admins[0]) ? trim($wa_admins[0]) : '';
        $admin2 = isset($wa_admins[1]) ? trim($wa_admins[1]) : '';
        $admin3 = isset($wa_admins[2]) ? trim($wa_admins[2]) : '';
        $admin4 = isset($wa_admins[3]) ? trim($wa_admins[3]) : '';

        $namesConfig = DB::table('konfigurasi_app')->where('key', 'wa_gateway_admin_names')->first();
        $wa_names_raw = $namesConfig ? $namesConfig->value : '';
        if (strpos($wa_names_raw, '|') !== false) {
            $wa_names = explode('|', $wa_names_raw);
        } else {
            $wa_names = explode(',', $wa_names_raw);
        }

        $name1 = isset($wa_names[0]) ? trim($wa_names[0]) : '';
        $name2 = isset($wa_names[1]) ? trim($wa_names[1]) : '';
        $name3 = isset($wa_names[2]) ? trim($wa_names[2]) : '';
        $name4 = isset($wa_names[3]) ? trim($wa_names[3]) : '';

        return view('konfigurasi.wagateway', compact('wa_token', 'admin1', 'admin2', 'admin3', 'admin4', 'name1', 'name2', 'name3', 'name4'));
    }

    public function updateTemaDashboard(Request $request)
    {
        $tema = $request->tema_dashboard;

        // Only allow valid values
        if (!in_array($tema, ['default', 'ramadan', 'merdeka'])) {
            return Redirect::back()->with(['warning' => 'Tema tidak valid']);
        }

        $exists = DB::table('konfigurasi_app')->where('key', 'tema_dashboard')->exists();

        if ($exists) {
            DB::table('konfigurasi_app')->where('key', 'tema_dashboard')->update([
                'value' => $tema,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('konfigurasi_app')->insert([
                'key' => 'tema_dashboard',
                'value' => $tema,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return Redirect::back()->with(['success' => 'Tema dashboard berhasil diubah']);
    }

    public function updateWaGateway(Request $request)
    {
        $wa_token = $request->wa_gateway_token;
        $admin1 = $request->admin_1;
        $admin2 = $request->admin_2;
        $admin3 = $request->admin_3;
        $admin4 = $request->admin_4;

        $name1 = $request->admin_name_1;
        $name2 = $request->admin_name_2;
        $name3 = $request->admin_name_3;
        $name4 = $request->admin_name_4;

        // Clean and filter empty numbers
        $numbers = [];
        $names = [];

        // We pair them up to maintain matching array indices
        if (!empty($admin1)) {
            $numbers[] = trim($admin1);
            $names[] = !empty($name1) ? trim($name1) : 'Admin Utama';
        }
        if (!empty($admin2)) {
            $numbers[] = trim($admin2);
            $names[] = !empty($name2) ? trim($name2) : 'Admin 2';
        }
        if (!empty($admin3)) {
            $numbers[] = trim($admin3);
            $names[] = !empty($name3) ? trim($name3) : 'Admin 3';
        }
        if (!empty($admin4)) {
            $numbers[] = trim($admin4);
            $names[] = !empty($name4) ? trim($name4) : 'Admin 4';
        }

        $wa_admins = implode(',', $numbers);
        $wa_names = implode('|', $names);

        try {
            // Save Token
            $existsToken = DB::table('konfigurasi_app')->where('key', 'wa_gateway_token')->exists();
            if ($existsToken) {
                DB::table('konfigurasi_app')->where('key', 'wa_gateway_token')->update([
                    'value' => $wa_token,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('konfigurasi_app')->insert([
                    'key' => 'wa_gateway_token',
                    'value' => $wa_token,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Save Admin Numbers
            $existsAdmins = DB::table('konfigurasi_app')->where('key', 'wa_gateway_admins')->exists();
            if ($existsAdmins) {
                DB::table('konfigurasi_app')->where('key', 'wa_gateway_admins')->update([
                    'value' => $wa_admins,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('konfigurasi_app')->insert([
                    'key' => 'wa_gateway_admins',
                    'value' => $wa_admins,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Save Admin Names
            $existsNames = DB::table('konfigurasi_app')->where('key', 'wa_gateway_admin_names')->exists();
            if ($existsNames) {
                DB::table('konfigurasi_app')->where('key', 'wa_gateway_admin_names')->update([
                    'value' => $wa_names,
                    'updated_at' => now(),
                ]);
            } else {
                DB::table('konfigurasi_app')->insert([
                    'key' => 'wa_gateway_admin_names',
                    'value' => $wa_names,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return Redirect::back()->with(['success' => 'Konfigurasi WA Gateway Fonnte berhasil diperbarui']);
        } catch (\Exception $e) {
            return Redirect::back()->with(['warning' => 'Gagal memperbarui konfigurasi WA Gateway: ' . $e->getMessage()]);
        }
    }

    public function leaderboard()
    {
        $startConfig  = DB::table('konfigurasi_app')->where('key', 'leaderboard_start_date')->first();
        $endConfig    = DB::table('konfigurasi_app')->where('key', 'leaderboard_end_date')->first();
        $statusConfig = DB::table('konfigurasi_app')->where('key', 'leaderboard_status')->first();
        $msgConfig    = DB::table('konfigurasi_app')->where('key', 'leaderboard_message')->first();

        $tgl_mulai   = $startConfig ? $startConfig->value : '2026-08-03';
        $tgl_selesai = $endConfig ? $endConfig->value : '2027-08-02';
        $status      = $statusConfig ? $statusConfig->value : 'active';
        $pesan       = $msgConfig ? $msgConfig->value : 'Tanggal mulai perhitungan skor poin belum dimulai atau telah berakhir.';

        return view('konfigurasi.leaderboard', compact('tgl_mulai', 'tgl_selesai', 'status', 'pesan'));
    }

    public function updateLeaderboard(Request $request)
    {
        $tgl_mulai   = $request->tgl_mulai;
        $tgl_selesai = $request->tgl_selesai;
        $status      = $request->status;
        $pesan       = $request->pesan;

        try {
            $configs = [
                'leaderboard_start_date' => $tgl_mulai,
                'leaderboard_end_date'   => $tgl_selesai,
                'leaderboard_status'     => $status,
                'leaderboard_message'    => $pesan,
            ];

            foreach ($configs as $key => $val) {
                $exists = DB::table('konfigurasi_app')->where('key', $key)->exists();
                if ($exists) {
                    DB::table('konfigurasi_app')->where('key', $key)->update([
                        'value'      => $val,
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('konfigurasi_app')->insert([
                        'key'        => $key,
                        'value'      => $val,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            return Redirect::back()->with(['success' => 'Konfigurasi Poin & Leaderboard berhasil diperbarui']);
        } catch (\Exception $e) {
            return Redirect::back()->with(['warning' => 'Gagal memperbarui konfigurasi: ' . $e->getMessage()]);
        }
    }
}
