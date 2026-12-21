<div class="p-6">
    @includeIf('partials.email-tabs')

    <div class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-800">📤 Email Terkirim</h1>
            <p class="text-xs text-gray-500 mt-0.5">Mencakup semua email keluar dari Portal M2B maupun Webmail / Browser (Hostinger, Gmail, HP).</p>
        </div>

        <!-- Filter Sumber Pengiriman -->
        <div class="flex items-center gap-1.5 bg-white p-1 rounded-lg shadow-sm border border-gray-200">
            <button wire:click="switchSource('all')"
                class="px-3 py-1.5 rounded-md text-xs font-semibold transition {{ $activeSource === 'all' ? 'bg-slate-800 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
                Semua ({{ $sourceCounts['all'] ?? 0 }})
            </button>
            <button wire:click="switchSource('portal')"
                class="px-3 py-1.5 rounded-md text-xs font-semibold transition {{ $activeSource === 'portal' ? 'bg-teal-600 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
                🖥️ Via Portal ({{ $sourceCounts['portal'] ?? 0 }})
            </button>
            <button wire:click="switchSource('external_webmail')"
                class="px-3 py-1.5 rounded-md text-xs font-semibold transition {{ $activeSource === 'external_webmail' ? 'bg-amber-600 text-white' : 'text-gray-600 hover:bg-gray-100' }}">
                🌐 Via Webmail / Browser ({{ $sourceCounts['external_webmail'] ?? 0 }})
            </button>
        </div>
    </div>

    @if (session()->has('message'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">
            {{ session('message') }}
        </div>
    @endif

    <div class="grid grid-cols-12 gap-4">
        <!-- Sidebar Mailbox -->
        <div class="col-span-2">
            <div class="bg-white rounded-lg shadow p-4">
                <h3 class="font-semibold text-gray-700 mb-3 text-sm">MAILBOXES</h3>
                <div class="space-y-1">
                    <button wire:click="switchMailbox('all')" class="w-full text-left px-3 py-2 rounded text-sm {{ $activeMailbox === 'all' ? 'bg-teal-600 text-white' : 'hover:bg-gray-100' }}">
                        📁 Semua
                    </button>
                    @foreach($mailboxes as $box)
                    <button wire:click="switchMailbox('{{ $box }}')" class="w-full text-left px-3 py-2 rounded text-sm {{ $activeMailbox === $box ? 'bg-teal-600 text-white' : 'hover:bg-gray-100' }}">
                        📁 {{ ucfirst($box) }}
                    </button>
                    @endforeach
                </div>
            </div>
        </div>

        <!-- Email List -->
        <div class="{{ $selectedEmail ? 'col-span-4' : 'col-span-10' }}">
            <div class="bg-white rounded-lg shadow">
                <div class="p-3 border-b">
                    <input wire:model.live.debounce.300ms="search" type="text" placeholder="Cari penerima, pengirim, subjek..." class="w-full px-3 py-2 border rounded-lg text-sm">
                </div>
                <div class="divide-y" style="max-height: 550px; overflow-y: auto;">
                    @forelse($emails as $email)
                    <div wire:click="viewEmail({{ $email->id }})" class="p-3 hover:bg-gray-50 cursor-pointer {{ $selectedEmail && $selectedEmail->id === $email->id ? 'bg-teal-50 border-l-4 border-teal-500' : '' }}">
                        <div class="flex justify-between items-start gap-2">
                            <div class="flex-1 min-w-0">
                                <div class="flex flex-wrap items-center gap-1.5 mb-1">
                                    <span class="px-2 py-0.5 text-[11px] font-semibold rounded bg-gray-200 text-gray-700">{{ $email->mailbox }}</span>
                                    @if($email->isExternal())
                                        <span class="px-2 py-0.5 text-[11px] font-semibold rounded bg-amber-100 text-amber-800 border border-amber-200">🌐 Webmail / Browser</span>
                                    @else
                                        <span class="px-2 py-0.5 text-[11px] font-semibold rounded bg-teal-100 text-teal-800 border border-teal-200">🖥️ Portal</span>
                                    @endif
                                    <span class="font-medium text-gray-800 text-sm truncate">{{ $email->to_email }}</span>
                                </div>
                                <p class="text-sm text-gray-600 truncate">{{ $email->subject }}</p>
                                <p class="text-xs text-gray-400 mt-1 truncate">
                                    oleh: {{ $email->user_name }}
                                    @if($email->from_email)
                                        <span class="text-gray-300">•</span> {{ $email->from_email }}
                                    @endif
                                </p>
                            </div>
                            <span class="text-xs text-gray-500 whitespace-nowrap ml-2">{{ $email->effective_sent_at->format('d M H:i') }}</span>
                        </div>
                    </div>
                    @empty
                    <div class="p-8 text-center text-gray-500">Belum ada email terkirim</div>
                    @endforelse
                </div>
                <div class="p-3 border-t">{{ $emails->links() }}</div>
            </div>
        </div>

        <!-- Email Detail -->
        @if($selectedEmail)
        <div class="col-span-6">
            <div class="bg-white rounded-lg shadow">
                <div class="flex justify-between items-center p-4 border-b">
                    <div class="flex items-center gap-2">
                        <h3 class="font-bold text-gray-800">Detail Email</h3>
                        @if($selectedEmail->isExternal())
                            <span class="px-2 py-0.5 text-xs font-semibold rounded bg-amber-100 text-amber-800 border border-amber-200">🌐 Dikirim via Webmail / Browser</span>
                        @else
                            <span class="px-2 py-0.5 text-xs font-semibold rounded bg-teal-100 text-teal-800 border border-teal-200">🖥️ Dikirim via Portal M2B</span>
                        @endif
                    </div>
                    <button wire:click="closeDetail" class="text-gray-400 hover:text-gray-600 text-xl">&times;</button>
                </div>
                <div class="p-4">
                    <table class="w-full text-sm mb-4">
                        <tr class="border-b">
                            <td class="py-2 text-gray-500 w-24">Mailbox</td>
                            <td class="py-2"><span class="px-2 py-1 bg-teal-100 text-teal-800 rounded text-xs font-semibold">{{ $selectedEmail->mailbox }}</span></td>
                        </tr>
                        @if($selectedEmail->from_email)
                        <tr class="border-b">
                            <td class="py-2 text-gray-500">Dari</td>
                            <td class="py-2 font-medium">{{ $selectedEmail->from_email }}</td>
                        </tr>
                        @endif
                        <tr class="border-b">
                            <td class="py-2 text-gray-500">Kepada</td>
                            <td class="py-2 font-medium">{{ $selectedEmail->to_email }}</td>
                        </tr>
                        @if($selectedEmail->cc_email)
                        <tr class="border-b">
                            <td class="py-2 text-gray-500">Cc</td>
                            <td class="py-2">{{ $selectedEmail->cc_email }}</td>
                        </tr>
                        @endif
                        <tr class="border-b">
                            <td class="py-2 text-gray-500">Subject</td>
                            <td class="py-2 font-medium">{{ $selectedEmail->subject }}</td>
                        </tr>
                        <tr class="border-b">
                            <td class="py-2 text-gray-500">Waktu</td>
                            <td class="py-2">{{ $selectedEmail->effective_sent_at->format('d M Y H:i') }}</td>
                        </tr>
                        <tr>
                            <td class="py-2 text-gray-500">Oleh</td>
                            <td class="py-2">{{ $selectedEmail->user_name }}</td>
                        </tr>
                    </table>

                    <div class="border-t pt-4">
                        <p class="text-gray-500 text-sm mb-2">Isi Pesan:</p>
                        <div class="p-4 bg-gray-50 rounded-lg text-sm text-gray-700 whitespace-pre-wrap" style="max-height: 320px; overflow-y: auto;">{{ $this->formattedSelectedBody }}</div>
                    </div>
                </div>
                @if($this->canDelete())
                <div class="p-4 border-t">
                    <button wire:click="deleteEmail({{ $selectedEmail->id }})" wire:confirm="Yakin hapus arsip email ini?" class="w-full px-4 py-2 bg-red-500 text-white rounded hover:bg-red-600 text-sm">
                        🗑️ Hapus Arsip Email (Admin)
                    </button>
                </div>
                @endif
            </div>
        </div>
        @endif
    </div>
</div>
