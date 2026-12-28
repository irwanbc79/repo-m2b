<div class="space-y-5">
    {{-- Header & Action Bar --}}
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div>
            <h1 class="text-xl font-black text-slate-900 flex items-center gap-2">
                <span>📊 Bank Rate Freight</span>
                <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200">Freight Rate Intelligence</span>
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">Intelijen harga pasar otomatis dari inbox shipping line &amp; agent · Mendukung P2P, P2D, D2P, D2D.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="scanEmailsNow" wire:loading.attr="disabled"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-white shadow-sm transition cursor-pointer"
                style="background: linear-gradient(135deg, #1e3a8a, #4f46e5);">
                <span wire:loading.remove wire:target="scanEmailsNow">🤖 Scan Email Rate (Auto AI)</span>
                <span wire:loading wire:target="scanEmailsNow">⏳ Memindai Inbox...</span>
            </button>
            <button type="button" onclick="window.dispatchEvent(new CustomEvent('toggle-mora-ai'))"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-sm transition cursor-pointer">
                <span>✨ Tanya MORA AI</span>
            </button>
            <button type="button" wire:click="openCreateModal"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 shadow-xs transition cursor-pointer">
                <span>+ Input Manual</span>
            </button>
        </div>
    </div>

    {{-- Flash Alerts --}}
    @if(session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between gap-2">
            <span>✅ {{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center justify-between gap-2">
            <span>⚠️ {{ session('error') }}</span>
        </div>
    @endif

    {{-- Kurs Bank Indonesia Bar (Komersial — Terpisah dari Kurs Pajak Kemenkeu) --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs px-4 py-3 flex flex-col md:flex-row md:items-center md:justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <div class="w-9 h-9 rounded-xl flex items-center justify-center text-lg shrink-0" style="background: #eff6ff; color: #1d4ed8;">🏦</div>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-extrabold text-slate-800">Kurs Jual Bank Indonesia (USD/IDR · Acuan Komersial Freight)</span>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-200">
                        {{ $usdBi->source === 'bi_api' ? 'Resmi BI' : ($usdBi->source === 'manual' ? 'Manual Override' : 'Referensi Pasar') }} · {{ $usdBi->rate_date?->format('d M Y') }}
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-3 mt-0.5 text-xs text-slate-600">
                    <span>Jual BI: <strong class="text-slate-900">Rp {{ number_format($usdBi->sell_rate, 0, ',', '.') }}</strong></span>
                    <span>Buffer Selisih Kurs: <strong class="text-slate-900">+Rp {{ number_format($usdBi->buffer_idr ?? 0, 0, ',', '.') }}</strong></span>
                    <span class="px-2 py-0.5 rounded-lg font-extrabold text-emerald-800 bg-emerald-50 border border-emerald-200">
                        Kurs Hitung: Rp {{ number_format($usdBi->effectiveRate(), 0, ',', '.') }} / USD
                    </span>
                </div>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <button type="button" wire:click="syncBiRateNow" wire:loading.attr="disabled"
                class="px-3 py-1.5 rounded-xl text-[11px] font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 transition cursor-pointer">
                <span wire:loading.remove wire:target="syncBiRateNow">🔄 Sync Kurs BI</span>
                <span wire:loading wire:target="syncBiRateNow">⏳ Sync...</span>
            </button>
            <button type="button" wire:click="openBiModal"
                class="px-3 py-1.5 rounded-xl text-[11px] font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                ✏️ Atur Kurs / Buffer
            </button>
        </div>
    </div>

    {{-- 4 KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Rate Aktif</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $kpiActive }} <span class="text-sm font-bold text-slate-500">Rute</span></div>
            <div class="text-[11px] text-slate-500 mt-1">🚢 Laut {{ $kpiSea }} · ✈️ Udara {{ $kpiAir }} · 🚛 Darat {{ $kpiLand }}</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-extrabold text-emerald-600 uppercase tracking-wider">Mitra Terverifikasi</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $kpiTrustedAgents }} <span class="text-sm font-bold text-slate-500">Agen/Carrier</span></div>
            <div class="text-[11px] text-slate-500 mt-1">Domain resmi &amp; Vendor M2B</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-extrabold text-amber-600 uppercase tracking-wider">Segera Expired (≤3 Hari)</div>
            <div class="text-2xl font-black text-amber-700 mt-1">{{ $kpiExpiringSoon }} <span class="text-sm font-bold text-amber-600">Rate</span></div>
            <div class="text-[11px] text-slate-500 mt-1">Segera konfirmasi ulang ke agen</div>
        </div>
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-extrabold text-indigo-600 uppercase tracking-wider">Radar Penurunan &amp; Inquiry</div>
            <div class="text-2xl font-black text-indigo-700 mt-1">{{ $kpiPriceDrop }} <span class="text-sm font-bold text-slate-500">Turun</span> · {{ $kpiInquiries }} <span class="text-sm font-bold text-slate-500">Inq</span></div>
            <div class="text-[11px] text-slate-500 mt-1">Peluang follow-up closing customer</div>
        </div>
    </div>

    {{-- Filter & Sorting Panel --}}
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs space-y-3">
        {{-- Mode Pills + Status + Compare Action --}}
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5">
                @php
                    $modePills = [
                        ''        => 'Semua Moda',
                        'sea_fcl' => '🚢 Laut FCL',
                        'sea_lcl' => '📦 Laut LCL',
                        'air'     => '✈️ Udara',
                        'land'    => '🚛 Darat',
                    ];
                @endphp
                @foreach($modePills as $mKey => $mLabel)
                    <button type="button" wire:click="$set('filterMode', '{{ $mKey }}')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer {{ $filterMode === $mKey ? 'bg-slate-900 text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                        {{ $mLabel }}
                    </button>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if(count($compareIds) >= 2)
                    <button type="button" wire:click="$set('showCompareModal', true)"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 shadow-xs transition cursor-pointer">
                        ⚖️ Bandingkan ({{ count($compareIds) }} Rate)
                    </button>
                @elseif(count($compareIds) === 1)
                    <span class="text-[11px] text-indigo-600 font-semibold">Centang 1 rate lagi untuk bandingkan</span>
                @endif

                <button type="button" wire:click="resetFilters"
                    class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold text-slate-500 hover:text-slate-800 hover:bg-slate-100 transition cursor-pointer">
                    ↺ Reset Filter
                </button>
            </div>
        </div>

        {{-- Detailed Filters: POL, POD, Service Type, Trust, Status, Sort --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
            <input type="text" wire:model.live.debounce.300ms="filterPol"
                placeholder="POL / Origin (Nansha, PVG, Belawan...)"
                class="text-xs border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white focus:outline-none focus:border-indigo-400">
            <input type="text" wire:model.live.debounce.300ms="filterPod"
                placeholder="POD / Tujuan (Jakarta, Belawan, MY...)"
                class="text-xs border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white focus:outline-none focus:border-indigo-400">
            <select wire:model.live="filterService"
                class="text-xs border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white focus:outline-none">
                <option value="">Semua Mekanisme (P2P–D2D)</option>
                <option value="port_to_port">Port to Port (P2P)</option>
                <option value="port_to_door">Port to Door (P2D)</option>
                <option value="door_to_port">Door to Port (D2P)</option>
                <option value="door_to_door">Door to Door (D2D)</option>
            </select>
            <select wire:model.live="filterTrust"
                class="text-xs border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white focus:outline-none">
                <option value="">Semua Sumber / Trust</option>
                <option value="verified_vendor">✅ Verified Vendor M2B</option>
                <option value="corporate">🏢 Corporate Shipping/Agent</option>
                <option value="freemail">⚠️ Freemail (Perlu Cek)</option>
            </select>
            <select wire:model.live="filterStatus"
                class="text-xs border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white focus:outline-none">
                <option value="active">🟢 Hanya Rate Aktif</option>
                <option value="all">📋 Semua (Aktif + Expired)</option>
                <option value="expired">🔴 Hanya Expired</option>
            </select>
            <select wire:model.live="sortBy"
                class="text-xs font-bold border border-indigo-200 rounded-xl px-3 py-2 bg-indigo-50/60 text-indigo-900 focus:bg-white focus:outline-none">
                <option value="cheapest">↕️ Urut: Termurah</option>
                <option value="latest">↕️ Urut: Terbaru Masuk</option>
                <option value="fastest">↕️ Urut: Transit Tercepat</option>
                <option value="expiring">↕️ Urut: Segera Expired</option>
            </select>
        </div>

        <div>
            <input type="text" wire:model.live.debounce.300ms="filterSearch"
                placeholder="🔍 Cari bebas: nama carrier (MSK, CMA, CUL, MTT, HO), perusahaan agen, email, atau catatan..."
                class="w-full text-xs border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white focus:outline-none focus:border-indigo-400">
        </div>
    </div>

    {{-- Main Rate Matrix Table --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                        <th class="py-3 px-3 w-8 text-center">⚖️</th>
                        <th class="py-3 px-3">Moda &amp; Rute (POL → POD)</th>
                        <th class="py-3 px-3">Carrier &amp; Sumber (Trust)</th>
                        <th class="py-3 px-3">Tarif &amp; Estimasi IDR (Kurs BI)</th>
                        <th class="py-3 px-3">Transit &amp; Validitas</th>
                        <th class="py-3 px-3 text-right">Aksi &amp; Closing</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($rates as $idx => $rate)
                        @php
                            $trust = $rate->trustMeta();
                            $expired = $rate->isExpired();
                            $expSoon = $rate->isExpiringSoon(3);
                            $isSelectedCmp = in_array($rate->id, $compareIds, true);
                            $idr20 = $biService->toIdr($rate->rate_20gp, $rate->currency ?: 'USD', $usdBi);
                            $idr40hq = $biService->toIdr($rate->rate_40hq, $rate->currency ?: 'USD', $usdBi);
                            $idrSingle = $biService->toIdr($rate->rate_single, $rate->currency ?: 'USD', $usdBi);
                            $waLink = $rate->whatsappUrl();
                        @endphp
                        <tr wire:key="fr-row-{{ $rate->id }}" class="hover:bg-slate-50/80 transition {{ $expired ? 'opacity-65 bg-slate-50/50' : '' }} {{ $isSelectedCmp ? 'bg-indigo-50/40' : '' }}">
                            <td class="py-3 px-3 text-center align-top">
                                <input type="checkbox" wire:click="toggleCompare({{ $rate->id }})" @checked($isSelectedCmp)
                                    title="Pilih untuk dibandingkan"
                                    class="rounded border-slate-300 text-indigo-600 cursor-pointer mt-1">
                            </td>
                            <td class="py-3 px-3 align-top">
                                <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                    <span class="text-[10px] font-extrabold px-2 py-0.5 rounded-md"
                                        style="{{ $rate->transport_mode === 'air' ? 'background:#f3e8ff;color:#6b21a8;' : ($rate->transport_mode === 'land' ? 'background:#ffedd5;color:#9a3412;' : 'background:#dbeafe;color:#1e40af;') }}">
                                        {{ $rate->modeLabel() }}
                                    </span>
                                    <span class="text-[10px] font-extrabold px-1.5 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-200" title="{{ $rate->serviceLabel() }}">
                                        {{ $rate->serviceShortLabel() }}
                                    </span>
                                    @if($sortBy === 'cheapest' && $idx === 0 && !$expired && $rate->primaryNumericRate())
                                        <span class="text-[9px] font-black px-1.5 py-0.5 rounded-md bg-emerald-100 text-emerald-800">★ TERMURAH</span>
                                    @endif
                                    @if($rate->price_trend === 'down')
                                        <span class="text-[9px] font-black px-1.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200">↓ Turun</span>
                                    @endif
                                </div>
                                <div class="font-extrabold text-slate-900 text-[13px] leading-snug">
                                    {{ $rate->origin_port }} <span class="text-slate-400">→</span> {{ $rate->destination_port }}
                                </div>
                                @if($rate->unit_type || $rate->surcharges_note)
                                    <div class="text-[11px] text-slate-500 mt-0.5">
                                        @if($rate->unit_type) <span class="font-semibold text-slate-700">{{ $rate->unit_type }}</span> @endif
                                        @if($rate->surcharges_note) · {{ $rate->surcharges_note }} @endif
                                    </div>
                                @endif
                            </td>

                            <td class="py-3 px-3 align-top">
                                <div class="font-extrabold text-slate-900">
                                    {{ $rate->carrier_name ?: ($rate->agent_company ?: '-') }}
                                </div>
                                @if($rate->agent_company && $rate->agent_company !== $rate->carrier_name)
                                    <div class="text-[11px] text-slate-600 font-semibold">{{ $rate->agent_company }}</div>
                                @endif
                                <div class="text-[10px] text-slate-400 truncate max-w-[200px]">
                                    {{ $rate->agent_email ?: 'Input Manual' }}
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full inline-flex items-center gap-1"
                                        style="background: {{ $trust['bg'] }}; color: {{ $trust['text'] }};">
                                        <span>{{ $trust['icon'] }}</span><span>{{ $trust['label'] }}</span>
                                    </span>
                                    @if($rate->trust_level !== 'verified_vendor' && ($rate->agent_company || $rate->agent_email))
                                        <button type="button" wire:click="promoteToVendor({{ $rate->id }})"
                                            title="Simpan agen ini ke Master Vendor M2B"
                                            class="text-[10px] font-bold text-indigo-600 hover:underline cursor-pointer">
                                            + Vendor
                                        </button>
                                    @endif
                                </div>
                            </td>

                            <td class="py-3 px-3 align-top">
                                @if($rate->rate_20gp || $rate->rate_40gp || $rate->rate_40hq)
                                    <div class="space-y-0.5">
                                        @if($rate->rate_20gp)
                                            <div class="font-extrabold text-slate-900">
                                                {{ $rate->currency }} {{ number_format($rate->rate_20gp, 0, ',', '.') }}
                                                <span class="text-[10px] font-semibold text-slate-500">/ 20GP</span>
                                                @if($idr20)
                                                    <span class="text-[10px] font-normal text-emerald-700 ml-1">≈ Rp {{ number_format($idr20 / 1000000, 1, ',', '.') }} jt</span>
                                                @endif
                                            </div>
                                        @endif
                                        @if($rate->rate_40hq)
                                            <div class="font-extrabold text-slate-900">
                                                {{ $rate->currency }} {{ number_format($rate->rate_40hq, 0, ',', '.') }}
                                                <span class="text-[10px] font-semibold text-slate-500">/ 40HQ</span>
                                                @if($idr40hq)
                                                    <span class="text-[10px] font-normal text-emerald-700 ml-1">≈ Rp {{ number_format($idr40hq / 1000000, 1, ',', '.') }} jt</span>
                                                @endif
                                            </div>
                                        @elseif($rate->rate_40gp)
                                            <div class="font-extrabold text-slate-900">
                                                {{ $rate->currency }} {{ number_format($rate->rate_40gp, 0, ',', '.') }}
                                                <span class="text-[10px] font-semibold text-slate-500">/ 40GP</span>
                                            </div>
                                        @endif
                                    </div>
                                @elseif($rate->rate_single)
                                    <div class="font-extrabold text-slate-900 text-[13px]">
                                        {{ $rate->currency }} {{ number_format($rate->rate_single, $rate->rate_single < 50 ? 2 : 0, ',', '.') }}
                                        <span class="text-[10px] font-semibold text-slate-500">/ {{ $rate->unit_type ?: 'unit' }}</span>
                                    </div>
                                    @if($idrSingle)
                                        <div class="text-[11px] text-emerald-700 font-semibold">
                                            ≈ Rp {{ number_format($idrSingle, 0, ',', '.') }}
                                        </div>
                                    @endif
                                @else
                                    <span class="inline-block px-2 py-0.5 rounded-lg bg-slate-100 text-slate-700 font-bold text-[11px]">Rate by Inquiry / Schedule</span>
                                @endif
                                @if($rate->notes)
                                    <div class="text-[10px] text-slate-500 mt-1 line-clamp-2 max-w-[230px]" title="{{ $rate->notes }}">{{ $rate->notes }}</div>
                                @endif
                            </td>

                            <td class="py-3 px-3 align-top">
                                <div class="font-bold text-slate-800">
                                    {{ $rate->transit_label ?: ($rate->transit_days ? "T/T {$rate->transit_days} hari" : 'T/T cek agen') }}
                                </div>
                                @if($rate->etd_note)
                                    <div class="text-[11px] text-slate-500">ETD: {{ $rate->etd_note }}</div>
                                @endif
                                @if($rate->free_time_note)
                                    <div class="text-[10px] text-indigo-700 font-semibold">FT: {{ $rate->free_time_note }}</div>
                                @endif
                                <div class="mt-1">
                                    @if($expired)
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-rose-100 text-rose-700">Expired {{ $rate->valid_until?->format('d M') }}</span>
                                    @elseif($expSoon)
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">Berakhir {{ $rate->valid_until?->format('d M') }}</span>
                                    @elseif($rate->valid_until)
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">Aktif s/d {{ $rate->valid_until->format('d M Y') }}</span>
                                    @else
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-blue-50 text-blue-700">Aktif</span>
                                    @endif
                                </div>
                            </td>

                            <td class="py-3 px-3 align-top text-right">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    @if($rate->agent_email)
                                        <button type="button" wire:click="openInquiryModal({{ $rate->id }})"
                                            title="Kirim email konfirmasi space & rate balik ke pengirim"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 transition cursor-pointer">
                                            📩 Inquiry @if($rate->inquiries_count > 0)<span class="ml-0.5 px-1 rounded bg-indigo-600 text-white text-[9px]">{{ $rate->inquiries_count }}</span>@endif
                                        </button>
                                    @endif
                                    @if($waLink)
                                        <a href="{{ $waLink }}" target="_blank"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition">
                                            💬 WA
                                        </a>
                                    @endif
                                    <button type="button" wire:click="openQuoteBuilderModal({{ $rate->id }})"
                                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-xs transition cursor-pointer">
                                        + Quotation
                                    </button>
                                </div>
                                <div class="flex justify-end items-center gap-2 mt-1.5 text-[10px]">
                                    @if($rate->email_id)
                                        <button type="button" wire:click="openEmailPreview({{ $rate->email_id }})"
                                            class="font-bold text-slate-600 hover:text-indigo-700 cursor-pointer">📧 Email Asli</button>
                                    @endif
                                    <button type="button" wire:click="openEditModal({{ $rate->id }})"
                                        class="font-bold text-slate-500 hover:text-slate-900 cursor-pointer">✏️ Edit</button>
                                    <button type="button" wire:click="deleteRate({{ $rate->id }})" wire:confirm="Hapus baris rate ini?"
                                        class="font-bold text-rose-500 hover:text-rose-700 cursor-pointer">🗑️</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-16 text-center text-slate-400">
                                <div class="text-4xl mb-2">📊</div>
                                <div class="font-bold text-slate-700 text-sm">Belum ada data rate yang cocok dengan filter</div>
                                <p class="text-xs mt-1">Klik tombol <strong>🤖 Scan Email Rate (Auto AI)</strong> di kanan atas untuk menarik otomatis penawaran rate dari inbox email M2B, atau tambah manual.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($rates->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                {{ $rates->links() }}
            </div>
        @endif
    </div>

    {{-- MODAL 1: Atur Kurs BI Manual --}}
    @if($showBiModal)
        <div class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4" wire:click.self="$set('showBiModal', false)">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-extrabold text-sm">🏦 Atur Kurs Jual BI &amp; Buffer Selisih Kurs</h3>
                    <button type="button" wire:click="$set('showBiModal', false)" class="text-slate-300 hover:text-white font-bold">✕</button>
                </div>
                <form wire:submit.prevent="saveBiRateManual" class="p-5 space-y-3.5 text-xs">
                    <p class="text-slate-600">Kurs ini terpisah dari Kurs Pajak Kemenkeu dan khusus digunakan sebagai acuan hitung komersial freight &amp; quotation M2B.</p>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Kurs Jual BI (Rp per 1 USD)</label>
                        <input type="number" step="1" wire:model="biSellInput" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold text-sm">
                        @error('biSellInput') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Buffer Pengaman Selisih Kurs (Rp)</label>
                        <input type="number" step="10" wire:model="biBufferInput" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold text-sm">
                        <span class="text-[10px] text-slate-500">Disarankan Rp 100 – Rp 200 untuk proteksi fluktuasi saat bayar ke shipping line.</span>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showBiModal', false)" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">Simpan Kurs BI</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL 2: Input Manual / Edit Rate --}}
    @if($showFormModal)
        <div class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto" wire:click.self="$set('showFormModal', false)">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden my-6">
                <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-extrabold text-sm">{{ $editingId ? '✏️ Edit Freight Rate' : '+ Input Freight Rate Manual' }}</h3>
                    <button type="button" wire:click="$set('showFormModal', false)" class="text-slate-300 hover:text-white font-bold">✕</button>
                </div>
                <form wire:submit.prevent="saveRate" class="p-5 space-y-3.5 text-xs max-h-[80vh] overflow-y-auto">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Moda Transportasi *</label>
                            <select wire:model="fMode" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                                <option value="sea_fcl">🚢 Laut FCL (Container)</option>
                                <option value="sea_lcl">📦 Laut LCL (CBM)</option>
                                <option value="air">✈️ Udara (Air Cargo)</option>
                                <option value="land">🚛 Darat (Trucking)</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Mekanisme Pengiriman *</label>
                            <select wire:model="fService" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                                <option value="port_to_port">Port to Port (P2P)</option>
                                <option value="port_to_door">Port to Door (P2D)</option>
                                <option value="door_to_port">Door to Port (D2P)</option>
                                <option value="door_to_door">Door to Door (D2D)</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">POL / Origin (Kota/Pelabuhan/Bandara Asal) *</label>
                            <input type="text" wire:model="fPol" placeholder="cth: Nansha (CN) / Belawan / PVG" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                            @error('fPol') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">POD / Destination (Kota/Pelabuhan/Bandara Tujuan) *</label>
                            <input type="text" wire:model="fPod" placeholder="cth: Belawan (ID) / Jakarta (ID) / CGK" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                            @error('fPod') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Mata Uang</label>
                            <select wire:model="fCurrency" class="w-full border border-slate-300 rounded-xl px-2.5 py-2">
                                <option value="USD">USD</option>
                                <option value="IDR">IDR</option>
                                <option value="SGD">SGD</option>
                                <option value="CNY">CNY</option>
                                <option value="EUR">EUR</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Rate 20GP</label>
                            <input type="number" step="0.01" wire:model="fRate20" placeholder="905" class="w-full border border-slate-300 rounded-xl px-2.5 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Rate 40GP</label>
                            <input type="number" step="0.01" wire:model="fRate40" placeholder="1750" class="w-full border border-slate-300 rounded-xl px-2.5 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Rate 40HQ</label>
                            <input type="number" step="0.01" wire:model="fRate40hq" placeholder="1810" class="w-full border border-slate-300 rounded-xl px-2.5 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Rate LCL/Air/Truk</label>
                            <input type="number" step="0.01" wire:model="fRateSingle" placeholder="1.60" class="w-full border border-slate-300 rounded-xl px-2.5 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Carrier / Shipping Line</label>
                            <input type="text" wire:model="fCarrier" placeholder="MSK / CMA / MTT / HO" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Perusahaan Agen</label>
                            <input type="text" wire:model="fAgentCompany" placeholder="PT. Sarana Cepat / HIT" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Trust Level</label>
                            <select wire:model="fTrust" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                                <option value="verified_vendor">✅ Verified Vendor</option>
                                <option value="corporate">🏢 Corporate</option>
                                <option value="freemail">⚠️ Freemail</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Nama PIC Agen</label>
                            <input type="text" wire:model="fAgentName" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Email Agen</label>
                            <input type="email" wire:model="fAgentEmail" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">No. HP / WhatsApp Agen</label>
                            <input type="text" wire:model="fAgentPhone" placeholder="+628..." class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Unit / Tier</label>
                            <input type="text" wire:model="fUnitType" placeholder="20GP/40HQ / +300kg" class="w-full border border-slate-300 rounded-xl px-2.5 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Transit (Hari)</label>
                            <input type="number" wire:model="fTransitDays" placeholder="5" class="w-full border border-slate-300 rounded-xl px-2.5 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">ETD / Jadwal</label>
                            <input type="text" wire:model="fEtd" placeholder="6 Jan / Weekly" class="w-full border border-slate-300 rounded-xl px-2.5 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Valid Until</label>
                            <input type="date" wire:model="fValidUntil" class="w-full border border-slate-300 rounded-xl px-2.5 py-2">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Surcharges / Keterangan Term</label>
                            <input type="text" wire:model="fSurcharges" placeholder="All-in Fuel & Sec / Excl. THC" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Free Time (Dem/Det)</label>
                            <input type="text" wire:model="fFreeTime" placeholder="14 days combined" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                    </div>

                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Catatan Tambahan</label>
                        <textarea wire:model="fNotes" rows="2" class="w-full border border-slate-300 rounded-xl px-3 py-2"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showFormModal', false)" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold">Simpan Rate</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL 3: Inquiry / Konfirmasi Rate Balik ke Pengirim Email --}}
    @if($showInquiryModal)
        <div class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto" wire:click.self="$set('showInquiryModal', false)">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl overflow-hidden my-6">
                <div class="px-5 py-3.5 bg-indigo-900 text-white flex items-center justify-between">
                    <h3 class="font-extrabold text-sm">📩 Inquiry &amp; Konfirmasi Space/Rate ke Pengirim</h3>
                    <button type="button" wire:click="$set('showInquiryModal', false)" class="text-indigo-200 hover:text-white font-bold">✕</button>
                </div>
                <form wire:submit.prevent="sendInquiryEmail" class="p-5 space-y-3 text-xs">
                    <div class="flex items-center justify-between bg-indigo-50 border border-indigo-200 rounded-xl px-3 py-2">
                        <span class="font-bold text-indigo-900">Kirim dari: sales@m2b.co.id</span>
                        <div class="flex items-center gap-1.5">
                            <span class="text-[10px] font-bold text-slate-500">Bahasa:</span>
                            <button type="button" wire:click="$set('inquiryLang', 'id')" class="px-2 py-0.5 rounded-lg font-bold {{ $inquiryLang === 'id' ? 'bg-indigo-600 text-white' : 'bg-white text-slate-700' }}">🇮🇩 ID</button>
                            <button type="button" wire:click="$set('inquiryLang', 'en')" class="px-2 py-0.5 rounded-lg font-bold {{ $inquiryLang === 'en' ? 'bg-indigo-600 text-white' : 'bg-white text-slate-700' }}">🇬🇧 EN</button>
                        </div>
                    </div>

                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Kepada (Email Agen/Shipping Line)</label>
                        <input type="email" wire:model="inquiryTo" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        @error('inquiryTo') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Subjek Email</label>
                        <input type="text" wire:model="inquirySubject" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-semibold">
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Isi Konfirmasi (bisa diedit sebelum kirim)</label>
                        <textarea wire:model="inquiryBody" rows="10" class="w-full border border-slate-300 rounded-xl px-3 py-2 leading-relaxed font-sans"></textarea>
                        @error('inquiryBody') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showInquiryModal', false)" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">Batal</button>
                        <button type="submit" wire:loading.attr="disabled" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">
                            <span wire:loading.remove wire:target="sendInquiryEmail">📨 Kirim Inquiry Sekarang</span>
                            <span wire:loading wire:target="sendInquiryEmail">⏳ Mengirim...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL 4: Kalkulator Door-to-Door & Buat Draft Quotation --}}
    @if($showQuoteModal && $quoteRate)
        @php
            $qUnitVal = match ($quoteUnitPick) {
                '20gp' => $quoteRate->rate_20gp,
                '40gp' => $quoteRate->rate_40gp,
                '40hq' => $quoteRate->rate_40hq,
                default => $quoteRate->rate_single ?: $quoteRate->primaryNumericRate(),
            };
            $qFreightIdr = $biService->toIdr($qUnitVal, $quoteRate->currency ?: 'USD', $usdBi) ?? 0;
            $qQty = max(1, (int) $quoteQty);
            $qMarginPct = max(0, (float) $quoteMarginPercent);
            $qFreightSell = round($qFreightIdr * (1 + $qMarginPct / 100), -3);
            $qEstProfit = ($qFreightSell - $qFreightIdr) * $qQty;
            $qSub = ($qFreightSell * $qQty) + ((float) $quoteLocalCharges * $qQty) + (float) $quoteCustomsFee + ((float) $quoteTruckingFee * $qQty);
        @endphp
        <div class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto" wire:click.self="$set('showQuoteModal', false)">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden my-6">
                <div class="px-5 py-3.5 bg-emerald-800 text-white flex items-center justify-between">
                    <div>
                        <h3 class="font-extrabold text-sm">🧮 Kalkulator Door-to-Door &amp; Draft Quotation</h3>
                        <p class="text-[11px] text-emerald-100">{{ $quoteRate->origin_port }} → {{ $quoteRate->destination_port }} · {{ $quoteRate->carrier_name ?: $quoteRate->agent_company }}</p>
                    </div>
                    <button type="button" wire:click="$set('showQuoteModal', false)" class="text-emerald-200 hover:text-white font-bold">✕</button>
                </div>
                <form wire:submit.prevent="createDraftQuotation" class="p-5 space-y-3.5 text-xs max-h-[82vh] overflow-y-auto">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Customer Terdaftar (Opsional)</label>
                            <select wire:model.live="quoteCustomerId" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                                <option value="">— Atau isi prospek baru di kanan —</option>
                                @foreach($customers as $c)
                                    <option value="{{ $c->id }}">{{ $c->company_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Nama Perusahaan Prospek (jika belum terdaftar)</label>
                            <input type="text" wire:model="quoteManualCompany" placeholder="PT. Contoh Importir" class="w-full border border-slate-300 rounded-xl px-3 py-2" @disabled((bool) $quoteCustomerId)>
                            @error('quoteManualCompany') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Mekanisme Penawaran</label>
                            <select wire:model.live="quoteServiceType" class="w-full border border-slate-300 rounded-xl px-3 py-2 font-bold">
                                <option value="port_to_port">Port to Port (P2P)</option>
                                <option value="port_to_door">Port to Door (P2D)</option>
                                <option value="door_to_port">Door to Port (D2P)</option>
                                <option value="door_to_door">Door to Door (D2D)</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Unit Tarif Dipakai</label>
                            <select wire:model.live="quoteUnitPick" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                                @if($quoteRate->rate_20gp) <option value="20gp">20GP ({{ $quoteRate->currency }} {{ number_format($quoteRate->rate_20gp, 0) }})</option> @endif
                                @if($quoteRate->rate_40gp) <option value="40gp">40GP ({{ $quoteRate->currency }} {{ number_format($quoteRate->rate_40gp, 0) }})</option> @endif
                                @if($quoteRate->rate_40hq) <option value="40hq">40HQ ({{ $quoteRate->currency }} {{ number_format($quoteRate->rate_40hq, 0) }})</option> @endif
                                <option value="single">Single / Custom ({{ $quoteRate->currency }} {{ number_format($quoteRate->rate_single ?: ($quoteRate->primaryNumericRate() ?? 0), 2) }})</option>
                            </select>
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Qty &amp; Margin Freight (%)</label>
                            <div class="flex gap-2">
                                <input type="number" min="1" wire:model.live="quoteQty" class="w-1/2 border border-slate-300 rounded-xl px-2.5 py-2 font-bold" title="Qty">
                                <input type="number" min="0" step="1" wire:model.live="quoteMarginPercent" class="w-1/2 border border-emerald-300 rounded-xl px-2.5 py-2 font-bold text-emerald-800 bg-emerald-50" title="Margin %">
                            </div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Local Charges / Unit (Rp)</label>
                            <input type="number" step="50000" wire:model.live="quoteLocalCharges" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Customs Clearance / PPJK (Rp)</label>
                            <input type="number" step="50000" wire:model.live="quoteCustomsFee" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Trucking / Dooring / Unit (Rp)</label>
                            <input type="number" step="50000" wire:model.live="quoteTruckingFee" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        </div>
                    </div>

                    {{-- Live Profit & Grand Total Preview --}}
                    <div class="rounded-xl p-3.5 bg-slate-900 text-white grid grid-cols-3 gap-3">
                        <div>
                            <div class="text-[10px] text-slate-400 uppercase font-bold">Modal Freight (Kurs BI)</div>
                            <div class="text-sm font-black mt-0.5">Rp {{ number_format($qFreightIdr * $qQty, 0, ',', '.') }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-emerald-300 uppercase font-bold">Estimasi Margin Freight</div>
                            <div class="text-sm font-black text-emerald-400 mt-0.5">+Rp {{ number_format($qEstProfit, 0, ',', '.') }}</div>
                        </div>
                        <div>
                            <div class="text-[10px] text-amber-300 uppercase font-bold">Est. Total Penawaran</div>
                            <div class="text-base font-black text-white mt-0.5">Rp {{ number_format($qSub, 0, ',', '.') }}</div>
                        </div>
                    </div>

                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Catatan Quotation</label>
                        <textarea wire:model="quoteNotes" rows="2" class="w-full border border-slate-300 rounded-xl px-3 py-2"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" wire:click="$set('showQuoteModal', false)" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold">✅ Simpan ke Draft Quotation</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL 5: Bandingkan 2–3 Rate Berdampingan --}}
    @if($showCompareModal && $compareRates->count() >= 2)
        <div class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto" wire:click.self="$set('showCompareModal', false)">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl overflow-hidden my-6">
                <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-extrabold text-sm">⚖️ Perbandingan Rate Berdampingan (Opsi Hemat vs Cepat)</h3>
                    <button type="button" wire:click="$set('showCompareModal', false)" class="text-slate-300 hover:text-white font-bold">✕</button>
                </div>
                <div class="p-5 grid grid-cols-1 md:grid-cols-{{ min(3, $compareRates->count()) }} gap-4 text-xs">
                    @foreach($compareRates as $cr)
                        @php $ct = $cr->trustMeta(); @endphp
                        <div class="rounded-2xl border border-slate-200 p-4 space-y-2.5 bg-slate-50/50">
                            <div class="flex items-center justify-between">
                                <span class="font-black text-sm text-slate-900">{{ $cr->carrier_name ?: $cr->agent_company }}</span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full" style="background:{{ $ct['bg'] }};color:{{ $ct['text'] }};">{{ $ct['icon'] }} {{ $ct['label'] }}</span>
                            </div>
                            <div class="font-bold text-indigo-700">{{ $cr->origin_port }} → {{ $cr->destination_port }} ({{ $cr->serviceShortLabel() }})</div>
                            <div class="p-2.5 rounded-xl bg-white border border-slate-200 space-y-1">
                                @if($cr->rate_20gp) <div>20GP: <strong>{{ $cr->currency }} {{ number_format($cr->rate_20gp, 0) }}</strong> (≈ Rp {{ number_format(($biService->toIdr($cr->rate_20gp, $cr->currency, $usdBi) ?? 0)/1000000, 1, ',', '.') }} jt)</div> @endif
                                @if($cr->rate_40hq) <div>40HQ: <strong>{{ $cr->currency }} {{ number_format($cr->rate_40hq, 0) }}</strong> (≈ Rp {{ number_format(($biService->toIdr($cr->rate_40hq, $cr->currency, $usdBi) ?? 0)/1000000, 1, ',', '.') }} jt)</div> @endif
                                @if($cr->rate_single) <div>Tarif: <strong>{{ $cr->currency }} {{ number_format($cr->rate_single, 2) }}</strong> / {{ $cr->unit_type }}</div> @endif
                            </div>
                            <div class="text-slate-600 space-y-1">
                                <div>⏱️ Transit: <strong>{{ $cr->transit_label ?: ($cr->transit_days ? $cr->transit_days . ' hari' : '-') }}</strong></div>
                                <div>📅 ETD: <strong>{{ $cr->etd_note ?: '-' }}</strong></div>
                                <div>🗓️ Valid s/d: <strong>{{ $cr->valid_until?->format('d M Y') ?: '-' }}</strong></div>
                                <div>🏢 Agen: {{ $cr->agent_company ?: '-' }}</div>
                            </div>
                            <div class="pt-2 flex gap-2">
                                @if($cr->agent_email)
                                    <button type="button" wire:click="$set('showCompareModal', false); openInquiryModal({{ $cr->id }})" class="flex-1 py-1.5 rounded-xl bg-indigo-50 text-indigo-700 font-bold border border-indigo-200">📩 Inquiry</button>
                                @endif
                                <button type="button" wire:click="$set('showCompareModal', false); openQuoteBuilderModal({{ $cr->id }})" class="flex-1 py-1.5 rounded-xl bg-emerald-600 text-white font-bold">+ Quotation</button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    {{-- MODAL 6: Preview Email Asli --}}
    @if($showEmailModal && $previewEmail)
        <div class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4 overflow-y-auto" wire:click.self="$set('showEmailModal', false)">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden my-6">
                <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between">
                    <div class="min-w-0 pr-3">
                        <h3 class="font-extrabold text-sm truncate">📧 {{ $previewEmail['subject'] }}</h3>
                        <p class="text-[11px] text-slate-300 truncate">Dari: {{ $previewEmail['from_name'] }} &lt;{{ $previewEmail['from_email'] }}&gt; · {{ $previewEmail['email_date'] }}</p>
                    </div>
                    <button type="button" wire:click="$set('showEmailModal', false)" class="text-slate-300 hover:text-white font-bold shrink-0">✕</button>
                </div>
                <div class="p-5 space-y-3 text-xs max-h-[75vh] overflow-y-auto">
                    @if(!empty($previewEmail['attachments']))
                        <div class="flex flex-wrap gap-1.5 pb-2 border-b border-slate-200">
                            @foreach($previewEmail['attachments'] as $att)
                                <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 font-bold text-[11px]">📎 {{ $att->filename }}</span>
                            @endforeach
                        </div>
                    @endif
                    <pre class="whitespace-pre-wrap font-sans text-xs text-slate-800 leading-relaxed bg-slate-50 p-4 rounded-xl border border-slate-200">{{ $previewEmail['body_text'] }}</pre>
                </div>
                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex items-center justify-between">
                    <a href="{{ route('admin.email.inbox', ['mailbox' => $previewEmail['mailbox'], 'email' => $previewEmail['id']]) }}"
                        class="text-xs font-bold text-indigo-700 hover:underline">Buka Lengkap di Email Inbox →</a>
                    <button type="button" wire:click="$set('showEmailModal', false)" class="px-4 py-1.5 rounded-xl bg-slate-200 text-slate-800 text-xs font-bold">Tutup</button>
                </div>
            </div>
        </div>
    @endif
</div>
