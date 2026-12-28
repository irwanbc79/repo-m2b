<div class="space-y-6">
    @section('header', 'Laporan / Analytics')

    {{-- Period Filter --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-4 space-y-3">
        <div class="flex flex-wrap items-center gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <label class="text-xs font-bold text-gray-500">PERIODE:</label>
                <input type="date" wire:model.live="startDate" class="border-gray-300 rounded-md shadow-sm text-sm">
                <span class="text-gray-400">s/d</span>
                <input type="date" wire:model.live="endDate" class="border-gray-300 rounded-md shadow-sm text-sm">
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                @php
                    $presets = [
                        'this_month'   => 'Bulan Ini',
                        'last_month'   => 'Bulan Lalu',
                        'this_quarter' => 'Kuartal Ini',
                        'this_year'    => 'Tahun Ini',
                        'last_year'    => 'Tahun Lalu',
                    ];
                @endphp
                @foreach($presets as $pKey => $pLabel)
                    <button type="button" wire:click="applyPeriodPreset('{{ $pKey }}')"
                        class="px-2.5 py-1.5 rounded-lg text-xs font-semibold border transition {{ ($periodPreset ?? '') === $pKey ? 'bg-blue-600 text-white border-blue-600 shadow-sm' : 'bg-gray-50 text-gray-600 border-gray-200 hover:bg-blue-50 hover:text-blue-700' }}">
                        {{ $pLabel }}
                    </button>
                @endforeach
            </div>
            <div class="flex-1"></div>
            <div class="flex items-center gap-2">
                <button wire:click="exportCSV" wire:loading.attr="disabled" class="bg-green-600 hover:bg-green-700 text-white px-3 py-2 rounded-lg text-sm font-bold flex items-center gap-1">
                    <span wire:loading.remove wire:target="exportCSV">📥 CSV</span>
                    <span wire:loading wire:target="exportCSV">⏳...</span>
                </button>
                <button wire:click="exportPDF" wire:loading.attr="disabled" class="bg-red-600 hover:bg-red-700 text-white px-3 py-2 rounded-lg text-sm font-bold flex items-center gap-1">
                    <span wire:loading.remove wire:target="exportPDF">📄 PDF</span>
                    <span wire:loading wire:target="exportPDF">⏳...</span>
                </button>
                <button onclick="window.print()" class="bg-gray-800 hover:bg-black text-white px-4 py-2 rounded-lg text-sm font-bold flex items-center gap-2">
                    🖨️ Cetak
                </button>
            </div>
        </div>
    </div>

    {{-- Tab Navigation --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="flex border-b overflow-x-auto">
            @php
                $tabs = [
                    'executive' => ['icon' => '📊', 'label' => 'Executive Summary'],
                    'financial' => ['icon' => '💰', 'label' => 'Keuangan'],
                    'operations' => ['icon' => '🚢', 'label' => 'Operasional'],
                    'customers' => ['icon' => '👥', 'label' => 'Customer'],
                    'vendors' => ['icon' => '🏭', 'label' => 'Vendor'],
                    'services' => ['icon' => '📦', 'label' => 'Layanan'],
                    'cargo' => ['icon' => '🏷️', 'label' => 'Barang & Kemasan'],
                    'officers' => ['icon' => '👮', 'label' => 'Petugas'],
                    'ceisa_tracking' => ['icon' => '🛃', 'label' => 'CEISA & Tracking'],
                ];
            @endphp
            @foreach($tabs as $key => $tab)
                <button wire:click="setTab('{{ $key }}')" 
                    class="px-6 py-4 text-sm font-medium whitespace-nowrap border-b-2 transition-colors {{ $activeTab === $key ? 'border-blue-600 text-blue-600 bg-blue-50' : 'border-transparent text-gray-500 hover:text-gray-700 hover:bg-gray-50' }}">
                    {{ $tab['icon'] }} {{ $tab['label'] }}
                </button>
            @endforeach
        </div>

        <div class="p-6">
            {{-- EXECUTIVE SUMMARY --}}
            @if($activeTab === 'executive')
                @include('livewire.admin.reports.executive', [
                    'kpi' => $kpi ?? [], 
                    'monthlyTrend' => $monthlyTrend ?? collect(),
                    'apAging' => $apAging ?? [],
                    'cashFlowForecast' => $cashFlowForecast ?? [],
                ])
            
            {{-- FINANCIAL --}}
            @elseif($activeTab === 'financial')
                @include('livewire.admin.reports.financial', [
                    'revenueByCustomer' => $revenueByCustomer ?? collect(),
                    'arAging' => $arAging ?? [],
                    'apByVendor' => $apByVendor ?? collect(),
                    'apFromVendorBills' => $apFromVendorBills ?? collect(),
                    'invoiceStatus' => $invoiceStatus ?? collect()
                ])
            
            {{-- OPERATIONS --}}
            @elseif($activeTab === 'operations')
                @include('livewire.admin.reports.operations', [
                    'shipments' => $shipments ?? collect(),
                    'byStatus' => $byStatus ?? collect(),
                    'byService' => $byService ?? collect(),
                    'byShipmentType' => $byShipmentType ?? collect(),
                    'topRoutes' => $topRoutes ?? collect(),
                    'summary' => $summary ?? [],
                    'customers' => $customers ?? collect()
                ])
            
            {{-- CUSTOMERS --}}
            @elseif($activeTab === 'customers')
                @include('livewire.admin.reports.customers', [
                    'customerPerformance' => $customerPerformance ?? collect(),
                    'newCustomers' => $newCustomers ?? 0,
                    'returningCustomers' => $returningCustomers ?? 0,
                    'totalCustomers' => $totalCustomers ?? 0
                ])
            
            {{-- VENDORS --}}
            @elseif($activeTab === 'vendors')
                @include('livewire.admin.reports.vendors', [
                    'vendorPerformance' => $vendorPerformance ?? collect(),
                    'byCategory' => $byCategory ?? collect(),
                    'totalVendors' => $totalVendors ?? 0
                ])
            
            {{-- SERVICES --}}
            @elseif($activeTab === 'services')
                @include('livewire.admin.reports.services', [
                    'servicePerformance' => $servicePerformance ?? collect(),
                    'shipmentTypePerformance' => $shipmentTypePerformance ?? collect(),
                    'containerAnalysis' => $containerAnalysis ?? collect(),
                    'topCommodities' => $topCommodities ?? collect()
                ])

            {{-- BARANG & KEMASAN --}}
            @elseif($activeTab === 'cargo')
                @include('livewire.admin.reports.cargo', [
                    'cargoSummary' => $cargoSummary ?? [],
                    'cargoDataQuality' => $cargoDataQuality ?? [],
                    'commodityBreakdown' => $commodityBreakdown ?? collect(),
                    'hsChapterBreakdown' => $hsChapterBreakdown ?? collect(),
                    'packageBreakdown' => $packageBreakdown ?? collect(),
                    'containerModeBreakdown' => $containerModeBreakdown ?? collect(),
                    'containerSizeCounts' => $containerSizeCounts ?? [],
                    'cargoDrilldown' => $cargoDrilldown ?? null,
                ])

            {{-- PETUGAS BEA CUKAI --}}
            @elseif($activeTab === 'officers')
                @include('livewire.admin.reports.officers', [
                    'officerStats' => $officerStats ?? collect(),
                    'docOfficerRanking' => $docOfficerRanking ?? collect(),
                    'goodsOfficerRanking' => $goodsOfficerRanking ?? collect(),
                    'officerSummary' => $officerSummary ?? [],
                    'officerMonthlyTrend' => $officerMonthlyTrend ?? [],
                    'officerAvailableYears' => $officerAvailableYears ?? collect(),
                    'selectedOfficerDetail' => $selectedOfficerDetail ?? null,
                    'officerMonthNames' => $officerMonthNames ?? [],
                ])

            {{-- CEISA 4.0 & LIVE VESSEL/AIR TRACKING --}}
            @elseif($activeTab === 'ceisa_tracking')
                @include('livewire.admin.reports.ceisa-tracking', [
                    'ceisaSummary' => $ceisaSummary ?? [],
                    'demurrageRadar' => $demurrageRadar ?? collect(),
                    'customerCeisaRows' => $customerCeisaRows ?? collect(),
                    'carrierScorecard' => $carrierScorecard ?? collect(),
                ])
            @endif
        </div>
    </div>

    {{-- Print Styles --}}
    <style>
        @media print {
            body * { visibility: hidden; }
            .space-y-6, .space-y-6 * { visibility: visible; }
            .space-y-6 { position: absolute; left: 0; top: 0; width: 100%; }
            button, [wire\:click] { display: none !important; }
        }
    </style>
</div>
