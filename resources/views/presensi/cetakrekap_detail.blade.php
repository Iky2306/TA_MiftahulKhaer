<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <title>A4</title>
    <style>
        #title {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 18px;
            font-weight: bold;
        }

        .tabeldatakaryawan {
            margin-top: 40px;
        }

        .tabeldatakaryawan tr td {
            padding: 5px;
        }

        .tabelpresensi {
            width: 100%;
            margin-top: 20px;
            border-collapse: collapse;
        }

        .tabelpresensi tr th {
            border: 1px solid #131212;
            padding: 8px;
            background-color: #dbdbdb;
            font-size: 10px
        }

        .tabelpresensi tr td {
            border: 1px solid #131212;
            padding: 5px;
            font-size: 12px;
        }

        .foto {
            width: 40px;
            height: 30px;

        }
    </style>
</head>

<!-- Set "A5", "A4" or "A3" for class name -->
<!-- Set also "landscape" if you need -->

<body class="A4 landscape">

    <!-- Each sheet element should have the class "sheet" -->
    <!-- "padding-**mm" is optional: you can set 10, 15, 20 or 25 -->
    <section class="sheet padding-10mm">

        <table style="width: 100%">
            <tr>
            <td style="width: 30px">
                    <img src="{{ asset('assets/img/website.png') }}" width="80" height="80" alt="">
                </td>
                <td>
                <span id="title">
                LAPORAN ABSENSI GURU<br>
                PERIODE {{ strtoupper($namabulan[$bulan]) }} {{ $tahun }}<br>
                PONPES MIFTAHUL KHAER<br>
            </span>
            <span><i>Jl. Diklat Pemda, RT. 02 / RW. 15, Babakan, Sukabakti, Curug, Suka Bakti, Kec. Curug, Kabupaten Tangerang, Banten 15810</i></span>
                </td>
            </tr>
        </table>
        <table class="tabelpresensi">
            <tr>
                <th rowspan="2">Username</th>
                <th rowspan="2">Nama pegawai</th>
                <th colspan="{{ $jmlhari }}">Bulan {{ $namabulan[$bulan] }} {{ $tahun }}</th>
                <th rowspan="2">H</th>
                <th rowspan="2">I</th>
                <th rowspan="2">S</th>
                <th rowspan="2">C</th>
                <th rowspan="2">A</th>
            </tr>
            <tr>
                @foreach ($rangetanggal as $d)
                    @if ($d != null)
                        <th>{{ date('d', strtotime($d)) }}</th>
                    @endif
                @endforeach

            </tr>
            @foreach ($rekap as $r)
                <tr>
                    <td>{{ $r->nik }}</td>
                    <td>{{ $r->nama_lengkap }}</td>

                    <?php
                    $jml_hadir = 0;
                    $jml_izin = 0;
                    $jml_sakit = 0;
                    $jml_cuti = 0;
                    $jml_alpa = 0;
                    $color = "";
                    for($i=1; $i<=$jmlhari; $i++){
                        $tgl = "tgl_".$i;
                        $tgl_presensi = $rangetanggal[$i-1];
                        $search_items = [
                            'nik' => $r->nik,
                            'tanggal_libur' => $tgl_presensi
                        ];
                        $ceklibur = cekkaryawanlibur($datalibur, $search_items);

                        $datapresensi = explode("|",$r->$tgl);
                        if($r->$tgl != NULL){
                            $status = $datapresensi[2];
                            $jam_in = $datapresensi[0] != "NA" ? date("H:i",strtotime($datapresensi[0])) : 'Belum Absen';
                            $jam_out = $datapresensi[1] != "NA" ? date("H:i",strtotime($datapresensi[1])) : 'Belum Absen';
                            $jam_masuk = $datapresensi[4] != "NA" ? date("H:i",strtotime($datapresensi[4])) : '';
                            $jam_pulang = $datapresensi[5] != "NA" ? date("H:i",strtotime($datapresensi[5])) : '';
                            $nama_jam_kerja = $datapresensi[3] != "NA" ? $datapresensi[3] : '';
                            $total_jam = $datapresensi[8] != "NA" ? $datapresensi[8] : 0;
                            $jam_awal_istirahat = $datapresensi[10];
                            $jam_akhir_istirahat = $datapresensi[11];
                            $jam_berakhir = $jam_out > $jam_pulang ? $jam_pulang  : $jam_out;

                            $terlambat = "00:00";
                            $terlambat_desimal = 0;
                            $jam_mulai = $jam_masuk;

                            if($jam_in != "NA" && $jam_out != "NA"){
                                $total_jam_kerja = hitungjamkerja($tgl_presensi,$jam_mulai,$jam_berakhir,$total_jam,$jam_awal_istirahat, $jam_akhir_istirahat,$terlambat);
                            }else{
                                $total_jam_kerja = 0;
                            }

                            $denda = 0;
                        }else{
                            $status = "";
                            $jam_in = "";
                            $jam_out = "";
                            $jam_masuk = "";
                            $jam_pulang = "";
                            $nama_jam_kerja = "";
                            $total_jam_kerja = 0;
                            $terlambat = 0;
                        }

                        // Guru: status dari absen per mapel
                        $mapelHari = $rekapMapel[$r->nik][date('Y-m-d', strtotime($tgl_presensi))] ?? null;
                        if ($mapelHari) {
                            $status = in_array($mapelHari['status'], ['h', 'i', 's', 'c']) ? $mapelHari['status'] : '';
                        }
                        //Denda
                        //Jika Terlambat < 5 Menit Maka Denda 0
                        // Jika Terlambat 5 - 9 Menit Denda 5000
                        // Jika Terlambat 10 - 14 Menit Denda 1000
                        //Jika Terlambat nya 15 - 59 Menit Dedna 15000
                        //Jika Terlambatnya Lebih dari sama dengan 1 Jam Maka di Potong Upah Perjam
                        $cekhari = gethari(date('D',strtotime($tgl_presensi)));
                        $hasJadwal = $mapelHari
                            ? $mapelHari['status'] === 'a'
                            : checkAdaJadwal($r->nik, $r->kode_dept ?? '', $r->kode_cabang ?? '', $tgl_presensi, $cekhari, $konfig_by_date ?? [], $konfig_harian ?? [], $konfig_dept ?? []);
                        $color = "white";

                        if($status == "h"){
                            $jml_hadir += 1;
                            $color = "white";
                        }

                        if($status == "i"){
                            $jml_izin += 1;
                            $color = "#ffbb00";
                        }

                        if($status == "s"){
                            $jml_sakit += 1;
                            $color = "#34a1eb";
                        }

                        if($status == "c"){
                            $jml_cuti += 1;
                            $color = "#a600ff";
                        }

                        if(empty($status) && empty($ceklibur) && $hasJadwal){
                            $jml_alpa += 1;
                            $color = "red";
                        }

                        if(!empty($ceklibur)){
                            $color = "green";
                        }

                ?>
                    <td style="background-color: {{ $color }}">
                        @if ($status == 'h' && $mapelHari && $mapelHari['hadir'])
                            <span style="font-weight: bold">
                                {{ $mapelHari['hadir'] }}/{{ $mapelHari['jadwal'] }} mapel
                            </span>
                            <br>
                            <span style="color: orange">
                                {{ $mapelHari['jam_pertama'] ? substr($mapelHari['jam_pertama'], 0, 5) : '-' }}
                            </span>
                            <br>
                        @elseif ($status == 'h')
                            <span style="font-weight: bold">
                                {{ $nama_jam_kerja }}
                            </span>
                            <br>
                            <span style="color:green">
                                {{ $jam_masuk }} - {{ $jam_pulang }}
                            </span>
                            <br>
                            <span style="color: orange">
                                {{ $jam_in }} - {{ $jam_out }}
                            </span>
                            <br>
                        @elseif (!empty($ceklibur))
                            <span style="color: white; font-weight: bold;">LIBUR</span>
                        @elseif (empty($status) && $hasJadwal)
                            <span style="color: white; font-weight: bold;">A</span>
                        @endif


                    </td>
                    <?php
                    }
                ?>
                    <td>{{ !empty($jml_hadir) ? $jml_hadir : '' }}</td>
                    <td>{{ !empty($jml_izin) ? $jml_izin : '' }}</td>
                    <td>{{ !empty($jml_sakit) ? $jml_sakit : '' }}</td>
                    <td>{{ !empty($jml_cuti) ? $jml_cuti : '' }}</td>
                    <td>{{ !empty($jml_alpa) ? $jml_alpa : '' }}</td>
                </tr>
            @endforeach
        </table>
        <h4>Keterangan Libur :</h4>
        <ol>
            @foreach ($harilibur as $d)
                <li>{{ date('d-m-Y', strtotime($d->tanggal_libur)) }} - {{ $d->keterangan }}</li>
            @endforeach
        </ol>
        <table width="100%" style="margin-top:20px">
            <tr>
                <td colspan="2" style="text-align: right">Tangerang, {{ date('d-m-Y') }}</td>
            </tr>
        </table>
        <!-- <table width="100%" style="margin-top:100px">
            <tr>
            <td style="text-align: center; vertical-align:bottom" height="100px">
                    <u>ADIM, S.PD</u><br>
                    <i><b>Kepala Sekolah SMK Miftahul Khaer</b></i>
                </td>
                <td style="text-align: center; vertical-align:bottom">
                    <u>MOHAMAD MUHYI, S.PD</u><br>
                    <i><b>Kepala Madrasah Aliyah Miftahul Khaer</b></i>
                </td>
            </tr>
        </table> -->


    </section>

</body>

</html>
