{{-- =========================================================================
     WIDGET HEADER: HARI LIBUR NASIONAL & CUTI BERSAMA INDONESIA
     Ringkas di header (Admin & Customer) + Popover daftar libur mendatang
     ========================================================================= --}}
@php
    $__holidayWidget = app(\App\Services\IndonesianHolidayService::class)->getHeaderWidgetData();
    $__todayHol = $__holidayWidget['today_holiday'] ?? null;
    $__nextHol  = $__holidayWidget['next_holiday'] ?? null;
    $__upcoming = $__holidayWidget['upcoming'] ?? [];
@endphp

@if($__nextHol)
<div class="relative shrink-0" x-data="{ openHol: false }" @keydown.escape.window="openHol = false">
    {{-- Compact Pill Button --}}
    <button type="button"
            @click="openHol = !openHol"
            title="Kalender Hari Libur Nasional & Cuti Bersama Indonesia"
            class="flex items-center gap-2 rounded-xl px-2.5 sm:px-3 py-1.5 text-xs font-bold border transition cursor-pointer {{ $__todayHol ? 'bg-rose-50 border-rose-200 text-rose-700 hover:bg-rose-100' : 'bg-slate-50 border-slate-200 text-slate-700 hover:bg-slate-100 hover:border-blue-300' }}">
        <span class="text-sm leading-none">{{ $__todayHol ? '🔴' : '🗓️' }}</span>
        <span class="hidden xl:inline max-w-[175px] truncate">
            @if($__todayHol)
                Libur: {{ $__todayHol['name'] }}
            @elseif($__nextHol['days_until'] === 1)
                Besok: {{ $__nextHol['name'] }}
            @else
                {{ \Illuminate\Support\Str::limit($__nextHol['name'], 22) }} ({{ $__nextHol['days_until'] }}h)
            @endif
        </span>
        <span class="xl:hidden text-[11px] font-extrabold">
            {{ $__todayHol ? 'Libur' : ($__nextHol['days_until'] . 'h') }}
        </span>
    </button>

    {{-- Popover Dropdown Kalender Libur Mendatang --}}
    <div x-show="openHol"
         x-cloak
         @click.away="openHol = false"
         style="position: fixed; top: 4.25rem; right: 1rem; width: 22rem; max-width: calc(100vw - 2rem); z-index: 80; display: none;"
         class="bg-white rounded-2xl shadow-2xl border border-slate-200 overflow-hidden">
        <div class="px-4 py-3 bg-[#0F2C59] text-white flex items-center justify-between gap-2">
            <div>
                <div class="text-xs font-black tracking-tight flex items-center gap-1.5">
                    <span>🇮🇩</span>
                    <span>Hari Libur Nasional &amp; Cuti Bersama</span>
                </div>
                <div class="text-[10px] text-blue-200 mt-0.5">
                    Acuan jadwal pengiriman, kepabeanan &amp; operasional M2B
                </div>
            </div>
            <button type="button" @click="openHol = false" class="text-blue-200 hover:text-white text-lg font-bold leading-none">&times;</button>
        </div>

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
@endif
