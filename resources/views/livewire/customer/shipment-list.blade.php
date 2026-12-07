<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold text-gray-800">My Shipments</h2>
            <p class="text-gray-500 text-sm">Manage and track your ongoing shipment orders.</p>
        </div>
        
        @if(auth()->user()->canEditCustomerPortal())
        <a href="{{ route('customer.shipments.create') }}" class="bg-m2b-primary hover:bg-blue-900 text-white px-6 py-3 rounded-lg font-bold shadow-md transition transform hover:-translate-y-0.5 flex items-center gap-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
            Create New Booking
        </a>
        @else
        <span class="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-bold bg-amber-50 text-amber-800 border border-amber-200">
            👁️ Mode View-Only — Pembuatan booking dilakukan oleh PIC Full Access
        </span>
        @endif
    </div>

    {{-- Search Bar --}}
    <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-100 flex items-center gap-4">
        <div class="relative flex-1">
            <input wire:model.live="search" type="text" placeholder="Cari No. Shipment, Origin, Destination..." class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-lg focus:outline-none focus:border-m2b-primary transition">
            <svg class="w-5 h-5 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
        </div>
    </div>

    {{-- Table --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-gray-50 text-gray-600 font-bold uppercase text-xs border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-4">Ref Number / Route</th>
                        <th class="px-6 py-4">Service Info</th>
                        <th class="px-6 py-4">Cargo / HS Code</th>
                        <th class="px-6 py-4">Est. Arrival</th>
                        <th class="px-6 py-4">Status</th>
                        <th class="px-6 py-4 text-center">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($shipments as $shipment)
                    <tr class="hover:bg-blue-50 transition duration-150">
                        {{-- Ref No & Route --}}
                        <td class="px-6 py-4">
                            <div class="font-bold text-m2b-primary text-base flex items-center gap-2">
                                {{ $shipment->awb_number }}
                                @if(($shipment->unread_admin_count ?? 0) > 0)
                                <span class="inline-flex items-center gap-1 bg-red-500 text-white text-[10px] font-bold px-2 py-0.5 rounded-full animate-pulse" title="Ada balasan baru dari tim M2B">
                                    💬 {{ $shipment->unread_admin_count }} balasan
                                </span>
                                @endif
                                @if(($shipment->doc_requested_count ?? 0) > 0)
                                <span class="inline-flex items-center gap-1 bg-m2b-accent text-white text-[10px] font-bold px-2 py-0.5 rounded-full animate-pulse" title="Tim M2B meminta dokumen dari Anda">
                                    📄 {{ $shipment->doc_requested_count }} dokumen diminta
                                </span>
                                @endif
                            </div>
                            <div class="text-xs text-gray-500 mt-1 flex items-center gap-1">
                                <span>{{ $shipment->origin }}</span>
                                <svg class="w-3 h-3 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"></path></svg>
                                <span>{{ $shipment->destination }}</span>
                            </div>
                        </td>

                        {{-- Service Info --}}
                        <td class="px-6 py-4">
                            <span class="capitalize font-medium text-gray-700">{{ $shipment->service_type }}</span>
                            <div class="text-xs text-gray-400 mt-0.5">{{ $shipment->container_mode }} • {{ $shipment->shipment_type }}</div>
                        </td>

                        {{-- Cargo / HS Code --}}
                        <td class="px-6 py-4 max-w-xs">
                            @php
                                $hsInfo = $shipment->hs_code ? \DB::table('hs_codes')->where('hs_code', $shipment->hs_code)->first() : null;
                                $displayCommodity = $shipment->commodity ?: ($hsInfo->description_id ?? ($hsInfo->description_en ?? null));
                            @endphp

                            @if($displayCommodity)
                                <div class="text-sm font-semibold text-gray-800 line-clamp-2 leading-snug" title="{{ $displayCommodity }}">
                                    {{ $displayCommodity }}
                                </div>
                            @else
                                <div class="text-xs text-gray-400 italic">
                                    {{ $shipment->container_info ? 'Muatan: ' . $shipment->container_info : 'Tanpa deskripsi barang' }}
                                </div>
                            @endif

                            @if($shipment->hs_code)
                                <div x-data="{ showTip: false }" class="relative inline-block mt-1">
                                    <div @mouseenter="showTip = true" @mouseleave="showTip = false" 
                                         class="text-xs font-mono font-bold text-blue-600 bg-blue-50 px-1.5 py-0.5 rounded border border-blue-200 cursor-help inline-flex items-center gap-1">
                                        <span>HS: {{ $shipment->hs_code }}</span>
                                        @if($hsInfo)
                                        <svg class="w-3 h-3 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                        </svg>
                                        @endif
                                    </div>
                                    @if($hsInfo)
                                    <div x-show="showTip" x-cloak 
                                         x-transition:enter="transition ease-out duration-200"
                                         x-transition:enter-start="opacity-0 transform scale-95"
                                         x-transition:enter-end="opacity-100 transform scale-100"
                                         class="absolute z-50 bottom-full left-0 mb-2 w-72 p-3 bg-gray-900 text-white text-xs rounded-lg shadow-xl pointer-events-none">
                                        <div class="font-bold text-yellow-300 mb-1">{{ $shipment->hs_code }}</div>
                                        <div class="mb-2">
                                            <div class="text-gray-300 text-[10px] uppercase tracking-wide">Indonesia:</div>
                                            <div class="text-white">{{ $hsInfo->description_id ?: '-' }}</div>
                                        </div>
                                        <div>
                                            <div class="text-gray-300 text-[10px] uppercase tracking-wide">English:</div>
                                            <div class="text-gray-200 italic">{{ $hsInfo->description_en ?: '-' }}</div>
                                        </div>
                                        @if($hsInfo->import_duty)
                                        <div class="mt-2 pt-2 border-t border-gray-700 flex gap-3">
                                            <span class="text-green-400">BM: {{ $hsInfo->import_duty }}{{ is_numeric($hsInfo->import_duty) ? '%' : '' }}</span>
                                            @if($hsInfo->export_duty && $hsInfo->export_duty != '-')
                                            <span class="text-orange-400">BK: {{ $hsInfo->export_duty }}</span>
                                            @endif
                                        </div>
                                        @endif
                                    </div>
                                    @endif
                                </div>
                            @endif
                        </td>

                        {{-- Est Arrival --}}
                        <td class="px-6 py-4">
                            @if($shipment->estimated_arrival)
                                <div class="font-mono text-gray-600">{{ \Carbon\Carbon::parse($shipment->estimated_arrival)->format('d M Y') }}</div>
                                @if(($latestEta = $shipment->etaRevisions->first()))
                                <a href="{{ route('customer.shipment.show', $shipment->id) }}" class="inline-flex items-center gap-1 mt-1 text-[10px] font-bold text-amber-700 hover:underline">
                                    🕘 {{ $shipment->etaRevisions->count() }}× revisi · terakhir {{ $latestEta->change_days > 0 ? '+' : '' }}{{ $latestEta->change_days }} hari
                                </a>
                                @endif
                            @else
                                <span class="text-gray-400 italic text-xs">TBA</span>
                            @endif
                        </td>

                        {{-- STATUS COLUMN (CLEAN VERSION) --}}
                        <td class="px-6 py-4 align-top">
                            <div class="flex flex-col items-start gap-2">
                                {{-- 1. Status Utama --}}
                                @php
                                    $st = strtolower($shipment->status);
                                    $isReExportDone = $shipment->isCompletedAsReExport();
                                    $lane = $shipment->lane_status ?: $shipment->computeLaneStatusFromDocuments();
                                @endphp

                                <span class="px-3 py-1 rounded-full text-xs font-bold border whitespace-nowrap
                                    @if($isReExportDone) bg-amber-100 text-amber-800 border-amber-300
                                    @elseif($st == 'completed') bg-green-100 text-green-800 border-green-200
                                    @elseif($st == 're_export') bg-rose-100 text-rose-800 border-rose-200
                                    @elseif($st == 'pending') bg-yellow-100 text-yellow-800 border-yellow-200
                                    @elseif($st == 'cancelled' || $st == 'cancel') bg-red-100 text-red-800 border-red-200
                                    @else bg-blue-100 text-blue-800 border-blue-200 @endif">
                                    {{ $isReExportDone ? '↩️ Selesai (Re-Ekspor)' : $shipment->getEffectiveStatusLabel() }}
                                </span>

                                {{-- 2. Status Jalur (Tampil jika lane_status sudah valid di database) --}}
                                @if($st !== 'pending' && !empty($lane))
                                    <div class="flex items-center gap-1.5 px-2 py-1 rounded border text-[10px] font-bold uppercase tracking-wider w-fit shadow-sm
                                        {{ $lane == 'green' ? 'bg-green-50 text-green-700 border-green-200' : 'bg-red-50 text-red-700 border-red-200' }}">
                                        <span class="text-xs">{{ $lane == 'green' ? '🟩' : '🟥' }}</span>
                                        <span>{{ $lane == 'green' ? 'Jalur Hijau' : 'Jalur Merah' }}</span>
                                    </div>
                                @endif
                            </div>
                        </td>

                        {{-- Action Button --}}
                        <td class="px-6 py-4 text-center">
                            <a href="{{ route('customer.shipment.show', $shipment->id) }}" class="inline-flex items-center gap-1 text-m2b-primary hover:text-blue-900 font-bold text-xs border border-blue-200 px-3 py-1.5 rounded-lg hover:bg-blue-50 transition shadow-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                Track & Docs
                            </a>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-12 text-center text-gray-500 bg-gray-50">
                            <div class="flex flex-col items-center">
                                <svg class="w-12 h-12 text-gray-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                <p class="text-base font-medium">No shipments found.</p>
                                <p class="text-xs mt-1 mb-4">You haven't created any bookings yet.</p>
                                @if(auth()->user()->canEditCustomerPortal())
                                <a href="{{ route('customer.shipments.create') }}" class="text-blue-600 hover:underline text-sm">Create your first booking</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        
        <div class="p-4 border-t border-gray-100 bg-gray-50">
            {{ $shipments->links() }}
        </div>
    </div>
</div>
