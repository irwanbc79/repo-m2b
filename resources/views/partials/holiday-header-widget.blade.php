{{-- =========================================================================
     WIDGET HEADER TERPADU: JADWAL SHOLAT + KALENDER HIJRIAH + HARI LIBUR RI
     - Admin Portal ($showPrayer = true): 1 Pill Gabungan + Popup 2 Tab + Hijriah
     - Customer Portal ($showPrayer = false): Pill Hari Libur Nasional saja
     ========================================================================= --}}
@php
    $__showPrayer = $showPrayer ?? false;
    $__holidayWidget = app(\App\Services\IndonesianHolidayService::class)->getHeaderWidgetData();
    $__todayHol = $__holidayWidget['today_holiday'] ?? null;
    $__nextHol  = $__holidayWidget['next_holiday'] ?? null;
    $__upcoming = $__holidayWidget['upcoming'] ?? [];
    $__prayerWidget = $__showPrayer
        ? app(\App\Services\IndonesianPrayerTimeService::class)->getWidgetData('medan')
        : null;
@endphp

@if($__nextHol || $__prayerWidget)
<style>
    .m2b-hol-full { display: none; }
    .m2b-hol-short { display: inline; }
    @media (min-width: 1180px) {
        .m2b-hol-full { display: inline; }
        .m2b-hol-short { display: none; }
    }
</style>

