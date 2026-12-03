<div class="space-y-6">
    {{-- Header Info + Filter Bar Khusus Tab Petugas --}}
    <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                    <span>👮</span> Statistik Petugas Bea Cukai (PFPD, PPDE &amp; Pemeriksa Barang)
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Periode aktif: <span class="font-semibold text-slate-700">{{ $officerSummary['period_label'] ?? '-' }}</span>
                    • Klik baris nama petugas untuk melihat rincian bulanan &amp; daftar dokumen M2B.
                </p>
            </div>
            @if($officerSearch || $officerRole || $officerService || $officerLane || $selectedOfficer)
            <button type="button" wire:click="resetOfficerFilters"
                class="text-xs font-semibold text-blue-600 hover:text-blue-800 underline underline-offset-2">
                Reset Filter Petugas
            </button>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tahun / Rentang</label>
                <select wire:model.live="officerYear" class="w-full border-slate-300 rounded-lg text-sm bg-white">
                    @foreach($officerAvailableYears as $yr)
                        <option value="{{ $yr }}">📆 Tahun {{ $yr }}</option>
                    @endforeach
                    <option value="all">🌐 Semua Tahun</option>
                    <option value="period">📅 Ikuti Periode di Atas</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari Nama Petugas</label>
                <input type="text" wire:model.live.debounce.300ms="officerSearch"
                    placeholder="Ketik nama petugas..."
                    class="w-full border-slate-300 rounded-lg text-sm bg-white">
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Peran Petugas</label>
                <select wire:model.live="officerRole" class="w-full border-slate-300 rounded-lg text-sm bg-white">
                    <option value="">Semua Peran</option>
                    <option value="pfpd">📄 PFPD (Dok. Impor)</option>
                    <option value="ppde">📄 PPDE (Dok. Ekspor)</option>
                    <option value="goods">📦 Pemeriksa Barang</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Layanan</label>
                <select wire:model.live="officerService" class="w-full border-slate-300 rounded-lg text-sm bg-white">
                    <option value="">Semua (Impor &amp; Ekspor)</option>
                    <option value="import">📥 Impor</option>
                    <option value="export">📤 Ekspor</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Jalur</label>
                <select wire:model.live="officerLane" class="w-full border-slate-300 rounded-lg text-sm bg-white">
                    <option value="">Semua Jalur</option>
                    <option value="green">🟩 Jalur Hijau</option>
                    <option value="red">🟥 Jalur Merah</option>
                </select>
            </div>
        </div>
    </div>

    {{-- KPI Summary Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-4">
            <p class="text-blue-700 text-xs font-bold uppercase">👮 Petugas Unik</p>
            <p class="text-3xl font-black text-blue-900 mt-1">{{ $officerSummary['total_officers'] ?? 0 }}</p>
            <p class="text-[11px] text-blue-700 mt-1">
                Dokumen: <strong>{{ $officerSummary['unique_doc_officers'] ?? 0 }}</strong> • Barang: <strong>{{ $officerSummary['unique_goods_officers'] ?? 0 }}</strong>
            </p>
        </div>

        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4">
            <p class="text-emerald-700 text-xs font-bold uppercase">📋 Dokumen M2B Tercatat</p>
            <p class="text-3xl font-black text-emerald-900 mt-1">{{ $officerSummary['total_assigned_shipments'] ?? 0 }}</p>
            <p class="text-[11px] text-emerald-700 mt-1">
                dari {{ $officerSummary['total_eligible_shipments'] ?? 0 }} shipment ({{ $officerSummary['coverage_pct'] ?? 0 }}% terisi)
            </p>
        </div>

        <div class="bg-indigo-50 border border-indigo-200 rounded-xl p-4">
            <p class="text-indigo-700 text-xs font-bold uppercase">📄 Pemeriksaan Dokumen</p>
            <p class="text-3xl font-black text-indigo-900 mt-1">
                {{ ($officerSummary['pfpd_total'] ?? 0) + ($officerSummary['ppde_total'] ?? 0) }}
            </p>
            <p class="text-[11px] text-indigo-700 mt-1">
                PFPD: <strong>{{ $officerSummary['pfpd_total'] ?? 0 }}</strong> • PPDE: <strong>{{ $officerSummary['ppde_total'] ?? 0 }}</strong>
                @if(($officerSummary['top_doc_officer_count'] ?? 0) > 0)
                    • Top: <strong>{{ $officerSummary['top_doc_officer_name'] }}</strong> ({{ $officerSummary['top_doc_officer_count'] }}x)
                @endif
            </p>
        </div>

        <div class="bg-rose-50 border border-rose-200 rounded-xl p-4">
            <p class="text-rose-700 text-xs font-bold uppercase">📦 Pemeriksaan Barang (Fisik)</p>
            <p class="text-3xl font-black text-rose-900 mt-1">{{ $officerSummary['goods_total'] ?? 0 }}</p>
            <p class="text-[11px] text-rose-700 mt-1">
                @if(($officerSummary['top_goods_officer_count'] ?? 0) > 0)
                    Top: <strong>{{ $officerSummary['top_goods_officer_name'] }}</strong> ({{ $officerSummary['top_goods_officer_count'] }}x)
                @else
                    Total penugasan Pemeriksa Barang (Jalur Merah)
                @endif
            </p>
        </div>
    </div>

    {{-- Drill-down Panel Petugas Terpilih --}}
    @if($selectedOfficerDetail)
    @php
        $detailMaxMonth = max(1, max($selectedOfficerDetail['monthly'] ?: [1]));
        $manageParams = array_filter([
            'filterOfficer' => $selectedOfficerDetail['name'],
            'filterDateFrom' => $officerSummary['date_from'] ?? null,
            'filterDateTo' => $officerSummary['date_to'] ?? null,
            'datePreset' => (!empty($officerSummary['date_from']) || !empty($officerSummary['date_to'])) ? 'custom' : null,
        ]);
    @endphp
    <div class="bg-white border-2 border-blue-500 rounded-xl shadow-sm overflow-hidden">
        <div class="bg-blue-50 px-5 py-4 border-b border-blue-100 flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-lg font-black text-blue-950">👮 {{ $selectedOfficerDetail['name'] }}</span>
                    @foreach($selectedOfficerDetail['roles'] as $rBadge)
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $rBadge === 'Pemeriksa Barang' ? 'bg-rose-100 text-rose-700' : ($rBadge === 'PPDE' ? 'bg-emerald-100 text-emerald-700' : 'bg-indigo-100 text-indigo-700') }}">
                            {{ $rBadge }}
                        </span>
                    @endforeach
                </div>
                <p class="text-xs text-blue-800 mt-1">
                    Menangani <strong>{{ $selectedOfficerDetail['total_shipments'] }} dokumen M2B</strong>
                    ({{ $selectedOfficerDetail['share_pct'] }}% porsi) pada <strong>{{ $officerSummary['period_label'] ?? '-' }}</strong>
                    — PFPD: <strong>{{ $selectedOfficerDetail['pfpd_count'] }}x</strong>,
                    PPDE: <strong>{{ $selectedOfficerDetail['ppde_count'] }}x</strong>,
                    Pemeriksa Barang: <strong>{{ $selectedOfficerDetail['goods_count'] }}x</strong>
                    (🟩 Hijau: {{ $selectedOfficerDetail['green_count'] }} | 🟥 Merah: {{ $selectedOfficerDetail['red_count'] }}).
                </p>
            </div>
            <div class="flex items-center gap-2">
                <a href="{{ route('admin.shipments.index', $manageParams) }}"
                   class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold rounded-lg transition">
                    Buka di Manage Shipments ↗
                </a>
                <button type="button" wire:click="$set('selectedOfficer', '')"
                    class="px-3 py-1.5 bg-white hover:bg-slate-100 text-slate-600 border border-slate-200 text-xs font-bold rounded-lg transition">
                    Tutup ✕
                </button>
            </div>
        </div>

        <div class="p-5 space-y-5">
            {{-- Distribusi Bulanan Petugas X --}}
            <div>
                <h4 class="text-xs font-bold text-slate-500 uppercase mb-3">
                    📈 Frekuensi Pemeriksaan Bulanan — {{ $selectedOfficerDetail['name'] }} ({{ $officerSummary['period_label'] ?? '-' }})
                </h4>
                <div class="grid grid-cols-6 sm:grid-cols-12 gap-2 items-end h-28 pt-2">
                    @foreach($officerMonthNames as $mNum => $mLabel)
                        @php
                            $val = $selectedOfficerDetail['monthly'][$mNum] ?? 0;
                            $pct = $val > 0 ? max(14, round(($val / $detailMaxMonth) * 100)) : 4;
                        @endphp
                        <div class="flex flex-col items-center justify-end h-full">
                            <span class="text-[10px] font-bold {{ $val > 0 ? 'text-blue-700' : 'text-slate-300' }} mb-1">{{ $val }}</span>
                            <div class="w-full max-w-[28px] rounded-t-md {{ $val > 0 ? 'bg-blue-500' : 'bg-slate-100' }} transition-all"
                                 style="height: {{ $pct }}%"
                                 title="{{ $mLabel }}: {{ $val }} dokumen"></div>
                            <span class="text-[10px] text-slate-500 mt-1">{{ $mLabel }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Riwayat Dokumen M2B yang Diperiksa Petugas X --}}
            <div>
                <h4 class="text-xs font-bold text-slate-500 uppercase mb-2">
                    📑 Riwayat Dokumen M2B ({{ count($selectedOfficerDetail['shipments']) }} shipment)
                </h4>
                <div class="overflow-x-auto border border-slate-200 rounded-lg">
                    <table class="w-full text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200">
                            <tr>
                                <th class="text-left py-2 px-3 font-bold text-slate-600">Tanggal</th>
                                <th class="text-left py-2 px-3 font-bold text-slate-600">No. Shipment</th>
                                <th class="text-left py-2 px-3 font-bold text-slate-600">Customer</th>
                                <th class="text-center py-2 px-3 font-bold text-slate-600">Layanan</th>
                                <th class="text-center py-2 px-3 font-bold text-slate-600">Jalur</th>
                                <th class="text-left py-2 px-3 font-bold text-slate-600">Peran</th>
                                <th class="text-left py-2 px-3 font-bold text-slate-600">Komoditas</th>
                                <th class="text-center py-2 px-3 font-bold text-slate-600">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach(array_slice($selectedOfficerDetail['shipments'], 0, 25) as $sRow)
                            <tr class="hover:bg-slate-50">
                                <td class="py-2 px-3 whitespace-nowrap text-slate-600">
                                    {{ $sRow['created_at'] ? $sRow['created_at']->format('d/m/Y') : '-' }}
                                </td>
                                <td class="py-2 px-3 whitespace-nowrap">
                                    <a href="{{ route('admin.shipments.show', $sRow['id']) }}" class="font-mono font-bold text-blue-600 hover:underline">
                                        {{ $sRow['awb_number'] }}
                                    </a>
                                </td>
                                <td class="py-2 px-3 text-slate-800">{{ $sRow['customer_name'] }}</td>
                                <td class="py-2 px-3 text-center uppercase font-semibold text-slate-700">{{ $sRow['service_type'] }}</td>
                                <td class="py-2 px-3 text-center">
                                    @if($sRow['lane_status'] === 'red')
                                        <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 font-bold">Merah</span>
                                    @elseif($sRow['lane_status'] === 'green')
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 font-bold">Hijau</span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3">
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($sRow['roles'] as $rk)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase {{ $rk === 'goods' ? 'bg-rose-100 text-rose-700' : ($rk === 'ppde' ? 'bg-emerald-100 text-emerald-700' : 'bg-indigo-100 text-indigo-700') }}">
                                                {{ $rk === 'goods' ? 'Brg' : strtoupper($rk) }}
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="py-2 px-3 text-slate-600 max-w-[200px] truncate" title="{{ $sRow['commodity'] }}">{{ $sRow['commodity'] }}</td>
                                <td class="py-2 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-slate-100 text-slate-700">
                                        {{ str_replace('_', ' ', $sRow['status']) }}
                                    </span>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if(count($selectedOfficerDetail['shipments']) > 25)
                    <p class="text-[11px] text-slate-500 mt-2 text-center">
                        Menampilkan 25 shipment terbaru dari {{ count($selectedOfficerDetail['shipments']) }}. Klik "Buka di Manage Shipments" untuk melihat semua.
                    </p>
                @endif
            </div>
        </div>
    </div>
    @endif

    {{-- Grid: Top Pemeriksa Dokumen vs Top Pemeriksa Barang (Dipisah per Peran) --}}
    <div class="grid lg:grid-cols-2 gap-6">
        {{-- Card 1: Top Pemeriksa Dokumen (PFPD / PPDE) --}}
        <div class="bg-white border border-slate-200 rounded-xl p-5">
            <div class="flex items-center justify-between mb-4">
                <h4 class="font-bold text-slate-800 text-sm">📄 Top Pemeriksa Dokumen (PFPD / PPDE)</h4>
                <span class="text-[11px] font-semibold text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded-full">
                    {{ $docOfficerRanking->count() }} petugas
                </span>
            </div>
            @php $maxDocCount = max(1, (int) ($docOfficerRanking->first()['doc_count'] ?? 1)); @endphp
            <div class="space-y-3">
                @forelse($docOfficerRanking->take(8) as $idx => $o)
                @php $barPct = max(8, round(($o['doc_count'] / $maxDocCount) * 100)); @endphp
                <div wire:click="selectOfficer('{{ addslashes($o['name']) }}')"
                     class="cursor-pointer group p-2 -mx-2 rounded-lg hover:bg-indigo-50/70 transition {{ $selectedOfficer === $o['name'] ? 'bg-indigo-50 ring-1 ring-indigo-300' : '' }}">
                    <div class="flex items-center justify-between text-xs mb-1">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-5 h-5 rounded-full flex items-center justify-center text-[10px] font-bold shrink-0 {{ $idx < 3 ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-600' }}">
                                {{ $idx + 1 }}
                            </span>
                            <span class="font-semibold text-slate-800 group-hover:text-indigo-700 truncate">{{ $o['name'] }}</span>
                            @if($o['pfpd_count'] > 0)
                                <span class="text-[9px] font-bold px-1 py-0.5 rounded bg-indigo-100 text-indigo-700 shrink-0">PFPD {{ $o['pfpd_count'] }}</span>
                            @endif
                            @if($o['ppde_count'] > 0)
                                <span class="text-[9px] font-bold px-1 py-0.5 rounded bg-emerald-100 text-emerald-700 shrink-0">PPDE {{ $o['ppde_count'] }}</span>
                            @endif
                        </div>
                        <span class="font-bold text-slate-700 shrink-0 ml-2">
                            {{ $o['doc_count'] }} dok <span class="text-slate-400 font-normal">({{ $o['doc_share_pct'] }}%)</span>
                        </span>
                    </div>
                    <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full bg-indigo-500 rounded-full transition-all" style="width: {{ $barPct }}%"></div>
                    </div>
                </div>
                @empty
                <p class="text-sm text-slate-400 text-center py-6">Belum ada data Pemeriksa Dokumen (PFPD / PPDE) pada periode ini.</p>
                @endforelse
            </div>
        </div>

        {{-- Card 2: Top Pemeriksa Barang (Fisik Jalur Merah) --}}
        <div class="bg-white border border-slate-200 rounded-xl p-5">
            <div class="flex items-center justify-between mb-4">
                <h4 class="font-bold text-slate-800 text-sm">📦 Top Pemeriksa Barang (Jalur Merah)</h4>
                <span class="text-[11px] font-semibold text-rose-700 bg-rose-50 px-2 py-0.5 rounded-full">
                    {{ $goodsOfficerRanking->count() }} petugas
                </span>
            </div>
            @php $maxGoodsCount = max(1, (int) ($goodsOfficerRanking->first()['goods_count'] ?? 1)); @endphp
            <div class="space-y-3">
                @forelse($goodsOfficerRanking->take(8) as $idx => $o)
                @php $barPct = max(8, round(($o['goods_count'] / $maxGoodsCount) * 100)); @endphp
                <div wire:click="selectOfficer('{{ addslashes($o['name']) }}')"
                     class="cursor-pointer group p-2 -mx-2 rounded-lg hover:bg-rose-50/70 transition {{ $selectedOfficer === $o['name'] ? 'bg-rose-50 ring-1 ring-rose-300' : '' }}">
                    <div class="flex items-center justify-between text-xs mb-1">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-5 h-5 rounded-full flex items-center justify-center text-[10px] font-bold shrink-0 {{ $idx < 3 ? 'bg-rose-600 text-white' : 'bg-slate-200 text-slate-600' }}">
                                {{ $idx + 1 }}
                            </span>
                            <span class="font-semibold text-slate-800 group-hover:text-rose-700 truncate">{{ $o['name'] }}</span>
                            <span class="text-[9px] font-bold px-1 py-0.5 rounded bg-rose-100 text-rose-700 shrink-0">Fisik</span>
                        </div>
                        <span class="font-bold text-slate-700 shrink-0 ml-2">
                            {{ $o['goods_count'] }}x <span class="text-slate-400 font-normal">({{ $o['goods_share_pct'] }}%)</span>
                        </span>
                    </div>
                    <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                        <div class="h-full bg-rose-500 rounded-full transition-all" style="width: {{ $barPct }}%"></div>
                    </div>
                </div>
                @empty
                <p class="text-sm text-slate-400 text-center py-6">Belum ada data Pemeriksa Barang pada periode ini.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Tren Bulanan Pemeriksaan (Jan-Des) --}}
    <div class="bg-white border border-slate-200 rounded-xl p-5">
            <div class="flex items-center justify-between mb-4">
                <h4 class="font-bold text-slate-800 text-sm">📊 Distribusi Bulanan ({{ $officerSummary['period_label'] ?? '-' }})</h4>
                <div class="flex items-center gap-3 text-[11px] text-slate-500">
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-indigo-500 inline-block"></span> PFPD/PPDE</span>
                    <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-rose-400 inline-block"></span> Fisik</span>
                </div>
            </div>
            @php
                $maxMonthly = max(1, collect($officerMonthlyTrend)->max(fn ($m) => max($m['pfpd'] + $m['ppde'], $m['goods'], $m['total'])));
            @endphp
            <div class="grid grid-cols-6 sm:grid-cols-12 gap-2 items-end h-44 pt-4">
                @foreach($officerMonthlyTrend as $m)
                    @php
                        $docTotal = $m['pfpd'] + $m['ppde'];
                        $docPct = $docTotal > 0 ? max(10, round(($docTotal / $maxMonthly) * 100)) : 3;
                        $goodsPct = $m['goods'] > 0 ? max(10, round(($m['goods'] / $maxMonthly) * 100)) : 3;
                    @endphp
                    <div class="flex flex-col items-center justify-end h-full">
                        <span class="text-[10px] font-bold {{ $m['total'] > 0 ? 'text-slate-700' : 'text-slate-300' }} mb-1">{{ $m['total'] }}</span>
                        <div class="flex items-end gap-0.5 h-28 w-full justify-center">
                            <div class="w-2.5 rounded-t {{ $docTotal > 0 ? 'bg-indigo-500' : 'bg-slate-100' }}"
                                 style="height: {{ $docPct }}%"
                                 title="{{ $m['label'] }} — PFPD: {{ $m['pfpd'] }}, PPDE: {{ $m['ppde'] }}"></div>
                            <div class="w-2.5 rounded-t {{ $m['goods'] > 0 ? 'bg-rose-400' : 'bg-slate-100' }}"
                                 style="height: {{ $goodsPct }}%"
                                 title="{{ $m['label'] }} — Pemeriksa Barang: {{ $m['goods'] }}"></div>
                        </div>
                        <span class="text-[10px] text-slate-500 mt-1">{{ $m['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>

    {{-- Tabel Statistik Lengkap per Petugas --}}
    <div class="bg-white border border-slate-200 rounded-xl p-5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
            <h3 class="font-bold text-slate-800 text-sm">📋 Rekap Statistik Seluruh Petugas ({{ $officerStats->count() }} petugas)</h3>
            <span class="text-xs text-slate-500">Klik tombol <strong>Detail</strong> untuk melihat rincian bulanan &amp; daftar AWB</span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b-2 border-slate-200 text-xs text-slate-500 uppercase">
                        <th class="text-left py-2.5 px-2">#</th>
                        <th class="text-left py-2.5 px-2">Nama Petugas &amp; Peran</th>
                        <th class="text-center py-2.5 px-2">Total Dok. M2B</th>
                        <th class="text-center py-2.5 px-2">PFPD (Impor)</th>
                        <th class="text-center py-2.5 px-2">PPDE (Ekspor)</th>
                        <th class="text-center py-2.5 px-2">Pemeriksa Brg</th>
                        <th class="text-center py-2.5 px-2">Hijau / Merah</th>
                        <th class="text-left py-2.5 px-2">Terakhir Menangani</th>
                        <th class="text-right py-2.5 px-2">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($officerStats as $idx => $row)
                    @php
                        $rowManageParams = array_filter([
                            'filterOfficer' => $row['name'],
                            'filterDateFrom' => $officerSummary['date_from'] ?? null,
                            'filterDateTo' => $officerSummary['date_to'] ?? null,
                            'datePreset' => (!empty($officerSummary['date_from']) || !empty($officerSummary['date_to'])) ? 'custom' : null,
                        ]);
                    @endphp
                    <tr class="hover:bg-slate-50 {{ $selectedOfficer === $row['name'] ? 'bg-blue-50/70' : '' }}">
                        <td class="py-3 px-2 text-xs font-bold text-slate-400">{{ $idx + 1 }}</td>
                        <td class="py-3 px-2">
                            <button type="button" wire:click="selectOfficer('{{ addslashes($row['name']) }}')"
                                class="font-bold text-slate-800 hover:text-blue-600 text-left">
                                {{ $row['name'] }}
                            </button>
                            <div class="flex flex-wrap gap-1 mt-1">
                                @foreach($row['roles'] as $rBadge)
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase {{ $rBadge === 'Pemeriksa Barang' ? 'bg-rose-100 text-rose-700' : ($rBadge === 'PPDE' ? 'bg-emerald-100 text-emerald-700' : 'bg-indigo-100 text-indigo-700') }}">
                                        {{ $rBadge }}
                                    </span>
                                @endforeach
                            </div>
                        </td>
                        <td class="py-3 px-2 text-center">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full bg-blue-100 text-blue-800 font-black text-xs">
                                {{ $row['total_shipments'] }}x
                            </span>
                            <div class="text-[10px] text-slate-400 mt-0.5">{{ $row['share_pct'] }}%</div>
                        </td>
                        <td class="py-3 px-2 text-center font-semibold {{ $row['pfpd_count'] > 0 ? 'text-indigo-700' : 'text-slate-300' }}">
                            {{ $row['pfpd_count'] }}
                        </td>
                        <td class="py-3 px-2 text-center font-semibold {{ $row['ppde_count'] > 0 ? 'text-emerald-700' : 'text-slate-300' }}">
                            {{ $row['ppde_count'] }}
                        </td>
                        <td class="py-3 px-2 text-center font-semibold {{ $row['goods_count'] > 0 ? 'text-rose-700' : 'text-slate-300' }}">
                            {{ $row['goods_count'] }}
                        </td>
                        <td class="py-3 px-2 text-center text-xs whitespace-nowrap">
                            <span class="text-emerald-700 font-bold">{{ $row['green_count'] }}</span>
                            <span class="text-slate-300 mx-0.5">/</span>
                            <span class="text-rose-700 font-bold">{{ $row['red_count'] }}</span>
                        </td>
                        <td class="py-3 px-2 text-xs">
                            <div class="font-medium text-slate-700">
                                {{ $row['last_handled_at'] ? $row['last_handled_at']->format('d M Y') : '-' }}
                            </div>
                            <div class="text-[11px] font-mono text-slate-400">{{ $row['last_awb'] ?? '-' }}</div>
                        </td>
                        <td class="py-3 px-2 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <button type="button" wire:click="selectOfficer('{{ addslashes($row['name']) }}')"
                                    class="px-2.5 py-1 rounded-lg text-xs font-semibold border transition {{ $selectedOfficer === $row['name'] ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100' }}">
                                    {{ $selectedOfficer === $row['name'] ? 'Terbuka' : 'Detail' }}
                                </button>
                                <a href="{{ route('admin.shipments.index', $rowManageParams) }}"
                                   class="px-2 py-1 rounded-lg text-xs font-semibold bg-slate-100 hover:bg-blue-100 text-slate-600 hover:text-blue-700 transition"
                                   title="Lihat di Manage Shipments">
                                    ↗
                                </a>
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="py-10 text-center text-slate-400">
                            Belum ada data Petugas Bea Cukai yang cocok dengan filter saat ini.
                            <div class="text-xs mt-1">Isi nama PFPD / PPDE / Pemeriksa Barang melalui kolom <strong>PETUGAS</strong> di menu Manage Shipments.</div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
