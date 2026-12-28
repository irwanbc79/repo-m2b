@php
    use App\Models\Shipment;
    
    // Helper function
    if (!function_exists('hasKeyword')) {
        function hasKeyword($haystack, $needles) {
            if (empty($haystack) || empty($needles)) return false;
            foreach ($haystack as $item) {
                foreach ($needles as $needle) {
                    if (str_contains(strtolower($item), strtolower($needle))) return true;
                }
            }
            return false;
        }
    }
    
    // Logic tracker visual
    $serviceType = strtolower($shipment->service_type ?? 'domestic');
    $statusFlow = Shipment::getStatusFlow($serviceType);
    
    // Filter hanya status non-optional
    $mainSteps = collect($statusFlow)->filter(fn($s) => !($s['optional'] ?? false))->values();
    $steps = $mainSteps->pluck('label')->toArray();
    
    // Helper: cek dokumen
    $docs = $shipment->documents->pluck('description')->map(fn($i) => strtolower($i ?? ''))->toArray();
    $hasDoc = function($keywords) use ($docs) {
        foreach ($docs as $doc) {
            foreach ((array)$keywords as $kw) {
                if (str_contains($doc, strtolower($kw))) return true;
            }
        }
        return false;
    };
    
    // Tentukan current step berdasarkan DOKUMEN
    $currentStep = 1;
    
    if ($serviceType === 'import') {
        if ($hasDoc(['bill of lading', 'bl', 'invoice', 'packing list'])) $currentStep = 2;
        if ($hasDoc(['manifest', 'bc 1.1', 'bc1.1'])) $currentStep = 3;
        if ($hasDoc(['billing', 'ebilling', 'pungutan'])) $currentStep = 4;
        if ($hasDoc(['sppb', 'pengeluaran', 'released'])) $currentStep = 5;
        if ($hasDoc(['sp2', 'surat jalan', 'delivery'])) $currentStep = 6;
        if ($shipment->status === 'completed') $currentStep = 7;
    } elseif ($serviceType === 'export') {
        if ($hasDoc(['invoice', 'packing list', 'si', 'shipping instruction'])) $currentStep = 2;
        if ($hasDoc(['peb', 'bc 3.0', 'bc3.0'])) $currentStep = 3;
        if ($hasDoc(['npe', 'persetujuan ekspor'])) $currentStep = 4;
        if ($hasDoc(['bl final', 'on board', 'shipped']) || $shipment->status === 'on_board') $currentStep = 5;
        if ($shipment->status === 'completed') $currentStep = 6;
    } else {
        if ($hasDoc(['pickup', 'tanda terima', 'penjemputan'])) $currentStep = 2;
        if ($hasDoc(['manifest', 'resi', 'transit'])) $currentStep = 3;
        if ($hasDoc(['surat jalan', 'delivery', 'antar'])) $currentStep = 4;
        if ($shipment->status === 'completed') $currentStep = 5;
    }
    
    // Label status deskriptif
    $stepLabels = array_column($mainSteps->toArray(), 'label');
    $currentStepLabel = $stepLabels[$currentStep - 1] ?? 'Booking';
@endphp

