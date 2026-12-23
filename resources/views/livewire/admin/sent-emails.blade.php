<div class="p-6 max-w-full">
    <style>
        .se-workspace {
            display: grid;
            grid-template-columns: 190px minmax(0, 1fr);
            height: calc(100vh - 220px);
            min-height: 560px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        }
        .se-workspace.has-detail {
            grid-template-columns: 190px 360px minmax(0, 1fr);
        }
        .se-pane {
            display: flex;
            flex-direction: column;
            min-width: 0;
            min-height: 0;
            overflow: hidden;
        }
        .se-sidebar {
            background: #f8fafc;
            border-right: 1px solid #e2e8f0;
            padding: 12px;
            overflow-y: auto;
        }
        .se-mailbox-list {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .se-mailbox-btn {
            display: flex;
            align-items: center;
            gap: 8px;
            width: 100%;
            text-align: left;
            padding: 8px 12px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 500;
            color: #475569;
            transition: background 0.15s, color 0.15s;
            white-space: nowrap;
        }
        .se-mailbox-btn:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        .se-mailbox-btn.active {
            background: #0d9488;
            color: #ffffff;
            font-weight: 600;
            box-shadow: 0 1px 2px rgba(13, 148, 136, 0.25);
        }
        .se-list-pane {
            border-right: 1px solid #e2e8f0;
            background: #ffffff;
        }
        .se-workspace:not(.has-detail) .se-list-pane {
            border-right: none;
        }
        .se-list-scroll {
            flex: 1 1 auto;
            overflow-y: auto;
        }
        .se-email-row {
            padding: 12px 14px;
            border-bottom: 1px solid #f1f5f9;
            border-left: 3px solid transparent;
            cursor: pointer;
            transition: background 0.12s;
        }
        .se-email-row:hover {
            background: #f8fafc;
        }
        .se-email-row.selected {
            background: #f0fdfa;
            border-left-color: #0d9488;
        }
        .se-pagination {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 10px 14px;
            border-top: 1px solid #e2e8f0;
            background: #f8fafc;
            font-size: 12px;
            color: #64748b;
            flex-shrink: 0;
        }
        .se-detail-pane {
            background: #f8fafc;
        }
        .se-detail-scroll {
            flex: 1 1 auto;
            overflow-y: auto;
            padding: 20px;
        }
        .se-meta-row {
            display: grid;
            grid-template-columns: 76px minmax(0, 1fr);
            gap: 8px;
            font-size: 13px;
            line-height: 1.5;
        }
        @media (max-width: 1023px) {
            .se-workspace,
            .se-workspace.has-detail {
                grid-template-columns: 1fr;
                height: auto;
                min-height: 0;
            }
            .se-sidebar {
                border-right: none;
                border-bottom: 1px solid #e2e8f0;
            }
            .se-mailbox-list {
                flex-direction: row;
                overflow-x: auto;
                padding-bottom: 4px;
            }
            .se-mailbox-btn {
                width: auto;
            }
            .se-list-pane {
                border-right: none;
                border-bottom: 1px solid #e2e8f0;
                max-height: 460px;
            }
        }
    </style>

    {{-- Header & Source Filter --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">📤 Email Terkirim</h1>
            <p class="text-xs text-gray-500 mt-1">
                Semua lalu lintas email keluar dari Portal M2B maupun Webmail / Browser (Hostinger, Gmail, HP).
            </p>
        </div>

        <div class="inline-flex flex-wrap items-center gap-1 bg-white p-1 rounded-lg shadow-sm border border-gray-200">
            <button wire:click="switchSource('all')"
                class="px-3 py-1.5 rounded-md text-xs font-semibold transition {{ $activeSource === 'all' ? 'bg-gray-800 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
                Semua ({{ number_format($sourceCounts['all'] ?? 0) }})
            </button>
            <button wire:click="switchSource('portal')"
                class="px-3 py-1.5 rounded-md text-xs font-semibold transition {{ $activeSource === 'portal' ? 'bg-teal-600 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
                🖥️ Via Portal ({{ number_format($sourceCounts['portal'] ?? 0) }})
            </button>
            <button wire:click="switchSource('external_webmail')"
                class="px-3 py-1.5 rounded-md text-xs font-semibold transition {{ $activeSource === 'external_webmail' ? 'bg-amber-600 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
                🌐 Via Webmail / Browser ({{ number_format($sourceCounts['external_webmail'] ?? 0) }})
            </button>
        </div>
    </div>

    @if (session()->has('message'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded-lg text-sm mb-4">
            {{ session('message') }}
        </div>
    @endif

    {{-- Unified 3-Pane Email Workspace --}}
    <div class="se-workspace {{ $selectedEmail ? 'has-detail' : '' }}">

        {{-- Pane 1: Mailbox Sidebar --}}
        <div class="se-pane se-sidebar">
            <div class="px-2 pb-2 text-xs font-bold text-gray-400 uppercase tracking-wider">Mailboxes</div>
            <div class="se-mailbox-list">
                <button wire:click="switchMailbox('all')" class="se-mailbox-btn {{ $activeMailbox === 'all' ? 'active' : '' }}">
                    <span>📁</span>
                    <span>Semua</span>
                </button>
                @foreach($mailboxes as $box)
                    <button wire:click="switchMailbox('{{ $box }}')" class="se-mailbox-btn {{ $activeMailbox === $box ? 'active' : '' }}">
                        <span>📂</span>
                        <span>{{ ucfirst(str_replace('_', ' ', $box)) }}</span>
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Pane 2: Sent Email List --}}
        <div class="se-pane se-list-pane">
            {{-- Sticky Search --}}
            <div class="p-3 border-b border-gray-200 bg-white">
                <input wire:model.live.debounce.300ms="search"
                    type="text"
                    placeholder="🔍 Cari penerima, pengirim, subjek..."
                    class="w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-700 focus:bg-white focus:outline-none focus:border-teal-500">
            </div>

            {{-- Scrollable Message List --}}
            <div class="se-list-scroll">
                @forelse($emails as $email)
                    @php $isSelected = $selectedEmail && $selectedEmail->id === $email->id; @endphp
                    <div wire:click="viewEmail({{ $email->id }})" class="se-email-row {{ $isSelected ? 'selected' : '' }}">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <span class="px-2 py-0.5 text-xs font-semibold rounded bg-gray-100 text-gray-700">
                                    {{ $email->mailbox }}
                                </span>
                                @if($email->isExternal())
                                    <span class="px-2 py-0.5 text-xs font-semibold rounded bg-amber-100 text-amber-800">
                                        🌐 Webmail
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 text-xs font-semibold rounded bg-teal-100 text-teal-800">
                                        🖥️ Portal
                                    </span>
                                @endif
                            </div>
                            <span class="text-xs text-gray-400 whitespace-nowrap">
                                {{ $email->effective_sent_at->format('d M H:i') }}
                            </span>
                        </div>

                        <p class="text-sm font-semibold text-gray-800 truncate">
                            {{ $email->to_email }}
                        </p>
                        <p class="text-xs text-gray-600 truncate mt-0.5">
                            {{ $email->subject }}
                        </p>
                        <p class="text-xs text-gray-400 truncate mt-1">
                            oleh: {{ $email->user_name }}
                            @if($email->from_email)
                                • {{ $email->from_email }}
                            @endif
                        </p>
                    </div>
                @empty
                    <div class="p-8 text-center text-gray-500 text-sm">
                        Belum ada email terkirim
                    </div>
                @endforelse
            </div>

            {{-- Compact Non-Overflowing Pagination Footer --}}
            @if($emails->total() > 0)
                <div class="se-pagination">
                    <span>
                        <strong class="text-gray-700">{{ $emails->firstItem() }}–{{ $emails->lastItem() }}</strong>
                        dari <strong class="text-gray-700">{{ number_format($emails->total()) }}</strong>
                    </span>

                    @if($emails->hasPages())
                        <div class="flex items-center gap-1">
                            <button wire:click="previousPage"
                                @disabled($emails->onFirstPage())
                                class="px-2.5 py-1 rounded border text-xs font-semibold {{ $emails->onFirstPage() ? 'border-gray-200 text-gray-300 cursor-not-allowed bg-white' : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-100' }}">
                                ← Prev
                            </button>
                            <span class="px-2 text-xs font-semibold text-gray-600">
                                {{ $emails->currentPage() }} / {{ $emails->lastPage() }}
                            </span>
                            <button wire:click="nextPage"
                                @disabled(!$emails->hasMorePages())
                                class="px-2.5 py-1 rounded border text-xs font-semibold {{ !$emails->hasMorePages() ? 'border-gray-200 text-gray-300 cursor-not-allowed bg-white' : 'border-gray-300 text-gray-700 bg-white hover:bg-gray-100' }}">
                                Next →
                            </button>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        {{-- Pane 3: Reading Pane / Email Detail --}}
        @if($selectedEmail)
            <div class="se-pane se-detail-pane">
                {{-- Detail Header --}}
                <div class="px-5 py-4 bg-white border-b border-gray-200 flex items-start justify-between gap-3">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2 mb-1.5">
                            <span class="px-2 py-0.5 text-xs font-semibold rounded bg-teal-100 text-teal-800">
                                {{ $selectedEmail->mailbox }}
                            </span>
                            @if($selectedEmail->isExternal())
                                <span class="px-2 py-0.5 text-xs font-semibold rounded bg-amber-100 text-amber-800">
                                    🌐 Dikirim via Webmail / Browser
                                </span>
                            @else
                                <span class="px-2 py-0.5 text-xs font-semibold rounded bg-teal-100 text-teal-800">
                                    🖥️ Dikirim via Portal M2B
                                </span>
                            @endif
                            <span class="text-xs text-gray-400">
                                {{ $selectedEmail->effective_sent_at->format('d M Y, H:i') }}
                            </span>
                        </div>
                        <h2 class="text-base font-bold text-gray-800 break-words">
                            {{ $selectedEmail->subject }}
                        </h2>
                    </div>

                    <div class="flex items-center gap-2">
                        @if($this->canDelete())
                            <button wire:click="deleteEmail({{ $selectedEmail->id }})"
                                wire:confirm="Yakin hapus arsip email ini?"
                                class="px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-50 rounded-lg border border-red-200 transition">
                                🗑️ Hapus
                            </button>
                        @endif
                        <button wire:click="closeDetail"
                            class="px-2.5 py-1 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 text-xl leading-none">
                            &times;
                        </button>
                    </div>
                </div>

                {{-- Scrollable Detail Content --}}
                <div class="se-detail-scroll space-y-4">
                    {{-- Metadata Card --}}
                    <div class="bg-white rounded-xl border border-gray-200 p-4 space-y-2 shadow-sm">
                        @if($selectedEmail->from_email)
                            <div class="se-meta-row">
                                <span class="text-gray-400 font-medium">Dari</span>
                                <span class="text-gray-700 font-medium break-all">{{ $selectedEmail->from_email }}</span>
                            </div>
                        @endif
                        <div class="se-meta-row">
                            <span class="text-gray-400 font-medium">Kepada</span>
                            <span class="text-gray-900 font-semibold break-all">{{ $selectedEmail->to_email }}</span>
                        </div>
                        @if($selectedEmail->cc_email)
                            <div class="se-meta-row">
                                <span class="text-gray-400 font-medium">Cc</span>
                                <span class="text-gray-600 break-words">{{ $selectedEmail->cc_email }}</span>
                            </div>
                        @endif
                        <div class="se-meta-row pt-2 border-t border-gray-100">
                            <span class="text-gray-400 font-medium">Oleh</span>
                            <span class="text-gray-600">{{ $selectedEmail->user_name }}</span>
                        </div>
                    </div>

                    {{-- Message Body Card --}}
                    <div class="bg-white rounded-xl border border-gray-200 p-5 shadow-sm">
                        <div class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-3">Isi Pesan</div>
                        <div class="text-sm text-gray-700 leading-relaxed whitespace-pre-wrap break-words">{{ $this->formattedSelectedBody }}</div>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
