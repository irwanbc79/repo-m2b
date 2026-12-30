<div class="space-y-4" x-data="{
    showModal: @entangle('showCreateModal'),
    mobileTab: 'chat',
    mediaPreview: { open: false, type: '', url: '', title: '' },
    openMedia(type, url, title) {
        this.mediaPreview = { open: true, type, url, title: title || 'Preview Lampiran' };
    }
}" x-on:open-wa-url.window="window.open($event.detail.url, '_blank')" x-on:keydown.escape.window="mediaPreview.open = false">
    @section('header', 'MORA Leads — Sales CRM')

    @if($this->canViewKpi())
    {{-- Executive View Switcher: Shared Inbox vs KPI & Bonus Sales --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="inline-flex bg-white border border-slate-200 rounded-2xl p-1 shadow-sm">
            <button type="button" wire:click="setActiveView('inbox')"
                class="px-4 py-2 rounded-xl text-xs font-extrabold transition flex items-center gap-1.5 {{ $activeView === 'inbox' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                <span>💬</span>
                <span>CRM &amp; Shared Inbox</span>
            </button>
            <button type="button" wire:click="setActiveView('kpi')"
                class="px-4 py-2 rounded-xl text-xs font-extrabold transition flex items-center gap-1.5 {{ $activeView === 'kpi' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-600 hover:text-slate-900' }}">
                <span>🏆</span>
                <span>KPI &amp; Bonus Sales</span>
            </button>
        </div>
        @if($activeView === 'kpi')
        <div class="flex flex-wrap items-center gap-2">
            <select wire:model.live="kpiMonth" class="text-xs border border-slate-200 rounded-xl px-3 py-2 bg-white text-slate-700 font-bold shadow-sm">
                <option value="all">📅 Semua Periode</option>
                @for($m = 0; $m < 12; $m++)
                    @php $dt = now()->subMonths($m); @endphp
                    <option value="{{ $dt->format('Y-m') }}">📅 {{ $dt->translatedFormat('F Y') }}</option>
                @endfor
            </select>
            <button type="button" wire:click="exportKpiCsv"
                class="text-xs px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded-xl shadow-sm transition">
                📥 Export KPI &amp; Bonus (CSV)
            </button>
        </div>
        @endif
    </div>
    @endif

    {{-- Session Flash Alert --}}
    @if (session()->has('message'))
        <div class="px-4 py-3 bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl flex items-center justify-between shadow-sm">
            <div class="flex items-center gap-2.5">
                <span class="w-5 h-5 rounded-full bg-emerald-500 text-white flex items-center justify-center text-xs font-bold shrink-0">✓</span>
                <span class="text-xs font-semibold">{{ session('message') }}</span>
            </div>
            <button @click="$el.parentElement.remove()" class="text-emerald-500 hover:text-emerald-700 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif
    @if (session()->has('error'))
        <div class="px-4 py-3 bg-rose-50 border border-rose-200 text-rose-800 rounded-xl flex items-center justify-between shadow-sm">
            <div class="flex items-center gap-2.5">
                <span class="w-5 h-5 rounded-full bg-rose-500 text-white flex items-center justify-center text-xs font-bold shrink-0">!</span>
                <span class="text-xs font-semibold">{{ session('error') }}</span>
            </div>
            <button @click="$el.parentElement.remove()" class="text-rose-500 hover:text-rose-700 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
    @endif

    @if($activeView === 'kpi' && $salesKpi)
    {{-- ===================================================================== --}}
    {{-- TAB: KPI & BONUS SALES (3-STAGE FUNNEL EVALUATOR KHUSUS DIREKTUR)     --}}
    {{-- ===================================================================== --}}
    <div class="space-y-4">
        {{-- Ringkasan Eksekutif Periode --}}
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Total Leads Periode</span>
                <div class="text-2xl font-black text-slate-900 mt-1">{{ $salesKpi['total_period_leads'] }}</div>
                <span class="text-[11px] text-amber-600 font-semibold">{{ $salesKpi['unassigned_period'] }} belum ada PIC</span>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Total Won Deal</span>
                <div class="text-2xl font-black text-emerald-700 mt-1">{{ $salesKpi['total_won_deals'] }}</div>
                <span class="text-[11px] text-slate-500">Leads berhasil closing</span>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Realisasi Deal Value</span>
                <div class="text-xl font-black text-indigo-700 mt-1">Rp {{ number_format($salesKpi['total_won_value'], 0, ',', '.') }}</div>
                <span class="text-[11px] text-slate-500">Total nilai transaksi Won</span>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-sm">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Estimasi Total Bonus Tim</span>
                <div class="text-xl font-black text-amber-600 mt-1">Rp {{ number_format($salesKpi['total_estimated_bonus'], 0, ',', '.') }}</div>
                <span class="text-[11px] text-slate-500">Sesuai skema di bawah</span>
            </div>
        </div>

        {{-- Peringatan Staf Belum Merespon Leads --}}
        @if(!empty($salesKpi['inactive_agents']))
        <div class="bg-rose-50 border border-rose-200 rounded-2xl p-4 flex items-start gap-3">
            <span class="w-7 h-7 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center font-black text-xs shrink-0">!</span>
            <div class="text-xs text-rose-900 space-y-1">
                <p class="font-extrabold">Staf Tanpa Aktivitas / Belum Pernah Merespon Leads di Periode Ini:</p>
                <div class="flex flex-wrap gap-1.5 pt-0.5">
                    @foreach($salesKpi['inactive_agents'] as $name)
                        <span class="px-2.5 py-1 rounded-full bg-white border border-rose-200 text-rose-700 font-bold text-[11px]">{{ $name }}</span>
                    @endforeach
                </div>
            </div>
        </div>
        @endif

        {{-- Pengaturan Skema Bonus Fleksibel (Bisa Diubah Langsung oleh Bu Direktur) --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-800">⚙️ Simulator &amp; Skema Tarif Bonus Sales</h3>
                    <p class="text-[11px] text-slate-500">Ubah nominal di bawah untuk menghitung otomatis estimasi bonus tiap PIC pada tabel leaderboard.</p>
                </div>
                <span class="text-[10px] font-bold px-2.5 py-1 rounded-full bg-slate-100 text-slate-600">Bobot KPI: Awal 25% · Tengah 30% · Akhir 45%</span>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div>
                    <label class="text-[10px] font-bold text-slate-500 uppercase block mb-1">Bonus / Qualified (Rp)</label>
                    <input type="number" wire:model.live.debounce.300ms="bonusPerQualified" min="0" step="5000"
                        class="w-full text-xs font-bold border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white">
                </div>
                <div>
                    <label class="text-[10px] font-bold text-slate-500 uppercase block mb-1">Bonus Flat / Won Deal (Rp)</label>
                    <input type="number" wire:model.live.debounce.300ms="bonusPerWon" min="0" step="10000"
                        class="w-full text-xs font-bold border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white">
                </div>
                <div>
                    <label class="text-[10px] font-bold text-slate-500 uppercase block mb-1">Komisi Deal Value (%)</label>
                    <input type="number" wire:model.live.debounce.300ms="bonusPercentDeal" min="0" max="50" step="0.5"
                        class="w-full text-xs font-bold border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white">
                </div>
                <div>
                    <label class="text-[10px] font-bold text-slate-500 uppercase block mb-1">Bonus SLA Cepat ≤30m (Rp)</label>
                    <input type="number" wire:model.live.debounce.300ms="bonusSlaFast" min="0" step="10000"
                        class="w-full text-xs font-bold border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white">
                </div>
            </div>
        </div>

        {{-- Tabel Leaderboard KPI 3-Tahap --}}
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-800">🏆 Leaderboard Kinerja &amp; Bonus PIC Sales</h3>
                <span class="text-[11px] text-slate-500">{{ count($salesKpi['rows']) }} anggota tim internal</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-200 bg-slate-50/70 text-[10px] font-extrabold uppercase tracking-wider text-slate-500">
                            <th class="px-4 py-3">#</th>
                            <th class="px-4 py-3">Nama PIC / Agent</th>
                            <th class="px-4 py-3 text-center">Tahap 1: Awal<br><span class="font-normal normal-case text-slate-400">Leads · Balasan · SLA</span></th>
                            <th class="px-4 py-3 text-center">Tahap 2: Tengah<br><span class="font-normal normal-case text-slate-400">Qualified · Follow-Up</span></th>
                            <th class="px-4 py-3 text-center">Tahap 3: Akhir<br><span class="font-normal normal-case text-slate-400">Won · Conv · Value</span></th>
                            <th class="px-4 py-3 text-center">Skor KPI</th>
                            <th class="px-4 py-3 text-right">Estimasi Bonus</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        @foreach($salesKpi['rows'] as $idx => $r)
                        <tr class="{{ $r['is_inactive'] ? 'bg-rose-50/40' : 'hover:bg-slate-50/70' }} transition">
                            <td class="px-4 py-3.5 font-black text-slate-400">
                                @if($idx === 0 && !$r['is_inactive']) 🥇
                                @elseif($idx === 1 && !$r['is_inactive']) 🥈
                                @elseif($idx === 2 && !$r['is_inactive']) 🥉
                                @else {{ $idx + 1 }} @endif
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="font-bold text-slate-900">{{ $r['name'] }}</div>
                                <div class="flex items-center gap-1.5 mt-0.5">
                                    <span class="text-[10px] text-slate-400 uppercase">{{ $r['role'] }}</span>
                                    @if($r['is_inactive'])
                                        <span class="text-[9px] font-extrabold px-1.5 py-0.5 rounded bg-rose-100 text-rose-700">0 Respon</span>
                                    @elseif($r['sla_fast_bonus'] > 0)
                                        <span class="text-[9px] font-extrabold px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700">⚡ Fast SLA</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3.5 text-center">
                                <div class="font-bold text-slate-800">{{ $r['total_leads'] }} leads · {{ $r['wa_replies'] }} WA</div>
                                <div class="text-[10px] mt-0.5 {{ $r['sla_breach'] > 0 ? 'text-rose-600 font-bold' : 'text-slate-500' }}">
                                    SLA: {{ $r['avg_response_min'] !== null ? $r['avg_response_min'] . ' mnt' : '-' }}
                                    @if($r['sla_breach'] > 0) · {{ $r['sla_breach'] }} breach @endif
                                </div>
                                <span class="text-[10px] font-bold text-indigo-600">Skor {{ $r['stage1_score'] }}/25</span>
                            </td>
                            <td class="px-4 py-3.5 text-center">
                                <div class="font-bold text-slate-800">{{ $r['mid_stage_count'] }} Qualified+</div>
                                <div class="text-[10px] text-slate-500 mt-0.5">{{ $r['active_followups'] }} jadwal aktif</div>
                                <span class="text-[10px] font-bold text-amber-600">Skor {{ $r['stage2_score'] }}/30</span>
                            </td>
                            <td class="px-4 py-3.5 text-center">
                                <div class="font-bold text-emerald-700">{{ $r['won_count'] }} Won ({{ $r['conversion_rate'] }}%)</div>
                                <div class="text-[10px] text-slate-600 font-semibold mt-0.5">Rp {{ number_format($r['won_value'], 0, ',', '.') }}</div>
                                <span class="text-[10px] font-bold text-emerald-600">Skor {{ $r['stage3_score'] }}/45</span>
                            </td>
                            <td class="px-4 py-3.5 text-center">
                                @php
                                    $kpiBadge = $r['kpi_score'] >= 75
                                        ? 'bg-emerald-100 text-emerald-800 border-emerald-200'
                                        : ($r['kpi_score'] >= 40 ? 'bg-amber-100 text-amber-800 border-amber-200' : 'bg-rose-100 text-rose-700 border-rose-200');
                                @endphp
                                <span class="inline-block px-2.5 py-1 rounded-xl border text-sm font-black {{ $kpiBadge }}">
                                    {{ $r['kpi_score'] }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-right">
                                <div class="font-black text-slate-900 text-sm">Rp {{ number_format($r['estimated_bonus'], 0, ',', '.') }}</div>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @else
    <style>
        @media (max-width: 1023px) {
            .mora-mobile-hide { display: none !important; }
            .mora-workspace { height: calc(100dvh - 175px) !important; min-height: 460px !important; }
            .mora-col-list { flex: 1 1 100% !important; width: 100% !important; }
            .mora-back-btn { display: inline-flex !important; }
        }
        @media (min-width: 1024px) {
            .mora-back-btn { display: none !important; }
        }
    </style>

    {{-- Executive Minimalist KPI Strip (Compact & Calm — sembunyi di mobile saat chat dibuka) --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 {{ $selectedLead ? 'mora-mobile-hide' : '' }}">
        <button type="button" wire:click="setFilter('new')"
            class="text-left bg-white rounded-2xl border p-3.5 shadow-sm transition hover:shadow-md flex items-center justify-between gap-3 {{ $filter === 'new' ? 'border-indigo-500 ring-2 ring-indigo-100' : 'border-slate-200' }}">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Baru (New)</span>
                <div class="text-2xl font-black text-slate-900 mt-0.5">{{ $totalNew }}</div>
                <span class="text-[10px] text-indigo-600 font-semibold">Filter prospek baru</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-lg shrink-0">📥</div>
        </button>

        <button type="button" wire:click="setFilter('hot')"
            class="text-left bg-white rounded-2xl border p-3.5 shadow-sm transition hover:shadow-md flex items-center justify-between gap-3 {{ $filter === 'hot' ? 'border-rose-500 ring-2 ring-rose-100' : 'border-slate-200' }}">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Hot Leads</span>
                <div class="text-2xl font-black text-rose-600 mt-0.5">{{ $totalHot }}</div>
                <span class="text-[10px] text-rose-500 font-semibold">Prioritas closing</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-lg shrink-0">🔥</div>
        </button>

        <button type="button" wire:click="setFilter('followup')"
            class="text-left bg-white rounded-2xl border p-3.5 shadow-sm transition hover:shadow-md flex items-center justify-between gap-3 {{ $filter === 'followup' ? 'border-amber-500 ring-2 ring-amber-100' : 'border-slate-200' }}">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Follow-Up Pending</span>
                <div class="text-2xl font-black text-amber-600 mt-0.5">{{ $totalFollowUp }}</div>
                <span class="text-[10px] text-amber-600 font-semibold">Jadwal aktif hari ini</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-lg shrink-0">⏰</div>
        </button>

        <div class="bg-white rounded-2xl border border-slate-200 p-3.5 shadow-sm flex items-center justify-between gap-3">
            <div class="min-w-0">
                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">Pipeline Value</span>
                <div class="text-xl font-black text-emerald-700 mt-0.5 truncate">Rp {{ number_format($potentialPipeline, 0, ',', '.') }}</div>
                <span class="text-[10px] text-slate-400 font-medium">Potensi transaksi aktif</span>
            </div>
            <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-lg shrink-0">💰</div>
        </div>
    </div>

    {{-- Clean Single-Card Filter & Action Toolbar (sembunyi di mobile saat chat dibuka) --}}
    <div class="bg-white rounded-2xl border border-slate-200 shadow-sm px-4 py-3 space-y-2.5 {{ $selectedLead ? 'mora-mobile-hide' : '' }}">
        <div class="flex flex-wrap items-center justify-between gap-2.5">
            {{-- Stage Filter Pills --}}
            <div class="flex items-center gap-1.5 overflow-x-auto pb-0.5">
                @foreach([
                    'all' => 'Semua',
                    'whatsapp' => '💬 Chat WA',
                    'unread' => 'Belum Dibaca',
                    'new' => 'Baru',
                    'contacted' => 'Hubungi',
                    'qualified' => 'Qualified',
                    'negotiating' => 'Negosiasi',
                    'won' => 'Won',
                    'lost' => 'Lost'
                ] as $key => $label)
                    <button wire:click="setFilter('{{ $key }}')"
                        class="px-3 py-1.5 text-xs font-bold rounded-xl whitespace-nowrap transition {{ $filter === $key ? 'bg-slate-900 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            {{-- Primary Actions --}}
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative" style="min-width: 210px;">
                    <svg class="w-3.5 h-3.5 text-slate-400 absolute pointer-events-none" style="left: 11px; top: 50%; transform: translateY(-50%);" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <input wire:model.live.debounce.300ms="search"
                        type="text" placeholder="Cari nama, WA, perusahaan..."
                        style="padding-left: 32px;"
                        class="text-xs border border-slate-200 rounded-xl pr-3 py-2 w-full bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-200 transition">
                </div>

                <select wire:model.live="filterPic" class="text-xs border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 text-slate-700 font-semibold focus:bg-white focus:outline-none">
                    <option value="">Semua PIC</option>
                    <option value="unassigned">Belum Ada PIC ({{ $unassignedCount }})</option>
                    <option value="mine">Lead Saya</option>
                    @foreach($salesReps as $rep)
                        <option value="{{ $rep->id }}">{{ $rep->name }}</option>
                    @endforeach
                </select>

                @if($waDevices->isNotEmpty())
                <select wire:model.live="filterDevice" class="text-xs border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 text-slate-700 font-semibold">
                    <option value="">Semua Nomor WA</option>
                    @foreach($waDevices as $dev)
                        <option value="{{ $dev->id }}">{{ $dev->label }}</option>
                    @endforeach
                </select>
                @endif

                @if($this->canManageDevices())
                <button wire:click="openDevicesModal"
                    class="text-xs px-3 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold rounded-xl whitespace-nowrap transition flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full {{ $waCloudConfigured ? 'bg-emerald-500' : 'bg-amber-400' }}"></span>
                    <span>{{ $waCloudConfigured && config('whatsapp.business_number') ? '+' . config('whatsapp.business_number') : 'Perangkat WA (' . $waDevices->count() . ')' }}</span>
                </button>
                @endif

                <button wire:click="exportCsv"
                    class="text-xs px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 font-bold rounded-xl whitespace-nowrap transition">
                    Export CSV
                </button>

                <button wire:click="openCreateModal"
                    class="text-xs px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white font-bold rounded-xl whitespace-nowrap transition shadow-sm">
                    + Tambah Lead
                </button>
            </div>
        </div>
    </div>

    {{-- Main 3-Column WhatsApp CRM Workspace (inline flex agar 100% stabil tanpa bergantung class col-span baru) --}}
    <div class="mora-workspace bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col lg:flex-row" style="height: calc(100vh - 255px); min-height: 600px;">

        {{-- COLUMN 1: Compact Conversation & Lead List (340px fixed on desktop, full-screen on mobile when no chat open) --}}
        <div class="mora-col-list border-b lg:border-b-0 lg:border-r border-slate-200 flex flex-col overflow-hidden bg-white shrink-0 w-full lg:w-auto {{ $selectedLead ? 'mora-mobile-hide' : '' }}" style="flex: 0 0 340px; max-width: 100%;">
            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between gap-2 shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">Percakapan</span>
                    @if($waCloudConfigured)
                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">Live 2-Arah</span>
                    @endif
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    @if($waCloudConfigured && config('whatsapp.provider') === 'apicoid')
                        <button type="button" wire:click="syncWaConversations" wire:loading.attr="disabled"
                            title="Sinkronkan nama kontak & percakapan terbaru dari Api.co.id"
                            class="text-[11px] text-emerald-700 hover:text-emerald-900 font-bold transition">
                            <span wire:loading.remove wire:target="syncWaConversations">🔄 Sync</span>
                            <span wire:loading wire:target="syncWaConversations">...</span>
                        </button>
                    @endif
                    @if($totalUnread > 0)
                        <button wire:click="markAllRead" wire:confirm="Tandai semua lead sebagai sudah dibaca?"
                            class="text-[11px] text-indigo-600 hover:text-indigo-800 font-bold transition">
                            ✓ Baca Semua
                        </button>
                    @endif
                </div>
            </div>

            <div class="flex-1 overflow-y-auto divide-y divide-slate-100">
                @if($leads->isEmpty())
                    <div class="py-20 px-6 text-center text-slate-400">
                        <div class="text-4xl mb-2">💬</div>
                        <p class="font-bold text-slate-600 text-sm">Tidak ada percakapan</p>
                        <p class="text-xs mt-1">Ubah filter atau kata kunci pencarian.</p>
                    </div>
                @else
                    @foreach($leads as $lead)
                        @php
                            $isSelected = $selectedLeadId === $lead->id;
                            $initials = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $lead->name ?: 'WA'), 0, 2));
                            $stageColors = [
                                'new' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                'contacted' => 'bg-amber-50 text-amber-700 border-amber-200',
                                'qualified' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                'negotiating' => 'bg-purple-50 text-purple-700 border-purple-200',
                                'won' => 'bg-green-100 text-green-800 border-green-300',
                                'lost' => 'bg-rose-50 text-rose-700 border-rose-200',
                            ];
                            $stageColor = $stageColors[$lead->status] ?? 'bg-slate-100 text-slate-600 border-slate-200';
                        @endphp
                        <div wire:key="lead-row-{{ $lead->id }}" wire:click="selectLead({{ $lead->id }})"
                            class="px-3.5 py-3 cursor-pointer transition flex items-start gap-3 border-l-4 {{ $isSelected ? 'bg-indigo-50/70 border-l-indigo-600' : ($lead->isUnread() ? 'bg-blue-50/30 border-l-blue-400 hover:bg-slate-50' : 'bg-white border-l-transparent hover:bg-slate-50') }}">
                            {{-- Avatar --}}
                            <div class="relative shrink-0 mt-0.5">
                                <div class="w-10 h-10 rounded-full flex items-center justify-center text-xs font-extrabold {{ $lead->source === 'whatsapp_direct' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $initials }}
                                </div>
                                @if($lead->isUnread())
                                    <span class="w-2.5 h-2.5 rounded-full bg-blue-600 ring-2 ring-white absolute -top-0.5 -right-0.5"></span>
                                @endif
                            </div>

                            {{-- Content --}}
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between gap-2">
                                    <h4 class="text-xs truncate {{ $lead->isUnread() ? 'font-black text-slate-900' : 'font-bold text-slate-800' }}">
                                        {{ $lead->name }}
                                    </h4>
                                    <span class="text-[10px] text-slate-400 shrink-0">{{ ($lead->last_wa_message_at ?? $lead->created_at)->diffForHumans(null, true, true) }}</span>
                                </div>

                                @if($lead->summary)
                                    <p class="text-[11px] text-slate-500 truncate mt-0.5">{{ $lead->summary }}</p>
                                @elseif($lead->company)
                                    <p class="text-[11px] text-slate-500 truncate mt-0.5">{{ $lead->company }}</p>
                                @endif

                                <div class="flex flex-wrap items-center justify-between gap-1.5 mt-1.5">
                                    <div class="flex flex-wrap items-center gap-1">
                                        @if($lead->assignee)
                                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-100 text-slate-700">{{ \Illuminate\Support\Str::words($lead->assignee->name, 1, '') }}</span>
                                        @else
                                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Belum Ada PIC</span>
                                        @endif

                                        @if($lead->score === 'hot')
                                            <span class="text-[9px] font-extrabold px-1.5 py-0.5 rounded bg-rose-100 text-rose-700">🔥 HOT</span>
                                        @endif

                                        @if(($lead->wa_messages_count ?? 0) > 0)
                                            <span class="text-[9px] font-bold text-slate-400">💬 {{ $lead->wa_messages_count }}</span>
                                        @endif

                                        @if($lead->isSlaOverdue())
                                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-rose-50 text-rose-600">&gt;24j</span>
                                        @endif
                                    </div>

                                    <span class="text-[9px] font-bold px-1.5 py-0.5 rounded border {{ $stageColor }}">
                                        {{ $lead->stageLabel() }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    @endforeach
                @endif
            </div>

            <div class="px-3 py-2 bg-slate-50 border-t border-slate-200 shrink-0">
                {{ $leads->links() }}
            </div>
        </div>

        {{-- COLUMN 2 & 3: Live WhatsApp Chat + CRM Sidebar (flex: 1 fills all remaining width; hidden on mobile until chat selected) --}}
        <div class="flex flex-col overflow-hidden bg-slate-50 {{ !$selectedLead ? 'mora-mobile-hide' : '' }}" style="flex: 1 1 0%; min-width: 0;">
            @if(!$selectedLead)
                {{-- Empty State / Executive Monitor --}}
                <div class="flex-1 overflow-y-auto p-6 flex flex-col justify-center max-w-2xl mx-auto w-full space-y-5">
                    <div class="bg-slate-900 text-white rounded-2xl p-6 shadow-sm">
                        <span class="text-[10px] font-bold uppercase tracking-widest text-emerald-400">M2B Sales CRM · WhatsApp Coexistence</span>
                        <h3 class="font-black text-lg mt-1">Pilih percakapan di sebelah kiri</h3>
                        <p class="text-xs text-slate-300 mt-1">Semua chat masuk ke nomor resmi M2B (+{{ config('whatsapp.business_number') ?: '6281263027818' }}) langsung tampil di sini dan dapat di-assign ke tim sales.</p>

                        <div class="grid grid-cols-2 gap-3 mt-4">
                            <button type="button" wire:click="$set('filterPic', 'unassigned')" class="text-left bg-white/10 hover:bg-white/15 rounded-xl p-3 transition">
                                <span class="text-[10px] text-amber-300 font-bold uppercase block">Belum Ada PIC</span>
                                <span class="text-2xl font-black text-white">{{ $unassignedCount }}</span>
                            </button>
                            <button type="button" wire:click="setFilter('new')" class="text-left bg-white/10 hover:bg-white/15 rounded-xl p-3 transition">
                                <span class="text-[10px] text-rose-300 font-bold uppercase block">&gt;24 Jam Belum Respon</span>
                                <span class="text-2xl font-black text-white">{{ $overdueCount }}</span>
                            </button>
                        </div>
                    </div>

                    @if($waDevices->isNotEmpty())
                    <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden">
                        <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                            <p class="text-xs font-bold text-slate-800">📱 Status Perangkat WA Terdaftar</p>
                            @if($this->canManageDevices())
                                <button type="button" wire:click="openDevicesModal" class="text-[11px] font-bold text-indigo-700 hover:underline">Kelola</button>
                            @endif
                        </div>
                        <div class="divide-y divide-slate-100">
                            @foreach($waDevices as $dev)
                                @php $health = $dev->coexistenceHealth(); @endphp
                                <div class="px-4 py-2.5 flex items-center justify-between text-xs">
                                    <div>
                                        <span class="font-bold text-slate-800">{{ $dev->label }}</span>
                                        <span class="text-slate-400 font-mono text-[11px] ml-1.5">+{{ $dev->phone_number }}</span>
                                    </div>
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $health === 'healthy' ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">
                                        {{ $health === 'healthy' ? 'Aktif' : 'Menunggu Sync' }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    @endif
                </div>
            @else
                {{-- Top Contact Header Bar --}}
                <div class="px-4 lg:px-5 py-3 bg-white border-b border-slate-200 flex items-center justify-between gap-2.5 shrink-0">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <button type="button" wire:click="closeDetail" aria-label="Kembali ke daftar chat"
                            class="mora-back-btn items-center justify-center w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-black text-base shrink-0">
                            ←
                        </button>
                        <div class="w-10 h-10 rounded-full bg-slate-900 text-white flex items-center justify-center text-xs font-black shrink-0">
                            {{ strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $selectedLead->name ?: 'WA'), 0, 2)) }}
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h3 class="font-black text-sm text-slate-900 truncate">{{ $selectedLead->name }}</h3>
                                @if($sla = $selectedLead->firstResponseSlaLabel())
                                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">⚡ {{ $sla }}</span>
                                @endif
                            </div>
                            <p class="text-[11px] text-slate-500 truncate">
                                {{ $selectedLead->phone ?: '-' }}
                                @if($selectedLead->company) · {{ $selectedLead->company }} @endif
                                @if($selectedLead->email) · {{ $selectedLead->email }} @endif
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        @if(!$selectedLead->assigned_to)
                            <button type="button" wire:click="claimLead({{ $selectedLead->id }})"
                                class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-3 py-1.5 rounded-xl transition shadow-sm">
                                🙋 Ambil Lead
                            </button>
                        @else
                            <span class="hidden sm:inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-1.5 rounded-xl bg-slate-100 text-slate-700">
                                👤 {{ \Illuminate\Support\Str::words($selectedLead->assignee?->name ?? 'Staf', 2, '') }}
                            </span>
                        @endif

                        @if($selectedLead->hasValidPhone())
                            <a href="{{ $whatsappUrl }}" target="_blank" title="Buka di WhatsApp Web/HP"
                                class="bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-bold px-3 py-1.5 rounded-xl transition">
                                💬 WA
                            </a>
                        @endif

                        <button wire:click="closeDetail" title="Tutup" class="p-1.5 rounded-xl text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                {{-- Mobile Tab Switcher (only on small screens) --}}
                <div class="flex xl:hidden border-b border-slate-200 bg-white px-4 shrink-0">
                    <button type="button" @click="mobileTab = 'chat'" :class="mobileTab === 'chat' ? 'border-b-2 border-indigo-600 text-indigo-700 font-bold' : 'text-slate-500'" class="px-4 py-2 text-xs">
                        💬 Chat WhatsApp ({{ $selectedLead->waMessages->count() }})
                    </button>
                    <button type="button" @click="mobileTab = 'crm'" :class="mobileTab === 'crm' ? 'border-b-2 border-indigo-600 text-indigo-700 font-bold' : 'text-slate-500'" class="px-4 py-2 text-xs">
                        📋 Pipeline &amp; CRM
                    </button>
                </div>

                {{-- Inner Split: Center Live Chat (flex: 1) + Right CRM Info Sidebar (310px) --}}
                <div class="flex-1 flex flex-col xl:flex-row overflow-hidden" style="min-height: 0;">

                    {{-- CENTER PANEL: Full-Height Comfortable WhatsApp Chat --}}
                    <div :class="mobileTab === 'chat' ? 'flex' : 'hidden xl:flex'"
                         x-data="{ showChatSearch: false, chatSearch: '' }"
                         class="flex-col overflow-hidden border-r border-slate-200" style="flex: 1 1 0%; min-width: 0; background-color: #f3efe8;">
                        @if($selectedLead->hasValidPhone())
                            {{-- Mini Search Bar di dalam Chat --}}
                            <div class="px-3 py-1.5 bg-white/90 border-b border-slate-200 flex items-center justify-between gap-2 shrink-0">
                                <div class="flex items-center gap-2 flex-1 min-w-0">
                                    <button type="button" @click="showChatSearch = !showChatSearch; if (!showChatSearch) chatSearch = '';"
                                            class="text-[11px] font-bold text-slate-600 hover:text-indigo-700 flex items-center gap-1 shrink-0">
                                        <span>🔍</span>
                                        <span x-show="!showChatSearch">Cari di chat</span>
                                    </button>
                                    <input x-show="showChatSearch" x-cloak type="text" x-model="chatSearch"
                                           placeholder="Ketik kata kunci (DO, billing, kontainer...)"
                                           class="text-xs border border-slate-300 rounded-lg px-2.5 py-1 bg-slate-50 focus:bg-white flex-1 min-w-0 focus:outline-none">
                                    <button x-show="showChatSearch && chatSearch !== ''" x-cloak type="button" @click="chatSearch = ''"
                                            class="text-xs text-slate-400 hover:text-rose-600 font-bold">✕</button>
                                </div>
                                <span class="text-[10px] text-slate-400 shrink-0">{{ $totalChatMessages ?? $selectedLead->waMessages->count() }} pesan</span>
                            </div>

                            {{-- Live Chat Messages (Auto-scroll + Pemisah Tanggal + Filter Cari) --}}
                            <div wire:poll.8s
                                 wire:key="wa-chat-scroll-{{ $selectedLead->id }}"
                                 x-data="{
                                    lastCount: {{ $selectedLead->waMessages->count() }},
                                    toBottom() {
                                        this.$nextTick(() => {
                                            this.$el.scrollTop = this.$el.scrollHeight;
                                        });
                                    },
                                    init() {
                                        this.toBottom();
                                        setTimeout(() => this.toBottom(), 150);
                                        setTimeout(() => this.toBottom(), 450);
                                        const obs = new MutationObserver(() => {
                                            const count = this.$el.querySelectorAll('[data-wa-msg]').length;
                                            const nearBottom = (this.$el.scrollHeight - this.$el.scrollTop - this.$el.clientHeight) < 260;
                                            if (count > this.lastCount && nearBottom) {
                                                this.toBottom();
                                            }
                                            this.lastCount = count;
                                        });
                                        obs.observe(this.$el, { childList: true, subtree: true });
                                    }
                                 }"
                                 class="flex-1 overflow-y-auto p-4 space-y-3">
                                @if(($totalChatMessages ?? 0) > $selectedLead->waMessages->count())
                                    <div class="flex justify-center mb-2">
                                        <button type="button" wire:click="loadOlderMessages" wire:loading.attr="disabled"
                                                class="px-3.5 py-1.5 rounded-full text-[11px] font-bold bg-white hover:bg-indigo-50 text-indigo-700 border border-indigo-200 shadow-xs transition cursor-pointer">
                                            <span wire:loading.remove wire:target="loadOlderMessages">⬆️ Muat pesan lebih lama ({{ ($totalChatMessages ?? 0) - $selectedLead->waMessages->count() }} pesan sebelumnya)</span>
                                            <span wire:loading wire:target="loadOlderMessages">⏳ Memuat...</span>
                                        </button>
                                    </div>
                                @endif
                                @php $prevDateKey = null; @endphp
                                @forelse($selectedLead->waMessages as $msg)
                                    @php
                                        $replyCtx = $msg->getReplyContext();
                                        $isFwd = $msg->isForwarded();
                                        $msgDt = ($msg->wa_timestamp ?? $msg->created_at)?->timezone(config('app.timezone', 'Asia/Jakarta'));
                                        $dateKey = $msgDt ? $msgDt->format('Y-m-d') : null;
                                        $showDatePill = $dateKey && $dateKey !== $prevDateKey;
                                        $prevDateKey = $dateKey;
                                        $dateLabel = $msgDt
                                            ? ($msgDt->isToday() ? 'Hari Ini' : ($msgDt->isYesterday() ? 'Kemarin' : $msgDt->translatedFormat('d M Y')))
                                            : '';
                                        $msgSearchBlob = strtolower(trim((string) ($msg->body ?? '') . ' ' . ($msg->sender_name ?? '')));
                                    @endphp
                                    @if($showDatePill)
                                        <div x-show="chatSearch === ''" class="flex justify-center my-2">
                                            <span class="px-3 py-1 rounded-full text-[10px] font-bold bg-white/90 text-slate-600 border border-slate-200 shadow-xs">
                                                {{ $dateLabel }}
                                            </span>
                                        </div>
                                    @endif
                                    <div data-wa-msg
                                         x-show="chatSearch === '' || @js($msgSearchBlob).includes(chatSearch.toLowerCase())"
                                         class="flex {{ $msg->isInbound() ? 'justify-start' : 'justify-end' }} group">
                                        <div class="rounded-2xl px-3.5 py-2.5 text-xs shadow-sm" style="max-width: 82%; {{ $msg->isInbound() ? 'background-color: #ffffff; color: #1e293b; border: 1px solid #e2e8f0; border-top-left-radius: 4px;' : 'background-color: #065f46; color: #ffffff; border-top-right-radius: 4px;' }}">
                                            @if($isFwd)
                                                <div class="text-[10px] italic mb-1" style="{{ $msg->isInbound() ? 'color: #64748b;' : 'color: #a7f3d0;' }}">
                                                    ↪️ Diteruskan
                                                </div>
                                            @endif
                                            <div class="flex items-center justify-between gap-3 mb-1">
                                                <span class="text-[10px] font-bold" style="{{ $msg->isInbound() ? 'color: #4f46e5;' : 'color: #a7f3d0;' }}">
                                                    {{ $msg->isInbound() ? ($msg->sender_name ?: $selectedLead->name) : ($msg->sender?->name ?: $msg->sender_name ?: 'Tim M2B') }}
                                                </span>
                                                <div class="flex items-center gap-1">
                                                    @if($msg->isFromBusinessAppEcho())
                                                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded" style="background: rgba(255,255,255,0.18); color: #ffffff;">📱 HP M2B</span>
                                                    @elseif($msg->origin === \App\Models\WaMessage::ORIGIN_PORTAL_MANUAL)
                                                        <span class="text-[9px] font-bold px-1.5 py-0.5 rounded" style="background: rgba(255,255,255,0.18); color: #d1fae5;">Log</span>
                                                    @endif
                                                    @if(!empty($msg->body))
                                                    <button type="button"
                                                            x-data="{ copied: false }"
                                                            @click="navigator.clipboard.writeText(@js($msg->body)); copied = true; setTimeout(() => copied = false, 1500);"
                                                            title="Salin teks pesan"
                                                            class="text-[10px] px-1.5 py-0.5 rounded opacity-70 hover:opacity-100 transition"
                                                            style="{{ $msg->isInbound() ? 'background: #f1f5f9; color: #334155;' : 'background: rgba(255,255,255,0.16); color: #ffffff;' }}">
                                                        <span x-show="!copied">📋</span><span x-show="copied" x-cloak>✓</span>
                                                    </button>
                                                    @endif
                                                    <button type="button" wire:click="startReplyTo({{ $msg->id }})" title="Balas / kutip pesan ini"
                                                            class="text-[10px] px-1.5 py-0.5 rounded opacity-70 hover:opacity-100 transition"
                                                            style="{{ $msg->isInbound() ? 'background: #f1f5f9; color: #334155;' : 'background: rgba(255,255,255,0.16); color: #ffffff;' }}">
                                                        ↩️
                                                    </button>
                                                    <button type="button" wire:click="openForwardModal({{ $msg->id }})" title="Teruskan pesan ke kontak lain"
                                                            class="text-[10px] px-1.5 py-0.5 rounded opacity-70 hover:opacity-100 transition"
                                                            style="{{ $msg->isInbound() ? 'background: #f1f5f9; color: #334155;' : 'background: rgba(255,255,255,0.16); color: #ffffff;' }}">
                                                        ↪️
                                                    </button>
                                                </div>
                                            </div>
                                            @if($replyCtx)
                                                <div class="mb-1.5 px-2.5 py-1.5 rounded-lg text-[11px]" style="border-left: 3px solid {{ $msg->isInbound() ? '#4f46e5' : '#6ee7b7' }}; background: {{ $msg->isInbound() ? '#f1f5f9' : 'rgba(255,255,255,0.14)' }};">
                                                    <div class="font-bold text-[10px]" style="color: {{ $msg->isInbound() ? '#4f46e5' : '#a7f3d0' }};">{{ $replyCtx['sender'] }}</div>
                                                    <div class="truncate" style="color: {{ $msg->isInbound() ? '#475569' : '#ecfdf5' }};">{{ $replyCtx['snippet'] }}</div>
                                                </div>
                                            @endif
                                            @if($msg->message_type === 'sticker' && $msg->media_url)
                                                <div class="my-1">
                                                    <button type="button" @click="openMedia('image', @js($msg->media_url), 'Stiker WhatsApp')" class="block cursor-pointer hover:opacity-90 transition">
                                                        <img src="{{ $msg->media_url }}" alt="Stiker WhatsApp" style="width: 124px; height: 124px; object-fit: contain; border-radius: 8px;" loading="lazy">
                                                    </button>
                                                    @if(!str_contains((string) $msg->media_url, '/stickers/m2b/') && !str_contains((string) $msg->media_url, '/wa-stickers/'))
                                                    <button type="button" wire:click="saveStickerFromMessage({{ $msg->id }})"
                                                            class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold transition"
                                                            style="{{ $msg->isInbound() ? 'background: #fef3c7; color: #92400e;' : 'background: rgba(255,255,255,0.18); color: #fde68a;' }}">
                                                        ⭐ Simpan Stiker
                                                    </button>
                                                    @endif
                                                </div>
                                            @elseif($msg->message_type === 'image' && $msg->media_url)
                                                <button type="button" @click="openMedia('image', @js($msg->media_url), @js($msg->body && $msg->body !== '[Gambar]' ? $msg->body : 'Foto WhatsApp'))" class="block my-1 cursor-pointer hover:opacity-95 transition text-left">
                                                    <img src="{{ $msg->media_url }}" alt="Gambar WhatsApp" style="max-height: 220px; width: auto; border-radius: 10px; object-fit: cover;" loading="lazy">
                                                </button>
                                                @if($msg->body && $msg->body !== '[Gambar]')
                                                    <p class="whitespace-pre-line leading-relaxed text-[13px] mt-1">{{ $msg->body }}</p>
                                                @endif
                                            @elseif($msg->message_type === 'document' && $msg->media_url)
                                                @php
                                                    $docProxyUrl = route('admin.mora-leads.media', $msg->id);
                                                    $docDownloadUrl = route('admin.mora-leads.media', ['waMessage' => $msg->id, 'download' => 1]);
                                                    $docExt = strtolower((string) pathinfo((string) parse_url((string) $msg->media_url, PHP_URL_PATH), PATHINFO_EXTENSION));
                                                    $docIcon = match (true) {
                                                        in_array($docExt, ['xlsx', 'xls', 'ods', 'csv'], true) => '📊',
                                                        in_array($docExt, ['docx', 'doc'], true)               => '📝',
                                                        in_array($docExt, ['pptx', 'ppt'], true)               => '📽️',
                                                        $docExt === 'pdf'                                      => '📕',
                                                        default                                                => '📄',
                                                    };
                                                    $docLabel = match (true) {
                                                        in_array($docExt, ['xlsx', 'xls', 'ods', 'csv'], true) => 'Preview Excel (.' . $docExt . ')',
                                                        in_array($docExt, ['docx', 'doc'], true)               => 'Preview Word (.' . $docExt . ')',
                                                        in_array($docExt, ['pptx', 'ppt'], true)               => 'Preview PowerPoint (.' . $docExt . ')',
                                                        $docExt === 'pdf'                                      => 'Preview PDF',
                                                        default                                                => 'Preview Dokumen' . ($docExt ? ' (.' . $docExt . ')' : ''),
                                                    };
                                                @endphp
                                                <div class="flex flex-wrap items-center gap-1.5 my-1">
                                                    <button type="button" @click="openMedia('document', @js($docProxyUrl), @js($docLabel))" class="inline-flex items-center gap-2 px-3 py-2 rounded-xl text-xs font-bold transition cursor-pointer" style="{{ $msg->isInbound() ? 'background: #f1f5f9; color: #0f172a;' : 'background: rgba(255,255,255,0.16); color: #ffffff;' }}">
                                                        <span>{{ $docIcon }}</span>
                                                        <span class="underline">{{ $docLabel }}</span>
                                                    </button>
                                                    <a href="{{ $docDownloadUrl }}" title="Unduh file asli" class="inline-flex items-center px-2.5 py-2 rounded-xl text-xs font-bold transition" style="{{ $msg->isInbound() ? 'background: #e0f2fe; color: #0369a1;' : 'background: rgba(255,255,255,0.16); color: #ffffff;' }}">
                                                        ⬇️
                                                    </a>
                                                </div>
                                                @if($msg->body && $msg->body !== '[Dokumen: file]')
                                                    <p class="whitespace-pre-line leading-relaxed text-[13px] mt-1">{{ $msg->body }}</p>
                                                @endif
                                            @elseif($msg->message_type === 'audio' && $msg->media_url)
                                                <audio controls src="{{ $msg->media_url }}" class="my-1 max-w-full"></audio>
                                            @elseif($msg->message_type === 'video' && $msg->media_url)
                                                <video controls src="{{ $msg->media_url }}" style="max-height: 220px; border-radius: 10px;" class="my-1 max-w-full"></video>
                                                @if($msg->body && $msg->body !== '[Video]')
                                                    <p class="whitespace-pre-line leading-relaxed text-[13px] mt-1">{{ $msg->body }}</p>
                                                @endif
                                            @elseif($msg->message_type === 'contacts')
                                                @php $parsedContacts = $msg->getParsedContacts(); @endphp
                                                <div class="my-1 space-y-1.5">
                                                    @forelse($parsedContacts as $ct)
                                                        <div class="rounded-xl p-2.5 flex items-start gap-2.5" style="{{ $msg->isInbound() ? 'background: #f8fafc; border: 1px solid #e2e8f0;' : 'background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.22);' }}">
                                                            <div class="w-8 h-8 rounded-full flex items-center justify-center text-sm shrink-0" style="{{ $msg->isInbound() ? 'background: #e0e7ff; color: #3730a3;' : 'background: rgba(255,255,255,0.2); color: #ffffff;' }}">👤</div>
                                                            <div class="min-w-0 flex-1">
                                                                <div class="font-bold text-xs leading-snug break-words">{{ $ct['name'] }}</div>
                                                                @if($ct['org'])
                                                                    <div class="text-[10px] opacity-80">{{ $ct['org'] }}</div>
                                                                @endif
                                                                @if($ct['phone'])
                                                                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                                                        <span class="font-mono text-[11px] font-semibold">{{ $ct['phone'] }}</span>
                                                                        <button type="button"
                                                                                x-data="{ c: false }"
                                                                                @click="navigator.clipboard.writeText(@js($ct['phone'])); c = true; setTimeout(() => c = false, 1500);"
                                                                                class="text-[10px] font-bold px-1.5 py-0.5 rounded"
                                                                                style="{{ $msg->isInbound() ? 'background: #e2e8f0; color: #0f172a;' : 'background: rgba(255,255,255,0.2); color: #ffffff;' }}">
                                                                            <span x-show="!c">📋 Salin</span><span x-show="c" x-cloak>✓ Disalin</span>
                                                                        </button>
                                                                        <a href="https://wa.me/{{ preg_replace('/[^0-9]/', '', $ct['phone']) }}" target="_blank"
                                                                           class="text-[10px] font-bold px-1.5 py-0.5 rounded"
                                                                           style="{{ $msg->isInbound() ? 'background: #dcfce7; color: #166534;' : 'background: rgba(255,255,255,0.24); color: #ffffff;' }}">
                                                                            💬 WA
                                                                        </a>
                                                                    </div>
                                                                @else
                                                                    <div class="text-[10px] mt-0.5 opacity-80">Kartu Kontak · Nomor lengkap bisa dilihat di HP WA Business M2B</div>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    @empty
                                                        <div class="rounded-xl px-2.5 py-2 text-[11px] flex items-center gap-2" style="{{ $msg->isInbound() ? 'background: #f8fafc; border: 1px solid #e2e8f0; color: #475569;' : 'background: rgba(255,255,255,0.14); color: #ecfdf5;' }}">
                                                            <span>👤</span>
                                                            <span>Kartu Kontak dibagikan · Lihat detail nomor di HP WA Business M2B</span>
                                                        </div>
                                                    @endforelse
                                                </div>
                                            @elseif($msg->message_type === 'location')
                                                @php $parsedLoc = $msg->getParsedLocation(); @endphp
                                                <div class="rounded-xl p-2.5 my-1 text-xs" style="{{ $msg->isInbound() ? 'background: #f0fdf4; border: 1px solid #bbf7d0; color: #14532d;' : 'background: rgba(255,255,255,0.14); color: #ffffff;' }}">
                                                    <div class="font-bold flex items-center gap-1.5"><span>📍</span><span>{{ $parsedLoc['name'] ?? 'Lokasi Dibagikan' }}</span></div>
                                                    @if(!empty($parsedLoc['address']))
                                                        <div class="text-[11px] mt-0.5 opacity-90">{{ $parsedLoc['address'] }}</div>
                                                    @endif
                                                    @if(!empty($parsedLoc['maps_url']))
                                                        <a href="{{ $parsedLoc['maps_url'] }}" target="_blank" class="inline-block mt-1.5 text-[11px] font-bold underline">🗺️ Buka di Google Maps</a>
                                                    @else
                                                        <div class="text-[10px] mt-0.5 opacity-80">Lihat pin lokasi lengkap di HP WA Business M2B</div>
                                                    @endif
                                                </div>
                                            @elseif($msg->message_type === 'reaction')
                                                <div class="rounded-xl px-2.5 py-1.5 my-0.5 text-[11px] italic flex items-center gap-1.5" style="{{ $msg->isInbound() ? 'background: #f8fafc; color: #475569;' : 'background: rgba(255,255,255,0.14); color: #d1fae5;' }}">
                                                    <span>👍</span>
                                                    <span>{{ ($msg->body && $msg->body !== '[REACTION]') ? $msg->body : 'Memberikan reaksi emoji pada pesan' }}</span>
                                                </div>
                                            @elseif($msg->message_type === 'unsupported')
                                                <div class="rounded-xl px-2.5 py-2 my-0.5 text-[11px] flex items-start gap-2" style="{{ $msg->isInbound() ? 'background: #fffbeb; border: 1px solid #fde68a; color: #92400e;' : 'background: rgba(255,255,255,0.14); color: #fef3c7;' }}">
                                                    <span class="shrink-0">⚠️</span>
                                                    <div>
                                                        <div class="font-bold">Format pesan tidak didukung WhatsApp API</div>
                                                        <div class="text-[10px] opacity-90 mt-0.5">Biasanya berupa foto sekali lihat (view-once), polling, atau format khusus. Cek langsung di HP WA Business M2B.</div>
                                                    </div>
                                                </div>
                                            @else
                                                <p class="whitespace-pre-line leading-relaxed text-[13px]">{{ $msg->body }}</p>
                                            @endif
                                            <div class="flex items-center justify-end gap-1 mt-1 text-[10px]" style="{{ $msg->isInbound() ? 'color: #94a3b8;' : 'color: #a7f3d0;' }}">
                                                <span>{{ ($msg->wa_timestamp ?? $msg->created_at)?->timezone(config('app.timezone', 'Asia/Jakarta'))->format('d M H:i') }}</span>
                                                @if(!$msg->isInbound())
                                                    <span class="font-bold">
                                                        @if($msg->status === 'read') ✓✓
                                                        @elseif($msg->status === 'delivered') ✓✓
                                                        @elseif($msg->status === 'failed') ⚠️
                                                        @else ✓ @endif
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @empty
                                    <div class="h-full flex flex-col items-center justify-center text-center px-6 py-12">
                                        <div class="w-12 h-12 rounded-2xl bg-white shadow-sm flex items-center justify-center text-2xl mb-3">💬</div>
                                        <p class="text-xs font-bold text-slate-700">Belum ada riwayat chat WhatsApp</p>
                                        <p class="text-[11px] text-slate-500 mt-1">Pilih template cepat atau ketik balasan di bawah untuk memulai percakapan.</p>
                                    </div>
                                @endforelse
                            </div>

                            {{-- Sticky Modern Reply Composer --}}
                            <form wire:submit.prevent="sendWaReply" class="p-3 bg-white border-t border-slate-200 space-y-2 shrink-0">
                                @if($replyToPreview)
                                    <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-indigo-50 border border-indigo-200 text-xs">
                                        <div class="min-w-0" style="border-left: 3px solid #4f46e5; padding-left: 8px;">
                                            <div class="text-[10px] font-extrabold text-indigo-700">↩️ Membalas {{ $replyToPreview['sender'] }}</div>
                                            <div class="text-[11px] text-slate-600 truncate">{{ $replyToPreview['snippet'] }}</div>
                                        </div>
                                        <button type="button" wire:click="cancelReplyTo" class="text-slate-400 hover:text-rose-600 font-bold px-1.5">✕</button>
                                    </div>
                                @endif
                                <div class="flex items-center gap-2">
                                    <select wire:model.live="selectedTemplateKey"
                                        class="text-[11px] border border-slate-200 rounded-xl px-2.5 py-1.5 flex-1 bg-slate-50 text-slate-700 font-semibold focus:outline-none focus:bg-white">
                                        <option value="">⚡ Template balasan cepat...</option>
                                        <option value="intro">👋 Perkenalan Tim M2B</option>
                                        @if($selectedLead->source === 'portal_signup')
                                            <option value="portal">🌐 Sambutan Daftar Portal</option>
                                        @endif
                                        <option value="service">📦 Tanya Detail Layanan</option>
                                        <option value="followup">⏰ Follow-up Penawaran</option>
                                        <option value="deal">🎉 Konfirmasi Deal</option>
                                    </select>
                                    <span class="text-[10px] text-slate-400 hidden sm:inline">Enter kirim · Shift+Enter baris baru</span>
                                </div>
                                @if($waAttachment)
                                    <div class="flex items-center justify-between gap-2 px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-800">
                                        <span class="truncate font-semibold">📎 {{ $waAttachment->getClientOriginalName() }}</span>
                                        <button type="button" wire:click="removeWaAttachment" class="text-rose-500 hover:text-rose-700 font-bold text-sm leading-none">&times;</button>
                                    </div>
                                @endif
                                <div wire:loading wire:target="waAttachment" class="text-[11px] text-emerald-700 font-semibold">Mengunggah lampiran...</div>
                                <div class="flex items-end gap-2 relative"
                                     x-data="{
                                        showEmoji: false,
                                        pickerTab: 'emoji',
                                        recording: false,
                                        recSec: 0,
                                        recTimer: null,
                                        mediaRec: null,
                                        chunks: [],
                                        async toggleRecord() {
                                            if (this.recording) {
                                                this.mediaRec?.stop();
                                                this.recording = false;
                                                clearInterval(this.recTimer);
                                                return;
                                            }
                                            if (!navigator.mediaDevices?.getUserMedia) {
                                                alert('Browser ini tidak mendukung rekaman suara.');
                                                return;
                                            }
                                            try {
                                                const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                                                const mime = MediaRecorder.isTypeSupported('audio/ogg;codecs=opus') ? 'audio/ogg' : (MediaRecorder.isTypeSupported('audio/webm') ? 'audio/webm' : 'audio/mp4');
                                                this.chunks = [];
                                                this.mediaRec = new MediaRecorder(stream, { mimeType: mime });
                                                this.mediaRec.ondataavailable = e => { if (e.data.size > 0) this.chunks.push(e.data); };
                                                this.mediaRec.onstop = () => {
                                                    stream.getTracks().forEach(t => t.stop());
                                                    const ext = mime.includes('ogg') ? 'ogg' : (mime.includes('webm') ? 'webm' : 'm4a');
                                                    const file = new File(this.chunks, 'voicenote-' + Date.now() + '.' + ext, { type: mime });
                                                    $wire.upload('waAttachment', file);
                                                };
                                                this.mediaRec.start();
                                                this.recording = true;
                                                this.recSec = 0;
                                                this.recTimer = setInterval(() => this.recSec++, 1000);
                                            } catch (err) {
                                                alert('Izin mikrofon ditolak atau tidak tersedia.');
                                            }
                                        },
                                        handlePaste(e) {
                                            const items = e.clipboardData?.items || [];
                                            for (const item of items) {
                                                if (item.type && item.type.startsWith('image/')) {
                                                    const file = item.getAsFile();
                                                    if (file) {
                                                        e.preventDefault();
                                                        $wire.upload('waAttachment', file);
                                                        break;
                                                    }
                                                }
                                            }
                                        }
                                     }">
                                    <label title="Lampirkan gambar / PDF / dokumen / audio" class="cursor-pointer bg-slate-100 hover:bg-slate-200 text-slate-600 px-3 py-2.5 rounded-xl text-sm font-bold transition shrink-0 flex items-center justify-center">
                                        📎
                                        <input type="file" wire:model="waAttachment" class="hidden" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.zip,.ogg,.webm,.mp3,.m4a">
                                    </label>

                                    {{-- Tombol Voice Note (Rekam Suara) --}}
                                    <button type="button" @click="toggleRecord()"
                                            :title="recording ? 'Klik untuk berhenti merekam' : 'Rekam Voice Note (Pesan Suara)'"
                                            :class="recording ? 'bg-rose-600 text-white animate-pulse' : 'bg-slate-100 hover:bg-slate-200 text-slate-600'"
                                            class="px-3 py-2.5 rounded-xl text-xs font-bold transition shrink-0 flex items-center gap-1 justify-center">
                                        <span x-show="!recording">🎤</span>
                                        <span x-show="recording" x-cloak>⏹ <span x-text="recSec + 's'"></span></span>
                                    </button>

                                    {{-- Tombol Emoji & Stiker M2B Picker (2 Tab) --}}
                                    <div class="relative shrink-0">
                                        <button type="button" @click="showEmoji = !showEmoji" title="Emoji & Stiker M2B"
                                            class="bg-slate-100 hover:bg-slate-200 text-slate-600 px-3 py-2.5 rounded-xl text-sm font-bold transition flex items-center justify-center">
                                            😊
                                        </button>
                                        <div x-show="showEmoji" @click.away="showEmoji = false" style="display: none; bottom: 48px; left: 0; width: 310px; z-index: 40;"
                                             class="absolute bg-white border border-slate-200 rounded-2xl shadow-xl overflow-hidden">
                                            <div class="grid grid-cols-2 border-b border-slate-100 bg-slate-50 text-xs font-extrabold">
                                                <button type="button" @click="pickerTab = 'emoji'"
                                                        :class="pickerTab === 'emoji' ? 'bg-white text-indigo-700 border-b-2 border-indigo-600' : 'text-slate-500'"
                                                        class="py-2 transition">😊 Emoji</button>
                                                <button type="button" @click="pickerTab = 'sticker'"
                                                        :class="pickerTab === 'sticker' ? 'bg-white text-emerald-700 border-b-2 border-emerald-600' : 'text-slate-500'"
                                                        class="py-2 transition">🎭 Stiker M2B</button>
                                            </div>

                                            {{-- Tab Emoji --}}
                                            <div x-show="pickerTab === 'emoji'" class="p-3 space-y-2.5">
                                                <div class="grid grid-cols-6 gap-1">
                                                    @foreach(['🙏','🙏🏻','👍','👍🏻','👌','🤝','😊','😁','✅','📦','🚢','✈️','🚛','📄','🧾','💰','⏰','📍','📞','🔥','🎉','💪','⭐','❤️'] as $em)
                                                        <button type="button"
                                                            @click="$wire.set('waReplyText', ($wire.waReplyText || '') + '{{ $em }}'); showEmoji = false;"
                                                            class="text-lg hover:bg-slate-100 rounded-lg p-1 transition text-center">{{ $em }}</button>
                                                    @endforeach
                                                </div>
                                                <div class="pt-2 border-t border-slate-100 space-y-1">
                                                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Balasan Cepat</p>
                                                    @foreach([
                                                        'Siap Pak/Bu, segera kami proses 🙏',
                                                        'Baik, terima kasih infonya 👍',
                                                        'Mohon ditunggu sebentar ya Pak/Bu ⏰',
                                                        'Dokumen sudah kami terima dengan baik 📄✅'
                                                    ] as $quickTxt)
                                                        <button type="button"
                                                            @click="$wire.set('waReplyText', '{{ $quickTxt }}'); showEmoji = false;"
                                                            class="w-full text-left text-[11px] text-slate-700 hover:bg-emerald-50 hover:text-emerald-800 px-2 py-1.5 rounded-lg transition truncate">
                                                            {{ $quickTxt }}
                                                        </button>
                                                    @endforeach
                                                </div>
                                            </div>

                                            {{-- Tab Stiker M2B & Koleksi Tersimpan (1-Klik Langsung Kirim!) --}}
                                            <div x-show="pickerTab === 'sticker'" x-cloak class="p-3 space-y-2.5 max-h-72 overflow-y-auto">
                                                @php $savedStickers = $this->savedStickers; @endphp
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700">⭐ Koleksi Tersimpan ({{ count($savedStickers) }})</span>
                                                    <button type="button" wire:click="importStickersFromHistory"
                                                            class="text-[10px] font-bold px-2 py-0.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 transition">
                                                        🔄 Tarik dari Chat
                                                    </button>
                                                </div>
                                                @if(!empty($savedStickers))
                                                <div class="grid grid-cols-3 gap-1.5">
                                                    @foreach($savedStickers as $st)
                                                        <div class="relative group rounded-xl border border-slate-200 hover:border-emerald-400 hover:bg-emerald-50 p-1 transition flex items-center justify-center">
                                                            <button type="button" wire:click="sendSavedSticker('{{ $st['filename'] }}')" @click="showEmoji = false" class="cursor-pointer">
                                                                <img src="{{ $st['url'] }}" alt="Stiker" style="width: 68px; height: 68px; object-fit: contain;" loading="lazy">
                                                            </button>
                                                            <button type="button" wire:click="deleteSavedSticker('{{ $st['filename'] }}')"
                                                                    title="Hapus dari koleksi"
                                                                    class="absolute -top-1.5 -right-1.5 w-4 h-4 rounded-full bg-rose-600 text-white text-[9px] font-bold opacity-0 group-hover:opacity-100 transition flex items-center justify-center">
                                                                ×
                                                            </button>
                                                        </div>
                                                    @endforeach
                                                </div>
                                                @else
                                                    <p class="text-[10px] text-slate-400">Klik <b>⭐ Simpan Stiker</b> di chat atau <b>🔄 Tarik dari Chat</b> untuk menyimpan stiker dari customer &amp; HP M2B.</p>
                                                @endif

                                                <div class="pt-2 border-t border-slate-100 space-y-1.5">
                                                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">🏢 Stiker Bawaan M2B</p>
                                                    <div class="grid grid-cols-2 gap-2">
                                                        @foreach([
                                                            ['terima-kasih', 'Terima Kasih'],
                                                            ['siap-proses', 'Siap Proses'],
                                                            ['dokumen-diterima', 'Dokumen OK'],
                                                            ['sppb-released', 'SPPB Released'],
                                                            ['mohon-ditunggu', 'Mohon Ditunggu'],
                                                            ['on-the-way', 'On The Way'],
                                                            ['selamat-pagi', 'Selamat Pagi'],
                                                            ['assalamualaikum', "Assalamu'alaikum"],
                                                        ] as [$sSlug, $sName])
                                                            <button type="button"
                                                                    wire:click="sendWaSticker('{{ $sSlug }}')"
                                                                    @click="showEmoji = false"
                                                                    class="p-1.5 rounded-xl border border-slate-200 hover:border-emerald-400 hover:bg-emerald-50 transition flex flex-col items-center gap-1">
                                                                <img src="{{ asset('stickers/m2b/' . $sSlug . '.webp') }}" alt="{{ $sName }}" style="width: 72px; height: 72px; object-fit: contain;" loading="lazy">
                                                                <span class="text-[10px] font-bold text-slate-600">{{ $sName }}</span>
                                                            </button>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <textarea wire:model="waReplyText" rows="2"
                                        x-on:paste="handlePaste($event)"
                                        x-on:keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $wire.sendWaReply(); }"
                                        placeholder="Ketik balasan atau Cmd+V tempel screenshot untuk {{ $selectedLead->name }}..."
                                        class="text-xs border border-slate-200 rounded-xl px-3 py-2.5 flex-1 bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-300 resize-none"></textarea>
                                    <button type="submit" wire:loading.attr="disabled"
                                        class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-4 py-2.5 rounded-xl transition shadow-sm shrink-0 disabled:opacity-50">
                                        <span wire:loading.remove wire:target="sendWaReply">{{ $waCloudConfigured ? 'Kirim ➤' : 'Kirim WA' }}</span>
                                        <span wire:loading wire:target="sendWaReply">...</span>
                                    </button>
                                </div>
                                @error('waReplyText') <p class="text-[10px] text-rose-600 font-semibold">{{ $message }}</p> @enderror
                                @error('waAttachment') <p class="text-[10px] text-rose-600 font-semibold">{{ $message }}</p> @enderror
                            </form>
                        @else
                            {{-- Lead tanpa nomor HP (Follow-up Email & MORA Chat) --}}
                            <div class="flex-1 overflow-y-auto p-5 space-y-4 bg-slate-50">
                                <div class="bg-amber-50 rounded-2xl p-4 border border-amber-200 space-y-2">
                                    <p class="text-xs font-black text-amber-900">Lead Belum Memiliki Nomor WhatsApp</p>
                                    <p class="text-[11px] text-amber-800 leading-relaxed">Kirim email onboarding untuk meminta rencana pengiriman &amp; nomor WA aktif prospek.</p>
                                    @if($selectedLead->email)
                                        <button wire:click="sendFollowupEmail" wire:confirm="Kirim email follow-up ke {{ $selectedLead->email }}?" wire:loading.attr="disabled"
                                            class="bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold px-4 py-2 rounded-xl transition disabled:opacity-50">
                                            <span wire:loading.remove wire:target="sendFollowupEmail">✉️ Kirim Email Follow-up</span>
                                            <span wire:loading wire:target="sendFollowupEmail">Mengirim…</span>
                                        </button>
                                    @endif
                                </div>

                                @if($selectedLead->source === 'mora_chat' && !empty($selectedLead->chat_history))
                                    <div class="space-y-2">
                                        <label class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">Transkrip MORA Chat</label>
                                        <div class="bg-white border border-slate-200 rounded-2xl p-4 space-y-2.5">
                                            @foreach($selectedLead->chat_history as $msg)
                                                <div class="flex {{ ($msg['role'] ?? '') === 'user' ? 'justify-end' : 'justify-start' }}">
                                                    <div class="max-w-[85%] text-xs px-3.5 py-2.5 rounded-2xl leading-relaxed {{ ($msg['role'] ?? '') === 'user' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-800' }}">
                                                        {!! Illuminate\Support\Str::markdown(e($msg['content'] ?? '')) !!}
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- RIGHT PANEL: Compact CRM Pipeline, Assign PIC & Notes --}}
                    <div :class="mobileTab === 'crm' ? 'flex' : 'hidden xl:flex'" class="flex-col overflow-y-auto bg-white p-4 space-y-4 shrink-0" style="flex: 0 0 310px; max-width: 100%;">

                        {{-- Identitas Kontak (Edit Nama & Perusahaan langsung tanpa phonebook terpisah) --}}
                        <div class="space-y-2">
                            <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider block">Identitas Kontak</label>
                            <input wire:model="leadName" type="text" placeholder="Nama kontak / PIC..."
                                class="text-xs border border-slate-200 rounded-xl px-3 py-2 w-full bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-200 font-bold text-slate-800">
                            <input wire:model="leadCompany" type="text" placeholder="Nama perusahaan (opsional)..."
                                class="text-xs border border-slate-200 rounded-xl px-3 py-2 w-full bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-200 text-slate-700">
                        </div>

                        {{-- Stage Pipeline --}}
                        <div class="space-y-2 pt-2 border-t border-slate-100">
                            <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider block">Stage Pipeline</label>
                            <div class="grid grid-cols-3 gap-1.5">
                                @foreach(\App\Models\MoraLeadNotification::STAGES as $key => $label)
                                    <button wire:click="$set('leadStatus', '{{ $key }}')"
                                        class="text-[10px] font-bold py-1.5 px-1 rounded-xl border transition {{ $leadStatus === $key ? 'bg-slate-900 text-white border-slate-900 shadow-sm' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100' }}">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        {{-- Assign PIC, Follow-Up, & Deal Value --}}
                        <div class="space-y-3 pt-2 border-t border-slate-100">
                            <div>
                                <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider block mb-1">Assign PIC (Agent Sales)</label>
                                <select wire:model="leadAssignedTo"
                                    class="text-xs border border-slate-200 rounded-xl px-3 py-2 w-full bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-200 font-semibold text-slate-800">
                                    <option value="">-- Belum Di-assign --</option>
                                    @foreach($salesReps as $rep)
                                        <option value="{{ $rep->id }}">{{ $rep->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider block mb-1">Jadwal Follow-Up</label>
                                <input wire:model="leadFollowUpAt" type="datetime-local"
                                    class="text-xs border border-slate-200 rounded-xl px-3 py-2 w-full bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-200">
                            </div>

                            <div>
                                <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider block mb-1">Potential Deal Value (IDR)</label>
                                <div class="relative">
                                    <span class="absolute text-xs font-bold text-slate-400" style="left: 11px; top: 50%; transform: translateY(-50%);">Rp</span>
                                    <input wire:model="leadDealValue" type="number" placeholder="0"
                                        style="padding-left: 34px;"
                                        class="text-xs border border-slate-200 rounded-xl pr-3 py-2 w-full bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-200 font-bold text-slate-800">
                                </div>
                            </div>
                        </div>

                        {{-- Info Ringkas & Supplier Links --}}
                        <div class="bg-slate-50 rounded-xl p-3 border border-slate-100 grid grid-cols-2 gap-2 text-[11px]">
                            <div>
                                <span class="text-[9px] font-bold uppercase text-slate-400 block">Layanan</span>
                                <span class="font-bold text-slate-700">{{ $selectedLead->serviceLabel() ?? '-' }}</span>
                            </div>
                            <div>
                                <span class="text-[9px] font-bold uppercase text-slate-400 block">Sumber</span>
                                <span class="font-bold text-slate-700">{{ $selectedLead->source === 'whatsapp_direct' ? 'WhatsApp Masuk' : ($selectedLead->source === 'mora_chat' ? 'MORA Chat' : ucfirst(str_replace('_', ' ', (string) $selectedLead->source))) }}</span>
                            </div>
                            @if($selectedLead->product_links)
                                <div class="col-span-2 pt-1.5 border-t border-slate-200/70 space-y-1">
                                    <span class="text-[9px] font-bold uppercase text-slate-400 block">Link Produk</span>
                                    @foreach(explode(', ', $selectedLead->product_links) as $index => $url)
                                        <a href="{{ $url }}" target="_blank" class="text-indigo-600 hover:underline block truncate text-[11px]">🔗 Link #{{ $index + 1 }}</a>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        {{-- Jurnal Interaksi Sales --}}
                        <div class="space-y-2.5 pt-2 border-t border-slate-100">
                            <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider block">Catatan Internal Sales</label>
                            <textarea wire:model="newNoteText" placeholder="Tulis catatan follow-up / kebutuhan klien..." rows="2"
                                class="text-xs border border-slate-200 rounded-xl p-2.5 w-full bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-200 resize-none"></textarea>
                            <button wire:click="saveLeadUpdate"
                                class="w-full bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold py-2.5 rounded-xl transition shadow-sm">
                                Simpan Update &amp; Catatan
                            </button>

                            @if(!empty($selectedLead->sales_notes))
                                <div class="space-y-2 pt-1 max-h-40 overflow-y-auto">
                                    @foreach(array_reverse($selectedLead->sales_notes) as $note)
                                        <div class="bg-slate-50 border border-slate-100 rounded-xl p-2.5 space-y-0.5">
                                            <div class="flex justify-between items-center text-[9px] text-slate-400 font-bold">
                                                <span>{{ $note['user'] }}</span>
                                                <span>{{ \Carbon\Carbon::parse($note['date'])->diffForHumans() }}</span>
                                            </div>
                                            <p class="text-[11px] text-slate-700 leading-relaxed">{{ $note['text'] }}</p>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        @if($selectedLead->hasValidPhone())
                        {{-- Import Riwayat Chat Lama dari Export Chat WA HP (.txt) --}}
                        <form wire:submit.prevent="importWaChatHistory" class="space-y-2 pt-3 border-t border-slate-100">
                            <label class="text-[10px] font-extrabold text-slate-400 uppercase tracking-wider block">📥 Import Chat Lama WA (.txt)</label>
                            <p class="text-[10px] text-slate-500 leading-relaxed">Upload file <code class="font-mono">.txt</code> hasil <b>Ekspor Chat</b> dari WA HP Samsung A22 untuk memasukkan riwayat lama ke timeline ini.</p>
                            <input type="file" wire:model="waImportFile" accept=".txt"
                                class="text-[11px] w-full border border-slate-200 rounded-xl p-1.5 bg-slate-50">
                            <div wire:loading wire:target="waImportFile" class="text-[10px] text-indigo-600 font-semibold">Membaca file...</div>
                            @error('waImportFile') <p class="text-[10px] text-rose-600 font-semibold">{{ $message }}</p> @enderror
                            <button type="submit" wire:loading.attr="disabled"
                                class="w-full bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 text-xs font-bold py-2 rounded-xl transition disabled:opacity-50">
                                <span wire:loading.remove wire:target="importWaChatHistory">Import ke Timeline Chat</span>
                                <span wire:loading wire:target="importWaChatHistory">Mengimpor...</span>
                            </button>
                        </form>
                        @endif

                    </div>
                </div>
            @endif
        </div>
    </div>
    @endif

    {{-- Manual Lead Creation Modal --}}
    <div x-show="showModal" class="fixed inset-0 z-50 flex items-center justify-center overflow-x-hidden overflow-y-auto outline-none focus:outline-none" style="display: none;">
        {{-- Backdrop --}}
        <div @click="showModal = false" class="fixed inset-0 bg-black/40 backdrop-blur-xs transition-opacity"></div>

        {{-- Dialog --}}
        <div class="relative w-full max-w-lg mx-auto my-6 z-50 px-4">
            <div class="border-0 rounded-2xl shadow-2xl relative flex flex-col w-full bg-white outline-none focus:outline-none overflow-hidden animate-scale-up">
                
                {{-- Header --}}
                <div class="flex items-center justify-between p-4 bg-indigo-950 text-white">
                    <h3 class="text-sm font-black">➕ Input Lead Baru Secara Manual</h3>
                    <button @click="showModal = false" class="text-indigo-300 hover:text-white transition">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                {{-- Body --}}
                <form wire:submit.prevent="createManualLead" class="p-4 space-y-4 text-xs">
                    <div class="grid grid-cols-2 gap-3">
                        <div class="col-span-2">
                            <label class="block text-gray-600 font-bold mb-1">Nama Kontak *</label>
                            <input wire:model="newLeadName" type="text" required placeholder="Nama lengkap prospek"
                                class="w-full border border-gray-200 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-bold mb-1">Nomor Telepon *</label>
                            <input wire:model="newLeadPhone" type="text" required placeholder="08xxxxxxxx"
                                class="w-full border border-gray-200 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-bold mb-1">Email</label>
                            <input wire:model="newLeadEmail" type="email" placeholder="client@email.com"
                                class="w-full border border-gray-200 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                        </div>
                        <div class="col-span-2">
                            <label class="block text-gray-600 font-bold mb-1">Nama Perusahaan / Institusi</label>
                            <input wire:model="newLeadCompany" type="text" placeholder="Nama PT / CV"
                                class="w-full border border-gray-200 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                        </div>
                        <div>
                            <label class="block text-gray-600 font-bold mb-1">Layanan Diminati</label>
                            <select wire:model="newLeadService"
                                class="w-full border border-gray-200 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                                @foreach(\App\Models\MoraLeadNotification::SERVICES as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-gray-600 font-bold mb-1">Score Lead</label>
                            <select wire:model="newLeadScore"
                                class="w-full border border-gray-200 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                                <option value="cold">❄️ Cold</option>
                                <option value="warm">⚡ Warm</option>
                                <option value="hot">🔥 Hot</option>
                            </select>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-gray-600 font-bold mb-1">Potential Deal Value (IDR)</label>
                            <div class="relative">
                                <span class="absolute left-2.5 top-2 font-bold text-gray-400">Rp</span>
                                <input wire:model="newLeadDealValue" type="number" placeholder="Nominal deal"
                                    class="w-full border border-gray-200 rounded-lg pl-8 pr-3 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-300">
                            </div>
                        </div>
                        <div class="col-span-2">
                            <label class="block text-gray-600 font-bold mb-1">Ringkasan Kebutuhan / Keterangan</label>
                            <textarea wire:model="newLeadSummary" rows="3" placeholder="Tulis catatan ringkas kebutuhan client..."
                                class="w-full border border-gray-200 rounded-lg p-2 focus:outline-none focus:ring-2 focus:ring-indigo-300"></textarea>
                        </div>
                    </div>

                    {{-- Footer --}}
                    <div class="flex items-center justify-end gap-2 pt-4 border-t border-gray-100">
                        <button type="button" @click="showModal = false"
                            class="px-4 py-2 bg-gray-50 hover:bg-gray-100 text-gray-500 font-bold rounded-lg transition border border-gray-200">
                            Batal
                        </button>
                        <button type="submit"
                            class="px-4 py-2 bg-indigo-950 hover:bg-indigo-900 text-white font-bold rounded-lg transition shadow-md">
                            Simpan Lead
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>

    {{-- Modal: Kelola Perangkat WA (Multi-Number Coexistence: 1 Kantor + 7 Marketing) --}}
    @if($showDevicesModal)
    <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl overflow-hidden border border-slate-200 max-h-[88vh] flex flex-col">
            <div class="bg-slate-900 px-6 py-4 text-white flex items-center justify-between shrink-0">
                <div>
                    <h3 class="font-black text-sm">📱 Kelola Perangkat WhatsApp (Multi-Number Coexistence)</h3>
                    <p class="text-[11px] text-slate-300 mt-0.5">Petakan Phone Number ID dari Meta WhatsApp Manager ke WA Utama Kantor &amp; 7 Staf Marketing.</p>
                </div>
                <button wire:click="$set('showDevicesModal', false)" class="text-slate-300 hover:text-white text-xl leading-none">&times;</button>
            </div>

            <div class="p-6 overflow-y-auto space-y-5">
                {{-- Form Tambah / Edit Perangkat --}}
                <form wire:submit.prevent="saveDevice" class="bg-slate-50 border border-slate-200 rounded-xl p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <p class="text-xs font-black text-slate-800 uppercase tracking-wide">
                            {{ $editingDeviceId ? '✏️ Edit Perangkat WA' : '➕ Daftarkan Nomor WA Baru' }}
                        </p>
                        @if($editingDeviceId)
                            <button type="button" wire:click="resetDeviceForm" class="text-[11px] font-bold text-slate-500 hover:text-slate-700 underline">Batal Edit</button>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Label Perangkat *</label>
                            <input type="text" wire:model="deviceLabel" placeholder="Contoh: WA Utama M2B / Marketing - Nurul" class="w-full rounded-lg border-slate-300 text-xs">
                            @error('deviceLabel') <span class="text-[10px] text-rose-600">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Nomor WA (628...) *</label>
                            <input type="text" wire:model="devicePhone" placeholder="0812xxxxxxxx" class="w-full rounded-lg border-slate-300 text-xs font-mono">
                            @error('devicePhone') <span class="text-[10px] text-rose-600">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Meta Phone Number ID *</label>
                            <input type="text" wire:model="devicePhoneNumberId" placeholder="Salin dari Meta WhatsApp Manager" class="w-full rounded-lg border-slate-300 text-xs font-mono">
                            @error('devicePhoneNumberId') <span class="text-[10px] text-rose-600">{{ $message }}</span> @enderror
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Staf PIC Pemegang HP (Opsional)</label>
                            <select wire:model="deviceUserId" class="w-full rounded-lg border-slate-300 text-xs">
                                <option value="">-- Nomor Utama Kantor (Shared) --</option>
                                @foreach($salesReps as $rep)
                                    <option value="{{ $rep->id }}">{{ $rep->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                        <div class="flex items-center gap-4 text-xs">
                            <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" wire:model="deviceIsPrimary" class="rounded text-indigo-600">
                                <span class="font-semibold text-slate-700">Jadikan WA Utama Kantor</span>
                            </label>
                            <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                <input type="checkbox" wire:model="deviceIsActive" class="rounded text-emerald-600">
                                <span class="font-semibold text-slate-700">Aktif</span>
                            </label>
                        </div>
                        <button type="submit" class="px-4 py-2 bg-indigo-950 hover:bg-indigo-900 text-white text-xs font-bold rounded-lg transition">
                            {{ $editingDeviceId ? 'Simpan Perubahan' : 'Simpan Perangkat' }}
                        </button>
                    </div>
                </form>

                {{-- Daftar Perangkat Terdaftar --}}
                <div class="border border-slate-200 rounded-xl overflow-hidden">
                    <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-200 text-xs font-bold text-slate-700">
                        Perangkat Terdaftar ({{ $waDevices->count() }})
                    </div>
                    <div class="divide-y divide-slate-100">
                        @forelse($waDevices as $dev)
                            <div class="px-4 py-3 flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-xs font-bold text-slate-900">{{ $dev->label }}</span>
                                        @if($dev->is_primary)
                                            <span class="text-[9px] font-black px-1.5 py-0.5 rounded bg-blue-100 text-blue-700">UTAMA</span>
                                        @endif
                                        @if(!$dev->is_active)
                                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded bg-slate-200 text-slate-600">NONAKTIF</span>
                                        @endif
                                    </div>
                                    <p class="text-[11px] text-slate-500 font-mono mt-0.5">+{{ $dev->phone_number }} • ID: {{ $dev->phone_number_id }} • {{ $dev->user ? 'PIC: ' . $dev->user->name : 'Shared Kantor' }}</p>
                                </div>
                                <div class="flex items-center gap-1.5 shrink-0">
                                    <button type="button" wire:click="editDevice({{ $dev->id }})" class="text-[11px] font-bold px-2.5 py-1 rounded bg-indigo-50 hover:bg-indigo-100 text-indigo-700">Edit</button>
                                    <button type="button" wire:click="deleteDevice({{ $dev->id }})" wire:confirm="Hapus perangkat WA ini?" class="text-[11px] font-bold px-2.5 py-1 rounded bg-rose-50 hover:bg-rose-100 text-rose-700">Hapus</button>
                                </div>
                            </div>
                        @empty
                            <p class="p-4 text-center text-xs text-slate-400 italic">Belum ada perangkat WA terdaftar.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
    @endif

    {{-- Fullscreen Media & Document Preview Modal (Image, Sticker & PDF/Doc) --}}
    <div x-show="mediaPreview.open" style="display: none; z-index: 10020;"
         class="fixed inset-0 bg-slate-900/80 flex items-center justify-center p-4 sm:p-6 backdrop-blur-sm"
         @click.self="mediaPreview.open = false">
        <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl flex flex-col overflow-hidden" style="max-height: 92vh;">
            <div class="px-5 py-3.5 bg-slate-900 text-white flex items-center justify-between gap-3 shrink-0">
                <div class="flex items-center gap-2 min-w-0">
                    <span x-text="mediaPreview.type === 'document' ? '📄' : '🖼️'"></span>
                    <h3 class="text-xs sm:text-sm font-bold truncate" x-text="mediaPreview.title"></h3>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a :href="mediaPreview.url" download class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition">
                        ⬇ Unduh
                    </a>
                    <a :href="mediaPreview.url" target="_blank" rel="noopener noreferrer" class="px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-white text-xs font-bold transition">
                        ↗ Tab Baru
                    </a>
                    <button type="button" @click="mediaPreview.open = false" class="p-1.5 rounded-lg bg-white/10 hover:bg-rose-600 text-white transition text-sm font-bold leading-none">
                        ✕
                    </button>
                </div>
            </div>
            <div class="flex-1 overflow-auto bg-slate-100 p-4 flex items-center justify-center" style="min-height: 360px;">
                <template x-if="mediaPreview.type === 'image'">
                    <img :src="mediaPreview.url" :alt="mediaPreview.title" class="rounded-xl shadow-lg bg-white" style="max-height: 76vh; max-width: 100%; object-fit: contain;">
                </template>
                <template x-if="mediaPreview.type === 'document'">
                    <iframe :src="mediaPreview.url" class="w-full rounded-xl border border-slate-200 bg-white" style="height: 76vh;"></iframe>
                </template>
            </div>
        </div>
    </div>

    {{-- Modal Teruskan (Forward) Pesan WhatsApp --}}
    @if($forwardMessageId)
    <div class="fixed inset-0 z-50 bg-slate-950/60 flex items-center justify-center p-4" wire:click.self="closeForwardModal">
        <div class="bg-white rounded-2xl shadow-2xl border border-slate-200 w-full max-w-md overflow-hidden flex flex-col max-h-[80vh]">
            <div class="px-5 py-3.5 bg-[#0F2C59] text-white flex items-center justify-between">
                <h3 class="text-sm font-black">↪️ Teruskan Pesan ke Kontak WA</h3>
                <button type="button" wire:click="closeForwardModal" class="text-blue-200 hover:text-white text-lg font-bold">&times;</button>
            </div>
            <div class="p-3 border-b border-slate-100">
                <input type="text" wire:model.live.debounce.250ms="forwardSearch" placeholder="Cari nama, perusahaan, atau nomor WA..."
                       class="w-full text-xs border border-slate-300 rounded-xl px-3 py-2 bg-slate-50 focus:bg-white focus:outline-none">
            </div>
            <div class="flex-1 overflow-y-auto divide-y divide-slate-100">
                @forelse($this->forwardTargets as $target)
                    <button type="button"
                            wire:click="forwardToLead({{ $target->id }})"
                            wire:confirm="Teruskan pesan ini ke {{ $target->name }} ({{ $target->phone }})?"
                            class="w-full text-left px-4 py-3 hover:bg-emerald-50 flex items-center justify-between gap-2 transition">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 truncate">{{ $target->name }}</div>
                            <div class="text-[11px] text-slate-500 truncate">{{ $target->phone }} @if($target->company) · {{ $target->company }} @endif</div>
                        </div>
                        <span class="text-[11px] font-bold px-2.5 py-1 rounded-lg bg-emerald-600 text-white shrink-0">Kirim ↪️</span>
                    </button>
                @empty
                    <p class="p-6 text-center text-xs text-slate-400">Kontak tidak ditemukan.</p>
                @endforelse
            </div>
        </div>
    </div>
    @endif

</div>
