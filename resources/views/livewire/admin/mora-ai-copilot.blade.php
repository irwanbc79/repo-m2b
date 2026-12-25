<div>
    @if($enabled)
    <style>
        .mora-ai-fab {
            position: fixed;
            bottom: 5.5rem;
            right: 1.5rem;
            z-index: 8990;
        }
        @media (max-width: 1023px) {
            .mora-ai-fab {
                bottom: calc(8.6rem + env(safe-area-inset-bottom, 0px)) !important;
                right: 0.85rem !important;
                width: 2.85rem !important;
                height: 2.85rem !important;
            }
            .mora-ai-window {
                inset: 0 !important;
                width: 100vw !important;
                max-width: 100vw !important;
                height: 100dvh !important;
                max-height: 100dvh !important;
                border-radius: 0 !important;
                transform: none !important;
            }
            .mora-ai-history-sidebar {
                display: none !important;
            }
        }
    </style>

    {{-- Floating Trigger Button (tepat di atas bubble Chat Internal) --}}
    <button type="button"
            wire:click="toggleOpen"
            title="MORA AI Expert System — Asisten Logistik & Kepabeanan M2B"
            class="mora-ai-fab w-14 h-14 rounded-full text-white shadow-2xl flex items-center justify-center transition hover:scale-105 cursor-pointer"
            style="background: linear-gradient(135deg, #4f46e5 0%, #0f2c59 100%); border: 2px solid rgba(255,255,255,0.25);">
        <span class="text-xl leading-none">✨</span>
    </button>

    {{-- Backdrop saat Mode 3/4 Layar --}}
    @if($isOpen)
        @if($isExpanded)
        <div wire:click="toggleOpen"
             style="position: fixed; inset: 0; z-index: 9100; background: rgba(15, 23, 42, 0.55); backdrop-filter: blur(3px);"></div>
        @endif

        {{-- Portable Window: Mode Ringkas vs Mode Lebar 3/4 Layar --}}
        <div class="mora-ai-window bg-white shadow-2xl border border-slate-200 flex flex-col overflow-hidden"
             style="{{ $isExpanded
                ? 'position: fixed; top: 6vh; left: 50%; transform: translateX(-50%); width: 78vw; max-width: 1120px; height: 86vh; border-radius: 1.25rem; z-index: 9200;'
                : 'position: fixed; bottom: 5.5rem; right: 5.5rem; width: 27rem; max-width: calc(100vw - 2rem); height: 36rem; max-height: calc(100vh - 7rem); border-radius: 1rem; z-index: 9200;' }}">

            {{-- Header --}}
            <div class="px-4 py-3 text-white flex items-center justify-between gap-2 shrink-0"
                 style="background: linear-gradient(135deg, #0f2c59 0%, #312e81 100%);">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-8 h-8 rounded-xl bg-white/15 flex items-center justify-center text-base shrink-0">✨</span>
                    <div class="min-w-0">
                        <div class="text-xs sm:text-sm font-black tracking-tight truncate">MORA AI — Expert System M2B</div>
                        <div class="text-[10px] text-indigo-200 truncate">Asisten PPJK, Kepabeanan, Dokumen &amp; Strategi Logistik</div>
                    </div>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <select wire:model.live="model"
                            class="hidden sm:block text-[11px] font-bold bg-white/15 text-white border border-white/20 rounded-lg px-2 py-1 focus:outline-none">
                        @foreach($models as $mKey => $mLabel)
                            <option value="{{ $mKey }}" class="text-slate-900">{{ $mLabel }}</option>
                        @endforeach
                    </select>

                    @if($this->canEditSkill())
                    <button type="button" wire:click="openSkillEditor" title="Pengaturan Skill & Prompt MORA AI"
                            class="px-2 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold transition">
                        ⚙️
                    </button>
                    @endif

                    <button type="button" wire:click="toggleExpand"
                            title="{{ $isExpanded ? 'Kecilkan jendela (Mode Ringkas)' : 'Besarkan 3/4 Layar' }}"
                            class="hidden lg:inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-[11px] font-bold transition">
                        {{ $isExpanded ? '🗕 Ringkas' : '⤢ 3/4 Layar' }}
                    </button>

                    <button type="button" wire:click="toggleOpen" title="Tutup"
                            class="w-7 h-7 rounded-lg bg-white/10 hover:bg-rose-500 text-white font-bold flex items-center justify-center transition">
                        &times;
                    </button>
                </div>
            </div>

            {{-- Body: Optional Left History Sidebar (on Expanded Desktop) + Main Workspace --}}
            <div class="flex-1 flex overflow-hidden min-h-0">
                @if($isExpanded)
                <div class="mora-ai-history-sidebar w-64 bg-slate-50 border-r border-slate-200 flex flex-col shrink-0 overflow-hidden">
                    <div class="p-3 border-b border-slate-200">
                        <button type="button" wire:click="newConversation"
                                class="w-full py-2 px-3 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition flex items-center justify-center gap-1.5">
                            <span>＋</span><span>Diskusi Baru</span>
                        </button>
                    </div>
                    <div class="flex-1 overflow-y-auto p-2 space-y-1">
                        @forelse($conversations as $conv)
                            <div class="group flex items-center gap-1 rounded-xl px-2.5 py-2 text-xs cursor-pointer transition {{ $activeConversationId === $conv->id ? 'bg-indigo-100 text-indigo-950 font-bold' : 'text-slate-700 hover:bg-slate-200/70' }}">
                                <button type="button" wire:click="selectConversation({{ $conv->id }})" class="flex-1 text-left truncate">
                                    {{ $conv->title }}
                                </button>
                                <button type="button" wire:click="deleteConversation({{ $conv->id }})"
                                        wire:confirm="Hapus riwayat diskusi ini?"
                                        class="opacity-0 group-hover:opacity-100 text-slate-400 hover:text-rose-600 px-1 text-xs transition"
                                        title="Hapus">×</button>
                            </div>
                        @empty
                            <p class="text-[11px] text-slate-400 text-center py-6 px-3">Belum ada riwayat diskusi AI Anda.</p>
                        @endforelse
                    </div>
                    <div class="p-3 border-t border-slate-200 text-[10px] text-slate-500 flex items-center justify-between">
                        <span>Riwayat pribadi Anda</span>
                        @if($remainingQuota < 999)
                            <span class="font-bold">Sisa: {{ $remainingQuota }}/hari</span>
                        @else
                            <span class="font-bold text-indigo-700">Unlimited</span>
                        @endif
                    </div>
                </div>
                @endif

                {{-- Main Chat / Skill Editor Panel --}}
                <div class="flex-1 flex flex-col min-w-0 bg-white overflow-hidden">
                    @if($showSettings && $this->canEditSkill())
                        {{-- Admin Skill Prompt Editor --}}
                        <form wire:submit.prevent="saveSkillSettings" class="flex-1 flex flex-col p-5 space-y-3 overflow-y-auto text-xs">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h3 class="font-black text-sm text-slate-900">⚙️ Pengaturan Otak &amp; Skill MORA AI</h3>
                                    <p class="text-[11px] text-slate-500">Perubahan langsung berlaku untuk seluruh staf M2B.</p>
                                </div>
                                <button type="button" wire:click="$set('showSettings', false)" class="text-xs font-bold text-slate-500 hover:text-slate-800">← Kembali ke Chat</button>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="font-bold text-slate-600 block mb-1">Model Default</label>
                                    <select wire:model="editDefaultModel" class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 font-semibold">
                                        @foreach($models as $mKey => $mLabel)
                                            <option value="{{ $mKey }}">{{ $mLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="font-bold text-slate-600 block mb-1">Batas Pesan Harian / Staf</label>
                                    <input type="number" wire:model="editDailyLimit" min="5" max="500" class="w-full border border-slate-200 rounded-xl px-3 py-2 bg-slate-50 font-bold">
                                </div>
                            </div>

                            <div class="flex-1 flex flex-col">
                                <label class="font-bold text-slate-600 block mb-1">System Prompt / Skill (`m2b-ai-expert-system`)</label>
                                <textarea wire:model="editSystemPrompt" rows="14" class="flex-1 w-full border border-slate-200 rounded-xl p-3 font-mono text-[11px] bg-slate-50 focus:bg-white"></textarea>
                            </div>

                            <div class="flex justify-end gap-2">
                                <button type="button" wire:click="$set('showSettings', false)" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Batal</button>
                                <button type="submit" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-bold">Simpan Skill</button>
                            </div>
                        </form>
                    @else
                        {{-- Mode Kerja Pills --}}
                        <div class="px-4 py-2 bg-slate-50 border-b border-slate-200 flex items-center gap-1.5 overflow-x-auto shrink-0">
                            @if(!$isExpanded)
                                <button type="button" wire:click="newConversation"
                                        class="px-2.5 py-1 rounded-lg bg-slate-900 text-white text-[11px] font-bold shrink-0">＋ Baru</button>
                            @endif
                            @foreach($modes as $modeKey => $modeInfo)
                                <button type="button" wire:click="setMode('{{ $modeKey }}')"
                                        title="{{ $modeInfo['hint'] }}"
                                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold whitespace-nowrap transition {{ $mode === $modeKey ? 'bg-indigo-600 text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100' }}">
                                    {{ $modeInfo['icon'] }} {{ $modeInfo['label'] }}
                                </button>
                            @endforeach
                        </div>

                        {{-- Messages Area --}}
                        <div id="mora-ai-scroll" class="flex-1 overflow-y-auto p-4 sm:p-5 space-y-4 bg-slate-50/50">
                            @if(session()->has('mora_ai_notice'))
                                <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">
                                    ✓ {{ session('mora_ai_notice') }}
                                </div>
                            @endif

                            @if($messages->isEmpty())
                                <div class="max-w-2xl mx-auto py-6 text-center space-y-4">
                                    <div class="w-14 h-14 mx-auto rounded-2xl bg-indigo-100 text-indigo-700 flex items-center justify-center text-2xl">✨</div>
                                    <div>
                                        <h4 class="text-base font-black text-slate-900">Halo {{ auth()->user()->name }}, ada kendala shipment atau dokumen?</h4>
                                        <p class="text-xs text-slate-500 mt-1">
                                            MORA AI sudah dibekali penuh dengan <b>M2B AI Expert System</b> (PPJK, BTKI/HS Code, Lartas, PDRI, Reekspor, &amp; komunikasi pelanggan). Sebutkan nomor AWB/B/L jika ingin AI membaca konteks shipment otomatis.
                                        </p>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-left pt-2">
                                        <button type="button" wire:click="useQuickPrompt('Buatkan draf balasan WhatsApp yang sopan dan profesional untuk customer terkait kendala jalur merah / pemeriksaan fisik di Belawan, jelaskan estimasi proses dan biaya at cost.', 'operational')"
                                                class="p-3 rounded-xl bg-white border border-slate-200 hover:border-indigo-400 hover:shadow-xs transition text-xs">
                                            <div class="font-bold text-slate-900">✉️ Draf Balasan Customer (WA/Email)</div>
                                            <div class="text-[11px] text-slate-500 mt-0.5">Bahasa profesional untuk kendala delay / jalur merah</div>
                                        </button>
                                        <button type="button" wire:click="useQuickPrompt('Bantu analisa kandidat HS Code BTKI, potensi Lartas INSW, dan daftar dokumen wajib impor untuk komoditas berikut: ', 'expert')"
                                                class="p-3 rounded-xl bg-white border border-slate-200 hover:border-indigo-400 hover:shadow-xs transition text-xs">
                                            <div class="font-bold text-slate-900">🔍 Cek HS Code, Lartas &amp; Dokumen</div>
                                            <div class="text-[11px] text-slate-500 mt-0.5">Kandidat pos tarif, karantina, izin &amp; Form D/E</div>
                                        </button>
                                        <button type="button" wire:click="useQuickPrompt('Tolong cross-check dokumen impor berikut (Invoice, Packing List, B/L) dan tandai potensi mismatch atau risiko demurrage: ', 'audit')"
                                                class="p-3 rounded-xl bg-white border border-slate-200 hover:border-indigo-400 hover:shadow-xs transition text-xs">
                                            <div class="font-bold text-slate-900">📋 Cross-Check Dokumen &amp; Audit</div>
                                            <div class="text-[11px] text-slate-500 mt-0.5">Deteksi selisih berat, nilai, consignee &amp; biaya</div>
                                        </button>
                                        <button type="button" wire:click="useQuickPrompt('Bantu hitung estimasi Nilai Pabean (CIF), Bea Masuk, dan PDRI (PPN Impor & PPh 22) beserta rincian formulanya untuk data berikut: ', 'expert')"
                                                class="p-3 rounded-xl bg-white border border-slate-200 hover:border-indigo-400 hover:shadow-xs transition text-xs">
                                            <div class="font-bold text-slate-900">🧮 Simulasi Kalkulasi Impor &amp; PDRI</div>
                                            <div class="text-[11px] text-slate-500 mt-0.5">Rincian CIF, BM, Nilai Impor, PPN &amp; PPh 22</div>
                                        </button>
                                    </div>
                                </div>
                            @else
                                @foreach($messages as $msg)
                                    <div class="flex {{ $msg->role === 'user' ? 'justify-end' : 'justify-start' }}">
                                        <div class="max-w-[88%] rounded-2xl px-4 py-3 text-xs sm:text-[13px] leading-relaxed shadow-xs {{ $msg->role === 'user' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-800' }}">
                                            <div class="whitespace-pre-wrap break-words">{{ $msg->content }}</div>
                                            @if($msg->role === 'assistant')
                                                <div class="mt-2 pt-2 border-t border-slate-100 flex items-center justify-between gap-3 text-[10px] text-slate-400">
                                                    <span>✨ {{ $msg->model ?: $model }} · {{ $msg->created_at?->format('H:i') }}</span>
                                                    <button type="button"
                                                            x-data="{ copied: false }"
                                                            @click="navigator.clipboard.writeText(@js($msg->content)); copied = true; setTimeout(() => copied = false, 1500)"
                                                            class="font-bold text-indigo-600 hover:text-indigo-800">
                                                        <span x-show="!copied">📋 Salin</span>
                                                        <span x-show="copied">✓ Tersalin</span>
                                                    </button>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            @endif

                            {{-- Loading Indicator --}}
                            <div wire:loading wire:target="send" class="flex justify-start">
                                <div class="bg-white border border-indigo-200 rounded-2xl px-4 py-3 text-xs text-indigo-700 font-semibold shadow-xs flex items-center gap-2">
                                    <span class="animate-spin">⏳</span> MORA AI sedang menganalisa...
                                </div>
                            </div>

                            @if($errorMessage)
                                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
                                    ⚠️ {{ $errorMessage }}
                                </div>
                            @endif
                        </div>

                        {{-- Input Composer --}}
                        <form wire:submit.prevent="send" class="p-3 sm:p-4 bg-white border-t border-slate-200 shrink-0">
                            <div class="flex items-end gap-2">
                                <textarea wire:model="prompt"
                                          rows="2"
                                          placeholder="Tanyakan seputar shipment, dokumen PIB/PEB, HS Code, draf balasan customer..."
                                          @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $wire.send(); }"
                                          class="flex-1 text-xs sm:text-sm border border-slate-300 rounded-xl px-3.5 py-2.5 bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300 resize-none"></textarea>
                                <button type="submit" wire:loading.attr="disabled"
                                        class="px-4 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black transition shadow-sm shrink-0">
                                    Kirim ↗
                                </button>
                            </div>
                            <div class="text-[10px] text-slate-400 mt-1.5 flex items-center justify-between">
                                <span>Enter kirim · Shift+Enter baris baru</span>
                                <span>Verifikasi tarif/aturan final tetap ke INTR / DJBC</span>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endif

    <script>
        document.addEventListener('livewire:initialized', () => {
            Livewire.on('mora-ai-scroll', () => {
                setTimeout(() => {
                    const el = document.getElementById('mora-ai-scroll');
                    if (el) el.scrollTop = el.scrollHeight;
                }, 60);
            });
        });
    </script>
    @endif
</div>
