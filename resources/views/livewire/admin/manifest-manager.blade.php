<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div>
            <h1 class="text-xl font-black text-slate-900 flex items-center gap-2">
                <span>📜 Manifest (BC 1.1 Hub)</span>
                <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">Live DJBC · CEISA 4.0</span>
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">Pusat pengecekan &amp; pemantauan BC 1.1 Inward Manifest seluruh impor M2B — cek bebas per B/L maupun auto-check tiap 30 menit.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="checkAllWaitingNow" wire:loading.attr="disabled"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-white shadow-sm transition cursor-pointer"
                style="background: linear-gradient(135deg, #0f2c59, #1d4ed8);">
                <span wire:loading.remove wire:target="checkAllWaitingNow">🔄 Cek Semua Menunggu (DJBC)</span>
                <span wire:loading wire:target="checkAllWaitingNow">⏳ Mengecek ke DJBC...</span>
            </button>
            <a href="https://ceisa.m2b.co.id" target="_blank"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-emerald-800 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition">
                <span>🚀 Buka ceisa.m2b.co.id</span>
            </a>
        </div>
    </div>

    {{-- Flash Alerts --}}
    @if(session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">✅ {{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold">⚠️ {{ session('warning') }}</div>
    @endif
    @if(session('error'))
        <div class="px-4 py-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">❌ {{ session('error') }}</div>
    @endif

    {{-- 4 KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5">
        <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
            <div class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider">Impor Aktif</div>
            <div class="text-2xl font-black text-slate-900 mt-1">{{ $kpiActive }} <span class="text-sm font-bold text-slate-500">Shipment</span></div>
            <div class="text-[11px] text-slate-500 mt-1">Auto-polling BC 1.1 tiap 30 menit</div>
        </div>
        <div class="bg-white rounded-2xl border border-emerald-200 p-4 shadow-xs">
            <div class="text-[10px] font-extrabold text-emerald-600 uppercase tracking-wider">🟢 BC 1.1 Terbit</div>
            <div class="text-2xl font-black text-emerald-700 mt-1">{{ $kpiIssued }} <span class="text-sm font-bold text-emerald-600">Dokumen</span></div>
            <div class="text-[11px] text-slate-500 mt-1">Siap submit PIB di CEISA 4.0</div>
        </div>
        <div class="bg-white rounded-2xl border border-amber-200 p-4 shadow-xs">
            <div class="text-[10px] font-extrabold text-amber-600 uppercase tracking-wider">🟡 Menunggu BC 1.1</div>
            <div class="text-2xl font-black text-amber-700 mt-1">{{ $kpiWaiting }} <span class="text-sm font-bold text-amber-600">Shipment</span></div>
            <div class="text-[11px] text-slate-500 mt-1">Belum ada Nomor Aju PIB</div>
        </div>
        <div class="bg-white rounded-2xl border border-rose-200 p-4 shadow-xs">
            <div class="text-[10px] font-extrabold text-rose-600 uppercase tracking-wider">🔴 Alarm H-2 (Kritis)</div>
            <div class="text-2xl font-black text-rose-700 mt-1">{{ $kpiUrgent }} <span class="text-sm font-bold text-rose-600">Shipment</span></div>
            <div class="text-[11px] text-slate-500 mt-1">Kapal ≤2 hari/tiba, BC 1.1 kosong</div>
        </div>
    </div>

    {{-- PANEL 1: Cek BC 1.1 Live Bebas (Standalone atau Tautkan ke Shipment) --}}
    <div class="bg-white rounded-2xl border border-indigo-200 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 text-white flex flex-wrap items-center justify-between gap-2" style="background: linear-gradient(135deg, #0f172a, #1e3a8a);">
            <div>
                <h2 class="font-extrabold text-sm flex items-center gap-2">🔍 Cek BC 1.1 Live ke Bea Cukai (DJBC)</h2>
                <p class="text-[11px] text-blue-200">Bisa cek nomor B/L / AWB apa saja tanpa harus membuat shipment dulu, atau tautkan langsung ke shipment impor aktif.</p>
            </div>
            <span class="text-[10px] font-bold px-2.5 py-1 rounded-full bg-white/15 text-emerald-300">Endpoint: /v2/openapi/manifes-bc11</span>
        </div>

        <form wire:submit.prevent="checkLiveBc11" class="p-5 space-y-3.5">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Tautkan Shipment (Opsional)</label>
                    <select wire:model.live="linkShipmentId" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white">
                        <option value="">— Cek Bebas (Tanpa Shipment) —</option>
                        @foreach($activeImportOptions as $opt)
                            <option value="{{ $opt->id }}">{{ $opt->awb_number }} · {{ \Illuminate\Support\Str::limit($opt->customer?->company_name ?? '-', 24) }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">No. Host B/L atau AWB *</label>
                    <input type="text" wire:model="blNo" placeholder="cth: OOLU23436110160" class="w-full font-mono border border-slate-300 rounded-xl px-3 py-2 bg-white focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Tanggal B/L / AWB *</label>
                    <input type="date" wire:model="blDate" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white focus:border-indigo-500 focus:outline-none">
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Kantor Pabean *</label>
                    <select wire:model="officeCode" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white">
                        @foreach(\App\Services\CeisaBridgeService::CUSTOMS_OFFICES as $kCode => $kLabel)
                            <option value="{{ $kCode }}">{{ $kLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="font-bold text-slate-700 block mb-1">Nama Consignee (Opsional)</label>
                    <input type="text" wire:model="consigneeName" placeholder="cth: JAYA ELEKTRIKAL" class="w-full border border-slate-300 rounded-xl px-3 py-2 bg-white focus:border-indigo-500 focus:outline-none">
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <span class="text-[11px] text-slate-500">Tips: Format tanggal otomatis dikonversi ke <code class="bg-slate-100 px-1 rounded">DD-MM-YYYY</code> sesuai standar DJBC.</span>
                <button type="submit" wire:loading.attr="disabled"
                    class="px-5 py-2.5 rounded-xl text-xs font-extrabold text-white bg-indigo-600 hover:bg-indigo-700 shadow-sm transition cursor-pointer">
                    <span wire:loading.remove wire:target="checkLiveBc11">🔍 Cek BC 1.1 Live ke DJBC</span>
                    <span wire:loading wire:target="checkLiveBc11">⏳ Menghubungi Server Bea Cukai...</span>
                </button>
            </div>

            @if($liveFeedback)
                <div class="px-4 py-3 rounded-xl text-xs font-semibold border {{ $liveFeedbackType === 'success' ? 'bg-emerald-50 border-emerald-300 text-emerald-900' : ($liveFeedbackType === 'error' ? 'bg-rose-50 border-rose-300 text-rose-900' : 'bg-amber-50 border-amber-300 text-amber-900') }}">
                    {{ $liveFeedback }}
                </div>
            @endif

            {{-- Hasil Live BC 1.1 (4 Kartu Resmi DJBC) --}}
            @if($liveResult && $liveResult['found'])
                @php
                    $d = $liveResult['data'];
                    $containers = (array) ($d['listContainer'] ?? []);
                    $copyStr = "BC 1.1: " . ($d['noBc11'] ?? '-') . " | Tgl: " . ($d['tglBc11'] ?? '-') . " | Pos: " . ($d['noPos'] ?? '-') . " | TPS: " . ($d['kodeGudang'] ?? '-') . " | Kapal: " . ($d['namaSaranaPengangkut'] ?? '-') . " / " . ($d['noVoyage'] ?? '-') . " | B/L: " . $liveResult['bl_no'];
                @endphp
                <div class="rounded-2xl border border-emerald-300 bg-emerald-50/70 p-4 space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded-full bg-emerald-600 text-white text-[10px] font-black">🟢 BC 1.1 RESMI TERBIT</span>
                            <span class="text-xs font-bold text-emerald-900">B/L: {{ $liveResult['bl_no'] }} ({{ $liveResult['office_code'] }})</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button"
                                    x-data="{ copied: false }"
                                    @click="navigator.clipboard.writeText(@js($copyStr)); copied = true; setTimeout(() => copied = false, 2000);"
                                    class="px-3 py-1.5 rounded-lg bg-white border border-emerald-300 text-emerald-800 text-[11px] font-bold hover:bg-emerald-100 cursor-pointer">
                                <span x-show="!copied">📋 Copy No. BC 1.1 &amp; Pos</span>
                                <span x-show="copied" x-cloak>✓ Disalin!</span>
                            </button>
                            <a href="https://ceisa.m2b.co.id" target="_blank" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold">
                                🚀 Submit PIB di CEISA
                            </a>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                        <div class="bg-white rounded-xl border border-emerald-200 p-3">
                            <div class="text-[10px] font-extrabold text-slate-400 uppercase">Nomor &amp; Tgl BC 1.1</div>
                            <div class="text-base font-black text-emerald-800 font-mono mt-0.5">{{ $d['noBc11'] ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">Tgl: {{ $d['tglBc11'] ?? '-' }}</div>
                        </div>
                        <div class="bg-white rounded-xl border border-emerald-200 p-3">
                            <div class="text-[10px] font-extrabold text-slate-400 uppercase">Pos / Subpos &amp; TPS</div>
                            <div class="text-base font-black text-slate-900 font-mono mt-0.5">{{ $d['noPos'] ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">Kode Gudang/TPS: <b class="text-slate-800">{{ $d['kodeGudang'] ?? '-' }}</b></div>
                        </div>
                        <div class="bg-white rounded-xl border border-emerald-200 p-3">
                            <div class="text-[10px] font-extrabold text-slate-400 uppercase">Kapal, Voyage &amp; Tiba</div>
                            <div class="text-sm font-black text-slate-900 mt-0.5">{{ $d['namaSaranaPengangkut'] ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">Voy: {{ $d['noVoyage'] ?? '-' }} ({{ $d['bendera'] ?? '-' }}) · Tiba: {{ $d['tglTiba'] ?? '-' }}</div>
                        </div>
                        <div class="bg-white rounded-xl border border-emerald-200 p-3">
                            <div class="text-[10px] font-extrabold text-slate-400 uppercase">Penerima &amp; Kontainer</div>
                            <div class="text-xs font-extrabold text-slate-900 mt-0.5 truncate">{{ $d['namaPenerima'] ?? ($d['namaPemilik'] ?? '-') }}</div>
                            <div class="text-[11px] text-emerald-700 font-semibold mt-0.5">
                                {{ !empty($containers) ? count($containers) . ' kontainer di manifest' : ('Bongkar: ' . ($d['pelBongkar'] ?? '-')) }}
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </form>
    </div>

    {{-- PANEL 2: Daftar Monitoring Manifest Seluruh Shipment Impor --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="p-4 border-b border-slate-200 flex flex-col md:flex-row md:items-center md:justify-between gap-3 bg-slate-50/70">
            <div class="flex flex-wrap items-center gap-1.5">
                @php
                    $tabs = [
                        'all'     => 'Semua Impor',
                        'issued'  => '🟢 BC 1.1 Terbit',
                        'waiting' => '🟡 Menunggu BC 1.1',
                        'urgent'  => '🔴 Alarm H-2',
                    ];
                @endphp
                @foreach($tabs as $tKey => $tLabel)
                    <button type="button" wire:click="$set('filterStatus', '{{ $tKey }}')"
                        class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer {{ $filterStatus === $tKey ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100' }}">
                        {{ $tLabel }}
                    </button>
                @endforeach
            </div>

            <div class="w-full md:w-80">
                <input type="text" wire:model.live.debounce.300ms="search"
                    placeholder="🔍 Cari Shipment, Customer, B/L, No. BC 1.1, Kapal..."
                    class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2 bg-white focus:outline-none focus:border-indigo-500">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider">
                        <th class="py-3 px-4">Shipment &amp; Customer</th>
                        <th class="py-3 px-4">B/L &amp; Kantor Pabean</th>
                        <th class="py-3 px-4">Status &amp; Data BC 1.1</th>
                        <th class="py-3 px-4">Kapal / ETA / PIB</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-xs">
                    @forelse($shipments as $s)
                        @php
                            $issued = $s->bc11_status === 'issued' && filled($s->bc11_number);
                            $eta = $s->tracking_eta_at ?? $s->estimated_arrival;
                            $urgent = !$issued && !$s->ceisa_nomor_aju && !in_array($s->status, ['completed', 'cancelled']) && $eta && $eta->lte(now()->addDays(2));
                            $copyRow = $issued
                                ? "BC 1.1: {$s->bc11_number} | Tgl: " . ($s->bc11_date?->format('d-m-Y') ?? '-') . " | Pos: " . ($s->bc11_pos ?? '-') . " | TPS: " . ($s->bc11_tps_code ?? '-')
                                : '';
                        @endphp
                        <tr wire:key="man-row-{{ $s->id }}" class="hover:bg-slate-50/80 transition {{ $urgent ? 'bg-rose-50/40' : '' }}">
                            <td class="py-3 px-4 align-top">
                                <a href="{{ route('admin.shipments.show', $s->id) }}" class="font-extrabold text-indigo-700 hover:underline text-[13px]">
                                    {{ $s->awb_number }}
                                </a>
                                <div class="text-[11px] font-semibold text-slate-700 mt-0.5">{{ $s->customer?->company_name ?? '-' }}</div>
                                <div class="text-[10px] text-slate-400 uppercase mt-0.5">{{ $s->shipment_type }} · {{ str_replace('_', ' ', $s->status) }}</div>
                            </td>

                            <td class="py-3 px-4 align-top">
                                <div class="font-mono font-bold text-slate-900">{{ $s->bc11_bl_no ?: ($s->bl_number ?: 'Belum diisi') }}</div>
                                <div class="text-[11px] text-slate-500">
                                    Tgl B/L: {{ $s->bc11_bl_date?->format('d M Y') ?? '-' }}
                                </div>
                                <div class="text-[10px] text-slate-400 font-mono">Kantor: {{ $s->bc11_office_code ?: '020100' }}</div>
                            </td>

                            <td class="py-3 px-4 align-top">
                                @if($issued)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        🟢 TERBIT · {{ $s->bc11_number }}
                                    </span>
                                    <div class="text-[11px] text-slate-700 mt-1">
                                        Pos: <b class="font-mono">{{ $s->bc11_pos ?: '-' }}</b> · TPS: <b class="font-mono">{{ $s->bc11_tps_code ?: '-' }}</b>
                                    </div>
                                    <div class="text-[10px] text-slate-400">Tgl BC 1.1: {{ $s->bc11_date?->format('d M Y') ?? '-' }}</div>
                                @elseif($urgent)
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-100 text-rose-800 border border-rose-200">
                                        🔴 ALARM H-2 · BELUM TERBIT
                                    </span>
                                    <div class="text-[10px] text-rose-600 mt-1">Segera kejar manifest ke pelayaran!</div>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                                        🟡 MENUNGGU BC 1.1
                                    </span>
                                    @if($s->bc11_last_checked_at)
                                        <div class="text-[10px] text-slate-400 mt-1">Dicek: {{ $s->bc11_last_checked_at->timezone('Asia/Jakarta')->format('d M H:i') }}</div>
                                    @endif
                                @endif
                            </td>

                            <td class="py-3 px-4 align-top">
                                <div class="font-bold text-slate-800">{{ $s->bc11_vessel_name ?: ($s->tracking_vessel_name ?: '-') }}</div>
                                <div class="text-[11px] text-slate-500">ETA: {{ $eta?->format('d M Y') ?? '-' }}</div>
                                @if($s->ceisa_nomor_aju)
                                    <span class="inline-block mt-1 px-2 py-0.5 rounded text-[10px] font-bold bg-sky-50 text-sky-800 border border-sky-200">
                                        PIB: {{ $s->ceisa_status ?: 'Terdaftar' }}
                                    </span>
                                @endif
                            </td>

                            <td class="py-3 px-4 align-top text-right">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <button type="button" wire:click="checkSingleShipment({{ $s->id }})" wire:loading.attr="disabled"
                                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-white bg-indigo-600 hover:bg-indigo-700 transition cursor-pointer">
                                        🔍 Cek Live
                                    </button>
                                    <button type="button" wire:click="openAssignModal({{ $s->id }})"
                                        class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                                        ✏️ Set B/L
                                    </button>
                                    @if($issued)
                                        <button type="button"
                                                x-data="{ c: false }"
                                                @click="navigator.clipboard.writeText(@js($copyRow)); c = true; setTimeout(() => c = false, 1500);"
                                                class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 transition cursor-pointer">
                                            <span x-show="!c">📋 Copy</span><span x-show="c" x-cloak>✓</span>
                                        </button>
                                        <button type="button" wire:click="openDetailModal({{ $s->id }})"
                                            class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-slate-700 bg-white border border-slate-200 hover:bg-slate-50 transition cursor-pointer">
                                            👁️ Detail
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-12 text-center text-slate-400 text-xs">Tidak ada data shipment impor yang cocok dengan filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($shipments->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">{{ $shipments->links() }}</div>
        @endif
    </div>

    {{-- MODAL: Set No. B/L, Tgl B/L & Kantor Pabean lalu Cek Live --}}
    @if($showAssignModal)
        <div class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4" wire:click.self="$set('showAssignModal', false)">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between">
                    <h3 class="font-extrabold text-sm">✏️ Set Data B/L &amp; Cek BC 1.1 Live</h3>
                    <button type="button" wire:click="$set('showAssignModal', false)" class="text-slate-300 hover:text-white font-bold">✕</button>
                </div>
                <form wire:submit.prevent="saveAndCheckShipment" class="p-5 space-y-3.5 text-xs">
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Nomor Host B/L atau AWB *</label>
                        <input type="text" wire:model="assignBlNo" class="w-full font-mono border border-slate-300 rounded-xl px-3 py-2">
                        @error('assignBlNo') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Tanggal B/L / AWB *</label>
                        <input type="date" wire:model="assignBlDate" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                        @error('assignBlDate') <span class="text-rose-600 text-[11px]">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="font-bold text-slate-700 block mb-1">Kantor Pabean *</label>
                        <select wire:model="assignOffice" class="w-full border border-slate-300 rounded-xl px-3 py-2">
                            @foreach(\App\Services\CeisaBridgeService::CUSTOMS_OFFICES as $kCode => $kLabel)
                                <option value="{{ $kCode }}">{{ $kLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" wire:click="$set('showAssignModal', false)" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">Batal</button>
                        <button type="submit" wire:loading.attr="disabled" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">
                            <span wire:loading.remove wire:target="saveAndCheckShipment">🔍 Simpan &amp; Cek DJBC</span>
                            <span wire:loading wire:target="saveAndCheckShipment">⏳ Mengecek...</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- MODAL: Detail Lengkap BC 1.1 & Daftar Kontainer --}}
    @if($showDetailModal && $detailShipment)
        @php $dPay = (array) ($detailShipment->bc11_payload ?? []); $dCont = (array) ($dPay['listContainer'] ?? []); @endphp
        <div class="fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4" wire:click.self="$set('showDetailModal', false)">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl overflow-hidden">
                <div class="px-5 py-3.5 bg-emerald-900 text-white flex items-center justify-between">
                    <div>
                        <h3 class="font-extrabold text-sm">📜 Detail BC 1.1 · {{ $detailShipment->awb_number }}</h3>
                        <p class="text-[11px] text-emerald-200">{{ $detailShipment->customer?->company_name }}</p>
                    </div>
                    <button type="button" wire:click="$set('showDetailModal', false)" class="text-emerald-200 hover:text-white font-bold">✕</button>
                </div>
                <div class="p-5 space-y-3 text-xs">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="text-[10px] text-slate-400 font-bold uppercase">Nomor &amp; Tgl BC 1.1</div>
                            <div class="font-mono font-black text-emerald-800 text-sm">{{ $detailShipment->bc11_number }}</div>
                            <div class="text-slate-600">{{ $detailShipment->bc11_date?->format('d M Y') ?? '-' }}</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="text-[10px] text-slate-400 font-bold uppercase">Pos &amp; Kode TPS</div>
                            <div class="font-mono font-black text-slate-900 text-sm">{{ $detailShipment->bc11_pos ?: '-' }}</div>
                            <div class="text-slate-600">TPS: {{ $detailShipment->bc11_tps_code ?: '-' }}</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="text-[10px] text-slate-400 font-bold uppercase">Sarana Pengangkut</div>
                            <div class="font-bold text-slate-900">{{ $detailShipment->bc11_vessel_name ?: '-' }}</div>
                            <div class="text-slate-600">Voy: {{ $detailShipment->bc11_voyage_no ?: '-' }} · Tiba: {{ $detailShipment->bc11_arrival_date?->format('d M Y') ?? '-' }}</div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="text-[10px] text-slate-400 font-bold uppercase">Pelabuhan</div>
                            <div class="text-slate-800">Asal: <b>{{ $dPay['pelAsal'] ?? '-' }}</b></div>
                            <div class="text-slate-800">Bongkar: <b>{{ $dPay['pelBongkar'] ?? '-' }}</b></div>
                        </div>
                    </div>
                    @if(!empty($dCont))
                        <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200">
                            <div class="text-[10px] font-extrabold text-emerald-800 uppercase mb-1">Daftar Kontainer di Manifest ({{ count($dCont) }})</div>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach($dCont as $ct)
                                    <span class="px-2 py-0.5 rounded bg-white border border-emerald-200 font-mono font-bold text-slate-800">
                                        {{ is_array($ct) ? ($ct['nomorKontainer'] ?? ($ct['noKontainer'] ?? json_encode($ct))) : $ct }}
                                    </span>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
                <div class="px-5 py-3 bg-slate-50 border-t border-slate-200 flex justify-between items-center">
                    <a href="{{ route('admin.shipments.show', $detailShipment->id) }}" class="text-xs font-bold text-indigo-700 hover:underline">Buka Detail Shipment →</a>
                    <button type="button" wire:click="$set('showDetailModal', false)" class="px-4 py-1.5 rounded-xl bg-slate-200 text-slate-800 text-xs font-bold">Tutup</button>
                </div>
            </div>
        </div>
    @endif
</div>