<div class="space-y-6">
    {{-- Header --}}
    <div class="flex items-center gap-2 text-sm text-gray-500">
        <a href="{{ route('customer.shipments.index') }}" class="hover:text-m2b-primary transition">Shipments</a>
        <span>/</span>
        <span class="font-bold text-gray-800">{{ $shipment->awb_number }}</span>
    </div>

    @if (session()->has('message'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative flex items-center gap-2">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            {{ session('message') }}
        </div>
    @endif

    {{-- ⚠️ NOTIFIKASI KUAT: dokumen yang diminta staf M2B untuk shipment INI --}}
    @php $reqDocs = $this->myRequirements->where('status', 'requested'); @endphp
    @if($reqDocs->isNotEmpty())
    <div class="relative overflow-hidden rounded-xl border-2 border-red-300 bg-gradient-to-r from-red-50 via-white to-white shadow-md ring-1 ring-red-100">
        <div class="absolute left-0 top-0 bottom-0 w-1.5 bg-m2b-accent animate-pulse"></div>
        <div class="p-5 flex items-start gap-4">
            <div class="shrink-0 p-3 bg-red-100 rounded-xl text-m2b-accent">
                <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"></path></svg>
            </div>
            <div class="flex-1 min-w-0">
                <h3 class="text-base font-black text-red-800">Tim M2B meminta {{ $reqDocs->count() }} dokumen dari Anda</h3>
                <p class="text-sm text-red-700/90 mt-0.5">Mohon segera dilengkapi agar proses pengiriman dapat berlanjut. 🙏</p>
                <ul class="mt-3 flex flex-wrap gap-2">
                    @foreach($reqDocs as $req)
                        <li class="inline-flex items-center gap-1.5 bg-white border border-red-200 text-red-800 text-xs font-semibold px-2.5 py-1.5 rounded-lg shadow-sm">
                            <span class="w-2 h-2 rounded-full bg-m2b-accent"></span>
                            {{ $req->doc_type }}
                            @if($req->due_date)
                                <span class="text-[10px] font-bold {{ \Carbon\Carbon::parse($req->due_date)->isPast() ? 'text-red-600' : 'text-red-500/80' }}">• tenggat {{ \Carbon\Carbon::parse($req->due_date)->format('d M Y') }}</span>
                            @endif
                            @if(auth()->user()->canEditCustomerPortal())
                            <button type="button" wire:click="pilihUntukUpload({{ $req->id }})" class="ml-1 text-m2b-primary hover:text-m2b-accent underline decoration-dotted">Upload</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @php $notes = $reqDocs->pluck('note')->filter()->unique(); @endphp
                @if($notes->isNotEmpty())
                    <p class="mt-2.5 text-xs text-gray-500 italic">📝 Catatan tim M2B: {{ $notes->implode(' · ') }}</p>
                @endif
            </div>
        </div>
    </div>
    @endif

    {{-- KARTU 1: VISUAL TRACKER (Separuh Atas) --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-m2b-primary p-6 text-white flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-black tracking-tight">{{ $shipment->awb_number }}</h1>
                    @if($shipment->hasSpecialCustomsRegime())
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $shipment->getCustomsRegimeBadgeClass() }}">
                            {{ $shipment->getCustomsRegimeShortLabel() }}
                        </span>
                    @endif
                </div>
                <p class="text-blue-200 text-sm mt-1 flex items-center gap-2">
                    <span class="font-bold">{{ $shipment->origin }}</span>
                    <svg class="w-4 h-4 opacity-70" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
                    <span class="font-bold">{{ $shipment->destination }}</span>
                </p>
            </div>
            <div class="flex flex-col items-end gap-1.5">
                <span class="text-xs uppercase tracking-widest text-blue-300">Status</span>
                <div class="flex items-center gap-2">
                    <span class="px-3 py-1 rounded text-sm font-bold border capitalize {{ $shipment->isCompletedAsReExport() ? 'bg-amber-400 text-slate-950 border-amber-300' : 'bg-white/10 border-white/20' }}">
                        {{ $shipment->isCompletedAsReExport() ? '↩️ Selesai (Re-Ekspor)' : ($currentStepLabel ?? str_replace('_', ' ', $shipment->status)) }}
                    </span>
                    @php
                        $custLane = $shipment->lane_status ?: $shipment->computeLaneStatusFromDocuments();
                    @endphp
                    @if(!empty($custLane) && strtolower($shipment->status) !== 'pending')
                        <span class="px-2.5 py-1 rounded text-xs font-bold uppercase tracking-wider flex items-center gap-1 shadow-sm {{ $custLane === 'red' ? 'bg-red-600 text-white' : 'bg-green-500 text-white' }}">
                            {{ $custLane === 'red' ? '🔴 Jalur Merah' : '🟢 Jalur Hijau' }}
                        </span>
                    @endif
                </div>
            </div>
        </div>

        @if($shipment->isCompletedAsReExport())
        <div class="px-6 py-4 bg-amber-50 border-b border-amber-200 flex items-start gap-3">
            <span class="text-xl shrink-0">↩️</span>
            <div class="text-xs text-amber-900 leading-relaxed">
                <p class="font-black uppercase tracking-wide text-amber-950">Status Penyelesaian: Re-Ekspor ke Negara Asal</p>
                <p class="mt-0.5">
                    Pengiriman impor ini <strong>tidak mendapatkan persetujuan pengeluaran (SPPB) untuk beredar bebas di Indonesia</strong>, dan telah diselesaikan melalui prosedur <strong>Re-Ekspor</strong> (dikembalikan ke negara asal / luar daerah pabean).
                </p>
            </div>
        </div>
        @endif

        {{-- LOGIC TRACKER --}}
        <div class="p-8 border-b border-gray-100 overflow-x-auto">
            <div class="min-w-[700px]"> 
                <div class="relative mt-6 mb-2">
                    <div class="absolute top-1/2 left-0 w-full h-1 bg-gray-200 -translate-y-1/2 rounded-full z-0"></div>
                    <div class="absolute top-1/2 left-0 h-1 bg-m2b-accent -translate-y-1/2 rounded-full z-0 transition-all duration-1000 ease-out" style="width: {{ ($currentStep - 1) / (count($steps) - 1) * 100 }}%"></div>
                    <div class="relative z-10 flex justify-between w-full">
                        @foreach($steps as $index => $label)
                            @php $stepNum = $index + 1; @endphp
                            <div class="flex flex-col items-center gap-3 w-32">
                                <div class="w-8 h-8 rounded-full flex items-center justify-center border-2 font-bold text-xs transition-all duration-500 shadow-sm {{ $currentStep >= $stepNum ? 'bg-m2b-accent border-m2b-accent text-white scale-110' : 'bg-white border-gray-300 text-gray-400' }}">
                                    {{ $currentStep > $stepNum ? '✓' : $stepNum }}
                                </div>
                                <div class="text-center">
                                    <p class="text-[10px] font-bold uppercase tracking-wide {{ $currentStep >= $stepNum ? 'text-m2b-primary' : 'text-gray-400' }}">{{ $label }}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- 🚢 / ✈️ LACAK POSISI KAPAL, KONTAINER & KARGO UDARA (Read-Only untuk Customer) --}}
    @php
        $ctPayload = is_array($shipment->tracking_payload) ? $shipment->tracking_payload : [];
        $ctEvents = (array) ($ctPayload['events'] ?? []);
        $ctVessels = (array) ($ctPayload['vessels'] ?? []);
        $ctMapPoints = (array) ($ctPayload['map_points'] ?? []);
        $ctAllContainers = (array) ($ctPayload['all_containers'] ?? []);
        $ctIsAir = ($ctPayload['mode'] ?? '') === 'air' || strtolower((string) ($shipment->shipment_type ?? '')) === 'air';
        $ctProgress = (int) ($ctPayload['progress'] ?? 0);
        $ctPodName = $ctPayload['pod']['name'] ?? $shipment->destination ?? ($ctIsAir ? 'Bandara Tujuan' : 'Pelabuhan Tujuan');
        $ctLatestVessel = !empty($ctVessels) ? end($ctVessels) : null;
        $ctFriendlyStatus = $ctIsAir
            ? (!empty($ctPayload['pod_is_actual']) ? ('Tiba di ' . $ctPodName) : 'Dalam Penerbangan')
            : ($shipment->tracking_discharged_at
                ? ('Sudah Bongkar di ' . $ctPodName)
                : (($ctPayload['status'] ?? '') === 'delivered' ? 'Terkirim' : 'Dalam Perjalanan Laut'));
    @endphp
    @if(!empty($ctEvents))
    <div class="bg-white rounded-xl shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-6 py-4 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="font-black text-slate-900 text-sm flex items-center gap-2">
                    <span>{{ $ctIsAir ? '✈️' : '🚢' }}</span> {{ $ctIsAir ? 'Lacak Posisi Kargo Udara' : 'Lacak Posisi Kapal & Kontainer' }}
                </h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    {{ $ctIsAir ? 'MAWB' : 'Kontainer / B/L' }} <b class="font-mono text-slate-800">{{ $shipment->tracking_container_no }}</b>
                    @if($shipment->tracking_equipment) · {{ $shipment->tracking_equipment }} @endif
                    @if($shipment->tracking_carrier_name) · {{ $shipment->tracking_carrier_name }} @endif
                </p>
                @if(!$ctIsAir && count($ctAllContainers) > 1)
                    <div class="flex flex-wrap items-center gap-1 mt-1.5">
                        @foreach($ctAllContainers as $cNo)
                            <span class="font-mono text-[10px] font-bold px-2 py-0.5 rounded bg-blue-50 text-blue-800 border border-blue-200">{{ $cNo }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                @if($ctProgress > 0)
                <div class="flex items-center gap-2">
                    <div class="w-24 bg-slate-200 rounded-full overflow-hidden" style="height: 8px;">
                        <div class="bg-emerald-500 h-full rounded-full" style="width: {{ min(100, $ctProgress) }}%;"></div>
                    </div>
                    <span class="text-[11px] font-bold text-slate-600">{{ $ctProgress }}%</span>
                </div>
                @endif
                <span class="text-xs font-extrabold px-3 py-1 rounded-full {{ ($shipment->tracking_discharged_at || !empty($ctPayload['pod_is_actual'])) ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-blue-100 text-blue-800 border border-blue-200' }}">
                    {{ $ctFriendlyStatus }}
                </span>
            </div>
        </div>

        <div class="p-6 grid grid-cols-1 lg:grid-cols-12 gap-5">
            {{-- Kiri: Peta Rute Kapal + Info Kapal Terkini --}}
            <div class="lg:col-span-7 space-y-3">
                @if(count($ctMapPoints) >= 2)
                <div wire:ignore
                     x-data="{
                        initCustMap() {
                            const pts = @js($ctMapPoints);
                            const render = () => {
                                if (!window.L || !this.$refs.custMapBox) return;
                                if (this.$refs.custMapBox._leaflet_id) return;
                                const map = L.map(this.$refs.custMapBox, { scrollWheelZoom: false, attributionControl: true });
                                L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                    maxZoom: 18,
                                    attribution: '&copy; OpenStreetMap contributors'
                                }).addTo(map);
                                const latlngs = pts.map(p => [p.lat, p.lng]);
                                L.polyline(latlngs, { color: '#0F2C59', weight: 3, dashArray: '6, 6', opacity: 0.9 }).addTo(map);
                                pts.forEach(p => {
                                    const color = p.role === 'POD' ? '#059669' : (p.role === 'POL' ? '#2563EB' : '#D97706');
                                    const label = p.role === 'POL' ? 'Asal' : (p.role === 'POD' ? 'Tujuan' : 'Transit');
                                    L.circleMarker([p.lat, p.lng], { radius: 7, fillColor: color, color: '#ffffff', weight: 2, fillOpacity: 1 })
                                        .bindTooltip(label + ': ' + p.name.split(',')[0], { permanent: true, direction: p.role === 'POD' ? 'left' : 'right', offset: [8, 0] })
                                        .bindPopup('<b>' + label + '</b>: ' + p.name)
                                        .addTo(map);
                                });
                                map.fitBounds(latlngs, { padding: [32, 32] });
                                setTimeout(() => map.invalidateSize(), 250);
                            };
                            if (!document.getElementById('leaflet-css-cdn')) {
                                const link = document.createElement('link');
                                link.id = 'leaflet-css-cdn';
                                link.rel = 'stylesheet';
                                link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
                                document.head.appendChild(link);
                            }
                            if (window.L) { render(); }
                            else if (!document.getElementById('leaflet-js-cdn')) {
                                const s = document.createElement('script');
                                s.id = 'leaflet-js-cdn';
                                s.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
                                s.onload = render;
                                document.head.appendChild(s);
                            } else {
                                setTimeout(render, 600);
                            }
                        }
                     }"
                     x-init="initCustMap()"
                     class="rounded-xl overflow-hidden border border-slate-200 bg-slate-100"
                     style="min-height: 250px;">
                    <div x-ref="custMapBox" style="width: 100%; height: 250px; position: relative; z-index: 1;"></div>
                </div>
                @endif

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    @if($ctLatestVessel)
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <span class="text-[10px] font-bold uppercase text-slate-400 block">{{ $ctIsAir ? 'Penerbangan Terkini' : 'Kapal Terkini' }}</span>
                        <span class="font-black text-slate-900">{{ $ctIsAir ? '✈️' : '🚢' }} {{ $ctLatestVessel['name'] }}</span>
                        @if(!empty($ctLatestVessel['voyage']))
                            <span class="text-[11px] font-mono text-slate-500 block">{{ $ctIsAir ? $ctLatestVessel['voyage'] : ('Voyage: ' . $ctLatestVessel['voyage']) }}</span>
                        @endif
                    </div>
                    @endif
                    <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                        <span class="text-[10px] font-bold uppercase text-slate-400 block">
                            {{ !empty($ctPayload['pod_is_actual']) ? 'Tiba Aktual di ' . $ctPodName : 'Estimasi Tiba di ' . $ctPodName }}
                        </span>
                        <span class="font-black text-emerald-700">
                            {{ $shipment->tracking_eta_at ? $shipment->tracking_eta_at->format('d M Y, H:i') : '-' }}
                        </span>
                        <span class="text-[10px] text-slate-400 block">
                            Diperbarui: {{ $shipment->tracking_last_synced_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? '-' }} WIB
                        </span>
                    </div>
                </div>
            </div>

            {{-- Kanan: Timeline Perjalanan Kontainer --}}
            <div class="lg:col-span-5 border border-slate-200 rounded-xl bg-slate-50/60 p-4 max-h-80 overflow-y-auto">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-3">
                    📍 {{ $ctIsAir ? 'Riwayat Perjalanan Kargo Udara' : 'Riwayat Perjalanan Kontainer' }}
                </h4>
                <ol class="relative border-l-2 border-slate-200 ml-2 space-y-3">
                    @foreach($ctEvents as $idx => $ev)
                    @php
                        $dotCls = $idx === 0 ? 'bg-emerald-500 ring-4 ring-emerald-100' : (!empty($ev['actual']) ? 'bg-blue-600' : 'bg-slate-300');
                    @endphp
                    <li class="ml-4">
                        <span class="absolute -left-[7px] w-3 h-3 rounded-full {{ $dotCls }}"></span>
                        <div class="text-xs font-bold text-slate-900 leading-snug">
                            {{ $ev['name'] }}
                            @if(empty($ev['actual']))
                                <span class="text-[9px] font-semibold uppercase px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 ml-1">Est</span>
                            @endif
                        </div>
                        <div class="text-[11px] text-slate-600 mt-0.5">
                            {{ $ev['location_name'] }}
                            @if(!empty($ev['vessel_name']))
                                · <span class="font-semibold text-blue-800">{{ $ev['vessel_name'] }}</span>
                            @endif
                        </div>
                        <div class="text-[10px] font-mono text-slate-400 mt-0.5">{{ $ev['time_label'] }}</div>
                    </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </div>
    @endif

    @if($shipment->etaRevisions->isNotEmpty())
    <div class="bg-white rounded-xl shadow-sm border border-amber-200 overflow-hidden">
        <div class="px-6 py-4 bg-amber-50 border-b border-amber-100 flex items-center justify-between">
            <div>
                <h3 class="font-black text-slate-900">Riwayat Estimasi Tiba</h3>
                <p class="text-xs text-slate-500">Pembaruan jadwal yang dipublikasikan oleh tim M2B.</p>
            </div>
            <span class="text-xs font-bold text-amber-800 bg-white px-3 py-1 rounded-full border border-amber-200">{{ $shipment->etaRevisions->count() }} revisi</span>
        </div>
        <div class="p-6 space-y-4">
            @foreach($shipment->etaRevisions as $revision)
            <div class="relative pl-6 border-l-2 {{ $loop->first ? 'border-amber-500' : 'border-slate-200' }}">
                <span class="absolute -left-[7px] top-1 w-3 h-3 rounded-full {{ $loop->first ? 'bg-amber-500' : 'bg-slate-300' }}"></span>
                <p class="font-black text-slate-800">{{ $revision->previous_eta?->format('d M Y') ?? 'Belum diisi' }} → {{ $revision->revised_eta->format('d M Y') }} <span class="text-sm text-amber-700">({{ $revision->change_days > 0 ? '+' : '' }}{{ $revision->change_days }} hari)</span></p>
                <p class="text-sm text-slate-600 mt-1">{{ $revision->customer_message }}</p>
                <p class="text-[11px] text-slate-400 mt-1">Dipublikasikan {{ $revision->published_at?->format('d M Y H:i') ?? $revision->created_at->format('d M Y H:i') }}</p>
                @if($revision->evidence_customer_visible && $revision->sourceDocument)
                <button type="button" wire:click="viewDocument({{ $revision->sourceDocument->id }})"
                    class="inline-flex items-center gap-1 mt-2 text-xs font-bold text-blue-700 hover:text-blue-900 hover:underline">
                    📎 Lihat bukti jadwal
                </button>
                @endif
                @if(!$revision->viewed_at)
                <button wire:click="acknowledgeEtaRevision({{ $revision->id }})" class="ml-3 mt-2 text-xs font-bold text-blue-900 hover:underline">Saya sudah membaca</button>
                @endif
            </div>
            @endforeach
        </div>
    </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        {{-- KOLOM KIRI: LIST DOKUMEN (UPDATED - dengan tombol preview & download) --}}
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <svg class="w-5 h-5 text-m2b-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    Arsip Dokumen
                </h3>
                
                @if($shipment->documents->where('is_internal', false)->count() > 0)
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @foreach($shipment->documents->where('is_internal', false) as $doc)
                        @php
                            $dExt = strtolower(pathinfo($doc->filename, PATHINFO_EXTENSION));
                            $isDocx = in_array($dExt, ['docx', 'doc']);
                            $isXlsx = in_array($dExt, ['xlsx', 'xls', 'csv']);
                            $isImg = in_array($dExt, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'bmp']);
                            $isPdf = $dExt === 'pdf';
                        @endphp
                        <div class="flex items-center p-3 border border-gray-200 rounded-lg hover:bg-slate-50 transition group relative">
                            @if($isDocx)
                                <div class="bg-blue-50 text-blue-600 p-2.5 rounded mr-3" title="Dokumen Word">
                                    <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zm1 9h-2l-1 4-1-4H9l-1.5 6h1.5l.8-3.5 1 3.5h1.4l1-3.5.8 3.5h1.5L15 11zm-2-7l4 4h-4V4z"/></svg>
                                </div>
                            @elseif($isXlsx)
                                <div class="bg-emerald-50 text-emerald-600 p-2.5 rounded mr-3" title="Spreadsheet Excel">
                                    <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8l-6-6zm1.8 15h-1.6l-1.2-2.5-1.2 2.5H9.2l2-3.8-1.9-3.7h1.6l1.1 2.4 1.1-2.4h1.6l-1.9 3.7 2 3.8zm-2.8-9V4l4 4h-4z"/></svg>
                                </div>
                            @elseif($isImg)
                                <div class="bg-purple-50 text-purple-600 p-2.5 rounded mr-3" title="Gambar">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                </div>
                            @elseif($isPdf)
                                <div class="bg-red-50 text-red-600 p-2.5 rounded mr-3" title="Dokumen PDF">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg>
                                </div>
                            @else
                                <div class="bg-slate-100 text-slate-600 p-2.5 rounded mr-3" title="Dokumen">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                                </div>
                            @endif
                            <div class="overflow-hidden flex-1">
                                <p class="text-sm font-bold text-gray-700 truncate group-hover:text-blue-800">{{ $doc->description }}</p>
                                <p class="text-[10px] text-gray-400 uppercase mt-0.5">
                                    {{ strtoupper($dExt) }} • {{ \Carbon\Carbon::parse($doc->created_at)->format('d M Y') }}
                                </p>
                            </div>
                            {{-- TOMBOL PREVIEW & DOWNLOAD (BARU - adopsi dari admin) --}}
                            <div class="flex gap-1">
                                {{-- Tombol Preview (Mata) --}}
                                <button wire:click="viewDocument({{ $doc->id }})" class="p-1.5 text-blue-500 hover:bg-blue-100 rounded transition" title="Preview">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path>
                                    </svg>
                                </button>
                                {{-- Tombol Download --}}
                                <a href="{{ route('document.download', $doc->id) }}" download class="p-1.5 text-green-500 hover:bg-green-100 rounded transition" title="Download">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                                    </svg>
                                </a>
                            </div>
                        </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-8 bg-gray-50 rounded-lg border border-dashed border-gray-300">
                        <p class="text-gray-400 text-sm">Belum ada dokumen tersedia.</p>
                    </div>
                @endif
            </div>

            {{-- BERKAS & ARSIP DOKUMEN TERKAIT (RE-EKSPOR / RE-IMPOR) --}}
            @if($this->linkedShipments->isNotEmpty())
            <div class="bg-white rounded-xl shadow-sm border border-indigo-200 p-6 mt-6">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <h3 class="font-bold text-indigo-950 flex items-center gap-2">
                        <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                        Berkas &amp; Arsip Terkait
                    </h3>
                    <span class="text-[11px] font-semibold text-indigo-700 bg-indigo-50 px-2.5 py-0.5 rounded-full">1 Rangkaian Barang</span>
                </div>

                <div class="space-y-4">
                    @foreach($this->linkedShipments as $linked)
                        @php $linkedPublicDocs = $linked->documents->where('is_internal', false); @endphp
                        <div class="border border-slate-200 rounded-lg overflow-hidden">
                            <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-[10px] font-black uppercase px-1.5 py-0.5 rounded {{ $linked->id === $shipment->parent_shipment_id ? 'bg-slate-800 text-white' : 'bg-indigo-100 text-indigo-800' }}">
                                        {{ $linked->id === $shipment->parent_shipment_id ? 'Kiriman Asal' : 'Kiriman Lanjutan' }}
                                    </span>
                                    <a href="{{ route('customer.shipment.show', $linked->id) }}" class="font-mono font-bold text-xs text-m2b-primary hover:underline">#{{ $linked->awb_number }}</a>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border {{ $linked->getCustomsRegimeBadgeClass() }}">{{ $linked->getCustomsRegimeShortLabel() }}</span>
                                </div>
                                <a href="{{ route('customer.shipment.show', $linked->id) }}" class="text-xs font-bold text-indigo-700 hover:underline">Lihat Detail →</a>
                            </div>

                            @if($linkedPublicDocs->isNotEmpty())
                                <div class="p-3 grid grid-cols-1 md:grid-cols-2 gap-2.5">
                                    @foreach($linkedPublicDocs as $lDoc)
                                        <div class="flex items-center justify-between gap-2 p-2.5 bg-white border border-slate-100 rounded-lg hover:bg-slate-50 transition">
                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-slate-800 truncate">{{ $lDoc->description }}</p>
                                                <p class="text-[10px] text-slate-400 truncate">{{ $lDoc->filename }}</p>
                                            </div>
                                            <div class="flex items-center gap-1 shrink-0">
                                                <button wire:click="viewLinkedDocument({{ $lDoc->id }})" title="Lihat Dokumen" class="p-1.5 text-blue-600 hover:bg-blue-100 rounded">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                </button>
                                                <a href="{{ route('document.download', $lDoc->id) }}" download title="Download" class="p-1.5 text-green-600 hover:bg-green-100 rounded">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                                </a>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <p class="px-4 py-3 text-xs text-slate-400 italic">Belum ada dokumen publik pada kiriman terkait ini.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        {{-- KOLOM KANAN: FORM UPLOAD (FITUR BARU) --}}
        <div class="lg:col-span-1">
            <div id="upload-form" x-data x-init="$wire.on('scroll-to-upload', () => { $el.scrollIntoView({ behavior: 'smooth', block: 'center' }); $el.classList.add('ring-2','ring-m2b-accent'); setTimeout(() => $el.classList.remove('ring-2','ring-m2b-accent'), 2000); })" class="bg-blue-50 rounded-xl shadow-sm border border-blue-100 p-6 sticky top-6 transition-all">
                <div class="flex items-center gap-2 mb-4 text-blue-900 border-b border-blue-200 pb-3">
                    <div class="bg-blue-600 text-white p-1.5 rounded">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg>
                    </div>
                    <div>
                        <h4 class="font-bold text-sm">Upload Dokumen</h4>
                        <p class="text-[10px] text-blue-600">Bantu kami mempercepat proses</p>
                    </div>
                </div>

                @if(auth()->user()->canEditCustomerPortal())
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Jenis Dokumen</label>
                        <select wire:model="doc_type" class="w-full border-blue-200 rounded-lg text-sm focus:ring-blue-500 focus:border-blue-500 bg-white">
                            <option value="">-- Pilih Jenis --</option>
                            @foreach($this->uploadOptions as $opt)
                                <option value="{{ $opt }}">{{ $opt }}</option>
                            @endforeach
                            <option value="Dokumen Pendukung Lainnya">Dokumen Lainnya</option>
                        </select>
                        @error('doc_type') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">File (PDF/Gambar)</label>
                        <input type="file" wire:model="file_upload" class="w-full text-xs text-slate-500 file:mr-4 file:py-2 file:px-4 file:rounded-full file:border-0 file:text-xs file:font-bold file:bg-blue-100 file:text-blue-700 hover:file:bg-blue-200">
                        @error('file_upload') <span class="text-red-500 text-xs block mt-1">{{ $message }}</span> @enderror
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-500 uppercase mb-1">Catatan (Opsional)</label>
                        <textarea wire:model="custom_note" rows="2" class="w-full border-blue-200 rounded-lg text-sm focus:ring-blue-500 focus:border-blue-500" placeholder="Keterangan tambahan..."></textarea>
                    </div>

                    <button wire:click="uploadDoc" wire:loading.attr="disabled" class="w-full bg-m2b-primary text-white font-bold py-2 rounded-lg hover:bg-blue-900 transition shadow-lg flex justify-center items-center gap-2">
                        <span wire:loading.remove wire:target="uploadDoc">Upload Sekarang</span>
                        <span wire:loading wire:target="uploadDoc" class="text-xs">Mengunggah...</span>
                    </button>
                </div>
                @else
                <div class="rounded-lg bg-amber-50 border border-amber-200 p-4 text-xs text-amber-800">
                    <p class="font-bold flex items-center gap-1.5 mb-1">👁️ Mode Lihat Saja (View-Only)</p>
                    <p>Akun Anda memiliki akses baca saja. Pengunggahan dokumen dilakukan oleh PIC utama atau PIC dengan level <strong>Full Access</strong>.</p>
                </div>
                @endif

                {{-- Kelengkapan Dokumen (dinamis) --}}
                <div class="mt-6 pt-4 border-t border-blue-200">
                    @php $rd = $this->readiness; @endphp
                    <div class="flex items-center gap-2 mb-3">
                        <p class="text-[10px] font-bold text-gray-500 uppercase">Kelengkapan Dokumen</p>
                        <div class="flex-1 h-1.5 bg-gray-100 rounded-full overflow-hidden"><div class="h-full bg-emerald-500 transition-all" style="width: {{ $rd['percent'] }}%"></div></div>
                        <span class="text-[10px] font-bold text-emerald-700">{{ $rd['percent'] }}%</span>
                    </div>
                    <div class="space-y-1.5">
                        @forelse($this->myRequirements as $req)
                            <div class="flex items-center gap-2 text-xs">
                                @if($req->status === 'fulfilled')
                                    <span class="text-green-600">✓</span>
                                    <span class="text-gray-400 line-through truncate">{{ $req->doc_type }}</span>
                                @else
                                    <span class="{{ $req->is_mandatory ? 'text-red-500' : 'text-gray-300' }}">○</span>
                                    <span class="text-gray-700 font-medium truncate">{{ $req->doc_type }}</span>
                                    @if($req->is_mandatory)<span class="text-[8px] font-bold bg-red-50 text-red-600 px-1 rounded shrink-0">WAJIB</span>@endif
                                    @if($req->due_date)<span class="text-[9px] text-amber-600 shrink-0">s/d {{ \Carbon\Carbon::parse($req->due_date)->format('d M') }}</span>@endif
                                    @if(auth()->user()->canEditCustomerPortal())
                                    <button wire:click="pilihUntukUpload({{ $req->id }})" class="ml-auto text-[10px] font-bold text-blue-600 hover:underline shrink-0">Upload</button>
                                    @endif
                                @endif
                            </div>
                        @empty
                            <p class="text-[10px] text-gray-400 italic">Belum ada daftar dokumen.</p>
                        @endforelse
                    </div>
                    <p class="text-[9px] text-gray-400 mt-2">Dokumen bertanda <span class="text-red-600 font-bold">WAJIB</span> diminta tim M2B. Klik "Upload" untuk mengunggah.</p>
                </div>
            </div>
        </div>

    </div>

    {{-- ===== IZIN/LARTAS: referensi INSW (otoritatif) didahulukan atas perkiraan AI ===== --}}
    @if($this->lartasReference)
    @php $ref = $this->lartasReference; @endphp
    <div class="bg-white rounded-2xl shadow-sm border border-emerald-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-emerald-100 bg-gradient-to-r from-emerald-50 to-white flex items-center gap-2">
            <span class="text-lg">✅</span>
            <div>
                <h3 class="font-bold text-gray-800 text-sm">Izin/Lartas untuk Barang Anda <span class="text-[10px] font-black bg-emerald-600 text-white px-2 py-0.5 rounded-full uppercase">data INSW</span></h3>
                <p class="text-[11px] text-gray-500">HS <span class="font-mono font-bold">{{ $ref->hs_code }}</span> · sumber resmi INSW, diverifikasi tim M2B {{ optional($ref->checked_at)->format('d M Y') }}.</p>
            </div>
        </div>
        <div class="p-5">
            @if($ref->is_free)
                <p class="text-sm font-semibold text-emerald-800">✓ Barang Anda tidak memerlukan izin lartas khusus. (Tetap ikuti arahan tim M2B.)</p>
            @else
                <div class="grid sm:grid-cols-2 gap-x-6 gap-y-1 text-sm">
                    @if($ref->izin_names)<div><span class="text-gray-500">Izin yang diperlukan:</span> <span class="font-semibold text-gray-800">{{ $ref->izin_names }}</span></div>@endif
                    @if($ref->komoditi_group)<div><span class="text-gray-500">Kelompok komoditi:</span> {{ $ref->komoditi_group }}</div>@endif
                    @if($ref->regulation)<div class="sm:col-span-2"><span class="text-gray-500">Dasar aturan:</span> {{ $ref->regulation }}</div>@endif
                </div>
                @if(!empty($ref->doc_types))
                    <div class="mt-3 flex items-center gap-2 flex-wrap">
                        <span class="text-xs text-gray-500">Dokumen yang perlu disiapkan:</span>
                        @foreach($ref->doc_types as $dt)<span class="text-[11px] font-semibold bg-emerald-50 border border-emerald-200 text-emerald-800 px-2 py-0.5 rounded">{{ $dt }}</span>@endforeach
                    </div>
                @endif
            @endif
            <p class="text-[11px] text-gray-400 mt-3">Ada pertanyaan? Kirim lewat diskusi di bawah — tim M2B siap membantu. 🙂</p>
        </div>
    </div>
    @elseif($this->lartas && count($this->lartas->recommendations ?? []) > 0)
    @php $la = $this->lartas; @endphp
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 bg-gradient-to-r from-violet-50 to-white flex items-center gap-2">
            <span class="text-lg">🧭</span>
            <div>
                <h3 class="font-bold text-gray-800 text-sm">Perkiraan Izin/Lartas untuk Barang Anda</h3>
                <p class="text-[11px] text-gray-500">Berdasarkan HS code <span class="font-mono font-bold">{{ $la->hs_code }}</span> — untuk membantu Anda menyiapkan dokumen lebih awal.</p>
            </div>
        </div>
        <div class="p-5">
            <div class="bg-amber-50 border border-amber-200 rounded-lg px-3 py-2.5 mb-3 flex items-start gap-2">
                <span class="text-amber-500 text-sm">⚠️</span>
                <p class="text-[11px] leading-relaxed text-amber-800"><strong>Ini perkiraan awal (dibantu AI), bukan keputusan final.</strong> Peraturan bisa berubah. Tim M2B akan mengonfirmasi dokumen yang benar-benar diperlukan. Cek juga <a href="https://insw.go.id/intr" target="_blank" rel="noopener" class="font-bold underline text-amber-900">INSW</a>.</p>
            </div>
            @if($la->summary)<p class="text-sm text-gray-700 mb-3 whitespace-pre-line">{{ $la->summary }}</p>@endif
            <div class="grid sm:grid-cols-2 gap-2">
                @foreach($la->recommendations as $rec)
                    @php $lk = $rec['likelihood'] ?? 'sedang'; $lkBadge = $lk==='tinggi' ? 'bg-red-100 text-red-700' : ($lk==='rendah' ? 'bg-slate-100 text-slate-500' : 'bg-amber-100 text-amber-700'); @endphp
                    <div class="border border-gray-100 rounded-lg p-3">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-semibold text-gray-800 text-sm">{{ $rec['doc_type'] }}</span>
                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded uppercase {{ $lkBadge }}">{{ $lk }}</span>
                        </div>
                        @if(!empty($rec['instansi']))<p class="text-[10px] text-gray-400 mt-0.5">{{ $rec['instansi'] }}</p>@endif
                        @if(!empty($rec['reason']))<p class="text-xs text-gray-500 mt-1">{{ $rec['reason'] }}</p>@endif
                    </div>
                @endforeach
            </div>
            <p class="text-[10px] text-gray-400 mt-3">Punya pertanyaan soal dokumen ini? Kirim lewat kolom diskusi di bawah — tim M2B siap membantu. 🙂</p>
        </div>
    </div>
    @endif

    {{-- ============================================ --}}
    {{-- DISKUSI / TANYA SHIPMENT --}}
    {{-- ============================================ --}}
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
        <div class="bg-m2b-primary text-white px-6 py-4 flex items-center gap-2">
            <span class="text-lg">💬</span>
            <div>
                <h3 class="font-bold text-sm">Tanya / Diskusi Shipment</h3>
                <p class="text-[11px] text-blue-200">Punya pertanyaan tentang shipment ini? Kirim pesan ke tim M2B.</p>
            </div>
        </div>

        <div class="p-6">
            @if (session()->has('msg_sent'))
            <div class="mb-4 p-3 bg-green-50 border border-green-200 text-green-700 rounded-lg text-sm flex items-center gap-2">
                <span>✅</span> {{ session('msg_sent') }}
            </div>
            @endif

            {{-- Thread --}}
            <div class="space-y-3 max-h-96 overflow-y-auto mb-4 pr-1">
                @forelse($shipment->messages as $msg)
                <div class="flex {{ $msg->sender_type === 'customer' ? 'justify-end' : 'justify-start' }}">
                    <div class="max-w-[80%]">
                        <div class="rounded-2xl px-4 py-2.5 text-sm {{ $msg->sender_type === 'customer' ? 'bg-blue-600 text-white rounded-br-sm' : 'bg-gray-100 text-gray-800 rounded-bl-sm' }}">
                            {!! nl2br(e($msg->body)) !!}
                        </div>
                        <p class="text-[10px] text-gray-400 mt-1 {{ $msg->sender_type === 'customer' ? 'text-right' : 'text-left' }}">
                            {{ $msg->sender_type === 'customer' ? 'Anda' : '🏢 Tim M2B' }} • {{ $msg->created_at->diffForHumans() }}
                        </p>
                    </div>
                </div>
                @empty
                <div class="text-center py-8 text-gray-400">
                    <div class="text-3xl mb-2">💬</div>
                    <p class="text-sm">Belum ada percakapan. Mulai tanyakan apa pun tentang shipment ini.</p>
                </div>
                @endforelse
            </div>

            {{-- Form --}}
            @if(auth()->user()->canEditCustomerPortal())
            <form wire:submit.prevent="sendMessage" class="flex items-end gap-2">
                <div class="flex-1">
                    <textarea wire:model="newMessage" rows="2" placeholder="Tulis pertanyaan Anda… (mis. perkiraan tiba, status dokumen)"
                        class="w-full border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500"></textarea>
                    @error('newMessage') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                </div>
                <button type="submit" wire:loading.attr="disabled"
                    class="bg-blue-600 hover:bg-blue-700 text-white font-bold px-5 py-2.5 rounded-xl transition shrink-0 disabled:opacity-50">
                    <span wire:loading.remove wire:target="sendMessage">Kirim</span>
                    <span wire:loading wire:target="sendMessage">…</span>
                </button>
            </form>
            @else
            <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-800 flex items-center gap-2">
                <span>👁️</span>
                <span>Mode View-Only — Pengiriman pesan diskusi hanya dapat dilakukan oleh PIC Full Access.</span>
            </div>
            @endif
        </div>
    </div>

    {{-- ============================================ --}}
    {{-- MODAL PREVIEW DOCUMENT (BARU - adopsi dari admin) --}}
    {{-- ============================================ --}}
    <div 
        x-data="{ 
            show: @entangle('showDocPreview'), 
            zoom: 100, 
            rotation: 0,
            zoomIn() { this.zoom = Math.min(this.zoom + 25, 300); },
            zoomOut() { this.zoom = Math.max(this.zoom - 25, 50); },
            rotate() { this.rotation = (this.rotation + 90) % 360; },
            reset() { this.zoom = 100; this.rotation = 0; }
        }" 
        x-show="show" 
        x-cloak
        @keydown.escape.window="show = false; $wire.closeDocPreview()"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/90 backdrop-blur-sm"
        style="display: none;">
        
        {{-- Modal Container --}}
        <div class="relative w-full h-full max-w-7xl mx-auto p-4 flex flex-col">
            
            {{-- Header --}}
            <div class="flex items-center justify-between mb-4 bg-gray-900/50 rounded-lg px-6 py-4 backdrop-blur-md">
                <div class="flex items-center gap-4">
                    <button @click="show = false; $wire.closeDocPreview()" class="text-white hover:text-red-400 transition">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                        </svg>
                    </button>
                    @if($previewDoc)
                        <div>
                            <h3 class="text-white font-bold text-lg">{{ $previewDoc->description }}</h3>
                            <p class="text-gray-400 text-sm">{{ $previewDoc->filename }} • {{ number_format($previewDoc->file_size / 1024, 1) }} KB</p>
                        </div>
                    @endif
                </div>
                
                <div class="flex items-center gap-3">
                    {{-- Zoom Controls --}}
                    <div class="flex items-center gap-2 bg-gray-800 rounded-lg px-3 py-2">
                        <button @click="zoomOut" class="text-white hover:text-blue-400 transition" title="Zoom Out">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM13 10H7"></path>
                            </svg>
                        </button>
                        <span class="text-white text-sm font-bold min-w-[3rem] text-center" x-text="zoom + '%'"></span>
                        <button @click="zoomIn" class="text-white hover:text-blue-400 transition" title="Zoom In">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v6m3-3H7"></path>
                            </svg>
                        </button>
                    </div>
                    
                    {{-- Rotate --}}
                    <button @click="rotate" class="bg-gray-800 hover:bg-gray-700 text-white rounded-lg px-4 py-2 transition" title="Rotate">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"></path>
                        </svg>
                    </button>
                    
                    {{-- Reset --}}
                    <button @click="reset" class="bg-gray-800 hover:bg-gray-700 text-white rounded-lg px-4 py-2 text-sm font-bold transition" title="Reset View">
                        Reset
                    </button>
                    
                    {{-- Download --}}
                    @if($previewDoc)
                        <a href="{{ route('document.download', $previewDoc->id) }}" download class="bg-green-600 hover:bg-green-700 text-white rounded-lg px-4 py-2 font-bold text-sm flex items-center gap-2 transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path>
                            </svg>
                            Download
                        </a>
                    @endif
                </div>
            </div>
            
            {{-- Preview Content --}}
            <div class="flex-1 bg-gray-900/30 rounded-lg overflow-hidden flex items-center justify-center min-h-0">
                @if($previewDoc)
                    <x-document-viewer-content :preview-doc="$previewDoc" />
                @endif
            </div>
            
            {{-- Navigation Footer (jika lebih dari 1 dokumen) --}}
            @if($previewDoc && $allPublicDocs && $allPublicDocs->count() > 1)
                <div class="mt-4 bg-gray-900/50 rounded-lg px-6 py-4 backdrop-blur-md flex items-center justify-between">
                    <button wire:click="previousDocument" class="text-white hover:text-blue-400 flex items-center gap-2 font-bold transition disabled:opacity-50 disabled:cursor-not-allowed" {{ $currentDocIndex <= 0 ? 'disabled' : '' }}>
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                        </svg>
                        Sebelumnya
                    </button>
                    
                    <span class="text-white font-bold">
                        {{ $currentDocIndex + 1 }} / {{ $allPublicDocs->count() }}
                    </span>
                    
                    <button wire:click="nextDocument" class="text-white hover:text-blue-400 flex items-center gap-2 font-bold transition disabled:opacity-50 disabled:cursor-not-allowed" {{ $currentDocIndex >= $allPublicDocs->count() - 1 ? 'disabled' : '' }}>
                        Berikutnya
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                        </svg>
                    </button>
                </div>
            @endif
        </div>
    </div>
    {{-- END MODAL PREVIEW --}}

</div>
