<div>
    @if($enabled)
    <style>
        .mora-ai-fab {
            position: fixed;
            bottom: 5.5rem;
            right: 1.5rem;
            z-index: 8990;
        }
        .mora-ai-expand-btn { display: none; }
        @media (min-width: 1024px) {
            .mora-ai-expand-btn { display: inline-flex; }
        }
        /* Crisp ChatGPT-style Markdown Rendering */
        .mora-md p { margin: 0.4rem 0; }
        .mora-md p:first-child { margin-top: 0; }
        .mora-md p:last-child { margin-bottom: 0; }
        .mora-md strong { font-weight: 800; color: #0f172a; }
        .mora-md ul, .mora-md ol { margin: 0.45rem 0; padding-left: 1.25rem; }
        .mora-md ul { list-style-type: disc; }
        .mora-md ol { list-style-type: decimal; }
        .mora-md li { margin: 0.2rem 0; }
        .mora-md h1, .mora-md h2, .mora-md h3, .mora-md h4 { font-weight: 900; color: #0f2c59; margin: 0.75rem 0 0.35rem; }
        .mora-md h3 { font-size: 0.9rem; }
        .mora-md code { background: #f1f5f9; padding: 0.1rem 0.35rem; border-radius: 0.3rem; font-size: 0.85em; }
        .mora-md blockquote { border-left: 3px solid #6366f1; padding-left: 0.75rem; color: #475569; margin: 0.5rem 0; background: #f8fafc; padding-top: 0.35rem; padding-bottom: 0.35rem; border-radius: 0 0.5rem 0.5rem 0; }
        .mora-md table { width: 100%; border-collapse: collapse; margin: 0.5rem 0; font-size: 0.85em; }
        .mora-md th, .mora-md td { border: 1px solid #e2e8f0; padding: 0.35rem 0.5rem; text-align: left; }
        .mora-md th { background: #f8fafc; font-weight: 800; }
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
                    @if($this->canSelectModel())
                    <select wire:model.live="model"
                            class="hidden sm:block text-[11px] font-bold bg-white/15 text-white border border-white/20 rounded-lg px-2 py-1 focus:outline-none">
                        @foreach($models as $mKey => $mLabel)
                            <option value="{{ $mKey }}" class="text-slate-900">{{ $mLabel }}</option>
                        @endforeach
                    </select>
                    @else
                    <span class="hidden sm:inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-white/10 text-[10px] font-bold text-indigo-100">
                        ⚡ MORA Flash
                    </span>
                    @endif

                    @if($this->canEditSkill())
                    <button type="button" wire:click="openSkillEditor" title="Pengaturan Skill & Prompt MORA AI"
                            class="px-2 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold transition">
                        ⚙️
                    </button>
                    @endif

                    <button type="button" wire:click="toggleExpand"
                            title="{{ $isExpanded ? 'Kecilkan jendela (Mode Ringkas)' : 'Besarkan 3/4 Layar' }}"
                            class="mora-ai-expand-btn items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-[11px] font-bold transition">
                        {{ $isExpanded ? '↙ Ringkas' : '↗ 3/4 Layar' }}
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
                        {{-- Mode Kerja Pills + Active Mode Description & Contextual Quick Chips --}}
                        @php
                            $activeModeInfo = $modes[$mode] ?? $modes['expert'];
                            $modeChips = match($mode) {
                                'operational' => [
                                    ['📦 Cek shipment aktif & ETA terdekat', 'Tampilkan ringkasan seluruh shipment yang sedang aktif dan tandai mana yang paling dekat/lewat ETA beserta prioritas tindak lanjutnya.', true],
                                    ['✉️ Draf WA kendala jalur merah', 'Buatkan draf balasan WhatsApp yang sopan dan profesional untuk customer terkait kendala jalur merah di pelabuhan Belawan.', false],
                                ],
                                'audit' => [
                                    ['🧾 Cek daftar invoice belum lunas', 'Tampilkan daftar invoice yang belum lunas di portal M2B, urutkan yang paling mendesak jatuh tempo, dan buatkan prioritas penagihan.', true],
                                    ['🔍 Cross-check dokumen impor', 'Bantu cross-check dokumen impor berikut (CI, PL, B/L) dan tandai potensi mismatch: ', false],
                                ],
                                'director' => [
                                    ['👔 Ringkasan eksekutif M2B hari ini', 'Berikan ringkasan eksekutif kondisi operasional Portal M2B hari ini (shipment aktif, piutang belum lunas, leads WA) dan 3 rekomendasi prioritas untuk Direktur.', true],
                                    ['📊 Evaluasi margin & risiko', 'Bantu evaluasi margin dan risiko bisnis dari skenario berikut: ', false],
                                ],
                                'legal' => [
                                    ['⚖️ Analisa risiko kepabeanan & kontrak', 'Bantu analisa aspek legal, kepatuhan Bea Cukai, dan mitigasi risiko untuk kasus berikut: ', false],
                                ],
                                'growth' => [
                                    ['📈 Ide follow-up leads & penjualan', 'Buatkan strategi follow-up WhatsApp yang efektif untuk prospek importir/eksportir baru agar cepat closing bersama M2B.', true],
                                ],
                                'innovation' => [
                                    ['💡 Usulan SOP & otomasi portal', 'Berikan ide perbaikan SOP dan otomasi kerja operasional M2B yang paling berdampak cepat untuk tim 5 orang.', true],
                                ],
                                'devil' => [
                                    ['🛡️ Uji kelemahan proposal / penawaran', 'Uji kelemahan, celah risiko biaya tersembunyi, dan skenario terburuk dari rencana/quotation berikut: ', false],
                                ],
                                default => [
                                    ['📊 Ringkasan live Portal M2B', 'Berikan ringkasan cepat kondisi live Portal M2B hari ini (total shipment aktif, invoice belum lunas, dan leads WA belum dibaca).', true],
                                    ['🔍 Cek HS Code & Lartas', 'Bantu analisa kandidat HS Code BTKI, potensi Lartas INSW, dan dokumen wajib untuk komoditas: ', false],
                                ],
                            };
                        @endphp
                        <div class="px-4 py-2 bg-slate-50 border-b border-slate-200 space-y-1.5 shrink-0">
                            <div class="flex items-center gap-1.5 overflow-x-auto">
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
                            <div class="flex flex-wrap items-center justify-between gap-1.5 text-[11px]">
                                <span class="text-slate-500">
                                    <b class="text-indigo-700">{{ $activeModeInfo['icon'] }} {{ $activeModeInfo['label'] }}:</b> {{ $activeModeInfo['hint'] }}
                                </span>
                                <div class="flex flex-wrap items-center gap-1">
                                    @foreach($modeChips as $chip)
                                        <button type="button"
                                                wire:click="useQuickPrompt(@js($chip[1]), '{{ $mode }}', {{ $chip[2] ? 'true' : 'false' }})"
                                                class="px-2 py-0.5 rounded-full bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 text-[10px] font-bold transition">
                                            {{ $chip[0] }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>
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
                                            @if($msg->role === 'assistant')
                                                <div class="mora-md break-words">{!! \Illuminate\Support\Str::markdown($msg->content, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                                            @else
                                                <div class="whitespace-pre-wrap break-words">{{ $msg->content }}</div>
                                            @endif
                                            @if($msg->role === 'assistant')
                                                <div class="mt-2.5 pt-2 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2 text-[10px] text-slate-400">
                                                    <span>✨ {{ $msg->model ?: $model }} · {{ $msg->created_at?->format('H:i') }}</span>
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <button type="button"
                                                                x-data="{ copied: false }"
                                                                @click="navigator.clipboard.writeText(@js($msg->content)); copied = true; setTimeout(() => copied = false, 1500)"
                                                                class="px-2 py-0.5 rounded-md bg-slate-100 hover:bg-slate-200 font-bold text-slate-700 transition">
                                                            <span x-show="!copied">📋 Salin</span>
                                                            <span x-show="copied">✓ Tersalin</span>
                                                        </button>
                                                        <a href="{{ route('admin.mora-ai.export.pdf', $msg->id) }}" target="_blank"
                                                           class="px-2 py-0.5 rounded-md bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold transition"
                                                           title="Download sebagai PDF ber-kop resmi M2B">
                                                            📄 PDF
                                                        </a>
                                                        <a href="{{ route('admin.mora-ai.export.word', $msg->id) }}" target="_blank"
                                                           class="px-2 py-0.5 rounded-md bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 font-bold transition"
                                                           title="Download sebagai dokumen Word siap edit">
                                                            📝 Word
                                                        </a>
                                                        <a href="{{ route('admin.mora-ai.export.excel', $msg->id) }}" target="_blank"
                                                           class="px-2 py-0.5 rounded-md bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold transition"
                                                           title="Export tabel/poin ke Microsoft Excel (.xlsx)">
                                                            📊 Excel
                                                        </a>
                                                    </div>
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

                        {{-- Input Composer (Enter kirim + Paste Gambar Cmd+V/Ctrl+V + Tombol Lampiran) --}}
                        <form wire:submit.prevent="send"
                              x-data="{
                                  handlePaste(e) {
                                      const items = e.clipboardData?.items || [];
                                      for (const item of items) {
                                          if (item.type && item.type.startsWith('image/')) {
                                              e.preventDefault();
                                              const file = item.getAsFile();
                                              if (!file) return;
                                              const reader = new FileReader();
                                              reader.onload = (ev) => {
                                                  $wire.set('pastedImageData', ev.target.result);
                                                  $wire.set('pastedImageName', file.name || 'Screenshot_Paste.png');
                                              };
                                              reader.readAsDataURL(file);
                                              return;
                                          }
                                      }
                                  }
                              }"
                              class="p-3 sm:p-4 bg-white border-t border-slate-200 shrink-0">

                            {{-- Preview Lampiran / Gambar Paste --}}
                            @if($attachment || $pastedImageData)
                            <div class="mb-2 px-3 py-2 rounded-xl bg-indigo-50 border border-indigo-200 flex items-center justify-between gap-2 text-xs">
                                <div class="flex items-center gap-2 min-w-0">
                                    @if($pastedImageData)
                                        <img src="{{ $pastedImageData }}" alt="Preview" class="w-9 h-9 rounded-lg object-cover border border-indigo-200 shrink-0">
                                        <span class="font-bold text-indigo-900 truncate">🖼️ {{ $pastedImageName ?: 'Screenshot_Paste.png' }}</span>
                                    @elseif($attachment)
                                        <span class="text-base">📎</span>
                                        <span class="font-bold text-indigo-900 truncate">{{ $attachment->getClientOriginalName() }}</span>
                                    @endif
                                </div>
                                <button type="button" wire:click="clearAttachment" class="text-rose-600 hover:text-rose-800 font-black px-1.5">✕</button>
                            </div>
                            @endif

                            @error('attachment')
                                <p class="text-[11px] text-rose-600 font-semibold mb-1.5">⚠️ {{ $message }}</p>
                            @enderror

                            <div class="flex items-end gap-2">
                                <label title="Lampirkan Gambar, PDF, Excel, Word, atau CSV (maks 10MB)"
                                       class="w-10 h-10 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 flex items-center justify-center cursor-pointer transition shrink-0 text-base">
                                    📎
                                    <input type="file" wire:model="attachment" accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt" class="hidden">
                                </label>

                                <textarea wire:model="prompt"
                                          rows="2"
                                          placeholder="Tanyakan apa saja... (Enter kirim · Shift+Enter baris baru · Cmd+V/Ctrl+V tempel gambar)"
                                          @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $wire.send(); }"
                                          @paste="handlePaste($event)"
                                          class="flex-1 text-xs sm:text-sm border border-slate-300 rounded-xl px-3.5 py-2.5 bg-slate-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-300 resize-none"></textarea>

                                <button type="submit" wire:loading.attr="disabled"
                                        class="px-4 py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black transition shadow-sm shrink-0">
                                    <span wire:loading.remove wire:target="send,attachment">Kirim ↗</span>
                                    <span wire:loading wire:target="send,attachment">...</span>
                                </button>
                            </div>
                            <div class="text-[10px] text-slate-400 mt-1.5 flex items-center justify-between">
                                <span>Enter kirim · Shift+Enter baris baru · 📎 / Paste gambar didukung</span>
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
