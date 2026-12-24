<div class="space-y-5">
    @section('header', 'Laporan HRD Bulanan — Flexi-Time & Rekap Karyawan')

    @if(session()->has('success'))
        <div class="px-4 py-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl text-xs font-semibold flex items-center justify-between">
            <span>✓ {{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 font-bold">&times;</button>
        </div>
    @endif

    {{-- Top Toolbar & Active Flexi-Time Policy Banner --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-black text-slate-900">📊 Rekap Kehadiran, Cuti, Kunjungan &amp; Klaim Biaya</h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Aturan aktif: <b>Sen–Jum</b> · Flexi <b>{{ $setting->earliest_checkin }}–{{ $setting->flexi_limit }} WIB</b>
                (Standar {{ $setting->standard_checkin }}–{{ $setting->standard_checkout }}, durasi {{ intdiv($setting->work_duration_minutes, 60) }}j {{ $setting->work_duration_minutes % 60 }}m)
                · Sabtu opsional ({{ intdiv($setting->saturday_duration_minutes, 60) }}j {{ $setting->saturday_duration_minutes % 60 }}m)
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <input type="month" wire:model.live="month"
                class="text-xs font-bold border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white">

            <input type="text" wire:model.live.debounce.300ms="search" placeholder="Cari nama karyawan..."
                class="text-xs border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white">

            @if($this->canEditSettings())
                <button type="button" wire:click="openSettings"
                    class="text-xs px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold rounded-xl transition">
                    ⚙️ Atur Flexi-Time
                </button>
            @endif

            <button type="button" wire:click="exportCsv"
                class="text-xs px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm transition">
                📥 Export CSV
            </button>
        </div>
    </div>

    {{-- Executive KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        <div class="bg-white rounded-2xl border border-slate-200 p-3.5 shadow-sm">
            <span class="text-[10px] font-bold uppercase text-slate-400 block">Staf Terpantau</span>
            <div class="text-2xl font-black text-slate-900 mt-0.5">{{ $totals['employees'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200 p-3.5 shadow-sm">
            <span class="text-[10px] font-bold uppercase text-emerald-600 block">🟢 Tepat Waktu</span>
            <div class="text-2xl font-black text-emerald-700 mt-0.5">{{ $totals['tepat_waktu'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-blue-200 p-3.5 shadow-sm">
            <span class="text-[10px] font-bold uppercase text-blue-600 block">🔵 Flexi Lunas</span>
            <div class="text-2xl font-black text-blue-700 mt-0.5">{{ $totals['flexi_lunas'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-amber-200 p-3.5 shadow-sm">
            <span class="text-[10px] font-bold uppercase text-amber-600 block">🟡 Kurang Jam</span>
            <div class="text-2xl font-black text-amber-600 mt-0.5">{{ $totals['kurang_jam'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-rose-200 p-3.5 shadow-sm">
            <span class="text-[10px] font-bold uppercase text-rose-600 block">🔴 Telat &gt;{{ $setting->flexi_limit }}</span>
            <div class="text-2xl font-black text-rose-600 mt-0.5">{{ $totals['terlambat'] }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-indigo-200 p-3.5 shadow-sm">
            <span class="text-[10px] font-bold uppercase text-indigo-600 block">Klaim Disetujui</span>
            <div class="text-base font-black text-indigo-700 mt-1">Rp {{ number_format($totals['expenses_total'], 0, ',', '.') }}</div>
        </div>
    </div>

    {{-- Unified Monthly Table --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-extrabold uppercase tracking-wider text-slate-500">
                        <th class="px-4 py-3">Karyawan</th>
                        <th class="px-3 py-3 text-center">Hadir</th>
                        <th class="px-3 py-3 text-center">🟢 Tepat</th>
                        <th class="px-3 py-3 text-center">🔵 Flexi</th>
                        <th class="px-3 py-3 text-center">🟡 Kurang Jam</th>
                        <th class="px-3 py-3 text-center">🔴 Telat</th>
                        <th class="px-3 py-3 text-center">Cuti / Alpha</th>
                        <th class="px-3 py-3 text-center">Kunjungan</th>
                        <th class="px-4 py-3 text-right">Klaim Disetujui</th>
                        <th class="px-3 py-3 text-center">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($rows as $row)
                        @php $s = $row['summary']; @endphp
                        <tr class="hover:bg-slate-50/80 transition">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $row['name'] }}</div>
                                <div class="text-[10px] text-slate-400 uppercase">{{ $row['jabatan'] }}</div>
                            </td>
                            <td class="px-3 py-3 text-center">
                                <span class="font-black text-slate-900">{{ $s['present_days'] }}</span>
                                <span class="text-[10px] text-slate-400">/ {{ $s['work_days_elapsed'] }}</span>
                                @if($s['saturday_days'] > 0)
                                    <div class="text-[9px] text-indigo-600 font-bold">+{{ $s['saturday_days'] }} Sabtu</div>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center font-bold text-emerald-700">{{ $s['tepat_waktu'] }}</td>
                            <td class="px-3 py-3 text-center font-bold text-blue-700">{{ $s['flexi_lunas'] }}</td>
                            <td class="px-3 py-3 text-center">
                                <span class="font-bold {{ $s['kurang_jam'] > 0 ? 'text-amber-600' : 'text-slate-400' }}">{{ $s['kurang_jam'] }}</span>
                                @if($s['total_deficit_minutes'] > 0)
                                    <div class="text-[10px] text-amber-600 font-semibold">-{{ $s['total_deficit_minutes'] }} mnt</div>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center">
                                <span class="font-bold {{ $s['terlambat'] > 0 ? 'text-rose-600' : 'text-slate-400' }}">{{ $s['terlambat'] }}</span>
                                @if($s['total_late_minutes'] > 0)
                                    <div class="text-[10px] text-rose-500 font-semibold">+{{ $s['total_late_minutes'] }} mnt</div>
                                @endif
                            </td>
                            <td class="px-3 py-3 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 text-sky-700">{{ $s['leave_days'] }} Cuti</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $s['alpha_days'] > 0 ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-500' }}">{{ $s['alpha_days'] }} Alpha</span>
                            </td>
                            <td class="px-3 py-3 text-center font-bold text-slate-700">{{ $s['visits_count'] }}</td>
                            <td class="px-4 py-3 text-right font-bold text-slate-900">
                                Rp {{ number_format($s['approved_expenses_total'], 0, ',', '.') }}
                            </td>
                            <td class="px-3 py-3 text-center">
                                <button type="button" wire:click="openDetail({{ $row['user_id'] }})"
                                    class="text-[11px] font-bold text-indigo-600 hover:text-indigo-800 px-2.5 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 transition">
                                    Rincian
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-10 text-center text-slate-400">Belum ada data karyawan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal Rincian Harian Karyawan --}}
    @if($detailData)
    <div class="fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4" wire:click.self="closeDetail">
        <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-3xl max-h-[85vh] flex flex-col overflow-hidden">
            <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                <div>
                    <h3 class="font-black text-sm">{{ $detailData['name'] }}</h3>
                    <p class="text-[11px] text-slate-300">Rincian Absensi Flexi-Time · {{ $detailData['summary']['month_label'] }}</p>
                </div>
                <button type="button" wire:click="closeDetail" class="text-slate-300 hover:text-white text-xl font-bold">&times;</button>
            </div>
            <div class="flex-1 overflow-y-auto p-4">
                @if(empty($detailData['summary']['daily_records']))
                    <p class="text-center text-xs text-slate-400 py-10">Belum ada catatan check-in pada bulan ini.</p>
                @else
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="border-b border-slate-200 text-[10px] font-extrabold uppercase text-slate-500">
                                <th class="py-2 px-2">Tanggal</th>
                                <th class="py-2 px-2 text-center">Masuk</th>
                                <th class="py-2 px-2 text-center">Target Pulang</th>
                                <th class="py-2 px-2 text-center">Pulang Aktual</th>
                                <th class="py-2 px-2 text-right">Status Flexi-Time</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($detailData['summary']['daily_records'] as $d)
                                @php
                                    $badge = match($d['status']) {
                                        'tepat_waktu'    => 'bg-emerald-100 text-emerald-800',
                                        'flexi_lunas'    => 'bg-blue-100 text-blue-800',
                                        'kurang_jam'     => 'bg-amber-100 text-amber-800',
                                        'terlambat'      => 'bg-rose-100 text-rose-800',
                                        default          => 'bg-slate-100 text-slate-600',
                                    };
                                @endphp
                                <tr>
                                    <td class="py-2.5 px-2 font-semibold text-slate-800">
                                        {{ \Carbon\Carbon::parse($d['date'])->translatedFormat('D, d M Y') }}
                                    </td>
                                    <td class="py-2.5 px-2 text-center font-mono font-bold">{{ $d['checkin_time'] ?? '-' }}</td>
                                    <td class="py-2.5 px-2 text-center font-mono text-slate-500">{{ $d['target_checkout_time'] ?? '-' }}</td>
                                    <td class="py-2.5 px-2 text-center font-mono font-bold">{{ $d['checkout_time'] ?? '-' }}</td>
                                    <td class="py-2.5 px-2 text-right">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $badge }}">{{ $d['status_label'] }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
    @endif

    {{-- Modal Pengaturan Jam Kerja Flexi-Time --}}
    @if($showSettingsModal)
    <div class="fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4" wire:click.self="$set('showSettingsModal', false)">
        <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-lg overflow-hidden">
            <div class="px-5 py-4 bg-slate-900 text-white flex items-center justify-between">
                <div>
                    <h3 class="font-black text-sm">⚙️ Pengaturan Jam Kerja Flexi-Time M2B</h3>
                    <p class="text-[11px] text-slate-300">Berlaku real-time untuk Laporan HRD &amp; Hub Karyawan HP.</p>
                </div>
                <button type="button" wire:click="$set('showSettingsModal', false)" class="text-slate-300 hover:text-white text-xl font-bold">&times;</button>
            </div>
            <form wire:submit.prevent="saveSettings" class="p-5 space-y-4 text-xs">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="font-bold text-slate-600 block mb-1">Awal Jendela Flexi (WIB)</label>
                        <input type="time" wire:model="earliest_checkin" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-mono font-bold">
                    </div>
                    <div>
                        <label class="font-bold text-slate-600 block mb-1">Jam Masuk Standar (WIB)</label>
                        <input type="time" wire:model="standard_checkin" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-mono font-bold">
                    </div>
                    <div>
                        <label class="font-bold text-slate-600 block mb-1">Batas Akhir Flexi / Telat (WIB)</label>
                        <input type="time" wire:model="flexi_limit" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-mono font-bold">
                    </div>
                    <div>
                        <label class="font-bold text-slate-600 block mb-1">Jam Pulang Standar (WIB)</label>
                        <input type="time" wire:model="standard_checkout" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-mono font-bold">
                    </div>
                    <div>
                        <label class="font-bold text-slate-600 block mb-1">Durasi Kerja Sen–Jum (menit)</label>
                        <input type="number" wire:model="work_duration_minutes" min="240" max="720" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-mono font-bold">
                        <span class="text-[10px] text-slate-400">510 mnt = 8 jam 30 mnt (termasuk 1j istirahat)</span>
                    </div>
                    <div>
                        <label class="font-bold text-slate-600 block mb-1">Durasi Sabtu Opsional (menit)</label>
                        <input type="number" wire:model="saturday_duration_minutes" min="120" max="600" class="w-full border border-slate-200 rounded-xl px-3 py-2 font-mono font-bold">
                        <span class="text-[10px] text-slate-400">270 mnt = 4 jam 30 mnt (08:30–13:00)</span>
                    </div>
                </div>

                <label class="flex items-center gap-2 p-3 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer">
                    <input type="checkbox" wire:model="allow_early_checkout" class="rounded">
                    <span class="font-semibold text-slate-700">Izinkan pulang lebih cepat jika datang lebih awal (mulai {{ $earliest_checkin }}) selama durasi penuh terpenuhi</span>
                </label>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="$set('showSettingsModal', false)" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 text-white font-bold">Simpan Pengaturan</button>
                </div>
            </form>
        </div>
    </div>
    @endif
</div>
