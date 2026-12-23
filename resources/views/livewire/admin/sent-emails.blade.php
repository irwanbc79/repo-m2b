<div class="p-4 lg:p-6 max-w-full">
    {{-- Header & Source Filter --}}
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 mb-4">
        <div>
            <h1 class="text-xl lg:text-2xl font-bold text-slate-800 tracking-tight flex items-center gap-2">
                <span>📤</span>
                <span>Email Terkirim</span>
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Semua lalu lintas email keluar dari Portal M2B maupun Webmail / Browser (Hostinger, Gmail, HP).
            </p>
        </div>

        <div class="inline-flex flex-wrap items-center gap-1 bg-white p-1 rounded-xl shadow-sm border border-slate-200 self-start md:self-auto">
            <button wire:click="switchSource('all')"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $activeSource === 'all' ? 'bg-slate-800 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100' }}">
                Semua <span class="ml-1 opacity-80">({{ number_format($sourceCounts['all'] ?? 0) }})</span>
            </button>
            <button wire:click="switchSource('portal')"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $activeSource === 'portal' ? 'bg-teal-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100' }}">
                🖥️ Via Portal <span class="ml-1 opacity-80">({{ number_format($sourceCounts['portal'] ?? 0) }})</span>
            </button>
            <button wire:click="switchSource('external_webmail')"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition {{ $activeSource === 'external_webmail' ? 'bg-amber-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-100' }}">
                🌐 Via Webmail / Browser <span class="ml-1 opacity-80">({{ number_format($sourceCounts['external_webmail'] ?? 0) }})</span>
            </button>
        </div>
    </div>

    @if (session()->has('message'))
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-2.5 rounded-xl text-sm mb-4 flex items-center justify-between">
            <span>{{ session('message') }}</span>
        </div>
    @endif

    {{-- Unified 3-Pane Email Workspace --}}
    <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden grid grid-cols-1 lg:grid-cols-12 lg:h-[calc(100vh-13.5rem)] lg:min-h-[560px]">

        {{-- Pane 1: Mailbox Sidebar --}}
        <div class="lg:col-span-2 bg-slate-50/70 border-b lg:border-b-0 lg:border-r border-slate-200/80 p-3 flex flex-col overflow-y-auto">
            <h3 class="px-2.5 pt-1 pb-2 text-[10px] font-bold text-slate-400 uppercase tracking-widest">Mailboxes</h3>
            <div class="flex lg:flex-col gap-1 overflow-x-auto lg:overflow-x-visible pb-1 lg:pb-0">
                <button wire:click="switchMailbox('all')"
                    class="flex items-center gap-2 whitespace-nowrap px-3 py-2 rounded-xl text-xs font-semibold transition {{ $activeMailbox === 'all' ? 'bg-teal-600 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-200/60' }}">
                    <span>📁</span>
                    <span>Semua</span>
                </button>
                @foreach($mailboxes as $box)
                    <button wire:click="switchMailbox('{{ $box }}')"
                        class="flex items-center gap-2 whitespace-nowrap px-3 py-2 rounded-xl text-xs font-medium transition {{ $activeMailbox === $box ? 'bg-teal-600 text-white shadow-sm font-semibold' : 'text-slate-600 hover:bg-slate-200/60' }}">
                        <span>📂</span>
                        <span>{{ ucfirst(str_replace('_', ' ', $box)) }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Pane 2: Sent Email List --}}
        <div class="{{ $selectedEmail ? 'lg:col-span-4 border-b lg:border-b-0 lg:border-r border-slate-200/80' : 'lg:col-span-10' }} flex flex-col min-h-0 overflow-hidden bg-white">
            {{-- Sticky Search Bar --}}
            <div class="p-3 border-b border-slate-100 bg-white shrink-0">
                <div class="relative">
                    <span class="absolute inset-y-0 left-3 flex items-center text-slate-400 text-xs pointer-events-none">🔍</span>
                    <input wire:model.live.debounce.300ms="search"
                        type="text"
                        placeholder="Cari penerima, pengirim, subjek..."
                        class="w-full pl-8 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-700 placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-teal-500/20 focus:border-teal-500 transition">
                </div>
            </div>

            {{-- Scrollable Message List --}}
            <div class="flex-1 overflow-y-auto divide-y divide-slate-100">
                @forelse($emails as $email)
                    @php $isSelected = $selectedEmail && $selectedEmail->id === $email->id; @endphp
                    <div wire:click="viewEmail({{ $email->id }})"
                        class="px-3.5 py-3 cursor-pointer transition border-l-[3px] {{ $isSelected ? 'bg-teal-50/70 border-l-teal-600' : 'border-l-transparent hover:bg-slate-50' }}">
                        {{-- Row 1: Mailbox + Source Badge + Timestamp --}}
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <span class="px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide rounded-md bg-slate-100 text-slate-600 shrink-0">
                                    {{ $email->mailbox }}
                                </span>
                                @if($email->isExternal())
                                    <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-md bg-amber-50 text-amber-700 border border-amber-200/80 shrink-0">
                                        🌐 Webmail
                                    </span>
                                @else
                                    <span class="px-1.5 py-0.5 text-[10px] font-semibold rounded-md bg-teal-50 text-teal-700 border border-teal-200/80 shrink-0">
                                        🖥️ Portal
                                    </span>
                                @endif
                            </div>
                            <span class="text-[11px] text-slate-400 whitespace-nowrap shrink-0 tabular-nums">
                                {{ $email->effective_sent_at->format('d M H:i') }}
                            </span>
                        </div>

                        {{-- Row 2: Recipient --}}
                        <p class="text-xs font-semibold text-slate-800 truncate">
                            {{ $email->to_email }}
                        </p>

                        {{-- Row 3: Subject --}}
                        <p class="text-xs text-slate-600 truncate mt-0.5">
                            {{ $email->subject }}
                        </p>

                        {{-- Row 4: Sender metadata --}}
                        <p class="text-[11px] text-slate-400 truncate mt-1">
                            oleh: {{ $email->user_name }}
                            @if($email->from_email)
                                <span class="mx-1 text-slate-300">•</span>{{ $email->from_email }}
                            @endif
                        </p>
                    </div>
                @empty
                    <div class="p-10 text-center">
                        <div class="text-3xl mb-2 opacity-40">📭</div>
                        <p class="text-sm font-medium text-slate-500">Belum ada email terkirim</p>
                        <p class="text-xs text-slate-400 mt-1">Coba ubah filter mailbox atau kata kunci pencarian.</p>
                    </div>
                @endforelse
            </div>

            {{-- Compact Non-Overflowing Pagination Footer --}}
            @if($emails->total() > 0)
                <div class="px-3.5 py-2.5 border-t border-slate-100 bg-slate-50/70 shrink-0 flex items-center justify-between gap-2 text-xs text-slate-500">
                    <span class="truncate tabular-nums">
                        <strong class="text-slate-700">{{ $emails->firstItem() }}–{{ $emails->lastItem() }}</strong>
                        dari <strong class="text-slate-700">{{ number_format($emails->total()) }}</strong>
                    </span>

                    @if($emails->hasPages())
                        <div class="inline-flex items-center gap-1 shrink-0">
                            <button wire:click="previousPage"
                                @disabled($emails->onFirstPage())
                                class="px-2.5 py-1 rounded-lg border text-xs font-medium transition {{ $emails->onFirstPage() ? 'border-slate-200 text-slate-300 cursor-not-allowed bg-white' : 'border-slate-200 text-slate-700 bg-white hover:bg-slate-100' }}">
                                ←
                            </button>
                            <span class="px-2 text-[11px] font-semibold text-slate-600 tabular-nums">
                                {{ $emails->currentPage() }} / {{ $emails->lastPage() }}
                            </span>
                            <button wire:click="nextPage"
                                @disabled(!$emails->hasMorePages())
                                class="px-2.5 py-1 rounded-lg border text-xs font-medium transition {{ !$emails->hasMorePages() ? 'border-slate-200 text-slate-300 cursor-not-allowed bg-white' : 'border-slate-200 text-slate-700 bg-white hover:bg-slate-100' }}">
                                →
                            </button>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        {{-- Pane 3: Reading Pane / Email Detail --}}
        @if($selectedEmail)
            <div class="lg:col-span-6 flex flex-col min-h-0 overflow-hidden bg-slate-50/30">
                {{-- Detail Header --}}
                <div class="px-5 py-3.5 bg-white border-b border-slate-200/80 shrink-0 flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5 mb-1.5">
                            <span class="px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide rounded-md bg-teal-50 text-teal-700 border border-teal-200/70">
                                {{ $selectedEmail->mailbox }}
                            </span>
                            @if($selectedEmail->isExternal())
                                <span class="px-2 py-0.5 text-[11px] font-semibold rounded-md bg-amber-50 text-amber-800 border border-amber-200">
                                    🌐 Dikirim via Webmail / Browser
                                </span>
                            @else
                                <span class="px-2 py-0.5 text-[11px] font-semibold rounded-md bg-teal-50 text-teal-800 border border-teal-200">
                                    🖥️ Dikirim via Portal M2B
                                </span>
                            @endif
                            <span class="text-[11px] text-slate-400 ml-auto sm:ml-1">
                                {{ $selectedEmail->effective_sent_at->format('d M Y, H:i') }}
                            </span>
                        </div>
                        <h2 class="text-sm lg:text-base font-bold text-slate-800 leading-snug break-words">
                            {{ $selectedEmail->subject }}
                        </h2>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        @if($this->canDelete())
                            <button wire:click="deleteEmail({{ $selectedEmail->id }})"
                                wire:confirm="Yakin hapus arsip email ini?"
                                title="Hapus Arsip Email (Admin)"
                                class="px-2.5 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50 rounded-lg border border-transparent hover:border-red-200 transition">
                                🗑️ Hapus
                            </button>
                        @endif
                        <button wire:click="closeDetail"
                            title="Tutup Detail"
                            class="w-8 h-8 flex items-center justify-center rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition text-lg leading-none">
                            &times;
                        </button>
                    </div>
                </div>

                {{-- Scrollable Detail Content --}}
                <div class="flex-1 overflow-y-auto p-5 space-y-4">
                    {{-- Metadata Card --}}
                    <div class="bg-white rounded-xl border border-slate-200/80 p-3.5 text-xs space-y-2 shadow-sm">
                        @if($selectedEmail->from_email)
                            <div class="grid grid-cols-12 gap-2 items-start">
                                <span class="col-span-3 sm:col-span-2 text-slate-400 font-medium">Dari</span>
                                <span class="col-span-9 sm:col-span-10 text-slate-700 font-medium break-all">{{ $selectedEmail->from_email }}</span>
                            </div>
                        @endif
                        <div class="grid grid-cols-12 gap-2 items-start">
                            <span class="col-span-3 sm:col-span-2 text-slate-400 font-medium">Kepada</span>
                            <span class="col-span-9 sm:col-span-10 text-slate-800 font-semibold break-all">{{ $selectedEmail->to_email }}</span>
                        </div>
                        @if($selectedEmail->cc_email)
                            <div class="grid grid-cols-12 gap-2 items-start">
                                <span class="col-span-3 sm:col-span-2 text-slate-400 font-medium">Cc</span>
                                <span class="col-span-9 sm:col-span-10 text-slate-600 break-words leading-relaxed">{{ $selectedEmail->cc_email }}</span>
                            </div>
                        @endif
                        <div class="grid grid-cols-12 gap-2 items-start pt-1.5 border-t border-slate-100">
                            <span class="col-span-3 sm:col-span-2 text-slate-400 font-medium">Oleh</span>
                            <span class="col-span-9 sm:col-span-10 text-slate-600">{{ $selectedEmail->user_name }}</span>
                        </div>
                    </div>

                    {{-- Message Body Card --}}
                    <div class="bg-white rounded-xl border border-slate-200/80 p-5 shadow-sm">
                        <div class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider mb-3">Isi Pesan</div>
                        <div class="text-sm text-slate-700 leading-relaxed whitespace-pre-wrap break-words">{{ $this->formattedSelectedBody }}</div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
