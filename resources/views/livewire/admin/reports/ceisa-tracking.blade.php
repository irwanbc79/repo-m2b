@php
    $sum = $ceisaSummary ?? [];
    $radar = $demurrageRadar ?? collect();
    $custRows = $customerCeisaRows ?? collect();
    $carriers = $carrierScorecard ?? collect();
    $canSeeFinancial = (bool) ($sum['include_financial'] ?? false);
@endphp

<div class="space-y-6">
    {{-- KPI CARDS --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-xl p-5 bg-gradient-to-br from-[#0F2C59] to-blue-900 text-white shadow-sm">
            <div class="text-xs font-bold text-blue-200 uppercase tracking-wider">🛃 Terpantau CEISA 4.0</div>
            <div class="text-3xl font-black mt-2">{{ $sum['ceisa_total'] ?? 0 }}</div>
            <div class="text-[11px] text-blue-200 mt-1">
                Dokumen BC20/BC30 · Reject/NPBL: <b class="text-white">{{ $sum['reject_count'] ?? 0 }}</b>
            </div>
        </div>

        <div class="rounded-xl p-5 bg-white border border-slate-200 shadow-sm">
            <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">🚦 Rasio Jalur Kepabeanan</div>
            <div class="flex items-baseline gap-2 mt-2">
                <span class="text-2xl font-black text-emerald-600">{{ $sum['green_ratio'] ?? 0 }}%</span>
                <span class="text-xs text-slate-400">Hijau</span>
                <span class="text-slate-300">·</span>
                <span class="text-2xl font-black text-rose-600">{{ $sum['red_ratio'] ?? 0 }}%</span>
                <span class="text-xs text-slate-400">Merah</span>
            </div>
            <div class="text-[11px] text-slate-500 mt-1">
                Hijau: <b>{{ $sum['green_count'] ?? 0 }}</b> · Merah (SPJM): <b>{{ $sum['red_count'] ?? 0 }}</b>
            </div>
        </div>

        <div class="rounded-xl p-5 bg-white border border-slate-200 shadow-sm">
            <div class="text-xs font-bold text-slate-500 uppercase tracking-wider">⏱️ Dwell Time CEISA (Daftar → SPPB)</div>
            <div class="text-3xl font-black text-slate-900 mt-2">
                {{ ($sum['avg_dwell_all'] ?? null) !== null ? ($sum['avg_dwell_all'] . ' hr') : '-' }}
            </div>
            <div class="text-[11px] text-slate-500 mt-1">
                Hijau: <b>{{ ($sum['avg_dwell_green'] ?? null) !== null ? ($sum['avg_dwell_green'] . ' hr') : '-' }}</b>
                · Merah: <b>{{ ($sum['avg_dwell_red'] ?? null) !== null ? ($sum['avg_dwell_red'] . ' hr') : '-' }}</b>
            </div>
        </div>

        <div class="rounded-xl p-5 {{ ($sum['demurrage_critical_count'] ?? 0) > 0 ? 'bg-rose-50 border-rose-300' : 'bg-white border-slate-200' }} border shadow-sm">
            <div class="text-xs font-bold {{ ($sum['demurrage_critical_count'] ?? 0) > 0 ? 'text-rose-700' : 'text-slate-500' }} uppercase tracking-wider">🚨 Radar Demurrage Aktif</div>
            <div class="text-3xl font-black {{ ($sum['demurrage_critical_count'] ?? 0) > 0 ? 'text-rose-700' : 'text-slate-900' }} mt-2">
                {{ $sum['demurrage_active_count'] ?? 0 }}
            </div>
            <div class="text-[11px] {{ ($sum['demurrage_critical_count'] ?? 0) > 0 ? 'text-rose-700 font-bold' : 'text-slate-500' }} mt-1">
                Waspada/Kritis (≥5 hr): <b>{{ $sum['demurrage_critical_count'] ?? 0 }}</b> · Tracked: {{ $sum['tracked_total'] ?? 0 }}
            </div>
        </div>
    </div>

    {{-- SECTION 1: RADAR RISIKO DEMURRAGE & DETENTION LIVE --}}
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="px-5 py-3.5 bg-rose-50/70 border-b border-rose-100 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-black text-slate-900">🚨 Radar Risiko Demurrage &amp; Detention (Live Lintas Periode)</h3>
                <p class="text-[11px] text-slate-600">Kontainer laut aktif yang sudah bongkar di pelabuhan (Panvaya) namun shipment belum selesai/keluar.</p>
            </div>
            <span class="text-[11px] font-bold px-2.5 py-1 rounded-full bg-white border border-rose-200 text-rose-700">
                {{ $radar->count() }} Kontainer Aktif
            </span>
        </div>

        @if($radar->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-extrabold uppercase text-slate-500">
                        <th class="px-4 py-2.5">Shipment &amp; Customer</th>
                        <th class="px-4 py-2.5">Kontainer &amp; Pelayaran</th>
                        <th class="px-4 py-2.5">Pelabuhan / Tgl Bongkar</th>
                        <th class="px-4 py-2.5">Free Time (7 Hr)</th>
                        <th class="px-4 py-2.5">Status CEISA</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($radar as $r)
                    @php
                        $sevCls = match($r['severity']) {
                            'critical' => 'bg-rose-100 text-rose-800 border-rose-300',
                            'warning'  => 'bg-amber-100 text-amber-800 border-amber-300',
                            default    => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                        };
                        $sevLabel = match($r['severity']) {
                            'critical' => '🔴 KRITIS',
                            'warning'  => '🟡 WASPADA',
                            default    => '🟢 AMAN',
                        };
                    @endphp
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.shipments.show', $r['shipment_id']) }}" class="font-mono font-black text-blue-700 hover:underline">
                                #{{ $r['awb_number'] }}
                            </a>
                            <div class="text-[11px] text-slate-600 font-semibold">{{ $r['customer_name'] }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="font-mono font-bold text-slate-900">{{ $r['container_no'] }}</span>
                            <span class="text-[10px] text-slate-500 ml-1">({{ $r['equipment'] }})</span>
                            <div class="text-[11px] text-slate-500">{{ $r['carrier_name'] }} · {{ $r['vessel_name'] }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-800">{{ $r['pod_name'] }}</div>
                            <div class="text-[11px] font-mono text-slate-500">{{ $r['discharged_at'] }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-extrabold border {{ $sevCls }}">
                                {{ $sevLabel }} · Hari ke-{{ $r['days_elapsed'] }}/{{ $r['free_time_days'] }}
                            </span>
                            <div class="text-[10px] text-slate-500 mt-0.5">
                                {{ $r['remaining_days'] >= 0 ? ('Sisa ' . $r['remaining_days'] . ' hari aman') : ('Lewat ' . abs($r['remaining_days']) . ' hari!') }}
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="font-bold text-slate-800">{{ $r['ceisa_status'] }}</span>
                            @if($r['lane_status'])
                                <span class="ml-1 text-[10px] font-extrabold px-1.5 py-0.5 rounded {{ $r['lane_status'] === 'red' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                    {{ $r['lane_status'] === 'red' ? 'MERAH' : 'HIJAU' }}
                                </span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
            <div class="p-6 text-center text-xs text-slate-500">
                ✅ Tidak ada kontainer aktif dalam status bongkar/waspada demurrage saat ini.
            </div>
        @endif
    </div>

    {{-- SECTION 2: ANALITIK CEISA PER CUSTOMER + KORELASI MARGIN + EXPORT VIP --}}
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-black text-slate-900">🛃 Performa CEISA per Customer {{ $canSeeFinancial ? '& Korelasi Margin' : '' }}</h3>
                <p class="text-[11px] text-slate-500">Rasio jalur merah/hijau, rata-rata dwell time, dan tombol export laporan performa bulanan (bersih untuk dikirim ke Customer VIP).</p>
            </div>
        </div>

        @if($custRows->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-extrabold uppercase text-slate-500">
                        <th class="px-4 py-2.5">Customer</th>
                        <th class="px-3 py-2.5 text-center">CEISA</th>
                        <th class="px-3 py-2.5 text-center">Hijau</th>
                        <th class="px-3 py-2.5 text-center">Merah</th>
                        <th class="px-3 py-2.5 text-center">% Merah</th>
                        <th class="px-3 py-2.5 text-center">Avg Dwell</th>
                        @if($canSeeFinancial)
                            <th class="px-3 py-2.5 text-right">Revenue</th>
                            <th class="px-3 py-2.5 text-right">Margin</th>
                        @endif
                        <th class="px-4 py-2.5 text-right">Laporan VIP</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($custRows as $cr)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5 font-bold text-slate-900">{{ $cr['customer_name'] }}</td>
                        <td class="px-3 py-2.5 text-center font-mono">{{ $cr['ceisa_count'] }}</td>
                        <td class="px-3 py-2.5 text-center font-mono text-emerald-700 font-bold">{{ $cr['green_count'] }}</td>
                        <td class="px-3 py-2.5 text-center font-mono text-rose-700 font-bold">{{ $cr['red_count'] }}</td>
                        <td class="px-3 py-2.5 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $cr['red_ratio'] >= 50 ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-700' }}">
                                {{ $cr['red_ratio'] }}%
                            </span>
                        </td>
                        <td class="px-3 py-2.5 text-center font-mono">
                            {{ $cr['avg_dwell_days'] !== null ? ($cr['avg_dwell_days'] . ' hr') : '-' }}
                        </td>
                        @if($canSeeFinancial)
                            <td class="px-3 py-2.5 text-right font-mono text-slate-700">Rp {{ number_format($cr['revenue'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2.5 text-right font-mono font-bold {{ $cr['margin'] >= 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                Rp {{ number_format($cr['margin'], 0, ',', '.') }}
                                <span class="text-[10px] text-slate-400 block">({{ $cr['margin_pct'] }}%)</span>
                            </td>
                        @endif
                        <td class="px-4 py-2.5 text-right">
                            <button type="button" wire:click="exportCustomerVipReport({{ $cr['customer_id'] }})"
                                    title="Download CSV performa pengiriman untuk dikirim ke customer (tanpa data CEISA/margin internal)"
                                    class="px-2.5 py-1 rounded-lg bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 text-[11px] font-bold transition">
                                📄 Export VIP
                            </button>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
            <div class="p-6 text-center text-xs text-slate-500">
                Belum ada data shipment CEISA/Tracking pada periode ini. Coba pilih preset <b>Tahun Ini</b> di atas.
            </div>
        @endif
    </div>

    {{-- SECTION 3: RAPOR PERFORMA PELAYARAN & MASKAPAI (CARRIER SCORECARD) --}}
    <div class="bg-white rounded-xl border border-slate-200 overflow-hidden shadow-sm">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200">
            <h3 class="text-sm font-black text-slate-900">🚢 Rapor Performa Pelayaran &amp; Maskapai (Carrier Scorecard)</h3>
            <p class="text-[11px] text-slate-500">Transit time riil POL → POD, waktu tertahan di transshipment, dan ketepatan jadwal tiba (On-Time Rate vs ETA awal).</p>
        </div>

        @if($carriers->isNotEmpty())
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-extrabold uppercase text-slate-500">
                        <th class="px-4 py-2.5">Pelayaran / Maskapai</th>
                        <th class="px-3 py-2.5 text-center">Moda</th>
                        <th class="px-3 py-2.5 text-center">Shipment</th>
                        <th class="px-3 py-2.5 text-center">Avg Transit (POL→POD)</th>
                        <th class="px-3 py-2.5 text-center">Avg T/S Hold</th>
                        <th class="px-3 py-2.5 text-center">On-Time Rate</th>
                        <th class="px-3 py-2.5 text-center">Avg Delay vs ETA</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($carriers as $c)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-2.5 font-bold text-slate-900">{{ $c['carrier_name'] }}</td>
                        <td class="px-3 py-2.5 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ str_contains($c['mode'], 'Air') ? 'bg-sky-100 text-sky-700' : 'bg-blue-100 text-blue-800' }}">
                                {{ $c['mode'] }}
                            </span>
                        </td>
                        <td class="px-3 py-2.5 text-center font-mono font-bold">{{ $c['shipment_count'] }}</td>
                        <td class="px-3 py-2.5 text-center font-mono">{{ $c['avg_transit_days'] !== null ? ($c['avg_transit_days'] . ' hr') : '-' }}</td>
                        <td class="px-3 py-2.5 text-center font-mono">{{ $c['avg_ts_hold_days'] !== null ? ($c['avg_ts_hold_days'] . ' hr') : '-' }}</td>
                        <td class="px-3 py-2.5 text-center">
                            @if($c['on_time_rate'] !== null)
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $c['on_time_rate'] >= 80 ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $c['on_time_rate'] }}%
                                </span>
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                        <td class="px-3 py-2.5 text-center font-mono">
                            @if($c['avg_delay_days'] !== null)
                                <span class="{{ $c['avg_delay_days'] > 1 ? 'text-rose-600 font-bold' : 'text-emerald-700 font-bold' }}">
                                    {{ $c['avg_delay_days'] > 0 ? ('+' . $c['avg_delay_days']) : $c['avg_delay_days'] }} hr
                                </span>
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
            <div class="p-6 text-center text-xs text-slate-500">
                Belum ada shipment dengan data Live Tracking pada periode ini.
            </div>
        @endif
    </div>
</div>
