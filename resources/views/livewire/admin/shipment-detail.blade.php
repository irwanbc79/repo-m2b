@php
    // Memastikan baris ini adalah baris pertama, tanpa spasi di depannya.
@endphp

<div class="space-y-6">
    {{-- Memindahkan fungsi ke dalam div (atau sebaiknya didefinisikan di komponen Livewire jika ini adalah bagian dari logika) --}}
        @php
        // Helper function
        if (!function_exists('hasKeyword')) {
            function hasKeyword($haystack, $needles) {
                if (empty($haystack) || empty($needles)) return false;
                if (!is_array($haystack)) $haystack = [$haystack]; 
                foreach ($haystack as $item) {
                    if (!is_string($item)) continue; 
                    foreach ($needles as $needle) {
                        if (str_contains(strtolower($item), strtolower($needle))) return true;
                    }
                }
                return false;
            }
        }
        
        // Logic tracker visual menggunakan method dari Model
        use App\Models\Shipment;
        
        $serviceType = strtolower($shipment->service_type ?? 'domestic');
        $statusFlow = Shipment::getStatusFlow($serviceType);
        
        // Filter hanya status non-optional untuk tampilan utama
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
        
        // Jalur ditentukan dari lane_status di database atau dihitung dari dokumen
        $lane = $shipment->lane_status ?: $shipment->computeLaneStatusFromDocuments();
        $isRedLane = ($lane ?? '') === 'red';
        $hasLaneStatus = !empty($lane);
        
        // Label status deskriptif
        $stepLabels = array_column($mainSteps->toArray(), 'label');
        $currentStepLabel = $stepLabels[$currentStep - 1] ?? 'Booking';

        // Ringkasan kontrol operasional
        $detailReadiness = $this->readiness;
        $detailChecklist = $this->checklist;
        $detailNextDocument = $detailChecklist
            ->where('is_mandatory', true)
            ->first(fn ($item) => !in_array($item->status, ['fulfilled', 'waived']));
        $detailRevisions = $shipment->etaRevisions;
        $detailLatestRevision = $detailRevisions->first();
        $detailEtaLate = $shipment->estimated_arrival
            && $shipment->estimated_arrival->isPast()
            && !in_array($shipment->status, ['completed', 'cancel']);
    @endphp

    {{-- Header & Breadcrumb --}}
    <div class="flex items-center justify-between">
        <div class="flex items-center gap-2 text-sm text-gray-500">
            <a href="{{ route('admin.shipments.index') }}" class="hover:text-m2b-primary transition flex items-center gap-1">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"></path></svg>
                Kembali ke Daftar Shipment
            </a>
            <span>/</span>
            <span class="font-bold text-gray-800">Detail Shipment #{{ $shipment->awb_number }}</span>
        </div>
        
        @if (session()->has('message'))
            <span class="text-xs font-bold text-green-600 bg-green-100 px-3 py-1 rounded-full animate-pulse">{{ session('message') }}</span>
        @endif
        @if (session()->has('warning'))
            <span class="text-xs font-bold text-amber-700 bg-amber-100 border border-amber-300 px-3 py-1 rounded-full">⚠️ {{ session('warning') }}</span>
        @endif
    </div>

    {{-- KARTU UTAMA --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <div class="bg-slate-900 p-6 text-white flex flex-wrap justify-between items-center gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-3xl font-black tracking-tight text-white">{{ $shipment->awb_number }}</h1>
                    @if($shipment->hasSpecialCustomsRegime())
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold border {{ $shipment->getCustomsRegimeBadgeClass() }}">
                            {{ $shipment->getCustomsRegimeShortLabel() }}
                        </span>
                    @endif
                    @if($shipment->isCompletedAsReExport())
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-amber-500 text-slate-950">
                            ↩️ SELESAI (RE-EKSPOR)
                        </span>
                    @elseif($shipment->status === 're_export')
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-rose-600 text-white">
                            ↩️ STATUS: RE-EKSPOR
                        </span>
                    @endif
                </div>
                <p class="text-slate-400 text-sm mt-1 font-mono">CUSTOMER: <span class="text-white font-bold">{{ $shipment->customer->company_name ?? 'N/A' }}</span></p>
                @if($shipment->customs_deadline_at)
                    <p class="text-xs mt-1.5 font-semibold {{ $shipment->isCustomsDeadlineOverdue() ? 'text-rose-300' : ($shipment->isCustomsDeadlineApproaching() ? 'text-amber-300' : 'text-sky-300') }}">
                        ⏱️ Tenggat Kepabeanan: {{ $shipment->customs_deadline_at->format('d M Y') }}
                        @if($shipment->isCustomsDeadlineOverdue())
                            (MELEWATI BATAS WAKTU)
                        @elseif($shipment->isCustomsDeadlineApproaching())
                            ({{ now()->startOfDay()->diffInDays($shipment->customs_deadline_at->startOfDay(), false) }} hari lagi)
                        @endif
                    </p>
                @endif
            </div>
            <div class="text-right flex flex-col items-end gap-2">
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <span class="px-3 py-1 rounded text-xs font-bold uppercase tracking-wider border border-white/20 bg-white/10">
                        {{ strtoupper($currentStepLabel) }}
                    </span>
                    @if($hasLaneStatus)
                        <span class="px-3 py-1 rounded text-xs font-bold uppercase tracking-wider flex items-center gap-1 shadow-sm {{ $isRedLane ? 'bg-red-600 text-white' : 'bg-green-500 text-white' }}">
                            {{ $isRedLane ? '🔴 JALUR MERAH' : '🟢 JALUR HIJAU' }}
                        </span>
                    @endif
                    @if(strtolower((string) ($shipment->service_type ?? '')) === 'import')
                        @php
                            $bc11Issued = $shipment->bc11_status === 'issued' && filled($shipment->bc11_number);
                            $etaForBc11 = $shipment->tracking_eta_at ?? $shipment->estimated_arrival;
                            $bc11Urgent = !$bc11Issued && !$shipment->ceisa_nomor_aju && $etaForBc11 && $etaForBc11->lte(now()->addDays(2));
                        @endphp
                        @if($bc11Issued)
                            <span class="px-3 py-1 rounded text-xs font-extrabold uppercase tracking-wider border bg-emerald-500/25 border-emerald-400/50 text-emerald-200">
                                🟢 BC 1.1 TERBIT · {{ $shipment->bc11_number }}{{ $shipment->bc11_pos ? ' · POS ' . $shipment->bc11_pos : '' }}
                            </span>
                        @elseif($bc11Urgent)
                            <span class="px-3 py-1 rounded text-xs font-extrabold uppercase tracking-wider border bg-rose-500/30 border-rose-400/60 text-rose-100 animate-pulse">
                                🔴 ALARM H-2: BC 1.1 BELUM TERBIT
                            </span>
                        @elseif(!$shipment->ceisa_nomor_aju)
                            <span class="px-3 py-1 rounded text-xs font-extrabold uppercase tracking-wider border bg-amber-500/20 border-amber-400/40 text-amber-200">
                                🟡 MENUNGGU BC 1.1
                            </span>
                        @endif
                    @endif
                    @if($shipment->ceisa_nomor_aju)
                        @php
                            $ceisaStatusUp = strtoupper((string) ($shipment->ceisa_status ?? ''));
                            $ceisaPillCls = 'bg-sky-500/20 border-sky-400/40 text-sky-200';
                            if (str_contains($ceisaStatusUp, 'SPPB') || str_contains($ceisaStatusUp, 'NPE')) {
                                $ceisaPillCls = 'bg-emerald-500/25 border-emerald-400/50 text-emerald-200';
                            } elseif (str_contains($ceisaStatusUp, 'SPJM') || str_contains($ceisaStatusUp, 'REJECT') || str_contains($ceisaStatusUp, 'NPBL')) {
                                $ceisaPillCls = 'bg-rose-500/25 border-rose-400/50 text-rose-200';
                            } elseif (str_contains($ceisaStatusUp, 'BILLING')) {
                                $ceisaPillCls = 'bg-amber-500/25 border-amber-400/50 text-amber-200';
                            }
                        @endphp
                        <span class="px-3 py-1 rounded text-xs font-extrabold uppercase tracking-wider border {{ $ceisaPillCls }}">
                            🛃 {{ strtoupper($shipment->ceisa_doc_type ?: 'PIB/PEB') }} · {{ $shipment->ceisa_status ?: 'TERDAFTAR' }}
                        </span>
                    @endif
                </div>

                @if($shipment->ceisa_nomor_aju)
                <div class="flex flex-wrap items-center justify-end gap-2 text-[11px] font-mono text-slate-300">
                    @if($shipment->ceisa_nomor_daftar)
                        <span>Nopen: <b class="text-white">{{ $shipment->ceisa_nomor_daftar }}</b></span>
                        <span class="text-slate-600">·</span>
                    @endif
                    <span>Aju: <b class="text-blue-200">{{ $shipment->ceisa_nomor_aju }}</b></span>
                    <button type="button" wire:click="openCeisaDetail"
                            class="ml-1 font-sans text-[11px] font-bold px-2.5 py-1 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 transition shadow-sm">
                        🔍 Detail Respon
                    </button>
                    @if($this->canManage())
                    <button type="button" wire:click="unlinkCeisaNomorAju"
                            wire:confirm="Lepas tautan Nomor Aju {{ $shipment->ceisa_nomor_aju }} dari shipment ini?"
                            title="Lepas tautan Nomor Aju jika salah pilih"
                            class="font-sans text-[11px] font-bold px-2 py-1 rounded-lg bg-white/10 hover:bg-rose-600 text-slate-300 hover:text-white border border-white/15 transition">
                        ✖ Lepas
                    </button>
                    @endif
                </div>
                @endif
            </div>
        </div>

        {{-- BANNER KHUSUS PENYELESAIAN RE-EKSPOR --}}
        @if($shipment->isCompletedAsReExport())
        <div class="px-6 py-4 bg-amber-50 border-b border-amber-200 flex items-start gap-3">
            <span class="text-xl shrink-0">↩️</span>
            <div class="text-xs text-amber-900 leading-relaxed">
                <p class="font-black uppercase tracking-wide text-amber-950">Pengiriman Selesai via Prosedur Re-Ekspor (Bukan SPPB Impor Bebas)</p>
                <p class="mt-0.5">
                    Barang pada berkas ini <strong>tidak dikeluarkan dari pelabuhan untuk beredar bebas di Indonesia</strong>, melainkan telah diselesaikan melalui prosedur <strong>Re-Ekspor kembali ke negara asal</strong>.
                </p>
            </div>
        </div>
        @endif

        {{-- VISUAL TRACKER --}}
        <div class="p-8 border-b border-gray-100 overflow-x-auto bg-slate-50">
            <div class="min-w-[700px]"> 
                {{-- Tracker logic dipindahkan ke atas, variabel $steps dan $currentStep sudah tersedia --}}
                <div class="relative mt-2 mb-2">
                    <div class="absolute top-1/2 left-0 w-full h-1 bg-gray-200 -translate-y-1/2 rounded-full z-0"></div>
                    <div class="absolute top-1/2 left-0 h-1 bg-m2b-primary -translate-y-1/2 rounded-full z-0 transition-all duration-1000" style="width: {{ count($steps) > 1 ? ($currentStep - 1) / (count($steps) - 1) * 100 : 0 }}%"></div>
                    <div class="relative z-10 flex justify-between w-full">
                        @foreach($steps as $index => $label)
                            @php $stepNum = $index + 1; @endphp
                            <div class="flex flex-col items-center gap-3 w-32">
                                <div class="w-8 h-8 rounded-full flex items-center justify-center border-2 font-bold text-xs shadow-sm {{ $currentStep >= $stepNum ? 'bg-m2b-primary border-m2b-primary text-white' : 'bg-white border-gray-300 text-gray-400' }}">
                                    {{ $currentStep > $stepNum ? '✓' : $stepNum }}
                                </div>
                                <p class="text-[10px] font-bold uppercase tracking-wide text-center {{ $currentStep >= $stepNum ? 'text-m2b-primary' : 'text-gray-400' }}">{{ $label }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- 📜 BC 1.1 Inward Manifest Live (DJBC) & Pre-PIB Gate — KHUSUS IMPOR (Admin Only) --}}
        @if(strtolower((string) ($shipment->service_type ?? '')) === 'import')
        @php
            $bc11Issued = $shipment->bc11_status === 'issued' && filled($shipment->bc11_number);
            $bc11Eta = $shipment->tracking_eta_at ?? $shipment->estimated_arrival;
            $bc11Urgent = !$bc11Issued && !$shipment->ceisa_nomor_aju && $bc11Eta && $bc11Eta->lte(now()->addDays(2));
            $bc11Containers = (array) data_get($shipment->bc11_payload, 'listContainer', []);
            $bc11CopyText = $bc11Issued
                ? "BC 1.1: {$shipment->bc11_number} | Tgl: " . ($shipment->bc11_date?->format('d-m-Y') ?? '-') . " | Pos: " . ($shipment->bc11_pos ?? '-') . " | TPS: " . ($shipment->bc11_tps_code ?? '-') . " | Kapal: " . ($shipment->bc11_vessel_name ?? '-') . " / " . ($shipment->bc11_voyage_no ?? '-')
                : '';
            $hasInvoiceDoc = $shipment->documents->contains(fn ($d) => str_contains(strtolower((string) $d->document_type . ' ' . $d->filename), 'invoice') || str_contains(strtolower((string) $d->document_type . ' ' . $d->filename), 'packing'));
            $hasBlDoc = $shipment->documents->contains(fn ($d) => str_contains(strtolower((string) $d->document_type . ' ' . $d->filename), 'bl') || str_contains(strtolower((string) $d->document_type . ' ' . $d->filename), 'lading') || str_contains(strtolower((string) $d->document_type . ' ' . $d->filename), 'awb')) || filled($bc11BlInput);
        @endphp
        <div class="px-6 py-4 border-b border-emerald-200/80 space-y-3" style="background: {{ $bc11Issued ? '#f0fdf4' : ($bc11Urgent ? '#fff1f2' : '#f8fafc') }}; border-left: 4px solid {{ $bc11Issued ? '#10b981' : ($bc11Urgent ? '#e11d48' : '#f59e0b') }};">
            <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-black text-slate-900">📜 BC 1.1 Inward Manifest (Live DJBC)</span>
                    @if($bc11Issued)
                        <span class="text-[10px] font-extrabold px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300">🟢 TERBIT — SIAP SUBMIT PIB</span>
                    @elseif($bc11Urgent)
                        <span class="text-[10px] font-extrabold px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-300">🔴 ALARM H-2: SEGERA KEJAR PELAYARAN</span>
                    @else
                        <span class="text-[10px] font-extrabold px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300">🟡 MENUNGGU BC 1.1</span>
                    @endif
                    @if($shipment->bc11_last_checked_at)
                        <span class="text-[11px] text-slate-500">Dicek: {{ $shipment->bc11_last_checked_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB · Auto-check 30 mnt</span>
                    @else
                        <span class="text-[11px] text-slate-500">Isi No. B/L &amp; Tgl B/L lalu klik Cek BC 1.1 Live (otomatis terpantau tiap 30 menit)</span>
                    @endif
                </div>

                @if($this->canManage())
                <div class="flex flex-wrap items-center gap-1.5">
                    <input type="text" wire:model="bc11BlInput" placeholder="No. Host B/L / AWB"
                           class="text-xs font-mono border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white w-44">
                    <input type="date" wire:model="bc11BlDateInput" title="Tanggal B/L / AWB"
                           class="text-xs border border-slate-300 rounded-lg px-2 py-1.5 bg-white">
                    <select wire:model="bc11OfficeInput" title="Kode Kantor Pabean"
                            class="text-xs border border-slate-300 rounded-lg px-2 py-1.5 bg-white max-w-[190px]">
                        @foreach(\App\Services\CeisaBridgeService::CUSTOMS_OFFICES as $kCode => $kLabel)
                            <option value="{{ $kCode }}">{{ $kLabel }}</option>
                        @endforeach
                    </select>
                    <button type="button" wire:click="checkBc11Live" wire:loading.attr="disabled"
                            class="text-xs font-bold px-3 py-1.5 rounded-lg bg-indigo-700 hover:bg-indigo-800 text-white transition shadow-xs cursor-pointer">
                        <span wire:loading.remove wire:target="checkBc11Live">🔍 Cek BC 1.1 Live</span>
                        <span wire:loading wire:target="checkBc11Live">Mengecek DJBC...</span>
                    </button>
                </div>
                @endif
            </div>

            @if($bc11Feedback)
                <div class="px-3 py-2 rounded-xl text-xs font-semibold border {{ $bc11FeedbackType === 'success' ? 'bg-emerald-100/80 border-emerald-300 text-emerald-900' : ($bc11FeedbackType === 'error' ? 'bg-rose-100/80 border-rose-300 text-rose-900' : 'bg-amber-100/80 border-amber-300 text-amber-900') }}">
                    {{ $bc11Feedback }}
                </div>
            @endif

            @if($bc11Issued)
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                    <div class="lg:col-span-2 grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <div class="bg-white rounded-xl border border-emerald-200 p-3">
                            <div class="text-[10px] font-extrabold text-slate-400 uppercase">No. &amp; Tgl BC 1.1</div>
                            <div class="text-sm font-black text-emerald-800 font-mono mt-0.5">{{ $shipment->bc11_number }}</div>
                            <div class="text-[11px] text-slate-500">{{ $shipment->bc11_date?->format('d M Y') ?? '-' }}</div>
                        </div>
                        <div class="bg-white rounded-xl border border-emerald-200 p-3">
                            <div class="text-[10px] font-extrabold text-slate-400 uppercase">Pos / Subpos &amp; TPS</div>
                            <div class="text-sm font-black text-slate-900 font-mono mt-0.5">{{ $shipment->bc11_pos ?: '-' }}</div>
                            <div class="text-[11px] text-slate-500">TPS: <b class="text-slate-800">{{ $shipment->bc11_tps_code ?: '-' }}</b></div>
                        </div>
                        <div class="bg-white rounded-xl border border-emerald-200 p-3">
                            <div class="text-[10px] font-extrabold text-slate-400 uppercase">Kapal &amp; Voyage</div>
                            <div class="text-xs font-black text-slate-900 mt-0.5 truncate" title="{{ $shipment->bc11_vessel_name }}">{{ $shipment->bc11_vessel_name ?: '-' }}</div>
                            <div class="text-[11px] text-slate-500">Voy: {{ $shipment->bc11_voyage_no ?: '-' }} · Tiba: {{ $shipment->bc11_arrival_date?->format('d M') ?? '-' }}</div>
                        </div>
                        <div class="bg-white rounded-xl border border-emerald-200 p-3">
                            <div class="text-[10px] font-extrabold text-slate-400 uppercase">Kontainer Manifest</div>
                            @if(!empty($bc11Containers))
                                <div class="text-xs font-black text-slate-900 font-mono mt-0.5 truncate">
                                    {{ is_array($bc11Containers[0] ?? null) ? ($bc11Containers[0]['nomorKontainer'] ?? ($bc11Containers[0]['noKontainer'] ?? count($bc11Containers) . ' unit')) : (string) ($bc11Containers[0] ?? '-') }}
                                </div>
                                <div class="text-[11px] text-emerald-700 font-semibold">{{ count($bc11Containers) }} kontainer terdaftar</div>
                            @else
                                <div class="text-xs font-bold text-slate-600 mt-0.5">Terverifikasi B/L</div>
                                <div class="text-[11px] text-slate-500">{{ data_get($shipment->bc11_payload, 'pelBongkar') ?: 'DJBC Manifest' }}</div>
                            @endif
                        </div>
                    </div>

                    <div class="bg-white rounded-xl border border-emerald-200 p-3 flex flex-col justify-between gap-2">
                        <div class="space-y-1 text-[11px]">
                            <div class="font-extrabold text-slate-800 uppercase text-[10px]">Pre-PIB Readiness</div>
                            <div class="{{ $hasInvoiceDoc ? 'text-emerald-700' : 'text-amber-700' }} font-semibold">{{ $hasInvoiceDoc ? '✓' : '○' }} Invoice &amp; Packing List</div>
                            <div class="{{ $hasBlDoc ? 'text-emerald-700' : 'text-amber-700' }} font-semibold">{{ $hasBlDoc ? '✓' : '○' }} B/L ({{ $shipment->bc11_bl_no }})</div>
                            <div class="text-emerald-700 font-semibold">✓ BC 1.1 Resmi Terbit</div>
                        </div>
                        <div class="flex flex-wrap gap-1.5 pt-1">
                            <button type="button"
                                    x-data="{ copied: false }"
                                    @click="navigator.clipboard.writeText(@js($bc11CopyText)); copied = true; setTimeout(() => copied = false, 2000);"
                                    class="flex-1 text-[11px] font-bold px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 transition cursor-pointer">
                                <span x-show="!copied">📋 Copy BC 1.1</span>
                                <span x-show="copied" x-cloak>✓ Disalin!</span>
                            </button>
                            <a href="https://ceisa.m2b.co.id" target="_blank"
                               class="flex-1 text-center text-[11px] font-bold px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white transition">
                                🚀 Buka CEISA
                            </a>
                        </div>
                    </div>
                </div>
            @endif
        </div>
        @endif

        {{-- 🛃 Kontrol Sync CEISA 4.0 H2H (Ringkas — ringkasan & Detail Respon ada di Header Atas) --}}
        @if(in_array(strtolower($shipment->service_type ?? ''), ['import', 'export'], true))
        <div class="px-6 py-3 bg-blue-50/40 border-b border-blue-100 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2.5">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-black text-[#0F2C59]">🛃 Sinkronisasi CEISA 4.0 (Live H2H)</span>
                    @if($shipment->ceisa_last_synced_at)
                        <span class="text-[11px] text-slate-500">
                            Sync terakhir: {{ $shipment->ceisa_last_synced_at->timezone('Asia/Jakarta')->format('d M Y H:i') }} WIB
                        </span>
                    @else
                        <span class="text-[11px] text-slate-500">Klik <b>Pilih Dokumen</b> untuk menautkan PIB/PEB dari ceisa.m2b.co.id tanpa ketik manual</span>
                    @endif
                </div>

                @if($this->canManage())
                <div class="flex flex-wrap items-center gap-1.5">
                    <input type="text" wire:model="ceisaNomorAjuInput" placeholder="Nomor Aju 26 digit (opsional)..."
                           class="text-xs font-mono border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white w-56">
                    <button type="button" wire:click="loadCeisaRecentDocs" wire:loading.attr="disabled"
                            class="text-xs font-bold px-3 py-1.5 rounded-lg bg-white hover:bg-blue-50 text-blue-800 border border-blue-300 transition shadow-xs">
                        📋 Pilih Dokumen CEISA
                    </button>
                    <button type="button" wire:click="syncCeisaStatus" wire:loading.attr="disabled"
                            class="text-xs font-bold px-3 py-1.5 rounded-lg bg-[#0F2C59] hover:bg-blue-900 text-white transition shadow-xs">
                        <span wire:loading.remove wire:target="syncCeisaStatus">🔄 Sync CEISA</span>
                        <span wire:loading wire:target="syncCeisaStatus">Menarik...</span>
                    </button>
                </div>
                @endif
            </div>

            {{-- Modal Detail Respon CEISA 4.0 --}}
            @if($showCeisaDetailModal && $shipment->ceisa_nomor_aju)
            @php
                $cPayload = is_array($shipment->ceisa_payload) ? $shipment->ceisa_payload : [];
                $cResponses = (array) ($cPayload['responses'] ?? []);
                $cStatuses = (array) ($cPayload['statuses'] ?? []);
                $cKodeBilling = $cPayload['kode_billing'] ?? null;
                $cIsH2h = (bool) ($cPayload['is_h2h_submitted'] ?? false);
                $cHasAnyPdf = $cIsH2h || !empty($cKodeBilling) || collect($cResponses)->contains(fn ($x) => !empty($x['pdf_path']) || !empty($x['kode_billing']));
            @endphp
            <div class="fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4" wire:click.self="$set('showCeisaDetailModal', false)">
                <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-4xl max-h-[88vh] flex flex-col overflow-hidden">
                    <div class="px-5 py-4 bg-[#0F2C59] text-white flex items-center justify-between gap-3">
                        <div>
                            <h3 class="font-black text-sm">🛃 Detail Respon Resmi CEISA 4.0 (DJBC)</h3>
                            <p class="text-[11px] text-blue-200 font-mono mt-0.5">Nomor Aju: {{ $shipment->ceisa_nomor_aju }}</p>
                        </div>
                        <button type="button" wire:click="$set('showCeisaDetailModal', false)" class="text-blue-200 hover:text-white text-xl font-bold">&times;</button>
                    </div>

                    <div class="flex-1 overflow-y-auto p-5 space-y-4 text-xs">
                        {{-- Ringkasan Identitas Dokumen --}}
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <span class="text-[10px] font-bold uppercase text-slate-400 block">Jenis Dokumen</span>
                                <span class="font-black text-slate-900">{{ strtoupper($shipment->ceisa_doc_type ?: 'BC20/30') }}</span>
                                <div class="text-[10px] text-slate-500 mt-0.5">{{ $cIsH2h ? 'Mode H2H (ceisa.m2b.co.id)' : 'Portal Web DJBC' }}</div>
                            </div>
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <span class="text-[10px] font-bold uppercase text-slate-400 block">Nopen / Tgl Daftar</span>
                                <span class="font-mono font-black text-slate-900">{{ $shipment->ceisa_nomor_daftar ?: '-' }}</span>
                                @if(!empty($cPayload['tanggal_daftar']))
                                    <div class="text-[10px] text-slate-500">{{ $cPayload['tanggal_daftar'] }}</div>
                                @endif
                            </div>
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <span class="text-[10px] font-bold uppercase text-slate-400 block">Status Terakhir</span>
                                <span class="font-black text-emerald-700">{{ $shipment->ceisa_status ?: '-' }}</span>
                            </div>
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                                <span class="text-[10px] font-bold uppercase text-slate-400 block">Jalur Kepabeanan</span>
                                <span class="font-black {{ $shipment->lane_status === 'red' ? 'text-rose-600' : 'text-emerald-600' }}">
                                    {{ $shipment->lane_status ? ('JALUR ' . strtoupper($shipment->lane_status === 'red' ? 'MERAH' : 'HIJAU')) : 'Belum Ditetapkan' }}
                                </span>
                            </div>
                        </div>

                        {{-- Info jujur untuk dokumen non-H2H --}}
                        @if(!$cHasAnyPdf)
                        <div class="px-3.5 py-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-800 flex items-start gap-2">
                            <span>ℹ️</span>
                            <span>
                                Dokumen ini disubmit melalui <b>portal.beacukai.go.id</b> (bukan jalur H2H), sehingga API DJBC tidak menerbitkan file PDF respon/billing-nya.
                                Untuk dokumen baru yang disubmit lewat <b>ceisa.m2b.co.id</b>, seluruh histori (Billing, Penerimaan Dokumen, Reject, SPJM, SPPB/NPE) beserta tombol <b>Download PDF resmi</b> akan otomatis muncul di sini.
                            </span>
                        </div>
                        @endif

                        {{-- Tabel Dokumen Respon Bea Cukai --}}
                        <div>
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-2">📄 Daftar Respon Resmi Bea Cukai ({{ count($cResponses) }})</h4>
                            @if(!empty($cResponses))
                            <div class="border border-slate-200 rounded-xl overflow-x-auto">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-extrabold uppercase text-slate-500">
                                            <th class="px-3 py-2">Waktu Respon</th>
                                            <th class="px-3 py-2">Kode</th>
                                            <th class="px-3 py-2">Nomor Respon</th>
                                            <th class="px-3 py-2">Keterangan / Pesan</th>
                                            <th class="px-3 py-2 text-right">PDF Resmi</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        @foreach($cResponses as $r)
                                        @php
                                            $ketUpper = strtoupper((string) ($r['keterangan'] ?? ''));
                                            $badgeCls = 'bg-slate-100 text-slate-700';
                                            if (str_contains($ketUpper, 'SPPB') || str_contains($ketUpper, 'NPE')) {
                                                $badgeCls = 'bg-emerald-100 text-emerald-700';
                                            } elseif (str_contains($ketUpper, 'SPJM') || str_contains($ketUpper, 'REJECT') || str_contains($ketUpper, 'TOLAK') || str_contains($ketUpper, 'NPBL')) {
                                                $badgeCls = 'bg-rose-100 text-rose-700';
                                            } elseif (str_contains($ketUpper, 'BILLING') || str_contains($ketUpper, 'BAYAR')) {
                                                $badgeCls = 'bg-amber-100 text-amber-800';
                                            } elseif (str_contains($ketUpper, 'TERIMA') || str_contains($ketUpper, 'DOKUMEN')) {
                                                $badgeCls = 'bg-blue-100 text-blue-700';
                                            }
                                        @endphp
                                        <tr>
                                            <td class="px-3 py-2 font-mono text-[11px] text-slate-600 whitespace-nowrap">{{ $r['waktu'] ?? '-' }}</td>
                                            <td class="px-3 py-2 font-mono font-bold text-slate-800">{{ $r['kode'] ?? '-' }}</td>
                                            <td class="px-3 py-2 font-mono text-slate-700">{{ $r['nomor'] ?? '-' }}</td>
                                            <td class="px-3 py-2">
                                                <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $badgeCls }}">{{ $r['keterangan'] ?? '-' }}</span>
                                                @if(!empty($r['pesan']))
                                                    <div class="text-[11px] text-slate-600 mt-1">{{ $r['pesan'] }}</div>
                                                @endif
                                                @if(!empty($r['kode_billing']))
                                                    <div class="text-[10px] font-mono text-amber-700 mt-0.5">Kode Billing: {{ $r['kode_billing'] }}</div>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2 text-right whitespace-nowrap">
                                                @if(!empty($r['pdf_path']))
                                                    @php
                                                        $ceisaPdfUrl = route('admin.shipments.ceisa-pdf', ['shipment' => $shipment->id, 'kind' => 'respon', 'path' => $r['pdf_path']]);
                                                        $ceisaPdfTitle = 'CEISA ' . ($r['keterangan'] ?? 'Respon') . ' · ' . ($r['nomor'] ?? $shipment->ceisa_nomor_aju);
                                                    @endphp
                                                    <button type="button"
                                                       @click="$dispatch('open-doc-viewer', { url: @js($ceisaPdfUrl), title: @js($ceisaPdfTitle) })"
                                                       class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 text-[11px] font-bold transition cursor-pointer">
                                                        📄 PDF
                                                    </button>
                                                @elseif(!empty($r['kode_billing']))
                                                    @php
                                                        $ceisaBillUrl = route('admin.shipments.ceisa-pdf', ['shipment' => $shipment->id, 'kind' => 'billing', 'kode' => $r['kode_billing']]);
                                                        $ceisaBillTitle = 'CEISA Billing · ' . $r['kode_billing'];
                                                    @endphp
                                                    <button type="button"
                                                       @click="$dispatch('open-doc-viewer', { url: @js($ceisaBillUrl), title: @js($ceisaBillTitle) })"
                                                       class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-800 text-[11px] font-bold transition cursor-pointer">
                                                        💳 Billing
                                                    </button>
                                                @else
                                                    <span class="text-slate-300 text-[11px]">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            @else
                                <p class="text-xs text-slate-400 bg-slate-50 p-4 rounded-xl text-center border border-slate-200">
                                    Belum ada detail respon tersimpan. Klik <b>🔄 Refresh Live</b> di bawah untuk menarik respon terbaru dari Bea Cukai.
                                </p>
                            @endif
                        </div>

                        {{-- Kronologi Status Proses (jika ada dataStatus) --}}
                        @if(!empty($cStatuses))
                        <div>
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 mb-2">⏱️ Kronologi Status Proses CEISA ({{ count($cStatuses) }})</h4>
                            <div class="space-y-1.5">
                                @foreach($cStatuses as $st)
                                <div class="px-3 py-2 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between gap-2">
                                    <span class="font-bold text-slate-800">{{ $st['keterangan'] ?? '-' }} <span class="text-[10px] font-mono text-slate-400">({{ $st['kode'] ?? '-' }})</span></span>
                                    <span class="font-mono text-[11px] text-slate-500">{{ $st['waktu'] ?? '-' }}</span>
                                </div>
                                @endforeach
                            </div>
                        </div>
                        @endif
                    </div>

                    <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
                        <div class="text-[10px] text-slate-500">
                            Sinkron terakhir: {{ $shipment->ceisa_last_synced_at?->timezone('Asia/Jakarta')->format('d M Y H:i:s') ?? '-' }} WIB
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            @if($cKodeBilling)
                                <button type="button"
                                   @click="$dispatch('open-doc-viewer', { url: @js(route('admin.shipments.ceisa-pdf', ['shipment' => $shipment->id, 'kind' => 'billing', 'kode' => $cKodeBilling])), title: @js('CEISA Billing · ' . $cKodeBilling) })"
                                   class="px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 border border-amber-300 text-amber-800 text-xs font-bold transition cursor-pointer">
                                    💳 PDF Billing
                                </button>
                            @endif
                            @if($cIsH2h)
                                <button type="button"
                                   @click="$dispatch('open-doc-viewer', { url: @js(route('admin.shipments.ceisa-pdf', ['shipment' => $shipment->id, 'kind' => 'formulir'])), title: @js('CEISA Formulir · ' . $shipment->ceisa_nomor_aju) })"
                                   class="px-3 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 border border-blue-200 text-blue-800 text-xs font-bold transition cursor-pointer">
                                    📑 Formulir PIB/PEB
                                </button>
                            @endif
                            @if(!empty($cPayload['ceisa_url']))
                                <a href="{{ $cPayload['ceisa_url'] }}" target="_blank"
                                   class="px-3 py-1.5 rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-slate-700 text-xs font-bold transition">
                                    🔗 Buka di ceisa.m2b.co.id
                                </a>
                            @endif
                            <button type="button" wire:click="syncCeisaStatus" wire:loading.attr="disabled"
                                    class="px-3 py-1.5 rounded-lg bg-[#0F2C59] hover:bg-blue-900 text-white text-xs font-bold transition">
                                🔄 Refresh Live dari Bea Cukai
                            </button>
                        </div>
                    </div>
                </div>
            </div>
            @endif

            @if($showCeisaPicker)
            <div x-data="{ q: '' }" class="p-3 rounded-xl bg-white border border-blue-200 shadow-sm space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] font-bold text-slate-700 pb-1.5 border-b border-slate-100">
                    <div class="flex flex-wrap items-center gap-2">
                        <span>📋 Pilih Dokumen {{ strtolower($shipment->service_type ?? '') === 'export' ? 'BC30 (PEB)' : 'BC20 (PIB)' }} yang belum terpakai</span>
                        @if($ceisaHiddenUsedCount > 0)
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-500">
                                {{ $ceisaHiddenUsedCount }} sudah terpakai (disembunyikan)
                            </span>
                        @endif
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="text" x-model="q" placeholder="Filter Aju / Nopen / Tgl..."
                               class="text-[11px] font-normal border border-slate-300 rounded-lg px-2.5 py-1 bg-slate-50 focus:bg-white w-48">
                        <button type="button" wire:click="$set('showCeisaPicker', false)" class="text-slate-400 hover:text-slate-700 font-black px-1">✕</button>
                    </div>
                </div>
                <div class="max-h-64 overflow-y-auto space-y-1.5">
                @forelse($ceisaRecentDocs as $cd)
                    @php
                        $searchBlob = strtolower(implode(' ', array_filter([
                            $cd['nomor_aju'] ?? '',
                            $cd['nomor_daftar'] ?? '',
                            $cd['aju_date_label'] ?? '',
                            $cd['entity_name'] ?? '',
                            $cd['status'] ?? '',
                        ])));
                        $isRecommended = ($cd['match_score'] ?? 0) >= 60;
                    @endphp
                    <button type="button"
                            x-show="q === '' || @js($searchBlob).includes(q.toLowerCase())"
                            wire:click="pickCeisaNomorAju('{{ $cd['nomor_aju'] }}')"
                            class="w-full text-left px-3 py-2 rounded-lg {{ $isRecommended ? 'bg-blue-50/70 hover:bg-blue-100/70 border-blue-300' : 'bg-slate-50 hover:bg-blue-50 border-slate-200' }} border flex flex-wrap items-center justify-between gap-2 text-xs transition">
                        <div class="min-w-0 flex flex-wrap items-center gap-1.5">
                            <span class="font-mono font-bold text-slate-900">{{ $cd['nomor_aju'] }}</span>
                            @if(!empty($cd['aju_date_label']))
                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600">{{ $cd['aju_date_label'] }}</span>
                            @endif
                            @if(!empty($cd['entity_name']))
                                <span class="font-bold text-blue-800">{{ $cd['entity_name'] }}</span>
                            @endif
                            @foreach((array) ($cd['match_badges'] ?? []) as $mb)
                                @php
                                    $mbCls = match($mb['tone'] ?? 'slate') {
                                        'emerald' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                                        'blue'    => 'bg-blue-100 text-blue-800 border-blue-200',
                                        'amber'   => 'bg-amber-100 text-amber-800 border-amber-200',
                                        'rose'    => 'bg-rose-100 text-rose-800 border-rose-200',
                                        default   => 'bg-slate-100 text-slate-600 border-slate-200',
                                    };
                                @endphp
                                <span class="text-[10px] font-extrabold px-1.5 py-0.5 rounded-full border {{ $mbCls }}">{{ $mb['label'] }}</span>
                            @endforeach
                        </div>
                        <span class="text-[10px] text-slate-600 shrink-0">
                            <b>{{ strtoupper($cd['doc_type'] ?? 'BC') }}</b> · Nopen: {{ $cd['nomor_daftar'] ?? '-' }} · <b>{{ strtoupper($cd['status'] ?? '-') }}</b>
                            @if(!empty($cd['jalur'])) · Jalur {{ strtoupper($cd['jalur']) }} @endif
                        </span>
                    </button>
                @empty
                    <p class="text-[11px] text-slate-400 py-3 text-center">Semua dokumen {{ strtolower($shipment->service_type ?? '') === 'export' ? 'BC30' : 'BC20' }} dari ceisa.m2b.co.id sudah terhubung ke shipment lain.</p>
                @endforelse
                </div>
            </div>
            @endif
        </div>
        @endif

        {{-- 🚢 / ✈️ LIVE TRACKING (PANVAYA: Kontainer, B/L, Booking & Air MAWB) --}}
        @if(in_array(strtolower($shipment->service_type ?? ''), ['import', 'export'], true))
        @php
            $tPayload = is_array($shipment->tracking_payload) ? $shipment->tracking_payload : [];
            $tEvents = (array) ($tPayload['events'] ?? []);
            $tVessels = (array) ($tPayload['vessels'] ?? []);
            $tMapPoints = (array) ($tPayload['map_points'] ?? []);
            $tAllContainers = (array) ($tPayload['all_containers'] ?? []);
            $tIsAir = ($tPayload['mode'] ?? '') === 'air' || $trackingRefType === 'awb' || strtolower((string) ($shipment->shipment_type ?? '')) === 'air';
            $tDischarged = $shipment->tracking_discharged_at;
            $tFreeTimeDays = 7;
            $tDemurrageDay = (!$tIsAir && $tDischarged) ? max(1, (int) $tDischarged->copy()->startOfDay()->diffInDays(now()->startOfDay()) + 1) : null;
            $tIsCompleted = in_array(strtolower((string) ($shipment->status ?? '')), ['completed', 'cancel', 'cancelled'], true)
                || strtolower((string) ($tPayload['status'] ?? '')) === 'delivered';
            $tIsPrivileged = $this->isTrackingPrivileged();
            $tLocked = !empty($shipment->tracking_container_no) && !$trackingUnlocked;
            $tCooldownActive = !$tIsPrivileged && $shipment->tracking_last_synced_at && $shipment->tracking_last_synced_at->gt(now()->subHours(6));
            $tMonthlyUsed = $this->panvayaMonthlyUsage;
        @endphp
        <div class="px-6 py-4 bg-white border-b border-slate-200 space-y-4">
            {{-- Header & Kontrol Lacak Live --}}
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-black text-[#0F2C59] flex items-center gap-1.5">
                        {{ $tIsAir ? '✈️ Live Air Cargo Tracking (MAWB)' : '🚢 Live Vessel & Container Tracking' }}
                    </span>
                    @if($shipment->tracking_container_no)
                        <span class="text-[11px] font-mono font-black px-2 py-0.5 rounded bg-slate-100 border border-slate-300 text-slate-900">
                            {{ $shipment->tracking_container_no }}
                        </span>
                    @endif
                    @if($shipment->tracking_equipment)
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200">
                            {{ $shipment->tracking_equipment }}
                        </span>
                    @endif
                    @if($shipment->tracking_status)
                        <span class="text-[10px] font-extrabold px-2.5 py-0.5 rounded-full {{ ($tDischarged || !empty($tPayload['pod_is_actual'])) ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : 'bg-blue-100 text-blue-800 border border-blue-200' }}">
                            {{ $shipment->tracking_status }}
                        </span>
                    @endif
                    @if($tDemurrageDay !== null)
                        <span class="text-[10px] font-extrabold px-2.5 py-0.5 rounded-full border {{ $tDemurrageDay > $tFreeTimeDays ? 'bg-rose-100 text-rose-800 border-rose-300' : ($tDemurrageDay >= 5 ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-amber-50 text-amber-700 border-amber-200') }}">
                            ⏱️ Free Time Demurrage: Hari ke-{{ $tDemurrageDay }} / {{ $tFreeTimeDays }}
                        </span>
                    @endif
                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200" title="Pemakaian kredit API Panvaya bulan ini">
                        Kuota Bulan Ini: <b>{{ $tMonthlyUsed }}</b>/100
                    </span>
                </div>

                @if($this->canManage())
                <div class="flex flex-wrap items-center gap-1.5">
                    @if(!$tIsAir)
                    <select wire:model.live="trackingRefType"
                            @disabled($tLocked || $tIsCompleted)
                            class="text-xs font-bold border border-slate-300 rounded-lg px-2 py-1.5 {{ ($tLocked || $tIsCompleted) ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-white' }}">
                        <option value="container">Kontainer</option>
                        <option value="bol">Bill of Lading (B/L)</option>
                        <option value="bk">Booking</option>
                    </select>
                    @endif
                    <input type="text" wire:model="trackingContainerInput"
                           placeholder="{{ $tIsAir ? 'No. MAWB (mis. 232-84910234)' : ($trackingRefType === 'bol' ? 'No. B/L (mis. OOLU23436110160)' : ($trackingRefType === 'bk' ? 'No. Booking' : 'No. Kontainer (mis. TEXU0023788)')) }}"
                           @disabled($tLocked || $tIsCompleted)
                           class="text-xs font-mono uppercase border border-slate-300 rounded-lg px-2.5 py-1.5 {{ ($tLocked || $tIsCompleted) ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-slate-50 focus:bg-white' }} w-52">
                    @if(!$tIsAir)
                    <select wire:model="trackingScacInput"
                            @disabled($tLocked || $tIsCompleted)
                            class="text-xs border border-slate-300 rounded-lg px-2.5 py-1.5 {{ ($tLocked || $tIsCompleted) ? 'bg-slate-100 text-slate-500 cursor-not-allowed' : 'bg-slate-50 focus:bg-white' }}">
                        <option value="">-- Pilih Pelayaran --</option>
                        @foreach($this->panvayaCarriers as $scacCode => $scacLabel)
                            <option value="{{ $scacCode }}">{{ $scacLabel }}</option>
                        @endforeach
                    </select>
                    @endif
                    @if($tLocked && $tIsPrivileged && !$tIsCompleted)
                        <button type="button" wire:click="unlockTrackingContainer"
                                title="Khusus Admin/Direktur: buka kunci untuk mengganti referensi tracking"
                                class="text-xs font-bold px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 transition">
                            🔓 Ganti
                        </button>
                    @endif
                    @if($tIsCompleted)
                        <span class="text-[11px] font-bold px-2.5 py-1.5 rounded-lg bg-slate-100 text-slate-500 border border-slate-200">
                            🔒 Selesai (Hemat Kredit)
                        </span>
                    @elseif($tCooldownActive)
                        <span class="text-[11px] font-bold px-2.5 py-1.5 rounded-lg bg-amber-50 text-amber-700 border border-amber-200" title="Jeda minimal 6 jam per shipment untuk menghemat kredit">
                            ⏳ Cooldown 6 Jam
                        </span>
                    @else
                        <button type="button"
                                wire:click="syncContainerTracking"
                                wire:confirm="Lacak {{ $tIsAir ? 'MAWB' : strtoupper($trackingRefType) }} {{ strtoupper($trackingContainerInput ?: 'ini') }} untuk Shipment #{{ $shipment->awb_number }}? (Memakai 1 kredit Panvaya)"
                                wire:loading.attr="disabled"
                                class="text-xs font-bold px-3.5 py-1.5 rounded-lg bg-[#0F2C59] hover:bg-blue-900 text-white transition shadow-xs">
                            <span wire:loading.remove wire:target="syncContainerTracking">{{ $tIsAir ? '✈️ Lacak Live' : '🚢 Lacak Live' }}</span>
                            <span wire:loading wire:target="syncContainerTracking">Melacak...</span>
                        </button>
                    @endif
                </div>
                @endif
            </div>

            @if(count($tAllContainers) > 1)
            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                <span class="font-bold text-slate-500">Kontainer dalam B/L ini ({{ count($tAllContainers) }}):</span>
                @foreach($tAllContainers as $cNo)
                    <span class="font-mono font-bold px-2 py-0.5 rounded bg-blue-50 text-blue-800 border border-blue-200">{{ $cNo }}</span>
                @endforeach
            </div>
            @endif

            @if(!empty($tEvents))
            {{-- Konten 2 Kolom: Peta Rute + Info Kapal (Kiri) | Timeline Milestone (Kanan) --}}
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
                {{-- Kiri: Peta Rute Interaktif + Strip Kapal --}}
                <div class="lg:col-span-7 space-y-3">
                    @if(count($tMapPoints) >= 2)
                    <div wire:ignore
                         x-data="{
                            initMap() {
                                const pts = @js($tMapPoints);
                                const render = () => {
                                    if (!window.L || !this.$refs.mapBox) return;
                                    if (this.$refs.mapBox._leaflet_id) return;
                                    const map = L.map(this.$refs.mapBox, { scrollWheelZoom: false, attributionControl: true });
                                    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                        maxZoom: 18,
                                        attribution: '&copy; OpenStreetMap contributors'
                                    }).addTo(map);
                                    const latlngs = pts.map(p => [p.lat, p.lng]);
                                    L.polyline(latlngs, { color: '#0F2C59', weight: 3, dashArray: '6, 6', opacity: 0.9 }).addTo(map);
                                    pts.forEach(p => {
                                        const color = p.role === 'POD' ? '#059669' : (p.role === 'POL' ? '#2563EB' : '#D97706');
                                        L.circleMarker([p.lat, p.lng], { radius: 7, fillColor: color, color: '#ffffff', weight: 2, fillOpacity: 1 })
                                            .bindTooltip(p.role + ': ' + p.name.split(',')[0], { permanent: true, direction: p.role === 'POD' ? 'left' : 'right', offset: [8, 0] })
                                            .bindPopup('<b>' + p.role + '</b>: ' + p.name + (p.locode ? ' (' + p.locode + ')' : ''))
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
                         x-init="initMap()"
                         class="rounded-xl overflow-hidden border border-slate-200 bg-slate-100"
                         style="min-height: 240px;">
                        <div x-ref="mapBox" style="width: 100%; height: 240px; position: relative; z-index: 1;"></div>
                    </div>
                    @endif

                    {{-- Strip Info Kapal / Penerbangan --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-xs">
                        @foreach($tVessels as $idx => $v)
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <span class="text-[10px] font-bold uppercase text-slate-400 block">
                                    {{ $tIsAir ? 'Penerbangan / Flight' : ($idx === 0 && count($tVessels) > 1 ? 'Mother Vessel' : (count($tVessels) > 1 ? 'Feeder Vessel' : 'Vessel')) }}
                                </span>
                                <span class="font-black text-slate-900 truncate block">{{ $tIsAir ? '✈️' : '🚢' }} {{ $v['name'] }}</span>
                                <span class="text-[11px] font-mono text-slate-500">
                                    @if($tIsAir)
                                        {{ $v['voyage'] ?: 'Air Cargo' }}
                                    @else
                                        Voy: {{ $v['voyage'] ?: '-' }} @if(!empty($v['imo'])) · IMO {{ $v['imo'] }} @endif
                                    @endif
                                </span>
                            </div>
                            @if(!empty($v['flag']))
                                <span class="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-white border border-slate-200 text-slate-600 shrink-0">{{ $v['flag'] }}</span>
                            @endif
                        </div>
                        @endforeach
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-500 px-1">
                        <span>
                            {{ $tIsAir ? 'Maskapai' : 'Pelayaran' }}: <b class="text-slate-800">{{ $shipment->tracking_carrier_name ?: $shipment->tracking_carrier_scac }}</b>
                            @if($shipment->tracking_eta_at)
                                · {{ !empty($tPayload['pod_is_actual']) ? 'Tiba Aktual' : 'ETA POD' }}:
                                <b class="text-emerald-700">{{ $shipment->tracking_eta_at->format('d M Y H:i') }}</b>
                            @endif
                        </span>
                        <span>Sync: {{ $shipment->tracking_last_synced_at?->timezone('Asia/Jakarta')->format('d M Y H:i') ?? '-' }} WIB</span>
                    </div>
                </div>

                {{-- Kanan: Timeline Milestone Kronologis --}}
                <div class="lg:col-span-5 border border-slate-200 rounded-xl bg-slate-50/60 p-3.5 max-h-80 overflow-y-auto">
                    <h4 class="text-[11px] font-extrabold uppercase tracking-wider text-slate-700 mb-3">
                        📍 Riwayat Milestone ({{ count($tEvents) }} Event)
                    </h4>
                    <ol class="relative border-l-2 border-slate-200 ml-2 space-y-3">
                        @foreach($tEvents as $i => $ev)
                        @php
                            $dotCls = $i === 0 ? 'bg-emerald-500 ring-4 ring-emerald-100' : (!empty($ev['actual']) ? 'bg-blue-600' : 'bg-slate-300');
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
                                {{ $ev['location_name'] }}@if(!empty($ev['locode'])) <span class="font-mono text-[10px] text-slate-400">({{ $ev['locode'] }})</span>@endif
                                @if(!empty($ev['vessel_name']))
                                    · <span class="font-semibold text-blue-800">{{ $ev['vessel_name'] }}@if(!empty($ev['voyage'])) / {{ $ev['voyage'] }}@endif</span>
                                @endif
                            </div>
                            <div class="text-[10px] font-mono text-slate-400 mt-0.5">{{ $ev['time_label'] }}</div>
                        </li>
                        @endforeach
                    </ol>
                </div>
            </div>
            @else
                <p class="text-[11px] text-slate-500">
                    @if($tIsAir)
                        Masukkan <b>Nomor MAWB 11 digit</b> (maskapai otomatis terdeteksi) lalu klik <b>✈️ Lacak Live</b> untuk menarik posisi penerbangan, peta rute udara, dan milestone bandara.
                    @else
                        Pilih <b>Kontainer / B/L / Booking</b> dan <b>Pelayaran</b> lalu klik <b>🚢 Lacak Live</b> untuk menarik posisi kapal, peta rute, ETA aktual, dan countdown free time demurrage (hemat kuota: hanya menarik saat diklik).
                    @endif
                </p>
            @endif
        </div>
        @endif

        {{-- OPERATIONAL CONTROL STRIP (Tepat di bawah Live Tracking) --}}
        <div class="grid grid-cols-1 lg:grid-cols-4 border-b border-slate-200 bg-white">
            <div class="p-5 border-b lg:border-b-0 lg:border-r border-slate-200">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">ETA terkini</p>
                <div class="flex items-center gap-2 mt-1">
                    <p class="font-mono text-xl font-black {{ $detailEtaLate ? 'text-red-600' : 'text-slate-900' }}">{{ $shipment->estimated_arrival?->format('d M Y') ?? 'Belum diisi' }}</p>
                    @if($detailRevisions->count())
                        <span class="text-[10px] font-black px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">{{ $detailRevisions->count() }}× revisi</span>
                    @endif
                </div>
                <p class="text-[11px] mt-1 {{ $detailEtaLate ? 'text-red-600 font-bold' : 'text-slate-500' }}">
                    {{ $detailEtaLate ? 'Melewati estimasi' : ($detailLatestRevision ? (($detailLatestRevision->change_days > 0 ? '+' : '').$detailLatestRevision->change_days.' hari dari ETA sebelumnya') : 'Belum pernah direvisi') }}
                </p>
            </div>
            <div class="p-5 border-b lg:border-b-0 lg:border-r border-slate-200">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Kesiapan dokumen</p>
                <div class="flex items-baseline gap-2 mt-1">
                    <p class="text-xl font-black text-slate-900">{{ $detailReadiness['fulfilled'] }}/{{ $detailReadiness['total'] }}</p>
                    <span class="text-xs font-bold text-emerald-700">{{ $detailReadiness['percent'] }}%</span>
                </div>
                <div class="h-1.5 bg-slate-100 rounded-full mt-2 overflow-hidden"><div class="h-full bg-emerald-500 rounded-full" style="width: {{ $detailReadiness['percent'] }}%"></div></div>
            </div>
            <div class="p-5 border-b lg:border-b-0 lg:border-r border-slate-200">
                <p class="text-[10px] font-black uppercase tracking-wider text-slate-400">Tindakan berikutnya</p>
                <p class="text-sm font-bold text-slate-900 mt-1">{{ $detailNextDocument ? 'Lengkapi '.$detailNextDocument->doc_type : ($shipment->status === 'completed' ? 'Shipment telah selesai' : 'Pantau progres dan ETA') }}</p>
                <p class="text-[11px] text-slate-500 mt-1">{{ $detailNextDocument ? 'Dokumen wajib belum tersedia' : 'Tidak ada blocker dokumen wajib' }}</p>
            </div>
            <div class="p-5 bg-blue-50/60 flex flex-col justify-center gap-2">
                <button wire:click="openDocReqModal" class="w-full text-xs font-bold bg-blue-700 text-white px-3 py-2 rounded-lg hover:bg-blue-800 transition">Minta Dokumen</button>
                <button wire:click="edit" class="w-full text-xs font-bold bg-white text-slate-700 border border-slate-300 px-3 py-2 rounded-lg hover:bg-slate-50 transition">Edit Data &amp; Catatan</button>
                @if($this->canManage())
                @php $followUpBtnLabel = strtolower($shipment->service_type ?? '') === 'export' ? 'Re-Impor' : 'Re-Ekspor'; @endphp
                <div class="grid grid-cols-2 gap-1.5 pt-0.5">
                    {{-- Tombol 1: Buat Shipment Lanjutan (Re-Ekspor / Re-Impor) + Rich Tooltip --}}
                    <div class="relative group">
                        <button type="button" wire:click="openFollowUpModal" class="w-full text-[11px] font-bold bg-white text-indigo-700 border border-indigo-200 px-2 py-1.5 rounded-lg hover:bg-indigo-50 transition truncate">
                            ↩️ {{ $followUpBtnLabel }}
                        </button>
                        <div role="tooltip" class="pointer-events-none opacity-0 invisible group-hover:opacity-100 group-hover:visible group-focus-within:opacity-100 group-focus-within:visible transition-all duration-150 absolute bottom-full right-0 mb-2 w-64 z-30 bg-slate-900 text-white rounded-xl p-3 shadow-xl border border-slate-700 text-left">
                            <p class="text-[11px] font-black text-indigo-300 uppercase tracking-wide">Buat Shipment {{ $followUpBtnLabel }} Baru</p>
                            <p class="text-[11px] text-slate-200 mt-1 leading-relaxed">
                                Pilih ini jika barang <strong>akan dikirim balik</strong> (Re-Ekspor karena tolak/Lartas atau selesai Impor Sementara; atau Re-Impor karena retur/selesai Ekspor Sementara). Data barang &amp; rute otomatis disalin/dibalik, dan arsip dokumen tetap 1 rangkaian.
                            </p>
                        </div>
                    </div>

                    {{-- Tombol 2: Atur Rezim Kepabeanan & Tenggat + Rich Tooltip --}}
                    <div class="relative group">
                        <button type="button" wire:click="openRegimeModal" class="w-full text-[11px] font-bold bg-white text-slate-700 border border-slate-200 px-2 py-1.5 rounded-lg hover:bg-slate-100 transition truncate">
                            🏷️ Rezim BC
                        </button>
                        <div role="tooltip" class="pointer-events-none opacity-0 invisible group-hover:opacity-100 group-hover:visible group-focus-within:opacity-100 group-focus-within:visible transition-all duration-150 absolute bottom-full right-0 mb-2 w-64 z-30 bg-slate-900 text-white rounded-xl p-3 shadow-xl border border-slate-700 text-left">
                            <p class="text-[11px] font-black text-amber-300 uppercase tracking-wide">Tandai Rezim &amp; Tenggat Berkas Ini</p>
                            <p class="text-[11px] text-slate-200 mt-1 leading-relaxed">
                                Pilih ini untuk menandai berkas <strong>saat ini</strong> sebagai <em>Impor Sementara</em> / <em>Ekspor Sementara</em>, mencatat No. SKEP/SPBL, batas tenggat waktu, atau catatan jaminan. <strong>Tidak membuat shipment baru.</strong>
                            </p>
                        </div>
                    </div>
                </div>
                <p class="text-[10px] text-slate-500 leading-snug">
                    <span class="font-semibold text-indigo-700">{{ $followUpBtnLabel }}</span> = buat shipment balik • <span class="font-semibold text-slate-700">Rezim BC</span> = atur status sementara/tenggat
                </p>
                @endif
            </div>
        </div>

        {{-- INFO GRID & EDIT BUTTON --}}
        @if($shipment->hasSpecialCustomsRegime() || $this->linkedShipments->isNotEmpty())
        <div class="px-6 py-4 bg-indigo-50/60 border-b border-indigo-100">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-black uppercase tracking-wider text-indigo-900">📂 Berkas Terpadu (Dossier Kepabeanan)</span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold border {{ $shipment->getCustomsRegimeBadgeClass() }}">
                            {{ $shipment->getCustomsRegimeLabel() }}
                        </span>
                        @if($shipment->customs_reference_number)
                            <span class="text-xs font-mono font-bold text-slate-700 bg-white px-2 py-0.5 rounded border border-slate-200">
                                Ref BC: {{ $shipment->customs_reference_number }}
                            </span>
                        @endif
                    </div>
                    @if($shipment->customs_regime_notes)
                        <p class="text-xs text-slate-600">{{ $shipment->customs_regime_notes }}</p>
                    @endif
                </div>
                @if($this->canManage())
                    <button wire:click="openFollowUpModal" class="shrink-0 text-xs font-bold bg-indigo-700 hover:bg-indigo-800 text-white px-3 py-1.5 rounded-lg transition">
                        + Buat {{ strtolower($shipment->service_type ?? '') === 'export' ? 'Re-Impor' : 'Re-Ekspor' }} Terkait
                    </button>
                @endif
            </div>

            @if($this->linkedShipments->isNotEmpty())
                <div class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-2.5">
                    @foreach($this->linkedShipments as $linked)
                        <a href="{{ route('admin.shipments.show', $linked->id) }}"
                           class="flex items-center justify-between gap-3 bg-white hover:bg-blue-50/70 border border-indigo-200/80 rounded-lg px-3.5 py-2.5 transition group">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-[10px] font-black uppercase px-1.5 py-0.5 rounded {{ $linked->id === $shipment->parent_shipment_id ? 'bg-slate-800 text-white' : 'bg-indigo-100 text-indigo-800' }}">
                                        {{ $linked->id === $shipment->parent_shipment_id ? 'Berkas Asal' : 'Berkas Lanjutan' }}
                                    </span>
                                    <span class="font-mono font-bold text-sm text-m2b-primary group-hover:underline truncate">#{{ $linked->awb_number }}</span>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border {{ $linked->getCustomsRegimeBadgeClass() }}">
                                        {{ $linked->getCustomsRegimeShortLabel() }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-500 mt-1 truncate">
                                    {{ strtoupper($linked->service_type ?? '-') }} • {{ $linked->origin }} → {{ $linked->destination }} • {{ $linked->documents->count() }} dokumen
                                </p>
                            </div>
                            <span class="text-xs font-bold text-indigo-700 shrink-0">Buka →</span>
                        </a>
                    @endforeach
                </div>

                @if($this->canViewFinancialSummary())
                    @php $fin = $this->dossierFinancialSummary; @endphp
                    <div class="mt-3 pt-3 border-t border-indigo-200/70">
                        <p class="text-[10px] font-black uppercase tracking-wider text-indigo-800 mb-2">
                            📊 Ringkasan Keuangan &amp; Audit Gabungan ({{ $fin['shipment_count'] }} Berkas dalam Dossier Ini)
                        </p>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-2">
                            <div class="bg-white rounded-lg border border-indigo-100 px-3 py-2">
                                <p class="text-[10px] font-semibold text-slate-400 uppercase">Total Tagihan ({{ $fin['invoice_count'] }} Inv)</p>
                                <p class="text-sm font-black text-slate-900 mt-0.5">Rp {{ number_format($fin['total_invoiced'], 0, ',', '.') }}</p>
                            </div>
                            <div class="bg-white rounded-lg border border-emerald-100 px-3 py-2">
                                <p class="text-[10px] font-semibold text-emerald-600 uppercase">Sudah Lunas</p>
                                <p class="text-sm font-black text-emerald-700 mt-0.5">Rp {{ number_format($fin['total_paid'], 0, ',', '.') }}</p>
                            </div>
                            <div class="bg-white rounded-lg border border-amber-100 px-3 py-2">
                                <p class="text-[10px] font-semibold text-amber-600 uppercase">Total Job Cost ({{ $fin['job_cost_count'] }})</p>
                                <p class="text-sm font-black text-amber-700 mt-0.5">Rp {{ number_format($fin['total_job_cost'], 0, ',', '.') }}</p>
                            </div>
                            <div class="bg-white rounded-lg border border-slate-200 px-3 py-2">
                                <p class="text-[10px] font-semibold text-slate-500 uppercase">Estimasi Margin Kasus</p>
                                <p class="text-sm font-black {{ $fin['net_margin'] >= 0 ? 'text-m2b-primary' : 'text-rose-600' }} mt-0.5">Rp {{ number_format($fin['net_margin'], 0, ',', '.') }}</p>
                            </div>
                        </div>
                    </div>
                @endif
            @endif
        </div>
        @endif

        <div class="p-6 bg-white border-b border-gray-200">
            <div class="flex justify-between items-start mb-4">
                <h3 class="font-bold text-gray-800">Informasi Pengiriman</h3>
                <button wire:click="edit" class="text-xs bg-blue-50 text-blue-600 px-3 py-1.5 rounded-lg font-bold hover:bg-blue-100 flex items-center gap-1 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                    Edit Data &amp; Catatan
                </button>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
                <div><span class="text-[10px] font-bold text-gray-400 uppercase">Layanan</span><p class="font-bold text-gray-800 capitalize">{{ $shipment->service_type }} ({{ $shipment->shipment_type }})</p></div>
                <div><span class="text-[10px] font-bold text-gray-400 uppercase">Muatan</span><p class="font-bold text-gray-800">{{ $shipment->container_mode }}</p><p class="text-xs text-gray-500">{{ $shipment->container_info }}</p></div>
                <div><span class="text-[10px] font-bold text-gray-400 uppercase">Catatan</span><p class="text-xs text-gray-600 italic bg-gray-50 p-2 rounded border border-gray-100">{{ $shipment->notes ?: 'Tidak ada catatan.' }}</p></div>
                <div><span class="text-[10px] font-bold text-gray-400 uppercase">Est. Tgl Tiba</span><p class="font-bold text-m2b-primary font-mono text-lg">{{ $shipment->estimated_arrival ? date('d M Y', strtotime($shipment->estimated_arrival)) : 'Belum diisi' }}</p></div>
            </div>
            @if($detailLatestRevision)
            <div id="eta-history" class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4">
                <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-2">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider text-amber-700">Revisi ETA terbaru</p>
                        <p class="text-sm font-bold text-slate-900 mt-1">{{ $detailLatestRevision->previous_eta?->format('d M Y') ?? 'Belum diisi' }} → {{ $detailLatestRevision->revised_eta->format('d M Y') }} · {{ $detailLatestRevision->reason_label }}</p>
                        <p class="text-xs text-slate-600 mt-1">{{ $detailLatestRevision->source_party ?: 'Sumber belum dicatat' }}{{ $detailLatestRevision->reason_notes ? ' · '.\Illuminate\Support\Str::limit($detailLatestRevision->reason_notes, 160) : '' }}</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <span class="text-[10px] font-bold rounded-full px-2.5 py-1 {{ $detailLatestRevision->customer_visible ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ $detailLatestRevision->customer_visible ? ($detailLatestRevision->viewed_at ? 'Sudah dilihat customer' : 'Dipublikasikan ke customer') : 'Internal M2B' }}</span>
                        <span class="text-[10px] font-bold rounded-full px-2.5 py-1 bg-white text-amber-800 border border-amber-200">{{ $detailLatestRevision->information_received_at->format('d M Y, H:i') }}</span>
                    </div>
                </div>
            </div>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- KOLOM KIRI: DOKUMEN --}}
        <div class="lg:col-span-2 space-y-6" id="documents"> {{-- Menambahkan ID untuk tautan dari halaman Manage --}}

            {{-- ===== CHECKLIST DOKUMEN (aditif) ===== --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <div class="flex items-center gap-3 flex-wrap mb-3">
                    <h3 class="font-bold text-gray-800 flex items-center gap-2">📋 Checklist Dokumen</h3>
                    @php $rd = $detailReadiness; @endphp
                    <div class="flex items-center gap-2 text-xs">
                        <div class="w-28 h-2 bg-gray-100 rounded-full overflow-hidden"><div class="h-full bg-emerald-500" style="width: {{ $rd['percent'] }}%"></div></div>
                        <span class="font-bold text-emerald-700">{{ $rd['fulfilled'] }}/{{ $rd['total'] }} wajib · {{ $rd['percent'] }}%</span>
                    </div>
                    <div class="ml-auto flex items-center gap-2">
                        <button wire:click="cocokkanUlang" wire:loading.attr="disabled" class="text-xs font-bold text-slate-600 bg-slate-100 px-3 py-2 rounded-lg hover:bg-slate-200 transition" title="Cocokkan ulang dokumen yang sudah di-upload ke checklist">🔄 Cocokkan ulang</button>
                        <button wire:click="openDocReqModal" class="text-xs font-bold bg-blue-600 text-white px-3 py-2 rounded-lg hover:bg-blue-700 transition">📨 Minta Dokumen</button>
                    </div>
                </div>
                <div class="divide-y divide-gray-100 border border-gray-100 rounded-lg overflow-hidden">
                    @forelse($this->checklist as $req)
                        @php
                            $st = $req->status;
                            $badge = $st==='fulfilled' ? ['bg-green-100 text-green-700','✓ Lengkap']
                                : ($st==='requested' ? ['bg-amber-100 text-amber-700','⏳ Diminta']
                                : ($st==='waived' ? ['bg-gray-100 text-gray-400','— Diabaikan']
                                : ['bg-slate-100 text-slate-500','✗ Belum ada']));
                        @endphp
                        <div class="flex items-center gap-3 px-3 py-2.5 text-sm {{ $st==='waived' ? 'opacity-60' : '' }}">
                            <div class="flex-1 min-w-0">
                                <span class="font-semibold text-gray-800">{{ $req->doc_type }}</span>
                                @if($req->is_mandatory)<span class="ml-1 text-[9px] font-bold bg-red-50 text-red-600 px-1.5 py-0.5 rounded">WAJIB</span>@endif
                                <span class="ml-1 text-[9px] font-bold px-1.5 py-0.5 rounded {{ $req->responsibility==='customer' ? 'bg-blue-50 text-blue-600' : 'bg-gray-100 text-gray-500' }}">{{ $req->responsibility==='customer' ? 'CUSTOMER' : 'M2B' }}</span>
                                @if($req->fulfilled_by_role)<span class="ml-1 text-[9px] font-bold bg-emerald-50 text-emerald-700 px-1.5 py-0.5 rounded">{{ $req->fulfilled_by_role === 'manual' ? 'ditandai manual' : 'upload '.$req->fulfilled_by_role }}</span>@endif
                                @if($req->due_date && $st!=='fulfilled')<span class="ml-1 text-[10px] text-amber-600">tenggat {{ \Carbon\Carbon::parse($req->due_date)->format('d M') }}</span>@endif
                            </div>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $badge[0] }} whitespace-nowrap">{{ $badge[1] }}</span>
                            @if($st!=='fulfilled')
                                <div class="flex gap-2 shrink-0">
                                    <button wire:click="tandaiLengkap({{ $req->id }})" class="text-[10px] font-bold text-emerald-600 hover:underline whitespace-nowrap" title="Tandai dokumen ini sudah ada (verifikasi manual)">Sudah Ada</button>
                                    @unless($req->is_mandatory)<button wire:click="tetapkanWajib({{ $req->id }})" class="text-[10px] font-bold text-blue-600 hover:underline whitespace-nowrap">Wajibkan</button>@endunless
                                    <button wire:click="waiveRequirement({{ $req->id }})" class="text-[10px] text-gray-400 hover:text-gray-600">Abaikan</button>
                                </div>
                            @else
                                <button wire:click="batalkanLengkap({{ $req->id }})" class="text-[10px] text-gray-400 hover:text-red-500 shrink-0" title="Batalkan status lengkap">Batalkan</button>
                            @endif
                        </div>
                    @empty
                        <div class="px-3 py-6 text-center text-gray-400 text-sm italic">Belum ada item checklist.</div>
                    @endforelse
                </div>
                <p class="text-[10px] text-gray-400 mt-2">Dokumen yang di-upload otomatis tercentang. "Wajibkan" = jadikan syarat yang harus dipenuhi customer.</p>
            </div>

            {{-- MODAL MINTA DOKUMEN --}}
            @if($showDocReqModal)
            <div class="fixed inset-0 z-[9999] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm" wire:click="$set('showDocReqModal', false)"></div>
                <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md p-6" style="position:relative; z-index:10;">
                    <h3 class="font-black text-gray-800 mb-4">📨 Minta Dokumen ke Customer</h3>
                    <form wire:submit.prevent="mintaDokumen" class="space-y-3">
                        <div>
                            <label class="text-xs font-bold text-gray-500 uppercase tracking-wide">Jenis Dokumen</label>
                            <select wire:model="req_doc_type" class="w-full border-gray-200 rounded-lg text-sm mt-1 focus:ring-blue-500 focus:border-blue-500">
                                <option value="">— Pilih —</option>
                                @foreach($this->docTypeOptions as $opt)<option value="{{ $opt }}">{{ $opt }}</option>@endforeach
                            </select>
                            @error('req_doc_type')<span class="text-xs text-red-500">{{ $message }}</span>@enderror
                        </div>
                        <div>
                            <label class="text-xs font-bold text-gray-500 uppercase tracking-wide">Catatan (opsional)</label>
                            <textarea wire:model="req_note" rows="2" class="w-full border-gray-200 rounded-lg text-sm mt-1 focus:ring-blue-500 focus:border-blue-500" placeholder="Mohon kirim…"></textarea>
                        </div>
                        <div>
                            <label class="text-xs font-bold text-gray-500 uppercase tracking-wide">Tenggat (opsional)</label>
                            <input type="date" wire:model="req_due" class="w-full border-gray-200 rounded-lg text-sm mt-1 focus:ring-blue-500 focus:border-blue-500">
                        </div>
                        <div class="flex gap-2 justify-end pt-2">
                            <button type="button" wire:click="$set('showDocReqModal', false)" class="px-4 py-2 text-xs font-bold text-gray-500 hover:text-gray-700">Batal</button>
                            <button type="submit" class="px-4 py-2 text-xs font-bold bg-blue-600 text-white rounded-lg hover:bg-blue-700">Kirim Permintaan</button>
                        </div>
                    </form>
                </div>
            </div>
            @endif

            {{-- ===== LARTAS & IZIN — referensi INSW (otoritatif) + perkiraan AI ===== --}}
            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <div class="flex items-center gap-3 flex-wrap mb-3">
                    <h3 class="font-bold text-gray-800 flex items-center gap-2">🧭 Lartas &amp; Izin</h3>
                    <span class="text-xs text-gray-400">HS <span class="font-mono font-bold text-gray-600">{{ $shipment->hs_code ?: '(belum diisi)' }}</span> · {{ ucfirst($shipment->service_type ?: 'import') }}</span>
                    <div class="ml-auto">
                        <button wire:click="openRekamInsw" class="text-xs font-bold bg-emerald-600 text-white px-3 py-2 rounded-lg hover:bg-emerald-700 transition">📝 Rekam data INSW</button>
                    </div>
                </div>

                {{-- TIER 1: Referensi INSW (otoritatif) --}}
                @if($this->lartasReference)
                    @php $ref = $this->lartasReference; @endphp
                    <div class="border-2 border-emerald-200 bg-emerald-50/50 rounded-xl p-4 mb-4">
                        <div class="flex items-center gap-2 mb-2 flex-wrap">
                            <span class="text-[10px] font-black bg-emerald-600 text-white px-2 py-0.5 rounded-full uppercase tracking-wide">✓ Data INSW</span>
                            <span class="text-[10px] text-emerald-700">Sumber otoritatif · direkam {{ optional($ref->checked_at)->format('d M Y') }}</span>
                            @if($ref->hs_code !== $shipment->hs_code)<span class="text-[10px] text-amber-600">(berlaku utk HS {{ $ref->hs_code }})</span>@endif
                            @if($ref->isStale())<span class="text-[10px] font-bold bg-amber-100 text-amber-700 px-2 py-0.5 rounded-full">⏳ perlu ditinjau ({{ $ref->ageDays() }} hari)</span>@endif
                        </div>
                        @if($ref->isStale())
                            <div class="bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 mb-2 text-[11px] text-amber-800">⚠️ Data ini direkam {{ $ref->ageDays() }} hari lalu. Peraturan lartas bisa berubah (bebas↔wajib) — <strong>disarankan cek ulang di INSW</strong> lalu klik "Rekam data INSW" untuk memperbarui.</div>
                        @endif
                        @if($ref->is_free)
                            <p class="text-sm font-bold text-emerald-800">Barang BEBAS lartas — tidak ada izin khusus.</p>
                        @else
                            <div class="grid sm:grid-cols-2 gap-x-6 gap-y-1 text-sm">
                                @if($ref->izin_names)<div><span class="text-gray-500">Izin:</span> <span class="font-semibold text-gray-800">{{ $ref->izin_names }}</span></div>@endif
                                @if($ref->izin_code)<div><span class="text-gray-500">Kode Izin:</span> <span class="font-mono">{{ $ref->izin_code }}</span></div>@endif
                                @if($ref->komoditi_group)<div><span class="text-gray-500">Komoditi:</span> {{ $ref->komoditi_group }}</div>@endif
                                @if($ref->regulation)<div><span class="text-gray-500">Regulasi:</span> {{ $ref->regulation }}</div>@endif
                            </div>
                            @if($ref->description)<p class="text-xs text-gray-500 mt-2">{{ $ref->description }}</p>@endif
                            @if(!empty($ref->doc_types))
                                <div class="mt-3 flex items-center gap-2 flex-wrap">
                                    <span class="text-xs text-gray-500">Dokumen wajib:</span>
                                    @foreach($ref->doc_types as $dt)<span class="text-[11px] font-semibold bg-white border border-emerald-200 text-emerald-800 px-2 py-0.5 rounded">{{ $dt }}</span>@endforeach
                                    <button wire:click="mintaSemuaDariReferensi" class="text-[11px] font-bold text-blue-600 hover:underline ml-1">📨 Minta semua ke customer</button>
                                </div>
                            @endif
                        @endif
                        <p class="text-[10px] text-gray-400 mt-2"><a href="https://insw.go.id/intr" target="_blank" rel="noopener" class="underline">🔗 Cek/perbarui di INSW</a> · klik "Rekam data INSW" untuk memperbarui.</p>
                    </div>
                @else
                    <div class="bg-amber-50 border border-amber-200 text-amber-800 text-xs px-3 py-2.5 rounded-lg mb-4">
                        <p>Belum ada data INSW terekam untuk HS ini. <a href="https://insw.go.id/intr" target="_blank" rel="noopener" class="font-bold underline">Cek di INSW/INTR</a> lalu rekam agar jadi acuan otoritatif (lebih tepat dari perkiraan AI).</p>
                        @if($shipment->hs_code)
                        <div class="mt-2 flex items-center gap-2 flex-wrap">
                            <button wire:click="tandaiBebasLartas" class="text-[11px] font-bold bg-emerald-600 text-white px-2.5 py-1.5 rounded-lg hover:bg-emerald-700 transition">✓ Tandai bebas lartas ({{ $shipment->service_type ?: 'import' }})</button>
                            <span class="text-[10px] text-amber-600">— bila di INSW ternyata tidak ada izin</span>
                        </div>
                        @endif
                    </div>
                @endif

                {{-- #1 M2B MEMORY --}}
                @if($this->lartasMemory && $this->lartasMemory['docs']->isNotEmpty())
                    <div class="bg-blue-50 border border-blue-100 rounded-lg px-3 py-2.5 mb-4 text-xs text-blue-800">
                        🧠 <strong>Pengalaman M2B:</strong> HS ini pernah ditangani {{ $this->lartasMemory['count'] }}× — dokumen lartas yang dulu dipakai:
                        @foreach($this->lartasMemory['docs'] as $d)<span class="font-semibold">{{ $d }}</span>@if(!$loop->last), @endif @endforeach.
                    </div>
                @endif

                {{-- TIER 2: Perkiraan AI (sekunder) --}}
                <div class="flex items-center gap-3 flex-wrap mb-1 border-t border-gray-100 pt-4">
                    <h4 class="font-bold text-gray-700 text-sm flex items-center gap-2">🤖 Perkiraan awal <span class="text-[10px] font-bold bg-violet-100 text-violet-700 px-2 py-0.5 rounded-full uppercase tracking-wide">AI · sekunder</span></h4>
                    <div class="ml-auto flex items-center gap-2">
                        @if($this->lartasConfigured)
                            <button wire:click="analisaLartas" wire:loading.attr="disabled" wire:target="analisaLartas"
                                class="text-xs font-bold bg-violet-600 text-white px-3 py-2 rounded-lg hover:bg-violet-700 transition disabled:opacity-50">
                                <span wire:loading.remove wire:target="analisaLartas">{{ $this->lartas ? '↻ Analisa Ulang' : '✨ Analisa dgn AI' }}</span>
                                <span wire:loading wire:target="analisaLartas">Menganalisa…</span>
                            </button>
                        @endif
                    </div>
                </div>
                <p class="text-xs text-gray-500 mb-3">Bantuan awal AI bila data INSW belum direkam — <strong>wajib diverifikasi ke INSW</strong>, bukan keputusan final.</p>

                @if(session()->has('lartas_error'))
                    <div class="mb-3 bg-red-50 border border-red-200 text-red-700 text-sm px-3 py-2 rounded-lg">⚠️ {{ session('lartas_error') }}</div>
                @endif

                @if(!$this->lartasConfigured)
                    <div class="bg-slate-50 border border-slate-200 text-slate-500 text-xs px-3 py-3 rounded-lg">
                        Fitur AI belum aktif. Admin perlu mengisi salah satu API key AI (<span class="font-mono">ANTHROPIC/OPENAI/DEEPSEEK/GEMINI</span>) di server untuk mengaktifkan.
                    </div>
                @elseif($this->lartas)
                    @php $la = $this->lartas; $recs = $la->recommendations ?? []; @endphp
                    @if(count($recs) === 0)
                        <div class="text-xs text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-2">✓ AI tidak mendeteksi izin/lartas khusus untuk HS ini (tetap verifikasi & rekam dari INSW).</div>
                        @if($la->summary)<p class="text-xs text-gray-500 mt-2 whitespace-pre-line">{{ $la->summary }}</p>@endif
                    @else
                    <div x-data="{ openAi: false }">
                        <button type="button" @click="openAi = !openAi" class="w-full flex items-center justify-between gap-2 text-left bg-violet-50/50 border border-violet-100 rounded-lg px-3 py-2.5 hover:bg-violet-50 transition">
                            <span class="text-xs text-slate-600">🤖 AI memberi <strong>{{ count($recs) }} perkiraan</strong> — <span class="text-amber-700 font-semibold">sering lebih banyak dari kenyataan; utamakan Rekam data INSW</span></span>
                            <span class="text-[10px] font-bold text-violet-600 whitespace-nowrap" x-text="openAi ? 'Sembunyikan ▲' : 'Lihat perkiraan ▾'"></span>
                        </button>
                        <div x-show="openAi" x-transition x-cloak class="mt-3">
                            <div class="bg-amber-50 border border-amber-200 rounded-lg px-3 py-2.5 mb-3 flex items-start gap-2">
                                <span class="text-amber-500 text-sm">⚠️</span>
                                <p class="text-[11px] leading-relaxed text-amber-800">
                                    <strong>Rekomendasi awal AI — keputusan tetap di tim M2B.</strong> AI cenderung menyarankan lebih dari kenyataan. Selalu verifikasi & rekam dari sumber resmi.
                                    <a href="https://insw.go.id/intr" target="_blank" rel="noopener" class="font-bold underline text-amber-900 hover:text-amber-700 whitespace-nowrap">🔗 Cek di INSW</a>
                                </p>
                            </div>
                            @if($la->summary)<p class="text-sm text-gray-700 mb-3 whitespace-pre-line">{{ $la->summary }}</p>@endif
                            <div class="space-y-2">
                                @foreach($recs as $rec)
                                    @php
                                        $lk = $rec['likelihood'] ?? 'sedang';
                                        $lkBadge = $lk==='tinggi' ? 'bg-red-100 text-red-700' : ($lk==='rendah' ? 'bg-slate-100 text-slate-500' : 'bg-amber-100 text-amber-700');
                                    @endphp
                                    <div class="border border-gray-100 rounded-lg p-3">
                                        <div class="flex items-start gap-2 flex-wrap">
                                            <span class="font-semibold text-gray-800 text-sm">{{ $rec['doc_type'] }}</span>
                                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded uppercase {{ $lkBadge }}">kemungkinan {{ $lk }}</span>
                                            @if(!($rec['in_catalog'] ?? false))<span class="text-[9px] font-bold bg-slate-100 text-slate-400 px-1.5 py-0.5 rounded">di luar katalog</span>@endif
                                            @if(!empty($rec['instansi']))<span class="text-[10px] text-gray-400">· {{ $rec['instansi'] }}</span>@endif
                                        </div>
                                        @if(!empty($rec['reason']))<p class="text-xs text-gray-500 mt-1">{{ $rec['reason'] }}</p>@endif
                                        <div class="flex gap-3 mt-2">
                                            <button wire:click="mintaLartasKeCustomer(@js($rec['doc_type']))" class="text-[10px] font-bold text-blue-600 hover:underline">📨 Minta ke Customer</button>
                                            <button wire:click="tambahLartasKeChecklist(@js($rec['doc_type']))" class="text-[10px] font-bold text-slate-600 hover:underline">+ Tambah ke Checklist</button>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <p class="text-[10px] text-gray-400 mt-3">Dianalisa {{ optional($la->generated_at)->format('d M Y H:i') }} · {{ $la->model }}{{ $la->hs_code && $la->hs_code !== $shipment->hs_code ? ' · ⚠️ HS berubah sejak analisa — disarankan analisa ulang' : '' }}</p>
                        </div>
                    </div>
                    @endif
                @else
                    <div class="bg-violet-50/50 border border-violet-100 text-slate-600 text-xs px-3 py-3 rounded-lg">
                        Klik <strong>Analisa Sekarang</strong> untuk perkiraan izin/lartas berdasarkan HS code. Rekomendasi bisa langsung diminta ke customer atau ditambahkan ke checklist.
                    </div>
                @endif
            </div>

            {{-- MODAL REKAM DATA INSW --}}
            @if($showRekamInsw)
            <div class="fixed inset-0 z-[9999] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm" wire:click="$set('showRekamInsw', false)"></div>
                <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto" style="position:relative; z-index:10;">
                    <h3 class="font-black text-gray-800 mb-1">📝 Rekam Data INSW — HS {{ $shipment->hs_code }}</h3>
                    <p class="text-xs text-gray-500 mb-4">Salin dari <a href="https://insw.go.id/intr" target="_blank" rel="noopener" class="text-blue-600 underline">insw.go.id/intr</a> ({{ ucfirst($shipment->service_type ?: 'import') }}). Data ini jadi acuan otoritatif, mengalahkan perkiraan AI.</p>
                    <form wire:submit.prevent="simpanRekamInsw" class="space-y-3">
                        <label class="flex items-center gap-2 text-sm">
                            <input type="checkbox" wire:model="ref_is_free" class="rounded border-gray-300 text-emerald-600">
                            <span class="font-semibold text-emerald-700">Barang BEBAS lartas (tidak ada izin)</span>
                        </label>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="text-[11px] font-bold text-gray-500 uppercase">Nama Izin</label><input wire:model="ref_izin_names" class="w-full border-gray-200 rounded-lg text-sm mt-1" placeholder="KT.2, KT.9, SP-5 atau KT-13"></div>
                            <div><label class="text-[11px] font-bold text-gray-500 uppercase">Kode Izin</label><input wire:model="ref_izin_code" class="w-full border-gray-200 rounded-lg text-sm mt-1" placeholder="940"></div>
                        </div>
                        <div><label class="text-[11px] font-bold text-gray-500 uppercase">Komoditi</label><input wire:model="ref_komoditi_group" class="w-full border-gray-200 rounded-lg text-sm mt-1" placeholder="Tumbuhan"></div>
                        <div><label class="text-[11px] font-bold text-gray-500 uppercase">Regulasi</label><input wire:model="ref_regulation" class="w-full border-gray-200 rounded-lg text-sm mt-1" placeholder="PP 14 Tahun 2002 Tentang Karantina Tumbuhan"></div>
                        <div><label class="text-[11px] font-bold text-gray-500 uppercase">Deskripsi (opsional)</label><textarea wire:model="ref_description" rows="2" class="w-full border-gray-200 rounded-lg text-sm mt-1"></textarea></div>
                        <div>
                            <label class="text-[11px] font-bold text-gray-500 uppercase">Dokumen wajib (petakan ke katalog)</label>
                            <div class="mt-1 grid grid-cols-2 gap-1.5 max-h-40 overflow-y-auto border border-gray-100 rounded-lg p-2">
                                @foreach($this->lartasDocOptions as $opt)
                                    <label class="flex items-center gap-1.5 text-xs">
                                        <input type="checkbox" wire:model="ref_doc_types" value="{{ $opt }}" class="rounded border-gray-300 text-emerald-600">
                                        <span>{{ $opt }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div class="flex gap-2 justify-end pt-2">
                            <button type="button" wire:click="$set('showRekamInsw', false)" class="px-4 py-2 text-xs font-bold text-gray-500 hover:text-gray-700">Batal</button>
                            <button type="submit" class="px-4 py-2 text-xs font-bold bg-emerald-600 text-white rounded-lg hover:bg-emerald-700">Simpan Referensi</button>
                        </div>
                    </form>
                </div>
            </div>
            @endif

            <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
                <h3 class="font-bold text-gray-800 mb-4 flex items-center gap-2">
                    <svg class="w-5 h-5 text-m2b-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path></svg>
                    Dokumen Shipment (Resmi/Publik)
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
                                <p class="text-[10px] text-gray-400 uppercase mt-0.5">{{ $dExt }} • {{ $doc->created_at->format('d M H:i') }}</p>
                                <div class="flex gap-1">
                                    <button wire:click="viewDocument({{ $doc->id }})" title="Lihat Dokumen" class="p-1.5 text-blue-500 hover:bg-blue-100 rounded"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg></button>
                                    <button wire:click="openRenameModal({{ $doc->id }})" title="Ubah Nama Dokumen" class="p-1.5 text-amber-600 hover:bg-amber-100 rounded"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg></button>
                                    <button wire:click="deleteDocument({{ $doc->id }})" wire:confirm="Hapus dokumen ini?" title="Hapus Dokumen" class="p-1.5 text-red-500 hover:bg-red-100 rounded"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg></button>
                                </div>
                            </div>
                        </div>
                        @endforeach
                    </div>
                @else
                    <div class="text-center py-10 text-gray-400 text-sm italic border-2 border-dashed border-gray-100 rounded-lg">Belum ada dokumen publik.</div>
                @endif
            </div>

            {{-- ===== ARSIP DOKUMEN TERKAIT (DOSSIER INDUK / LANJUTAN) ===== --}}
            @if($this->linkedShipments->isNotEmpty())
            <div class="bg-white rounded-xl shadow-sm border border-indigo-200 p-6">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <h3 class="font-bold text-indigo-950 flex items-center gap-2">
                        <svg class="w-5 h-5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                        Arsip Dokumen Terkait (Induk / Lanjutan)
                    </h3>
                    <span class="text-[11px] font-semibold text-indigo-700 bg-indigo-50 px-2.5 py-0.5 rounded-full">Read-Only • Sinkron Otomatis</span>
                </div>

                <div class="space-y-4">
                    @foreach($this->linkedShipments as $linked)
                        <div class="border border-slate-200 rounded-lg overflow-hidden">
                            <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-[10px] font-black uppercase px-1.5 py-0.5 rounded {{ $linked->id === $shipment->parent_shipment_id ? 'bg-slate-800 text-white' : 'bg-indigo-100 text-indigo-800' }}">
                                        {{ $linked->id === $shipment->parent_shipment_id ? 'Shipment Asal' : 'Shipment Lanjutan' }}
                                    </span>
                                    <a href="{{ route('admin.shipments.show', $linked->id) }}" class="font-mono font-bold text-xs text-m2b-primary hover:underline">#{{ $linked->awb_number }}</a>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border {{ $linked->getCustomsRegimeBadgeClass() }}">{{ $linked->getCustomsRegimeShortLabel() }}</span>
                                </div>
                                <span class="text-[11px] text-slate-500">{{ $linked->documents->count() }} file</span>
                            </div>

                            @if($linked->documents->isNotEmpty())
                                <div class="p-3 grid grid-cols-1 md:grid-cols-2 gap-2.5">
                                    @foreach($linked->documents as $lDoc)
                                        <div class="flex items-center justify-between gap-2 p-2.5 bg-white border border-slate-100 rounded-lg hover:bg-slate-50 transition">
                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-slate-800 truncate">
                                                    {{ $lDoc->description }}
                                                    @if($lDoc->is_internal)
                                                        <span class="ml-1 text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Internal</span>
                                                    @endif
                                                </p>
                                                <p class="text-[10px] text-slate-400 truncate">{{ $lDoc->filename }} • {{ $lDoc->created_at?->format('d M Y') }}</p>
                                            </div>
                                            <div class="flex items-center gap-1 shrink-0">
                                                <button wire:click="viewLinkedDocument({{ $lDoc->id }})" title="Preview Dokumen" class="p-1.5 text-blue-600 hover:bg-blue-100 rounded">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>
                                                </button>
                                                <a href="{{ route('document.download', $lDoc->id) }}" title="Unduh Dokumen" class="p-1.5 text-emerald-600 hover:bg-emerald-100 rounded">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"></path></svg>
                                                </a>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @else
                                <p class="px-4 py-3 text-xs text-slate-400 italic">Belum ada dokumen di shipment terkait ini.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- ===== PRA-AUDIT KEPATUHAN BERKAS (AI INTELIJEN PABEAN) ===== --}}
            <livewire:admin.shipment-compliance-panel :shipment-id="$shipment->id" :key="'compliance-panel-'.$shipment->id" />
        </div>

        {{-- KOLOM KANAN: TOOLS ADMIN --}}
        <div class="lg:col-span-1 space-y-6">
            @if($this->canManage())
            <div class="bg-blue-50 rounded-xl shadow-sm border border-blue-100 p-6">
                <div class="flex items-center gap-2 mb-4 text-blue-900 border-b border-blue-200 pb-3"><div class="bg-blue-600 text-white p-1.5 rounded"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"></path></svg></div><div><h4 class="font-bold text-sm">Upload Dokumen</h4><p class="text-[10px] text-blue-600">Auto-Update Status</p></div></div>
                <div class="space-y-3">
                    <div>
                        <label class="block text-[10px] font-bold text-gray-500 uppercase mb-1">Jenis</label>
                        <select wire:model="doc_type" class="w-full border-blue-200 rounded-lg text-xs focus:ring-blue-500 focus:border-blue-500 bg-white py-2">
                            <option value="">-- Pilih Jenis --</option>
                            <optgroup label="Dokumen Utama (Memicu Status)">
                                <option value="Manifest / BC 1.1">Manifest / BC 1.1</option>
                                <option value="Billing Pungutan">Billing Pungutan (Auto Hijau)</option>
                                <option value="SPJM">SPJM (Auto Merah)</option>
                                <option value="SPPB">SPPB (Released)</option>
                                <option value="SP2">SP2 / Surat Jalan</option>
                                <option value="NPE">NPE (Ekspor)</option>
                            </optgroup>
                            <optgroup label="Dokumen Umum">
                                <option value="Bill of Lading">Bill of Lading (BL)</option>
                                <option value="Invoice">Commercial Invoice</option>
                                <option value="Packing List">Packing List</option>
                            </optgroup>
                            <optgroup label="Dokumen Pendukung">
                                <option value="COO">COO (Certificate of Origin)</option>
                                <option value="SKA">SKA (Surat Keterangan Asal)</option>
                                <option value="BPOM">BPOM</option>
                                <option value="Persetujuan Ekspor">Persetujuan Ekspor</option>
                                <option value="Persetujuan Impor">Persetujuan Impor</option>
                                <option value="Sertifikat Fumigasi">Sertifikat Fumigasi</option>
                                <option value="Sertifikat Karantina">Sertifikat Karantina</option>
                                <option value="Form E">Form E</option>
                                <option value="Form D">Form D</option>
                                <option value="Laporan Surveyor">Laporan Surveyor</option>
                                <option value="Dokumen Pendukung Lainnya">Dokumen Pendukung Lainnya</option>
                            </optgroup>
                        </select>
                        @error('doc_type') <span class="text-red-500 text-[10px]">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <input type="file" wire:model="file_upload" class="w-full text-xs text-slate-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-white file:text-blue-700 hover:file:bg-blue-100">
                        <div wire:loading wire:target="file_upload" class="flex items-center gap-2 text-xs text-blue-700 bg-blue-100/80 p-2 rounded-lg mt-1.5 font-medium animate-pulse">
                            <svg class="animate-spin h-4 w-4 text-blue-600 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>Mengunggah file ke server, mohon tunggu...</span>
                        </div>
                        @if($file_upload)
                            <div wire:loading.remove wire:target="file_upload" class="flex items-center justify-between text-xs text-green-700 bg-green-50 border border-green-200 p-1.5 rounded-lg mt-1.5 font-medium">
                                <span class="truncate">✅ File siap: {{ $file_upload->getClientOriginalName() }}</span>
                                <span class="shrink-0 text-[10px] text-gray-500 font-mono">({{ number_format($file_upload->getSize() / 1024, 0) }} KB)</span>
                            </div>
                        @endif
                        @error('file_upload') <span class="text-red-500 text-[10px] block mt-1 font-medium">{{ $message }}</span> @enderror
                    </div>
                    <div><textarea wire:model="custom_note" rows="1" class="w-full border-blue-200 rounded-lg text-xs focus:ring-blue-500 focus:border-blue-500" placeholder="Catatan..."></textarea></div>
                    <div x-data="{ showCustomDesc: @entangle('doc_type') }" x-show="showCustomDesc === 'Dokumen Pendukung Lainnya'" x-transition>
                        <input type="text" wire:model="custom_description" class="w-full border-yellow-300 bg-yellow-50 rounded-lg text-xs focus:ring-yellow-500 focus:border-yellow-500 px-3 py-2" placeholder="⚠️ Wajib: Ketik nama dokumen pendukung..." />
                        @error('custom_description') <span class="text-red-500 text-[10px] block mt-1 font-medium">{{ $message }}</span> @enderror
                    </div>
                    <button wire:click="uploadPublic" wire:loading.attr="disabled" wire:target="file_upload, uploadPublic" class="w-full bg-blue-600 text-white font-bold py-2.5 rounded-lg hover:bg-blue-700 transition shadow-md flex justify-center items-center gap-2 text-xs uppercase tracking-wider disabled:opacity-50 disabled:cursor-not-allowed">
                        <span wire:loading.remove wire:target="file_upload, uploadPublic">Upload ke Customer</span>
                        <span wire:loading wire:target="file_upload">⏳ Mengunggah File...</span>
                        <span wire:loading wire:target="uploadPublic">💾 Menyimpan Dokumen...</span>
                    </button>
                </div>
            </div>
            @else
            <div class="bg-amber-50 rounded-xl border border-amber-200 p-4 text-xs text-amber-800">
                <p class="font-bold mb-1">🔒 Mode Lihat Saja (Read-Only)</p>
                <p>Akun Anda belum memiliki izin upload dokumen shipment. Minta Administrator menambahkan role <strong>Staff Documentation</strong> atau <strong>Staff PPJK</strong> di User Management.</p>
            </div>
            @endif
            
            {{-- DOKUMENTASI INTERNAL --}}
            <div class="space-y-2">
                <div class="flex justify-between items-center"><h3 class="font-bold text-purple-900 flex items-center gap-2 text-sm"><span class="bg-purple-100 text-purple-700 p-1 rounded"><svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path></svg></span>Internal Only</h3>@if($this->canManage())<button wire:click="openInternalModal" class="text-[10px] bg-purple-600 hover:bg-purple-700 text-white px-2 py-1 rounded font-bold transition">+ Upload Internal</button>@endif</div>
                <div class="bg-purple-50 rounded-xl shadow-inner border border-purple-100 p-3 min-h-[150px]">
                    @if($shipment->documents->where('is_internal', true)->count() > 0)
                        <div class="grid grid-cols-2 gap-2">
                            @foreach($shipment->documents->where('is_internal', true) as $doc)
                            <div class="group relative bg-white p-1.5 rounded-lg shadow-sm border border-purple-100 hover:shadow-md transition">
                                <div class="aspect-square bg-gray-100 rounded overflow-hidden mb-1 relative">
                                    @if(in_array(strtolower(pathinfo($doc->filename, PATHINFO_EXTENSION)), ['jpg','jpeg','png','webp']))<img src="{{ route('document.view', $doc->id) }}" class="w-full h-full object-cover" alt="Evidence">@else<div class="w-full h-full flex items-center justify-center text-gray-400"><svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"></path></svg></div>@endif
                                    <button wire:click="viewInternalDoc({{ $doc->id }})" class="absolute inset-0 bg-black/0 group-hover:bg-black/20 transition flex items-center justify-center"><svg class="w-6 h-6 text-white opacity-0 group-hover:opacity-100 drop-shadow-lg" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg></button>
                                </div>
                                <div class="flex items-center justify-between gap-1 mt-1">
                                    <p class="text-[9px] font-bold text-purple-900 leading-tight truncate flex-1" title="{{ $doc->description }}">{{ $doc->description }}</p>
                                    <button wire:click="openRenameModal({{ $doc->id }})" title="Ubah Nama Dokumen" class="text-amber-600 hover:text-amber-800 transition"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg></button>
                                </div>
                                <button wire:click="deleteDocument({{ $doc->id }})" wire:confirm="Hapus?" class="absolute top-1 right-1 bg-red-500 text-white rounded-full p-0.5 opacity-0 group-hover:opacity-100 transition shadow-sm hover:bg-red-600"><svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg></button>
                            </div>
                            @endforeach
                        </div>
                    @else
                        <div class="flex flex-col items-center justify-center h-full py-8 text-purple-300">
                            <svg class="w-8 h-8 mb-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                            <p class="text-[10px] text-center">Belum ada foto internal.</p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- MODAL EDIT SHIPMENT (CLEAN STATUS) --}}
    @if($isModalOpen)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-sm overflow-y-auto">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl max-h-[92vh] overflow-hidden flex flex-col animate-fade-in-up ring-1 ring-white/20" style="position: relative; z-index: 10;">
            <div class="px-6 py-5 border-b border-slate-200 flex items-center justify-between bg-white">
                <div>
                    <p class="text-[10px] font-black tracking-[0.2em] text-blue-700 uppercase">Perbarui data operasional</p>
                    <div class="flex flex-wrap items-center gap-2 mt-1">
                        <h3 class="text-xl font-black text-slate-900">Edit Shipment</h3>
                        <span class="text-xs font-mono font-bold text-slate-500 bg-slate-100 px-2 py-1 rounded-md">{{ $shipment->awb_number }}</span>
                        <span class="text-[10px] font-bold text-blue-700 bg-blue-50 px-2 py-1 rounded-full">Tercatat di audit log</span>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">{{ $shipment->customer->company_name ?? 'Customer belum ditentukan' }}</p>
                </div>
                <button wire:click="closeModal" class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100" aria-label="Tutup modal">&times;</button>
            </div>
            <div class="p-6 overflow-y-auto">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="space-y-5 rounded-xl border border-slate-200 p-5">
                        <div><h4 class="text-xs font-black text-slate-900">Rute &amp; Layanan</h4><p class="text-[11px] text-slate-500 mt-0.5">Identitas shipment dikunci untuk menjaga konsistensi dokumen.</p></div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Nomor Shipment</label>
                            <input type="text" wire:model="form.awb_number" class="w-full border-slate-200 rounded-lg text-sm bg-slate-100 text-slate-500" readonly>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-600 mb-1">Customer</label>
                            <select wire:model="form.customer_id" class="w-full border-slate-200 rounded-lg text-sm bg-slate-100 text-slate-500" disabled>
                                @foreach(\App\Models\Customer::all() as $c) <option value="{{ $c->id }}">{{ $c->company_name }}</option> @endforeach
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div><label class="block text-xs font-bold text-slate-600 mb-1">Asal <span class="text-red-500">*</span></label><input type="text" wire:model="form.origin" class="w-full border-slate-300 rounded-lg text-sm bg-white">@error('form.origin')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                            <div><label class="block text-xs font-bold text-slate-600 mb-1">Tujuan <span class="text-red-500">*</span></label><input type="text" wire:model="form.destination" class="w-full border-slate-300 rounded-lg text-sm bg-white">@error('form.destination')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror</div>
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div><label class="block text-xs font-bold text-slate-600 mb-1">Jenis Layanan</label><select wire:model="form.service_type" class="w-full border-slate-300 rounded-lg text-sm bg-white"><option value="import">Import</option><option value="export">Export</option><option value="domestic">Domestik</option></select></div>
                            <div><label class="block text-xs font-bold text-slate-600 mb-1">Moda Transportasi</label><select wire:model="form.shipment_type" class="w-full border-slate-300 rounded-lg text-sm bg-white"><option value="sea">Laut</option><option value="air">Udara</option><option value="land">Darat</option></select></div>
                        </div>
                        <div class="mt-4">
                            <label class="block text-xs font-bold text-slate-600 mb-1">Catatan Operasional</label>
                            <textarea wire:model="form.notes" rows="3" class="w-full border-slate-300 rounded-lg text-sm bg-white focus:ring-blue-500 focus:border-blue-500" placeholder="Tambahkan informasi untuk tim operasional..."></textarea>
                        </div>
                    </div>
                    <div class="bg-slate-50 p-5 rounded-xl border border-slate-200 space-y-4">
                        <div><h4 class="text-xs font-black text-slate-900">Muatan &amp; Kontrol Operasional</h4><p class="text-[11px] text-slate-500 mt-0.5">Data berisiko tinggi diberi penjelasan sebelum disimpan.</p></div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="text-xs font-bold text-slate-500 block mb-1">Mode</label><select wire:model="form.container_mode" class="w-full border-slate-300 rounded-lg text-sm"><option value="LCL">LCL</option><option value="FCL">FCL</option></select></div>
                            <div><label class="text-xs font-bold text-slate-500 block mb-1">Details</label><input type="text" wire:model="form.container_info" class="w-full border-slate-300 rounded-lg text-sm"></div>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div><label class="text-xs font-bold text-slate-500 block mb-1">Qty</label><input type="number" wire:model="form.pieces" class="w-full border-slate-300 rounded-lg text-sm"></div>
                            <div>
                                <label class="text-xs font-bold text-slate-500 block mb-1">Jenis Kemasan</label>
                                <select wire:model="form.package_type" class="w-full border-slate-300 rounded-lg text-sm">
                                    <option value="">-- Pilih Jenis Kemasan --</option>
                                    <optgroup label="📦 Packaging">
                                        <option value="Ctn">Ctn - Cartons</option>
                                        <option value="Box">Box - Kotak</option>
                                        <option value="Pkgs">Pkgs - Packages</option>
                                        <option value="Plt">Plt - Pallet</option>
                                        <option value="Crate">Crate - Krat</option>
                                        <option value="Case">Case - Peti</option>
                                        <option value="Skid">Skid - Alas Kayu</option>
                                    </optgroup>
                                    <optgroup label="🔗 Bundle/Gulungan">
                                        <option value="Bdl">Bdl - Bundle</option>
                                        <option value="Bale">Bale - Bal</option>
                                        <option value="Coil">Coil - Gulungan</option>
                                        <option value="Roll">Roll - Roll</option>
                                        <option value="Reel">Reel - Kumparan</option>
                                    </optgroup>
                                    <optgroup label="🔢 Satuan">
                                        <option value="Pcs">Pcs - Pieces</option>
                                        <option value="Unit">Unit - Unit</option>
                                        <option value="Set">Set - Set</option>
                                        <option value="Pair">Pair - Pasang</option>
                                        <option value="Dozen">Dozen - Lusin</option>
                                        <option value="Ea">Ea - Each</option>
                                    </optgroup>
                                    <optgroup label="🛢️ Wadah/Container">
                                        <option value="Bag">Bag - Tas</option>
                                        <option value="Sack">Sack - Karung</option>
                                        <option value="Drum">Drum - Drum</option>
                                        <option value="Barrel">Barrel - Barel</option>
                                        <option value="IBC">IBC - IBC Tank</option>
                                        <option value="Jerrycan">Jerrycan - Jerigen</option>
                                        <option value="Bottle">Bottle - Botol</option>
                                        <option value="Can">Can - Kaleng</option>
                                        <option value="Cylinder">Cylinder - Tabung Gas</option>
                                        <option value="Tubes">Tubes - Tabung</option>
                                        <option value="Tote">Tote - Tote Bag</option>
                                    </optgroup>
                                    <optgroup label="⚖️ Berat">
                                        <option value="Kg">Kg - Kilogram</option>
                                        <option value="Ton">Ton - Metric Ton</option>
                                        <option value="MT">MT - Metric Ton</option>
                                        <option value="Lbs">Lbs - Pounds</option>
                                        <option value="Gram">Gram - Gram</option>
                                    </optgroup>
                                    <optgroup label="📐 Volume">
                                        <option value="M3">M3 - Cubic Meter</option>
                                        <option value="CBM">CBM - Cubic Meter</option>
                                        <option value="Ltr">Ltr - Liter</option>
                                        <option value="Gal">Gal - Gallon</option>
                                        <option value="CFT">CFT - Cubic Feet</option>
                                    </optgroup>
                                    <optgroup label="📏 Panjang/Luas">
                                        <option value="Mtr">Mtr - Meter</option>
                                        <option value="Ft">Ft - Feet</option>
                                        <option value="Yard">Yard - Yard</option>
                                        <option value="SQM">SQM - Square Meter</option>
                                        <option value="SQF">SQF - Square Feet</option>
                                    </optgroup>
                                    <optgroup label="🚢 Logistik">
                                        <option value="TEU">TEU - 20ft Container</option>
                                        <option value="FEU">FEU - 40ft Container</option>
                                        <option value="Lot">Lot - Lot</option>
                                        <option value="Shipment">Shipment - Pengiriman</option>
                                    </optgroup>
                                    <optgroup label="📋 Lainnya">
                                        <option value="Other">Other - Lainnya</option>
                                    </optgroup>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="text-xs font-bold text-slate-500 block mb-1">Weight (Kg)</label>
                            <input type="number" step="0.01" min="0" wire:model="form.weight" placeholder="contoh: 15051.2" class="w-full border-slate-300 rounded-lg text-sm">
                            {{-- Petunjuk format: penyebab error 15.051.200 kg adalah pemisah
                                 ribuan gaya Indonesia yang ikut terketik jadi angka. --}}
                            <p class="text-[10px] text-slate-400 mt-1">Pakai titik untuk desimal, tanpa pemisah ribuan.</p>
                            @error('form.weight') <p class="text-[11px] text-red-600 mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div x-data="hsCodeAutocomplete()" class="relative">
                            <label class="text-xs font-bold text-slate-500 block mb-1">HS Code</label>
                            <input type="text" x-model="search" @input.debounce.300ms="fetchResults" @focus="showDropdown = true" @click.away="showDropdown = false" wire:model="form.hs_code" class="w-full border-slate-300 rounded-lg text-sm font-mono" placeholder="Ketik HS Code atau deskripsi..." maxlength="12" autocomplete="off">
                            <div x-show="showDropdown && results.length > 0" x-cloak class="absolute z-50 w-full mt-1 bg-white border border-gray-300 rounded-lg shadow-lg max-h-60 overflow-y-auto">
                                <template x-for="item in results" :key="item.hs_code">
                                    <div @click="selectItem(item)" class="px-3 py-2 hover:bg-blue-50 cursor-pointer border-b border-gray-100">
                                        <span class="font-mono text-sm font-bold text-blue-600" x-text="item.hs_code"></span>
                                        <p class="text-xs text-gray-600 mt-0.5" x-text="item.description_id"></p>
                                    </div>
                                </template>
                            </div>
                            <p class="text-xs text-gray-400 mt-1" x-show="!selectedDesc">Ketik minimal 2 karakter</p>
                            <p class="text-xs text-green-600 mt-1" x-show="selectedDesc" x-text="selectedDesc"></p>
                        </div>
                        <hr class="border-slate-200 my-2">
                        
                        {{-- KONTROL OPERASIONAL BERISIKO TINGGI --}}
                        <div class="rounded-xl border border-blue-200 bg-blue-950 p-4 text-white space-y-4">
                        <div>
                            <p class="text-[10px] font-black uppercase tracking-[0.16em] text-blue-300">Kontrol operasional</p>
                            <p class="text-[11px] text-blue-200 mt-1">Bagian ini memengaruhi tracking dan tampilan customer.</p>
                        </div>
                        <div class="flex items-start gap-3 bg-white/10 p-3 rounded-lg border border-white/15">
                            <input type="checkbox" wire:model="mark_as_completed" id="markCompleted" class="w-5 h-5 text-green-600 rounded focus:ring-green-500">
                            <label for="markCompleted" class="cursor-pointer select-none">
                                <span class="block text-sm font-bold text-white">Selesaikan Shipment</span>
                                <span class="block text-[11px] text-blue-200 mt-0.5">Status customer berubah menjadi Selesai setelah data disimpan.</span>
                            </label>
                        </div>
                        
                        <div>
                            <div class="flex items-center justify-between gap-3 mb-1.5">
                                <label class="text-xs font-bold text-blue-100">Est. Tgl Tiba</label>
                                <a href="{{ route('admin.shipments.index', ['eta_revision' => $shipment->id]) }}" class="text-[11px] font-bold text-amber-300 hover:text-amber-200 underline underline-offset-2">Revisi ETA resmi →</a>
                            </div>
                            <div class="flex items-center justify-between rounded-lg border border-white/15 bg-white/10 px-3 py-2.5">
                                <span class="font-mono text-sm font-bold">{{ $shipment->estimated_arrival?->format('d M Y') ?? 'Belum diisi' }}</span>
                                <span class="text-[10px] font-bold text-blue-200">READ-ONLY</span>
                            </div>
                            <p class="text-[10px] text-blue-200 mt-1.5">Perubahan ETA wajib melalui flow revisi agar alasan dan sumber tercatat.</p>
                        </div>

                        {{-- STATUS JALUR MANUAL --}}
                        <div>
                            <label class="text-xs font-bold text-blue-100 block mb-1.5">Override Status Jalur</label>
                            <select wire:model="form.lane_status" class="w-full border-blue-700 bg-white text-slate-900 rounded-lg text-sm font-bold">
                                <option value="">-- Otomatis / Belum Ada --</option>
                                <option value="green">🟩 JALUR HIJAU</option>
                                <option value="red">🟥 JALUR MERAH</option>
                            </select>
                            <p class="text-[10px] text-amber-300 mt-1.5">Gunakan hanya bila hasil otomatis dari dokumen perlu dikoreksi.</p>
                        </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="bg-slate-50 px-6 py-4 border-t border-slate-200 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3">
                <p class="text-[11px] text-slate-500">Field bertanda <span class="text-red-500">*</span> wajib diisi.</p>
                <div class="flex justify-end gap-3">
                    <button wire:click="closeModal" wire:loading.attr="disabled" class="px-4 py-2 bg-white border border-slate-300 rounded-lg text-slate-600 font-bold hover:bg-slate-50 disabled:opacity-50">Batal</button>
                    <button wire:click="save" wire:loading.attr="disabled" wire:target="save" class="px-6 py-2 bg-blue-700 text-white rounded-lg font-bold hover:bg-blue-800 disabled:opacity-60">
                        <span wire:loading.remove wire:target="save">Simpan Perubahan</span>
                        <span wire:loading wire:target="save">Menyimpan...</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif
    
    {{-- MODAL RENAME DOKUMEN --}}
    @if($showRenameModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-sm">
        <div class="bg-white p-6 rounded-xl w-full max-w-lg shadow-2xl animate-fade-in-up border-t-4 border-amber-500" style="position: relative; z-index: 10;">
            <div class="flex justify-between items-center mb-4 border-b pb-3">
                <div class="flex items-center gap-2">
                    <div class="bg-amber-100 text-amber-700 p-2 rounded-lg">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                    </div>
                    <div>
                        <h3 class="font-bold text-lg text-gray-800">Ubah Nama / Label Dokumen</h3>
                        <p class="text-xs text-gray-500">Pilih rekomendasi jenis dokumen atau ketik nama custom</p>
                    </div>
                </div>
                <button wire:click="closeRenameModal" class="text-gray-400 hover:text-red-500 text-xl font-bold p-1">&times;</button>
            </div>
            
            <div class="space-y-4">
                {{-- QUICK PRESETS / REKOMENDASI KATEGORI DOKUMEN --}}
                <div>
                    <label class="block text-xs font-bold text-amber-800 uppercase mb-1.5 flex items-center gap-1">
                        <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-6z"></path></svg>
                        Pilihan Cepat Jenis Dokumen (Quick Select)
                    </label>
                    <div class="flex flex-wrap gap-1.5 p-2 bg-amber-50/70 border border-amber-200/60 rounded-xl">
                        @foreach([
                            'Bill of Lading', 'Commercial Invoice', 'Packing List',
                            'SPPB', 'Manifest / BC 1.1', 'Billing Pungutan', 'SPJM',
                            'NPE', 'COO', 'BPOM', 'Sertifikat Fumigasi'
                        ] as $preset)
                            <button type="button" 
                                wire:click="selectDocPreset('{{ $preset }}')" 
                                class="text-xs px-2.5 py-1 rounded-lg border transition font-medium {{ $editingDocDescription === $preset ? 'bg-amber-600 text-white border-amber-600 shadow-sm' : 'bg-white text-amber-900 border-amber-200 hover:bg-amber-100 hover:border-amber-300' }}">
                                {{ $preset }}
                            </button>
                        @endforeach
                    </div>
                </div>

                {{-- DROPDOWN SEMUA JENIS DOKUMEN --}}
                <div>
                    <label class="block text-xs font-bold text-gray-600 uppercase mb-1">Pilih dari Daftar Jenis Dokumen</label>
                    <select wire:change="selectDocPreset($event.target.value)" class="w-full border-gray-300 rounded-lg text-xs focus:ring-amber-500 focus:border-amber-500 bg-white py-2">
                        <option value="">-- Pilih Rekomendasi Jenis Dokumen --</option>
                        <optgroup label="Dokumen Utama (Memicu Status)">
                            <option value="Manifest / BC 1.1">Manifest / BC 1.1</option>
                            <option value="Billing Pungutan">Billing Pungutan</option>
                            <option value="SPJM">SPJM</option>
                            <option value="SPPB">SPPB</option>
                            <option value="SP2">SP2 / Surat Jalan</option>
                            <option value="NPE">NPE (Ekspor)</option>
                        </optgroup>
                        <optgroup label="Dokumen Umum">
                            <option value="Bill of Lading">Bill of Lading (BL)</option>
                            <option value="Commercial Invoice">Commercial Invoice</option>
                            <option value="Packing List">Packing List</option>
                        </optgroup>
                        <optgroup label="Dokumen Pendukung">
                            <option value="COO">COO (Certificate of Origin)</option>
                            <option value="SKA">SKA (Surat Keterangan Asal)</option>
                            <option value="BPOM">BPOM</option>
                            <option value="Persetujuan Ekspor">Persetujuan Ekspor</option>
                            <option value="Persetujuan Impor">Persetujuan Impor</option>
                            <option value="Sertifikat Fumigasi">Sertifikat Fumigasi</option>
                            <option value="Sertifikat Karantina">Sertifikat Karantina</option>
                            <option value="Form E">Form E</option>
                            <option value="Form D">Form D</option>
                            <option value="Laporan Surveyor">Laporan Surveyor</option>
                            <option value="Foto Dokumentasi">Foto Dokumentasi</option>
                        </optgroup>
                    </select>
                </div>

                {{-- TEXT INPUT FIELD UNTUK NAMA/DESKRIPSI --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Label / Deskripsi Dokumen (Yang Tampil di Portal)</label>
                    <input type="text" wire:model="editingDocDescription" placeholder="Contoh: Bill of Lading - BL#123456" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-amber-500 focus:border-amber-500 font-medium">
                    @error('editingDocDescription') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                </div>

                {{-- NAMA FILE DOWNLOAD --}}
                <div>
                    <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Nama File Saat Di-download</label>
                    <div class="flex rounded-lg shadow-sm">
                        <input type="text" wire:model="editingDocFilename" placeholder="nama_file" class="w-full border border-gray-300 rounded-l-lg px-3 py-2 text-sm focus:ring-amber-500 focus:border-amber-500 font-mono text-xs">
                        @if($editingDocExtension)
                        <span class="inline-flex items-center px-3 rounded-r-lg border border-l-0 border-gray-300 bg-gray-100 text-gray-600 text-xs font-mono font-bold">
                            {{ $editingDocExtension }}
                        </span>
                        @endif
                    </div>
                    @error('editingDocFilename') <span class="text-red-500 text-[10px] mt-1 block">{{ $message }}</span> @enderror
                    <p class="text-[10px] text-gray-400 mt-1">💡 Ekstensi file asli di server tetap aman & tidak akan rusak.</p>
                </div>
            </div>

            <div class="mt-6 flex justify-end gap-2 pt-4 border-t">
                <button wire:click="closeRenameModal" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-sm font-bold transition">Batal</button>
                <button wire:click="updateDocumentName" wire:loading.attr="disabled" class="px-5 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-sm font-bold transition flex items-center gap-1.5 shadow-md">
                    <span wire:loading.remove wire:target="updateDocumentName">Simpan Perubahan</span>
                    <span wire:loading wire:target="updateDocumentName">Menyimpan...</span>
                </button>
            </div>
        </div>
    </div>
    @endif

    {{-- MODAL INTERNAL UPLOAD (Diperbaiki agar menggunakan 'file_upload' dan 'doc_type') --}}
    @if($showInternalModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4 backdrop-blur-sm">
        <div class="bg-white p-6 rounded-xl w-full max-w-md shadow-2xl animate-fade-in-up border-t-4 border-purple-600">
            <div class="flex justify-between items-center mb-4 border-b pb-3">
                <h3 class="font-bold text-lg text-purple-900">Upload Bukti Internal</h3>
                <button wire:click="closeInternalModal" class="text-gray-400 hover:text-red-500">&times;</button>
            </div>
            <div class="space-y-4">
                <div class="border-2 border-dashed border-purple-200 rounded-lg p-6 bg-purple-50 text-center relative hover:bg-purple-100 transition">
                    <label class="cursor-pointer block">
                        <span class="text-sm font-bold text-purple-700 hover:text-purple-900 block mb-2">Pilih File Foto / Dokumen</span>
                        <input type="file" wire:model="file_upload" class="text-xs text-slate-500 mx-auto">
                    </label>
                    <div wire:loading wire:target="file_upload" class="flex items-center justify-center gap-2 text-xs text-purple-700 bg-purple-100/80 p-2 rounded-lg mt-2 font-medium animate-pulse">
                        <svg class="animate-spin h-4 w-4 text-purple-600 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span>Mengunggah file, mohon tunggu...</span>
                    </div>
                    @if($file_upload)
                        <div wire:loading.remove wire:target="file_upload" class="flex items-center justify-between text-xs text-green-700 bg-green-50 border border-green-200 p-1.5 rounded-lg mt-2 font-medium">
                            <span class="truncate">✅ File siap: {{ $file_upload->getClientOriginalName() }}</span>
                            <span class="shrink-0 text-[10px] text-gray-500 font-mono">({{ number_format($file_upload->getSize() / 1024, 0) }} KB)</span>
                        </div>
                    @endif
                    @error('file_upload') <span class="text-red-500 text-[10px] block mt-1 font-medium">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="text-xs font-bold text-gray-600 uppercase">Keterangan</label>
                    <input type="text" wire:model="doc_type" placeholder="Contoh: Kondisi barang..." class="w-full border border-purple-200 rounded-lg px-3 py-2 text-sm">
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-3 pt-4 border-t">
                <button wire:click="closeInternalModal" class="px-4 py-2 bg-gray-100 text-gray-600 rounded-lg text-sm font-bold">Batal</button>
                <button wire:click="uploadInternal" wire:loading.attr="disabled" wire:target="file_upload, uploadInternal" class="px-4 py-2 bg-purple-700 text-white rounded-lg text-sm font-bold hover:bg-purple-800 transition disabled:opacity-50 disabled:cursor-not-allowed">
                    <span wire:loading.remove wire:target="file_upload, uploadInternal">Simpan</span>
                    <span wire:loading wire:target="file_upload">Mengunggah...</span>
                    <span wire:loading wire:target="uploadInternal">Menyimpan...</span>
                </button>
            </div>
        </div>
    </div>
    @endif

{{-- MODAL PREVIEW DOCUMENT --}}
<div x-data="{ 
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
@keydown.escape.window="show = false"
class="fixed inset-0 z-50 flex items-center justify-center bg-black/90 backdrop-blur-sm"
style="display: none;">
    
    {{-- Modal Container --}}
    <div class="relative w-full h-full max-w-7xl mx-auto p-4 flex flex-col">
        
        {{-- Header --}}
        <div class="flex items-center justify-between mb-4 bg-gray-900/50 rounded-lg px-6 py-4 backdrop-blur-md">
            <div class="flex items-center gap-4">
                <button @click="show = false" class="text-white hover:text-red-400 transition">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                    </svg>
                </button>
                @if($previewDoc)
                    <div>
                        <div class="flex items-center gap-3">
                            <h3 class="text-white font-bold text-lg">{{ $previewDoc->description }}</h3>
                            <button wire:click="openRenameModal({{ $previewDoc->id }})" title="Ubah Nama Dokumen" class="bg-amber-500/20 hover:bg-amber-500/40 text-amber-300 px-2.5 py-1 rounded-md transition text-xs font-bold flex items-center gap-1.5 border border-amber-500/30 shadow-sm">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"></path></svg>
                                Rename
                            </button>
                        </div>
                        <p class="text-gray-400 text-sm">{{ $previewDoc->filename }} • {{ number_format($previewDoc->file_size / 1024, 1) }} KB</p>
                    </div>
                @endif
            </div>
            
            {{-- Controls --}}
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
        
        {{-- Navigation Footer --}}
        @if($previewDoc && $allPublicDocs->count() > 1)
            <div class="mt-4 bg-gray-900/50 rounded-lg px-6 py-4 backdrop-blur-md flex items-center justify-between">
                <button wire:click="previousDocument" class="text-white hover:text-blue-400 flex items-center gap-2 font-bold transition disabled:opacity-50 disabled:cursor-not-allowed" {{ $currentDocIndex <= 0 ? 'disabled' : '' }}>
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                    </svg>
                    Previous
                </button>
                
                <span class="text-white font-bold">
                    {{ $currentDocIndex + 1 }} / {{ $allPublicDocs->count() }}
                </span>
                
                <button wire:click="nextDocument" class="text-white hover:text-blue-400 flex items-center gap-2 font-bold transition disabled:opacity-50 disabled:cursor-not-allowed" {{ $currentDocIndex >= $allPublicDocs->count() - 1 ? 'disabled' : '' }}>
                    Next
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                    </svg>
                </button>
            </div>
        @endif
        
    </div>
</div>
{{-- MODAL: BUAT SHIPMENT LANJUTAN (RE-EKSPOR / RE-IMPOR) --}}
@if($showFollowUpModal)
<div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl overflow-hidden border border-slate-200">
        <div class="bg-m2b-primary px-6 py-4 text-white flex items-center justify-between">
            <div>
                <h3 class="font-black text-base">↩️ Buat Shipment Lanjutan (Re-Ekspor / Re-Impor)</h3>
                <p class="text-xs text-blue-200 mt-0.5">Tertaut ke berkas asal #{{ $shipment->awb_number }} — arsip dokumen otomatis sinkron.</p>
            </div>
            <button wire:click="$set('showFollowUpModal', false)" class="text-blue-200 hover:text-white text-xl leading-none">&times;</button>
        </div>

        <form wire:submit.prevent="createFollowUpShipment" class="p-6 space-y-4 max-h-[80vh] overflow-y-auto">
            <div>
                <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Jenis Tindak Lanjut Kepabeanan</label>
                <select wire:model="followUpRegime" class="w-full rounded-lg border-slate-300 text-sm focus:border-m2b-primary focus:ring-m2b-primary">
                    @foreach($this->followUpOptions as $key => $opt)
                        <option value="{{ $key }}">{{ $opt['label'] }}</option>
                    @endforeach
                </select>
                @if(isset($this->followUpOptions[$followUpRegime]['hint']))
                    <p class="text-[11px] text-slate-500 mt-1">{{ $this->followUpOptions[$followUpRegime]['hint'] }}</p>
                @endif
                @error('followUpRegime') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">No. AWB / Referensi Baru *</label>
                    <input type="text" wire:model="followUpAwb" class="w-full rounded-lg border-slate-300 text-sm font-mono" placeholder="Contoh: M2B-EXP-...">
                    @error('followUpAwb') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">No. Ref BC (SPBL / Persetujuan / SKEP)</label>
                    <input type="text" wire:model="followUpReference" class="w-full rounded-lg border-slate-300 text-sm font-mono" placeholder="Opsional">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Asal (Origin) *</label>
                    <input type="text" wire:model="followUpOrigin" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('followUpOrigin') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Tujuan (Destination) *</label>
                    <input type="text" wire:model="followUpDestination" class="w-full rounded-lg border-slate-300 text-sm">
                    @error('followUpDestination') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Koli / Pieces</label>
                    <input type="number" wire:model="followUpPieces" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Parsial? ubah">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Berat (Kg)</label>
                    <input type="number" step="0.01" wire:model="followUpWeight" class="w-full rounded-lg border-slate-300 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Volume (CBM)</label>
                    <input type="number" step="0.01" wire:model="followUpVolume" class="w-full rounded-lg border-slate-300 text-sm">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Tenggat Waktu (Opsional)</label>
                <input type="date" wire:model="followUpDeadline" class="w-full rounded-lg border-slate-300 text-sm">
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Catatan Keterkaitan</label>
                <textarea wire:model="followUpNotes" rows="2" class="w-full rounded-lg border-slate-300 text-sm"></textarea>
            </div>

            @if(strtolower($shipment->service_type ?? '') === 'import')
            <label class="flex items-start gap-2.5 p-3 rounded-lg bg-rose-50 border border-rose-200 cursor-pointer">
                <input type="checkbox" wire:model="markParentReExport" class="mt-0.5 rounded text-rose-600 focus:ring-rose-500">
                <span class="text-xs text-rose-900">
                    <strong>Tandai status shipment impor asal sebagai "Re-Ekspor"</strong><br>
                    <span class="text-rose-700">Disarankan untuk penolakan/Lartas agar jelas bahwa barang tidak masuk ke peredaran bebas. Invoice & dokumen impor tetap utuh.</span>
                </span>
            </label>
            @endif

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" wire:click="$set('showFollowUpModal', false)" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition">Batal</button>
                <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-m2b-primary hover:bg-blue-900 rounded-lg transition">Simpan &amp; Tautkan Berkas</button>
            </div>
        </form>
    </div>
</div>
@endif

{{-- MODAL: ATUR REZIM KEPABEANAN & TENGGAT --}}
@if($showRegimeModal)
<div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg overflow-hidden border border-slate-200">
        <div class="bg-slate-900 px-6 py-4 text-white flex items-center justify-between">
            <div>
                <h3 class="font-black text-base">🏷️ Rezim Kepabeanan &amp; Tenggat Waktu</h3>
                <p class="text-xs text-slate-300 mt-0.5">Tandai Impor Sementara, Ekspor Sementara, atau referensi izin Bea Cukai.</p>
            </div>
            <button wire:click="$set('showRegimeModal', false)" class="text-slate-300 hover:text-white text-xl leading-none">&times;</button>
        </div>

        <form wire:submit.prevent="saveRegime" class="p-6 space-y-4">
            <div>
                <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Rezim Kepabeanan</label>
                <select wire:model="regimeType" class="w-full rounded-lg border-slate-300 text-sm focus:border-m2b-primary focus:ring-m2b-primary">
                    @foreach(\App\Models\Shipment::getCustomsRegimes() as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('regimeType') <span class="text-xs text-red-600">{{ $message }}</span> @enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Tenggat Waktu BC</label>
                    <input type="date" wire:model="regimeDeadline" class="w-full rounded-lg border-slate-300 text-sm">
                    <p class="text-[10px] text-slate-400 mt-0.5">Batas izin impor/ekspor sementara atau retur.</p>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 uppercase mb-1">No. SKEP / SPBL / Ref BC</label>
                    <input type="text" wire:model="regimeReference" class="w-full rounded-lg border-slate-300 text-sm font-mono" placeholder="Contoh: SKEP-123/WBC.04/2026">
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-600 uppercase mb-1">Catatan Kepatuhan / Jaminan</label>
                <textarea wire:model="regimeNotes" rows="3" class="w-full rounded-lg border-slate-300 text-sm" placeholder="Contoh: Bank Garansi Mandiri Rp 150jt, wajib re-ekspor sebelum jatuh tempo."></textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" wire:click="$set('showRegimeModal', false)" class="px-4 py-2 text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg transition">Batal</button>
                <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-m2b-primary hover:bg-blue-900 rounded-lg transition">Simpan Pengaturan</button>
            </div>
        </form>
    </div>
</div>
@endif

<script>
function hsCodeAutocomplete() {
    return {
        search: "",
        results: [],
        showDropdown: false,
        selectedDesc: "",
        async fetchResults() {
            if (this.search.length < 2) { this.results = []; return; }
            try {
                const response = await fetch(`/api/hs-codes/search?q=${encodeURIComponent(this.search)}`);
                this.results = await response.json();
            } catch (e) { this.results = []; }
        },
        selectItem(item) {
            this.search = item.hs_code;
            this.selectedDesc = item.description_id;
            this.showDropdown = false;
            this.$wire.set("form.hs_code", item.hs_code);
        }
    }
}
</script>
</div>