<div class="relative shrink-0"
     x-data="{
        openPop: false,
        activeTab: '{{ $__showPrayer ? 'sholat' : 'libur' }}',
        cityKey: (function () { try { return localStorage.getItem('m2b_prayer_city') || 'medan'; } catch (e) { return 'medan'; } })(),
        cities: @js($__prayerWidget['cities'] ?? []),
        get currentCity() { return this.cities[this.cityKey] || this.cities['medan'] || null; },
        setCity(k) {
            this.cityKey = k;
            try { localStorage.setItem('m2b_prayer_city', k); } catch (e) {}
        }
     }"
     @keydown.escape.window="openPop = false">

    {{-- 1 PILL RINGKAS DI HEADER --}}
    <button type="button"
            @click="openPop = !openPop"
            title="{{ $__showPrayer ? 'Jadwal Sholat, Kalender Hijriah & Hari Libur Nasional' : 'Kalender Hari Libur Nasional & Cuti Bersama Indonesia' }}"
            class="flex items-center gap-2 rounded-xl px-2.5 sm:px-3 py-1.5 text-xs font-bold border transition cursor-pointer {{ $__todayHol ? 'bg-rose-50 border-rose-200 text-rose-800 hover:bg-rose-100' : ($__showPrayer ? 'bg-emerald-50/80 border-emerald-200 text-emerald-900 hover:bg-emerald-100' : 'bg-slate-50 border-slate-200 text-slate-700 hover:bg-slate-100') }}">
        @if($__showPrayer && $__prayerWidget)
            <span class="text-sm leading-none">🕌</span>
            <span class="whitespace-nowrap" x-text="(currentCity ? currentCity.next.name + ' ' + currentCity.next.time : '{{ $__prayerWidget['primary']['next']['name'] }} {{ $__prayerWidget['primary']['next']['time'] }}')"></span>
            @if($__todayHol)
                <span class="m2b-hol-full px-1.5 py-0.5 rounded-md bg-rose-600 text-white text-[10px] font-black">Libur</span>
            @elseif($__nextHol && ($__nextHol['days_until'] ?? 99) <= 7)
                <span class="m2b-hol-full px-1.5 py-0.5 rounded-md bg-amber-100 text-amber-800 text-[10px] font-black">H-{{ $__nextHol['days_until'] }}</span>
            @endif
        @elseif($__nextHol)
            <span class="text-sm leading-none">{{ $__todayHol ? '🔴' : '🗓️' }}</span>
            <span class="m2b-hol-full max-w-[180px] truncate">
                @if($__todayHol)
                    Libur: {{ $__todayHol['name'] }}
                @elseif($__nextHol['days_until'] === 1)
                    Besok: {{ $__nextHol['name'] }}
                @else
                    {{ \Illuminate\Support\Str::limit($__nextHol['name'], 22) }} (H-{{ $__nextHol['days_until'] }})
                @endif
            </span>
            <span class="m2b-hol-short text-[11px] font-extrabold">
                {{ $__todayHol ? 'Libur' : ('H-' . $__nextHol['days_until']) }}
            </span>
        @endif
    </button>

    {{-- POPOVER DROPDOWN (2 TAB DI ADMIN / 1 TAB DI CUSTOMER) --}}
    <div x-show="openPop"
         x-cloak
         @click.away="openPop = false"
         style="position: fixed; top: 4.25rem; right: 1rem; width: 23rem; max-width: calc(100vw - 2rem); z-index: 80; display: none;"
         class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">

        {{-- Header Navy + Kalender Masehi & Hijriah --}}
        <div class="px-4 py-3.5 bg-[#0F2C59] text-white">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <div class="text-xs font-black tracking-tight flex items-center gap-1.5">
                        <span>{{ $__showPrayer ? '🕌' : '🇮🇩' }}</span>
                        <span>{{ $__showPrayer ? 'Kalender Islam & Hari Libur RI' : 'Hari Libur Nasional & Cuti Bersama' }}</span>
                    </div>
                    @if($__showPrayer && $__prayerWidget)
                        <div class="text-[11px] font-extrabold text-emerald-300 mt-1">
                            🌙 {{ $__prayerWidget['hijri']['full'] }}
                        </div>
                        <div class="text-[10px] text-blue-200 mt-0.5">
                            {{ $__prayerWidget['masehi_label'] }}
                            @if(!empty($__prayerWidget['hijri']['special_note']))
                                · {{ $__prayerWidget['hijri']['special_note'] }}
                            @endif
                        </div>
                    @else
                        <div class="text-[10px] text-blue-200 mt-0.5">
                            Acuan jadwal pengiriman, kepabeanan &amp; operasional M2B
                        </div>
                    @endif
                </div>
                <button type="button" @click="openPop = false" class="text-blue-200 hover:text-white text-lg font-bold leading-none">&times;</button>
            </div>

            {{-- Tab Switcher (Khusus Admin) --}}
            @if($__showPrayer && $__prayerWidget)
            <div class="grid grid-cols-2 gap-1.5 mt-3 bg-white/10 p-1 rounded-xl">
                <button type="button" @click="activeTab = 'sholat'"
                    class="py-1.5 px-2 rounded-lg text-[11px] font-extrabold transition"
                    :class="activeTab === 'sholat' ? 'bg-white text-slate-900 shadow-xs' : 'text-blue-100 hover:bg-white/10'">
                    🕌 Sholat &amp; Hijriah
                </button>
                <button type="button" @click="activeTab = 'libur'"
                    class="py-1.5 px-2 rounded-lg text-[11px] font-extrabold transition"
                    :class="activeTab === 'libur' ? 'bg-white text-slate-900 shadow-xs' : 'text-blue-100 hover:bg-white/10'">
                    🇮🇩 Hari Libur RI
                </button>
            </div>
            @endif
        </div>

        {{-- TAB 1: JADWAL SHOLAT & HIJRIAH (ADMIN) --}}
        @if($__showPrayer && $__prayerWidget)
        <div x-show="activeTab === 'sholat'">
            <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-100 flex items-center justify-between gap-2">
                <div class="text-[11px] font-bold text-slate-600">
                    📍 <span x-text="currentCity ? currentCity.label : 'Kota Medan'"></span>
                    <span class="text-slate-400 font-normal" x-text="currentCity ? '(' + currentCity.tz_name + ')' : '(WIB)'"></span>
                </div>
                <select @change="setCity($event.target.value)" :value="cityKey"
                    class="text-[11px] font-bold border border-slate-200 rounded-lg px-2 py-1 bg-white text-slate-700">
                    @foreach(\App\Services\IndonesianPrayerTimeService::CITIES as $cKey => $cMeta)
                        <option value="{{ $cKey }}">{{ $cMeta['label'] }}</option>
                    @endforeach
                </select>
            </div>

            <div class="divide-y divide-slate-100">
                <template x-if="currentCity">
                    <div>
                        <template x-for="(timeVal, prayerName) in currentCity.times" :key="prayerName">
                            <div class="px-4 py-2.5 flex items-center justify-between text-xs border-b border-slate-100 last:border-b-0"
                                 :class="currentCity.next.name === prayerName ? 'bg-emerald-50 font-black text-emerald-900' : 'text-slate-700'">
                                <div class="flex items-center gap-2">
                                    <span x-text="prayerName"></span>
                                    <template x-if="currentCity.next.name === prayerName">
                                        <span class="text-[9px] font-extrabold px-1.5 py-0.5 rounded-full bg-emerald-600 text-white"
                                              x-text="'Berikutnya · ' + currentCity.next.countdown"></span>
                                    </template>
                                </div>
                                <span class="font-mono font-bold" x-text="timeVal"></span>
                            </div>
                        </template>
                    </div>
                </template>
            </div>

            <div class="px-4 py-2 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[10px] text-slate-400">
                <span>Kriteria Kemenag RI (20° / 18°)</span>
                <span>Hijriah: {{ $__prayerWidget['hijri']['day'] }} {{ $__prayerWidget['hijri']['month_name'] }} {{ $__prayerWidget['hijri']['year'] }} H</span>
            </div>
        </div>
        @endif

        {{-- TAB 2: HARI LIBUR NASIONAL & CUTI BERSAMA --}}
        <div x-show="activeTab === 'libur'">
            <div class="divide-y divide-slate-100 max-h-80 overflow-y-auto">
                @foreach($__upcoming as $hol)
                    @php
                        $isToday = ($hol['days_until'] ?? 99) === 0;
                        $isJoint = str_contains(strtolower($hol['type'] ?? ''), 'joint');
                    @endphp
                    <div class="px-4 py-2.5 flex items-start justify-between gap-3 {{ $isToday ? 'bg-rose-50/70' : 'hover:bg-slate-50' }}">
                        <div class="min-w-0">
                            <div class="text-xs font-bold text-slate-900 leading-snug">
                                {{ $hol['name'] }}
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5 mt-1">
                                <span class="text-[10px] font-semibold text-slate-500">{{ $hol['formatted_date'] }}</span>
                                @if($isJoint)
                                    <span class="text-[9px] font-extrabold px-1.5 py-0.5 rounded bg-amber-100 text-amber-800">Cuti Bersama</span>
                                @else
                                    <span class="text-[9px] font-extrabold px-1.5 py-0.5 rounded bg-rose-100 text-rose-700">Libur Nasional</span>
                                @endif
                                @if(!empty($hol['is_long_weekend']))
                                    <span class="text-[9px] font-extrabold px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700">Long Weekend</span>
                                @endif
                            </div>
                        </div>
                        <span class="text-[10px] font-black px-2 py-1 rounded-lg shrink-0 {{ $isToday ? 'bg-rose-600 text-white' : (($hol['days_until'] ?? 99) <= 7 ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600') }}">
                            @if($isToday)
                                Hari Ini
                            @elseif($hol['days_until'] === 1)
                                Besok
                            @else
                                H-{{ $hol['days_until'] }}
                            @endif
                        </span>
                    </div>
                @endforeach
            </div>

            <div class="px-4 py-2 bg-slate-50 border-t border-slate-100 flex items-center justify-between text-[10px] text-slate-400">
                <span>Sumber: {{ $__holidayWidget['source'] }}</span>
                <span>Auto-sync HRD &amp; Operasional</span>
            </div>
        </div>
    </div>
</div>
@endif
