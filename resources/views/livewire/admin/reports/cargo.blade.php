<div class="space-y-6">
    <style>
        .cg-kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .cg-two-col {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
        }
        .cg-filter-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr 1fr auto;
            gap: 10px;
            align-items: center;
        }
        .cg-bar-track {
            width: 100%;
            height: 7px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
        }
        .cg-bar-fill {
            height: 100%;
            border-radius: 999px;
        }
        @media (max-width: 1024px) {
            .cg-kpi-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .cg-two-col { grid-template-columns: 1fr; }
            .cg-filter-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .cg-kpi-grid { grid-template-columns: 1fr; }
            .cg-filter-grid { grid-template-columns: 1fr; }
        }
    </style>

    {{-- Filter Bar --}}
    <div class="bg-gray-50 border border-gray-200 rounded-xl p-4">
        <div class="cg-filter-grid">
            <input wire:model.live.debounce.300ms="cargoSearch"
                type="text"
                placeholder="🔍 Cari komoditas, HS Code, kemasan, AWB/BL, customer..."
                class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm text-gray-700 focus:outline-none focus:border-blue-500">

            <select wire:model.live="cargoService" class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm text-gray-700">
                <option value="">Semua Service</option>
                <option value="import">Import</option>
                <option value="export">Export</option>
                <option value="domestic">Domestic</option>
            </select>

            <select wire:model.live="cargoShipmentType" class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm text-gray-700">
                <option value="">Semua Moda</option>
                <option value="sea">Sea (Laut)</option>
                <option value="air">Air (Udara)</option>
                <option value="land">Land (Darat)</option>
            </select>

            <select wire:model.live="cargoContainerMode" class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm text-gray-700">
                <option value="">FCL / LCL</option>
                <option value="FCL">FCL</option>
                <option value="LCL">LCL</option>
            </select>

            <select wire:model.live="cargoLane" class="w-full px-3 py-2 bg-white border border-gray-300 rounded-lg text-sm text-gray-700">
                <option value="">Semua Jalur</option>
                <option value="green">🟢 Jalur Hijau</option>
                <option value="red">🔴 Jalur Merah</option>
            </select>

            <button wire:click="resetCargoFilters"
                class="px-3 py-2 bg-white border border-gray-300 hover:bg-gray-100 text-gray-700 rounded-lg text-sm font-medium whitespace-nowrap">
                ↺ Reset
            </button>
        </div>
    </div>

    {{-- KPI Summary Cards --}}
    @php $s = $cargoSummary ?? []; @endphp
    <div class="cg-kpi-grid">
        <div class="rounded-xl p-5 text-white shadow-sm" style="background: linear-gradient(135deg, #0d9488, #0f766e);">
            <div class="text-xs font-semibold uppercase tracking-wider opacity-85">📦 Total Koli / Kemasan</div>
            <div class="text-3xl font-bold mt-2">{{ number_format($s['total_pieces'] ?? 0) }}</div>
            <div class="text-xs opacity-90 mt-1">
                {{ number_format($s['total_shipments'] ?? 0) }} shipment • Rata-rata {{ $s['avg_pieces'] ?? 0 }} koli/job
            </div>
        </div>

        <div class="rounded-xl p-5 text-white shadow-sm" style="background: linear-gradient(135deg, #2563eb, #1d4ed8);">
            <div class="text-xs font-semibold uppercase tracking-wider opacity-85">⚖️ Total Berat Kargo</div>
            <div class="text-3xl font-bold mt-2">{{ number_format($s['total_weight_kg'] ?? 0, 1) }} <span class="text-base font-medium">Kg</span></div>
            <div class="text-xs opacity-90 mt-1">
                ≈ {{ number_format($s['total_weight_ton'] ?? 0, 2) }} Ton
            </div>
        </div>

        <div class="rounded-xl p-5 text-white shadow-sm" style="background: linear-gradient(135deg, #7c3aed, #6d28d9);">
            <div class="text-xs font-semibold uppercase tracking-wider opacity-85">📐 Total Volume (CBM)</div>
            <div class="text-3xl font-bold mt-2">{{ number_format($s['total_volume_cbm'] ?? 0, 2) }} <span class="text-base font-medium">m³</span></div>
            <div class="text-xs opacity-90 mt-1">
                Densitas rata-rata: {{ number_format($s['cargo_density'] ?? 0, 1) }} Kg/CBM
            </div>
        </div>

        <div class="rounded-xl p-5 text-white shadow-sm" style="background: linear-gradient(135deg, #ea580c, #c2410c);">
            <div class="text-xs font-semibold uppercase tracking-wider opacity-85">🏷️ Komoditas &amp; Risiko Jalur</div>
            <div class="text-3xl font-bold mt-2">{{ number_format($s['unique_commodities'] ?? 0) }} <span class="text-base font-medium">Jenis</span></div>
            <div class="text-xs opacity-90 mt-1">
                {{ number_format($s['unique_hs_codes'] ?? 0) }} HS Code • 🔴 {{ $s['red_count'] ?? 0 }} Merah ({{ $s['red_rate'] ?? 0 }}%) / 🟢 {{ $s['green_count'] ?? 0 }} Hijau
            </div>
        </div>
    </div>

    {{-- Data Quality Alert (Kelengkapan Input Staf) --}}
    @php
        $dq = $cargoDataQuality ?? [];
        $totalMissing = ($dq['missing_hs_code'] ?? 0) + ($dq['missing_package_type'] ?? 0) + ($dq['missing_weight'] ?? 0) + ($dq['missing_volume'] ?? 0);
    @endphp
    @if(($s['total_shipments'] ?? 0) > 0 && $totalMissing > 0)
        <div class="bg-amber-50 border border-amber-200 rounded-xl px-4 py-3 text-xs text-amber-900 flex flex-wrap items-center gap-3">
            <span class="font-bold">⚠️ Cek Kelengkapan Data Operasional:</span>
            @if(($dq['missing_commodity'] ?? 0) > 0)
                <span class="px-2 py-0.5 bg-white border border-amber-200 rounded font-medium">{{ $dq['missing_commodity'] }} tanpa Komoditas</span>
            @endif
            @if(($dq['missing_hs_code'] ?? 0) > 0)
                <span class="px-2 py-0.5 bg-white border border-amber-200 rounded font-medium">{{ $dq['missing_hs_code'] }} tanpa HS Code</span>
            @endif
            @if(($dq['missing_package_type'] ?? 0) > 0)
                <span class="px-2 py-0.5 bg-white border border-amber-200 rounded font-medium">{{ $dq['missing_package_type'] }} tanpa Jenis Kemasan</span>
            @endif
            @if(($dq['missing_weight'] ?? 0) > 0)
                <span class="px-2 py-0.5 bg-white border border-amber-200 rounded font-medium">{{ $dq['missing_weight'] }} tanpa Berat</span>
            @endif
            @if(($dq['missing_volume'] ?? 0) > 0)
                <span class="px-2 py-0.5 bg-white border border-amber-200 rounded font-medium">{{ $dq['missing_volume'] }} tanpa Volume/CBM</span>
            @endif
        </div>
    @endif

    {{-- Drill-Down Panel (Muncul jika user klik salah satu Komoditas atau Jenis Kemasan) --}}
    @if(!empty($cargoDrilldown))
        <div class="bg-blue-50/70 border border-blue-200 rounded-xl overflow-hidden">
            <div class="px-5 py-3 bg-blue-100/70 border-b border-blue-200 flex items-center justify-between gap-3">
                <div>
                    <span class="text-xs font-bold uppercase tracking-wider text-blue-700">
                        Detail Shipment — {{ $cargoDrilldown['type'] === 'commodity' ? 'Komoditas' : 'Jenis Kemasan' }}
                    </span>
                    <h3 class="text-base font-bold text-gray-800">
                        {{ $cargoDrilldown['label'] }} ({{ count($cargoDrilldown['shipments']) }} shipment)
                    </h3>
                </div>
                <button wire:click="clearCargoDrilldown"
                    class="px-3 py-1.5 bg-white border border-blue-200 hover:bg-blue-50 text-blue-700 rounded-lg text-xs font-semibold">
                    ✕ Tutup Detail
                </button>
            </div>
            <div class="overflow-x-auto bg-white">
                <table class="w-full text-xs text-left">
                    <thead class="bg-gray-50 text-gray-500 uppercase border-b">
                        <tr>
                            <th class="px-4 py-2.5">Ref / AWB / BL</th>
                            <th class="px-4 py-2.5">Tanggal</th>
                            <th class="px-4 py-2.5">Customer</th>
                            <th class="px-4 py-2.5">Service &amp; Rute</th>
                            <th class="px-4 py-2.5">Komoditas / HS</th>
                            <th class="px-4 py-2.5">Kemasan</th>
                            <th class="px-4 py-2.5 text-right">Koli</th>
                            <th class="px-4 py-2.5 text-right">Berat (Kg)</th>
                            <th class="px-4 py-2.5 text-right">CBM</th>
                            <th class="px-4 py-2.5 text-center">Jalur</th>
                            <th class="px-4 py-2.5 text-right">Profit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($cargoDrilldown['shipments'] as $sh)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-2.5 font-semibold text-blue-600 whitespace-nowrap">{{ $sh['ref'] }}</td>
                                <td class="px-4 py-2.5 text-gray-500 whitespace-nowrap">{{ $sh['date'] }}</td>
                                <td class="px-4 py-2.5 font-medium text-gray-800">{{ $sh['customer'] }}</td>
                                <td class="px-4 py-2.5 text-gray-600">
                                    <span class="font-semibold">{{ $sh['service_type'] }}</span> • {{ $sh['route'] }}
                                </td>
                                <td class="px-4 py-2.5">
                                    <div class="font-medium text-gray-800">{{ $sh['commodity'] }}</div>
                                    <div class="text-gray-400">HS: {{ $sh['hs_code'] }}</div>
                                </td>
                                <td class="px-4 py-2.5 text-gray-700">{{ $sh['package_type'] }}</td>
                                <td class="px-4 py-2.5 text-right font-medium">{{ number_format($sh['pieces']) }}</td>
                                <td class="px-4 py-2.5 text-right">{{ number_format($sh['weight'], 1) }}</td>
                                <td class="px-4 py-2.5 text-right">{{ number_format($sh['volume'], 2) }}</td>
                                <td class="px-4 py-2.5 text-center">
                                    @if($sh['lane_status'] === 'red')
                                        <span class="px-2 py-0.5 rounded bg-red-100 text-red-700 font-semibold">Merah</span>
                                    @elseif($sh['lane_status'] === 'green')
                                        <span class="px-2 py-0.5 rounded bg-green-100 text-green-700 font-semibold">Hijau</span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 text-right font-semibold {{ $sh['profit'] >= 0 ? 'text-green-600' : 'text-red-600' }}">
                                    Rp {{ number_format($sh['profit'], 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Section 1: Analisa Komoditas & HS Code --}}
    <div class="bg-white border border-gray-200 rounded-xl overflow-hidden shadow-sm">
        <div class="px-5 py-4 border-b border-gray-100 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-base font-bold text-gray-800">🏷️ Analisa Komoditas, HS Code &amp; Risiko Jalur</h3>
                <p class="text-xs text-gray-500">Klik baris komoditas untuk melihat daftar shipment detailnya.</p>
            </div>
            <span class="text-xs text-gray-400">{{ count($commodityBreakdown ?? []) }} komoditas tercatat</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-xs text-gray-500 uppercase border-b">
                    <tr>
                        <th class="px-4 py-3">Komoditas</th>
                        <th class="px-4 py-3">HS Code</th>
                        <th class="px-4 py-3 text-center">Shipment</th>
                        <th class="px-4 py-3 text-right">Koli</th>
                        <th class="px-4 py-3 text-right">Berat (Kg)</th>
                        <th class="px-4 py-3 text-right">CBM</th>
                        <th class="px-4 py-3 text-center">Jalur (M/H)</th>
                        <th class="px-4 py-3 text-right">Revenue</th>
                        <th class="px-4 py-3 text-right">Profit</th>
                        <th class="px-4 py-3 text-right">Margin</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($commodityBreakdown ?? [] as $item)
                        @php $isSelected = $selectedCargoType === 'commodity' && $selectedCargoKey === $item['key']; @endphp
                        <tr wire:click="selectCargoDrilldown('commodity', '{{ addslashes($item['key']) }}')"
                            class="cursor-pointer transition {{ $isSelected ? 'bg-blue-50' : 'hover:bg-gray-50' }}">
                            <td class="px-4 py-3 font-semibold text-gray-800">{{ $item['commodity'] }}</td>
                            <td class="px-4 py-3 text-xs text-gray-600 font-mono">{{ $item['hs_display'] }}</td>
                            <td class="px-4 py-3 text-center font-bold text-gray-700">{{ number_format($item['shipment_count']) }}</td>
                            <td class="px-4 py-3 text-right text-gray-700">{{ number_format($item['pieces']) }}</td>
                            <td class="px-4 py-3 text-right text-gray-700">{{ number_format($item['weight'], 1) }}</td>
                            <td class="px-4 py-3 text-right text-gray-700">{{ number_format($item['volume'], 2) }}</td>
                            <td class="px-4 py-3 text-center whitespace-nowrap text-xs">
                                @if($item['red_count'] > 0 || $item['green_count'] > 0)
                                    <span class="px-1.5 py-0.5 rounded bg-red-100 text-red-700 font-semibold">{{ $item['red_count'] }}</span>
                                    /
                                    <span class="px-1.5 py-0.5 rounded bg-green-100 text-green-700 font-semibold">{{ $item['green_count'] }}</span>
                                    @if($item['red_rate'] > 0)
                                        <span class="text-red-600 ml-1">({{ $item['red_rate'] }}%)</span>
                                    @endif
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right text-gray-700">Rp {{ number_format($item['revenue'], 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right font-semibold {{ $item['profit'] >= 0 ? 'text-green-600' : 'text-red-600' }}">
                                Rp {{ number_format($item['profit'], 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-right text-xs font-semibold text-gray-600">{{ $item['margin'] }}%</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-8 text-center text-gray-400 text-sm">
                                Tidak ada data komoditas pada periode &amp; filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Section 2: Jenis Kemasan + Bab HS & Kontainer --}}
    <div class="cg-two-col">
        {{-- Distribusi Jenis Kemasan --}}
        <div class="bg-white border border-gray-200 rounded-xl overflow-hidden shadow-sm">
            <div class="px-5 py-4 border-b border-gray-100">
                <h3 class="text-base font-bold text-gray-800">📦 Distribusi Jenis Kemasan</h3>
                <p class="text-xs text-gray-500">Ejaan kemasan dinormalisasi otomatis (CTN/Carton → Carton). Klik untuk detail.</p>
            </div>
            <div class="p-4 space-y-3">
                @forelse($packageBreakdown ?? [] as $pkg)
                    @php $isSelected = $selectedCargoType === 'package' && $selectedCargoKey === $pkg['key']; @endphp
                    <div wire:click="selectCargoDrilldown('package', '{{ addslashes($pkg['key']) }}')"
                        class="p-3 rounded-lg border cursor-pointer transition {{ $isSelected ? 'bg-teal-50 border-teal-300' : 'bg-gray-50/60 border-gray-200 hover:bg-gray-50' }}">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <span class="font-semibold text-sm text-gray-800">{{ $pkg['package_type'] }}</span>
                            <span class="text-xs font-bold text-teal-700">
                                {{ number_format($pkg['shipment_count']) }} shipment ({{ $pkg['share_pct'] }}%)
                            </span>
                        </div>
                        <div class="cg-bar-track mb-2">
                            <div class="cg-bar-fill" style="width: {{ min(100, max(3, $pkg['share_pct'])) }}%; background: #0d9488;"></div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600">
                            <span>Koli: <strong>{{ number_format($pkg['pieces']) }}</strong></span>
                            <span>Berat: <strong>{{ number_format($pkg['weight'], 1) }} Kg</strong></span>
                            <span>CBM: <strong>{{ number_format($pkg['volume'], 2) }}</strong></span>
                            <span>Rata-rata: <strong>{{ number_format($pkg['avg_weight_per_piece'], 1) }} Kg/koli</strong></span>
                        </div>
                    </div>
                @empty
                    <div class="py-8 text-center text-gray-400 text-sm">Belum ada data kemasan.</div>
                @endforelse
            </div>
        </div>

        {{-- Kolom Kanan: Moda/Kontainer + Ringkasan Bab HS --}}
        <div class="space-y-5">
            {{-- Moda & Kontainer --}}
            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden shadow-sm">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="text-base font-bold text-gray-800">🚢 Rekap Moda &amp; Kontainer</h3>
                    <p class="text-xs text-gray-500">Perbandingan FCL, LCL, dan ukuran kontainer yang digunakan.</p>
                </div>
                <div class="p-4 space-y-3">
                    @forelse($containerModeBreakdown ?? [] as $cm)
                        <div>
                            <div class="flex items-center justify-between text-xs mb-1">
                                <span class="font-bold text-gray-800">{{ $cm['mode'] }}</span>
                                <span class="text-gray-600">
                                    <strong>{{ number_format($cm['shipment_count']) }}</strong> shipment ({{ $cm['share_pct'] }}%) •
                                    {{ number_format($cm['weight'], 0) }} Kg • {{ number_format($cm['volume'], 1) }} CBM
                                </span>
                            </div>
                            <div class="cg-bar-track">
                                <div class="cg-bar-fill" style="width: {{ min(100, max(3, $cm['share_pct'])) }}%; background: #2563eb;"></div>
                            </div>
                        </div>
                    @empty
                        <div class="py-4 text-center text-gray-400 text-sm">Belum ada data moda/kontainer.</div>
                    @endforelse

                    @if(!empty($containerSizeCounts))
                        <div class="pt-3 border-t border-gray-100">
                            <div class="text-xs font-semibold text-gray-500 mb-2">Ukuran Kontainer Terdeteksi:</div>
                            <div class="flex flex-wrap gap-2">
                                @foreach($containerSizeCounts as $size => $qty)
                                    <span class="px-3 py-1 rounded-lg bg-blue-50 border border-blue-200 text-blue-800 text-xs font-bold">
                                        {{ $size }}: {{ $qty }} unit
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Ringkasan Bab HS (2 Digit) --}}
            <div class="bg-white border border-gray-200 rounded-xl overflow-hidden shadow-sm">
                <div class="px-5 py-4 border-b border-gray-100">
                    <h3 class="text-base font-bold text-gray-800">📚 Ringkasan per Bab HS (2 Digit)</h3>
                    <p class="text-xs text-gray-500">Peta sektor komoditas utama yang ditangani M2B.</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead class="bg-gray-50 text-gray-500 uppercase border-b">
                            <tr>
                                <th class="px-4 py-2.5">Bab HS</th>
                                <th class="px-4 py-2.5 text-center">Shipment</th>
                                <th class="px-4 py-2.5 text-right">Berat (Kg)</th>
                                <th class="px-4 py-2.5 text-center">% Merah</th>
                                <th class="px-4 py-2.5 text-right">Revenue</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse($hsChapterBreakdown ?? [] as $ch)
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-2.5 font-bold text-gray-800">{{ $ch['chapter'] }}</td>
                                    <td class="px-4 py-2.5 text-center font-semibold">{{ number_format($ch['shipment_count']) }}</td>
                                    <td class="px-4 py-2.5 text-right">{{ number_format($ch['weight'], 1) }}</td>
                                    <td class="px-4 py-2.5 text-center">
                                        @if($ch['red_count'] > 0)
                                            <span class="px-2 py-0.5 rounded bg-red-100 text-red-700 font-semibold">{{ $ch['red_rate'] }}%</span>
                                        @else
                                            <span class="text-green-600 font-medium">0%</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-right text-gray-700">Rp {{ number_format($ch['revenue'], 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-6 text-center text-gray-400">Belum ada data Bab HS.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
