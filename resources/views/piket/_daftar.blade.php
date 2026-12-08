{{-- Daftar jadwal mapel hari ini per jam pelajaran (dimuat ulang tiap menit via AJAX) --}}
@if ($baris->isEmpty())
    <div class="pk-kosong">
        <ion-icon name="calendar-clear-outline"></ion-icon>
        <p>Tidak ada jadwal mapel hari ini di lokasi ini.</p>
    </div>
@else
    @foreach ($kelompok as $kunci => $items)
        @php [$mulai, $selesai, $jamKe] = explode('|', $kunci); @endphp
        <div class="pk-grup">
            <div class="pk-grup-judul">
                <span>{{ $jamKe ? 'Jam ke-' . $jamKe : 'Jadwal' }}</span>
                <span class="pk-grup-jam">{{ $mulai }} – {{ $selesai }}</span>
            </div>

            @foreach ($items as $b)
                <div class="pk-item st-{{ $b->status }}" data-status="{{ in_array($b->status, ['berlangsung', 'terlewat']) ? 'belum' : ($b->status === 'hadir' ? 'hadir' : ($b->status === 'belum_mulai' ? 'nanti' : 'izin')) }}">
                    <div class="pk-info">
                        <div class="pk-nama">{{ $b->nama_guru }}</div>
                        <div class="pk-mapel">{{ $b->mapel }} · {{ $b->kelas }}</div>
                        <div class="pk-status">
                            @switch($b->status)
                                @case('hadir')
                                    <span class="pk-badge bg-hadir">Hadir {{ $b->jam_absen }}</span>
                                    @break
                                @case('berlangsung')
                                    <span class="pk-badge bg-belum">Belum absen · sedang berlangsung</span>
                                    @break
                                @case('terlewat')
                                    <span class="pk-badge bg-terlewat">Terlewat, tidak ada absen</span>
                                    @if ($b->koreksi === 'pending')
                                        <span class="pk-badge bg-info">Koreksi diajukan</span>
                                    @endif
                                    @break
                                @case('belum_mulai')
                                    <span class="pk-badge bg-nanti">Belum dimulai</span>
                                    @break
                                @case('izin')
                                    <span class="pk-badge bg-izin">
                                        {{ ['s' => 'Sakit', 'c' => 'Cuti', 'S' => 'Sakit', 'C' => 'Cuti'][$b->jenis_izin] ?? 'Izin' }}
                                    </span>
                                    @if ($b->keterangan)
                                        <span class="pk-ket">{{ \Illuminate\Support\Str::limit($b->keterangan, 40) }}</span>
                                    @endif
                                    @break
                                @default
                                    <span class="pk-badge bg-izin">Libur</span>
                            @endswitch
                        </div>
                    </div>

                    <div class="pk-aksi">
                        @if ($b->wa_dikirim)
                            <span class="pk-wa-terkirim" title="WA sudah dikirim">
                                <ion-icon name="checkmark-done-outline"></ion-icon> {{ $b->wa_dikirim }}
                            </span>
                        @elseif ($b->boleh_wa)
                            <button type="button" class="pk-btn-wa {{ $bertugas ? '' : 'nonaktif' }}"
                                data-jadwal="{{ $b->jadwal_id }}" data-nama="{{ $b->nama_guru }}" data-mapel="{{ $b->mapel }}">
                                <ion-icon name="logo-whatsapp"></ion-icon> WA
                            </button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
@endif
