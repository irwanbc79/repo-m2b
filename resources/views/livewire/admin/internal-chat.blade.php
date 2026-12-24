{{--
    Tombol mengambang chat internal.

    z-index 9000 — sengaja DI BAWAH penampil dokumen (9999) supaya tombol ini
    tidak pernah menutupi modal yang sedang dibuka staf.

    Denyut polling melambat saat tertutup; Livewire sendiri sudah berhenti
    memanggil saat tab tidak aktif.
--}}
<div @if($aktif) wire:poll.{{ $terbuka ? '10s' : '60s' }}="denyut" @endif
     x-data="{
        bisu: localStorage.getItem('m2b_chat_bisu') === '1',

        /* ── Pratinjau gambar melayang ──────────────────────────────
           pratinjau menahan {url, nama}; mengembang memicu transisi.
           asalX/asalY = titik tumbuh animasi, diambil dari posisi
           gambar kecil yang diklik supaya balon terlihat mengembang
           DARI gambar itu, bukan muncul begitu saja di tengah.       */
        pratinjau: null,
        mengembang: false,
        asalX: 50,
        asalY: 50,

        bukaPratinjau(e, url, nama) {
            const r = e.currentTarget.getBoundingClientRect();
            this.asalX = ((r.left + r.width  / 2) / window.innerWidth)  * 100;
            this.asalY = ((r.top  + r.height / 2) / window.innerHeight) * 100;

            this.pratinjau  = { url, nama };
            this.mengembang = false;

            // Dua rangka: rangka pertama menempelkan keadaan awal (kecil),
            // rangka kedua memicu transisi. Tanpa jeda ini peramban
            // menggabung keduanya dan gambar langsung muncul besar.
            requestAnimationFrame(() => requestAnimationFrame(() => {
                this.mengembang = true;
            }));
        },

        tutupPratinjau() {
            this.mengembang = false;
            // Tunggu animasi mengempis selesai baru lepas dari DOM.
            setTimeout(() => { this.pratinjau = null; }, 220);
        },

        alihBisu() {
            this.bisu = !this.bisu;
            localStorage.setItem('m2b_chat_bisu', this.bisu ? '1' : '0');
            if (!this.bisu) this.bunyi();   // contoh suara saat dinyalakan
        },

        /*
           Nada dibangkitkan lewat WebAudio, bukan berkas .mp3: tidak ada
           binari yang masuk repo, tidak ada permintaan HTTP tambahan, dan
           build aset tidak perlu ikut di-deploy.

           Peramban MELARANG audio sebelum pengguna menyentuh halaman, jadi
           play() bisa gagal — semua dibungkus try/catch supaya kegagalan
           bunyi tidak pernah menjatuhkan panel chat.
        */
        bunyi() {
            if (this.bisu) return;
            try {
                const AC = window.AudioContext || window.webkitAudioContext;
                if (!AC) return;
                const ctx = new AC();
                if (ctx.state === 'suspended') ctx.resume();

                // Dua nada pendek naik — khas 'ping', bukan alarm.
                [[880, 0], [1180, 0.11]].forEach(([hz, tunda]) => {
                    const o = ctx.createOscillator();
                    const g = ctx.createGain();
                    o.type = 'sine';
                    o.frequency.value = hz;
                    o.connect(g); g.connect(ctx.destination);

                    const t = ctx.currentTime + tunda;
                    g.gain.setValueAtTime(0.0001, t);
                    g.gain.exponentialRampToValueAtTime(0.18, t + 0.012);
                    g.gain.exponentialRampToValueAtTime(0.0001, t + 0.14);
                    o.start(t); o.stop(t + 0.16);
                });

                setTimeout(() => { try { ctx.close(); } catch (e) {} }, 600);
            } catch (e) { /* bunyi gagal bukan alasan fitur chat ikut rusak */ }
        }
     }"
     @chat-masuk.window="bunyi()">
    @if($aktif)

    {{-- ══════════ PANEL ══════════ --}}
    @if($terbuka)
    {{-- Posisi ditulis inline, BUKAN lewat class Tailwind: build v4 di project
         ini tidak meng-generate bottom-24/right-6 (terverifikasi nol di
         public/build), sehingga panel akan melayang tanpa posisi. --}}
    <div class="m2b-internal-chat-panel bg-white rounded-xl shadow-2xl border border-gray-200 flex flex-col overflow-hidden"
         style="position: fixed; bottom: 6rem; right: 1.5rem; z-index: 9000;
                width: 22rem; max-width: calc(100vw - 3rem);
                height: 30rem; max-height: calc(100vh - 8rem);"
         x-data="{
             menyeret: false,
             dragCounter: 0,
             lepasFile(e) {
                 this.menyeret = false;
                 this.dragCounter = 0;
                 const files = e.dataTransfer?.files;
                 if (!files || files.length === 0) return;
                 const file = files[0];
                 $wire.upload('berkas', file);
             }
         }"
         @dragenter.prevent="dragCounter++; menyeret = true"
         @dragleave.prevent="dragCounter--; if(dragCounter <= 0) { menyeret = false; dragCounter = 0; }"
         @dragover.prevent
         @drop.prevent="lepasFile($event)">

        {{-- Drop zone overlay saat file diseret ke panel chat --}}
        <div x-show="menyeret" x-cloak
             style="position: absolute; inset: 0; z-index: 9050; background: rgba(30, 58, 138, 0.92); backdrop-filter: blur(2px);"
             class="flex flex-col items-center justify-center text-white p-6 text-center transition pointer-events-none">
            <div class="w-14 h-14 rounded-full bg-white/20 flex items-center justify-center mb-3">
                <svg class="w-7 h-7 text-white animate-bounce" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                </svg>
            </div>
            <p class="font-bold text-base">Lepaskan file di sini</p>
            <p class="text-xs text-blue-200 mt-1">Mendukung CSV Rekening Koran, Excel, Word, PPT, PDF, dan Gambar</p>
        </div>

        {{-- Kepala + pemilih penerima --}}
        <div class="px-4 py-3 border-b border-gray-200 bg-gray-900 rounded-t-xl">
            <div class="flex items-center justify-between">
                <span class="text-sm font-bold text-white">💬 Chat Internal</span>
                <div class="flex items-center gap-2">
                    {{-- Bunyi bisa dimatikan per-peramban (localStorage), tanpa
                         kolom DB: preferensi ini melekat ke perangkat, dan staf
                         yang sedang rapat harus bisa membisukannya seketika. --}}
                    <button type="button" @click="alihBisu()"
                            class="text-gray-400 hover:text-white leading-none"
                            style="font-size: 0.95rem;"
                            x-bind:title="bisu ? 'Bunyi mati — klik untuk menyalakan' : 'Bunyi hidup — klik untuk membisukan'">
                        <span x-show="!bisu">🔔</span>
                        <span x-show="bisu" x-cloak>🔕</span>
                    </button>
                    <button wire:click="toggle" class="text-gray-400 hover:text-white text-xl leading-none">&times;</button>
                </div>
            </div>

            <div class="mt-2 flex gap-1 overflow-x-auto pb-1">
                <button wire:click="pilihLawan"
                    class="px-2.5 py-1 rounded-full text-[11px] font-bold whitespace-nowrap transition
                    {{ $lawan === null ? 'bg-white text-gray-900' : 'bg-gray-700 text-gray-300 hover:bg-gray-600' }}">
                    Semua
                </button>

                @foreach($peserta as $p)
                <button wire:click="pilihLawan({{ $p['id'] }})"
                    class="px-2.5 py-1 rounded-full text-[11px] font-bold whitespace-nowrap transition flex items-center gap-1
                    {{ $lawan === $p['id'] ? 'bg-white text-gray-900' : 'bg-gray-700 text-gray-300 hover:bg-gray-600' }}">
                    {{ Str::limit($p['name'], 14) }}
                    @if($p['unread'] > 0)
                        <span class="min-w-4 h-4 px-1 bg-red-500 text-white text-[9px] font-black rounded-full flex items-center justify-center">
                            {{ $p['unread'] > 9 ? '9+' : $p['unread'] }}
                        </span>
                    @endif
                </button>
                @endforeach
            </div>
        </div>

        {{-- Daftar pesan --}}
        <div class="flex-1 overflow-y-auto px-3 py-3 space-y-2 bg-gray-50"
             id="m2b-chat-scroll"
             x-data="{
                 keBawah() {
                     this.$nextTick(() => {
                         if (this.$el) this.$el.scrollTop = this.$el.scrollHeight;
                         setTimeout(() => { if (this.$el) this.$el.scrollTop = this.$el.scrollHeight; }, 50);
                         setTimeout(() => { if (this.$el) this.$el.scrollTop = this.$el.scrollHeight; }, 180);
                     });
                 },
                 lompatKePesan(id) {
                     if (!id) return;
                     const el = document.getElementById('pesan-chat-' + id);
                     if (!el) return;
                     el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                     el.classList.add('chat-bubble-sorot');
                     setTimeout(() => {
                         el.classList.remove('chat-bubble-sorot');
                     }, 2200);
                 }
             }"
             x-init="keBawah()"
             @scroll-chat-bawah.window="keBawah()">
            @forelse($pesan as $m)
                @php($milikSaya = (int) $m->sender_id === (int) auth()->id())
                <div id="pesan-chat-{{ $m->id }}" class="flex {{ $milikSaya ? 'justify-end' : 'justify-start' }}">
                    <div class="max-w-[85%] rounded-lg px-3 py-2 {{ $milikSaya ? 'bg-blue-600 text-white' : 'bg-white border border-gray-200 text-gray-800' }}">
                        @unless($milikSaya)
                            <p class="text-[10px] font-bold text-gray-500 mb-0.5">{{ $m->sender_name }}</p>
                        @endunless

                        {{-- Kutipan pesan yang dibalas (Klik untuk menuju pesan asli) --}}
                        @if($m->reply_to_sender)
                            <div @if($m->reply_to_id) @click="lompatKePesan({{ $m->reply_to_id }})" title="Klik untuk menuju pesan yang dibalas" role="button" @endif
                                 class="mb-1.5 px-2.5 py-1 rounded select-none cursor-pointer transition hover:opacity-90 active:scale-[0.98] {{ $milikSaya ? 'bg-blue-800/80 hover:bg-blue-900 border-l-2 border-white/90 text-blue-100' : 'bg-gray-100 hover:bg-gray-200 border-l-2 border-blue-600 text-gray-700' }} text-[11px] leading-tight">
                                <div class="flex items-center justify-between gap-1 mb-0.5">
                                    <span class="font-bold {{ $milikSaya ? 'text-white' : 'text-blue-700' }} truncate">{{ $m->reply_to_sender }}</span>
                                    <span class="text-[9px] opacity-75 font-medium shrink-0 flex items-center gap-0.5"><span>↗</span> lihat</span>
                                </div>
                                <span class="truncate block opacity-90">{{ Str::limit($m->reply_to_body, 80) }}</span>
                            </div>
                        @endif

                        @if($m->punyaLampiran())
                            @if($m->lampiranGambar())
                                {{-- Gambar dibuka sebagai pratinjau melayang, BUKAN tab baru:
                                     staf kehilangan konteks percakapan kalau harus berpindah
                                     tab hanya untuk melihat satu tangkapan layar. PDF tetap ke
                                     tab baru — peramban sudah punya penampil PDF sendiri. --}}
                                <button type="button"
                                        @click="bukaPratinjau($event, @js(route('admin.chat.lampiran', $m->id)), @js($m->attachment_name))"
                                        class="block mb-1 rounded overflow-hidden"
                                        title="Klik untuk memperbesar">
                                    {{-- onload menggulir ulang: gambar selesai dimuat SETELAH
                                         livewire:updated, jadi tanpa ini tampilan berhenti di
                                         tengah dan pesan terbaru tidak terlihat. --}}
                                    <img src="{{ route('admin.chat.lampiran', $m->id) }}"
                                         alt="{{ $m->attachment_name }}"
                                         onload="this.closest('#m2b-chat-scroll')?.scrollTo(0, 1e6)"
                                         class="rounded max-h-40 w-auto" loading="lazy">
                                </button>
                            @else
                                <a href="{{ route('admin.chat.lampiran', $m->id) }}" target="_blank" rel="noopener"
                                   class="block mb-1 rounded-lg overflow-hidden hover:opacity-95 transition">
                                    <span class="flex items-center gap-2.5 px-3 py-2 rounded-lg {{ $milikSaya ? 'bg-blue-700/80 text-white' : 'bg-gray-100 text-gray-800' }}">
                                        <span class="shrink-0 text-base">{{ $m->ikonLampiran() }}</span>
                                        <div class="flex-1 min-w-0">
                                            <span class="text-xs font-bold block truncate">{{ Str::limit($m->attachment_name, 22) }}</span>
                                            <span class="text-[10px] opacity-75 font-mono">{{ $m->ekstensiLampiran() }} &bull; {{ $m->ukuranTerbaca() }}</span>
                                        </div>
                                        <svg class="w-4 h-4 opacity-70 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                    </span>
                                </a>
                            @endif
                        @endif

                        @if(filled($m->body))
                            <p class="text-sm whitespace-pre-wrap break-words">{{ $m->body }}</p>
                        @endif

                        <div class="flex items-center justify-between mt-1 gap-2">
                            <p class="text-[10px] {{ $milikSaya ? 'text-blue-200' : 'text-gray-400' }}">
                                {{ $m->created_at->format('d/m H:i') }}
                            </p>
                            <button type="button" wire:click="balas({{ $m->id }})"
                                    class="text-[10px] font-semibold opacity-70 hover:opacity-100 flex items-center gap-0.5 transition {{ $milikSaya ? 'text-blue-100 hover:text-white' : 'text-gray-500 hover:text-blue-600' }}"
                                    title="Balas pesan ini">
                                <span>↩</span> Balas
                            </button>
                        </div>
                    </div>
                </div>
            @empty
                <div class="h-full flex items-center justify-center text-center px-4">
                    <div>
                        <p class="text-sm text-gray-500 font-medium">
                            {{ $lawan === null ? 'Belum ada obrolan.' : 'Belum ada percakapan dengan orang ini.' }}
                        </p>
                        <p class="text-[11px] text-gray-400 mt-1">Pesan dihapus otomatis setelah 90 hari.</p>
                    </div>
                </div>
            @endforelse
        </div>

        {{-- Kotak ketik --}}
        {{-- Tempel gambar langsung (Ctrl/Cmd+V) — sering dipakai untuk
             tangkapan layar CEISA/WhatsApp, jauh lebih cepat daripada
             menyimpan file dulu lalu memilihnya lewat tombol klip.

             Memakai $wire.upload(), API resmi Livewire 3 untuk unggah
             terprogram, jadi jalurnya sama persis dengan tombol klip —
             termasuk pemeriksaan jenis & ukuran di sisi server. --}}
        <form wire:submit.prevent="kirim" class="p-3 border-t border-gray-200 bg-white rounded-b-xl"
              x-data="{
                  menempel: false,
                  emojiBuka: false,

                  sisipEmoji(em) {
                      $wire.isi = ($wire.isi || '') + em;
                      this.emojiBuka = false;
                      this.$refs.kotakIsi?.focus();
                  },

                  tempel(e) {
                      const item = [...(e.clipboardData?.items ?? [])]
                          .find(i => i.type.startsWith('image/'));

                      // Bukan gambar → biarkan tempel teks biasa berjalan normal.
                      if (!item) return;

                      e.preventDefault();
                      const blob = item.getAsFile();
                      if (!blob) return;

                      const ext = (blob.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                      const cap = new Date().toISOString().slice(0, 19).replace(/[-:T]/g, '');
                      const file = new File([blob], `tempelan-${cap}.${ext}`, { type: blob.type });

                      this.menempel = true;
                      $wire.upload('berkas', file,
                          () => { this.menempel = false; },
                          () => { this.menempel = false; }
                      );
                  }
              }"
              @fokus-input-chat.window="$nextTick(() => $refs.kotakIsi?.focus())"
              @paste="tempel($event)">
            @error('isi') <p class="text-[11px] text-red-600 mb-1">{{ $message }}</p> @enderror
            @error('berkas') <p class="text-[11px] text-red-600 mb-1">{{ $message }}</p> @enderror

            {{-- Banner Pesan yang sedang Dibalas (Quote Preview) --}}
            @if($membalasData)
            <div class="flex items-center justify-between mb-2 px-2.5 py-1.5 bg-blue-50 border-l-4 border-blue-600 rounded-r-lg">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1 text-[11px] font-bold text-blue-900">
                        <span>↩️ Membalas</span>
                        <span class="truncate">{{ $membalasData['sender_name'] }}</span>
                    </div>
                    <p class="text-[11px] text-gray-600 truncate">{{ $membalasData['body'] }}</p>
                </div>
                <button type="button" wire:click="batalBalas" class="text-blue-400 hover:text-red-600 text-base leading-none font-bold ml-2 p-1" title="Batal membalas">&times;</button>
            </div>
            @endif

            {{-- Pratinjau file terpilih, sebelum dikirim --}}
            @if($berkas)
            <div class="flex items-center gap-2 mb-2 px-2.5 py-1.5 bg-blue-50 border border-blue-200 rounded-lg">
                <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                <span class="text-[11px] font-semibold text-blue-900 truncate flex-1">{{ $berkas->getClientOriginalName() }}</span>
                <button type="button" wire:click="batalBerkas" class="text-blue-400 hover:text-red-600 text-sm leading-none font-bold">&times;</button>
            </div>
            @endif

            <div wire:loading wire:target="berkas" class="text-[11px] text-gray-500 mb-1">Mengunggah…</div>
            <div x-show="menempel" x-cloak class="text-[11px] text-blue-600 mb-1">Menempel gambar…</div>

            <div class="flex gap-2 items-center" style="position: relative;">
                {{-- Tombol klip: input file disembunyikan, labelnya yang diklik --}}
                <label class="shrink-0 w-9 h-9 flex items-center justify-center rounded-lg border border-gray-300 text-gray-500 hover:bg-gray-50 hover:text-blue-600 cursor-pointer transition"
                       title="Lampirkan Gambar, PDF, Office (Word, Excel, PPT), atau CSV (Maks 10 MB)">
                    <input type="file" wire:model="berkas" class="hidden"
                           accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.csv,.txt,.tsv,application/pdf,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/msword,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.ms-powerpoint,application/vnd.openxmlformats-officedocument.presentationml.presentation,text/csv,text/plain">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                </label>

                {{-- Emoji: palet ringan tanpa pustaka eksternal. Untuk tim 5 orang,
                     pilihan terkurasi jauh lebih hemat daripada memuat library
                     emoji penuh di setiap halaman admin. --}}
                <button type="button" @click="emojiBuka = !emojiBuka"
                        class="shrink-0 w-9 h-9 flex items-center justify-center rounded-lg border border-gray-300 text-gray-500 hover:bg-gray-50 text-lg leading-none"
                        title="Emoji">🙂</button>

                <div x-show="emojiBuka" x-cloak @click.away="emojiBuka = false" x-transition
                     class="bg-white border border-gray-200 rounded-xl shadow-2xl p-2"
                     style="position: absolute; bottom: 2.75rem; left: 0; width: 17rem; z-index: 9100;">
                    {{-- Kolom grid ditulis inline: grid-cols-8 tidak ter-generate di
                         build Tailwind v4 (terverifikasi nol di public/build), sehingga
                         emoji menumpuk jadi satu kolom. --}}
                    <div class="gap-0.5 overflow-y-auto"
                         style="display: grid; grid-template-columns: repeat(8, minmax(0, 1fr)); max-height: 11rem;">
                        @foreach ([
                            '👍','🙏','🤲','❤️','🔥','✅','❌','⚠️',
                            '🙂','😊','😁','😄','😅','😂','🤣','😉',
                            '😍','🥰','😘','🤗','🤔','🧐','😐','😴',
                            '😢','😭','😡','😱','😳','🤦','🤷','🫡',
                            '👌','✌️','🤝','👏','💪','🙌','☝️','👀',
                            '📄','📎','📌','📦','🚚','🚢','✈️','🏭',
                            '💰','🧾','📊','📈','📉','⏰','📅','🔔',
                            '☕','🍽️','🎉','🎊','⭐','💡','🚀','🫶',
                        ] as $em)
                            <button type="button" @click="sisipEmoji('{{ $em }}')"
                                    class="w-7 h-7 flex items-center justify-center rounded hover:bg-gray-100 text-lg leading-none">{{ $em }}</button>
                        @endforeach
                    </div>
                </div>

                <input type="text" wire:model="isi" maxlength="2000" x-ref="kotakIsi"
                    placeholder="{{ $lawan === null ? 'Pesan ke semua…' : 'Pesan japri…' }}"
                    class="flex-1 min-w-0 border-gray-300 rounded-lg text-sm py-2">

                <button type="submit" wire:loading.attr="disabled" wire:target="berkas"
                    class="shrink-0 px-3 py-2 bg-blue-600 text-white rounded-lg text-sm font-bold hover:bg-blue-700 disabled:opacity-50">
                    Kirim
                </button>
            </div>
        </form>
    </div>
    @endif

    {{-- ══════════ PRATINJAU GAMBAR MELAYANG ══════════
         Diletakkan DI LUAR panel: kalau di dalam, ia ikut terpotong batas
         panel yang beroverflow dan tidak akan pernah terlihat penuh.

         z-index 9500 — di atas panel chat (9000) tapi tetap DI BAWAH
         penampil dokumen global (9999), mengikuti tata urutan yang sudah
         berlaku di portal ini.

         Semua posisi & animasi ditulis inline: build Tailwind v4 di project
         ini tidak meng-generate kelas posisi/z baru (jebakan yang sudah
         berulang: bottom-6, bg-opacity-50, grid-cols-8). --}}
    <template x-if="pratinjau">
        <div class="flex items-center justify-center"
             @click.self="tutupPratinjau()"
             @keydown.escape.window="tutupPratinjau()"
             style="position: fixed; inset: 0; z-index: 9500; padding: 2.5rem;
                    background: rgba(15, 23, 42, 0.82);"
             :style="{ opacity: mengembang ? 1 : 0, transition: 'opacity .2s ease' }">

            {{-- Tombol tutup --}}
            <button type="button" @click="tutupPratinjau()"
                    title="Tutup (Esc)"
                    style="position: absolute; top: 1rem; right: 1.25rem; z-index: 2;
                           width: 2.25rem; height: 2.25rem; border-radius: 9999px;
                           background: rgba(255,255,255,.14); color: #fff;
                           font-size: 1.5rem; line-height: 1;">&times;</button>

            {{-- Nama berkas + jalan keluar ke tab baru, untuk yang perlu
                 mengunduh atau memperbesar lebih jauh. --}}
            <div style="position: absolute; bottom: 1.1rem; left: 50%; transform: translateX(-50%);
                        display: flex; align-items: center; gap: .75rem; max-width: 90vw;
                        background: rgba(255,255,255,.12); color: #fff;
                        padding: .45rem .9rem; border-radius: 9999px; font-size: .75rem;"
                 :style="{ opacity: mengembang ? 1 : 0, transition: 'opacity .25s ease .1s' }">
                <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;"
                      x-text="pratinjau?.nama"></span>
                <a :href="pratinjau?.url" target="_blank" rel="noopener" @click.stop
                   style="font-weight: 700; text-decoration: underline; white-space: nowrap;">Tab baru</a>
            </div>

            {{-- Balon: mengembang dari titik gambar kecil yang diklik, sambil
                 naik sedikit. cubic-bezier melewati 1 supaya ada pantulan
                 kecil di ujung — itu yang membuatnya terasa "melayang",
                 bukan sekadar membesar. --}}
            <img :src="pratinjau?.url" :alt="pratinjau?.nama" @click.stop
                 style="max-width: 100%; max-height: 100%; border-radius: .85rem;
                        box-shadow: 0 30px 70px rgba(0,0,0,.55); will-change: transform;"
                 :style="{
                    transformOrigin: asalX + '% ' + asalY + '%',
                    transform: mengembang ? 'scale(1) translateY(0)' : 'scale(.18) translateY(34px)',
                    opacity: mengembang ? 1 : 0,
                    transition: 'transform .44s cubic-bezier(.34, 1.4, .5, 1), opacity .22s ease'
                 }">
        </div>
    </template>

    {{-- ══════════ TOMBOL MENGAMBANG ══════════ --}}
    <button wire:click="toggle"
        class="m2b-internal-chat-fab w-14 h-14 rounded-full bg-blue-600 hover:bg-blue-700 text-white shadow-2xl flex items-center justify-center transition"
        style="position: fixed; bottom: 1.5rem; right: 1.5rem; z-index: 9000;"
        title="Chat Internal">
        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.86 9.86 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
        </svg>

        @if($total > 0 && ! $terbuka)
            {{-- Posisi lencana juga inline, alasan sama dengan tombolnya. --}}
            <span class="min-w-6 h-6 px-1.5 bg-red-500 text-white text-[11px] font-black rounded-full flex items-center justify-center border-2 border-white animate-pulse"
                  style="position: absolute; top: -0.25rem; right: -0.25rem;">
                {{ $total > 9 ? '9+' : $total }}
            </span>
        @endif
    </button>

    {{-- Gulir otomatis ke pesan terbaru setiap panel dibuka atau pesan diperbarui --}}
    <script>
        function gulirM2bChatBawah() {
            const el = document.getElementById('m2b-chat-scroll');
            if (el) {
                el.scrollTop = el.scrollHeight;
            }
        }
        document.addEventListener('livewire:initialized', () => {
            Livewire.on('scroll-chat-bawah', () => {
                gulirM2bChatBawah();
                setTimeout(gulirM2bChatBawah, 50);
                setTimeout(gulirM2bChatBawah, 180);
            });
        });
    </script>
    <style>
        @keyframes sorotPesanAnim {
            0% { transform: scale(1); filter: brightness(1); }
            20% { transform: scale(1.04); filter: brightness(1.25); box-shadow: 0 0 0 3px #3b82f6; }
            40% { transform: scale(1.02); filter: brightness(1.3); box-shadow: 0 0 0 5px #f59e0b; }
            70% { transform: scale(1.04); filter: brightness(1.25); box-shadow: 0 0 0 3px #3b82f6; }
            100% { transform: scale(1); filter: brightness(1); box-shadow: none; }
        }
        .chat-bubble-sorot > div {
            animation: sorotPesanAnim 1s ease-in-out 2 !important;
            position: relative;
            z-index: 20;
        }
        @media (max-width: 1023px) {
            .m2b-internal-chat-fab {
                bottom: calc(5.25rem + env(safe-area-inset-bottom, 0px)) !important;
                right: 0.85rem !important;
                width: 2.85rem !important;
                height: 2.85rem !important;
            }
            .m2b-internal-chat-fab svg {
                width: 1.25rem !important;
                height: 1.25rem !important;
            }
            .m2b-internal-chat-panel {
                bottom: calc(8.6rem + env(safe-area-inset-bottom, 0px)) !important;
                right: 0.75rem !important;
                max-width: calc(100vw - 1.5rem) !important;
                max-height: calc(100dvh - 11rem) !important;
            }
        }
    </style>

    @endif
</div>
