<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\ClientVisit;
use App\Models\ExpenseClaim;
use App\Models\HrdWorkSetting;
use App\Models\LeaveRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Kalkulator Kehadiran Flexi-Time M2B (Single Source of Truth).
 *
 * Aturan default M2B:
 * - Hari kerja resmi: Senin–Jumat (Sabtu opsional setengah hari s.d. 13:00, tidak dihitung Alpha jika libur).
 * - Jendela Flexi-Time: 08:00 – 09:00 WIB (standar 08:30 – 17:00, durasi 8 jam 30 menit).
 * - Masuk lebih pagi (mulai 08:00) boleh pulang lebih cepat selama durasi terpenuhi (mis. 08:00 -> 16:30).
 * - Masuk 08:31 – 09:00 wajib kompensasi jam pulang (mis. 09:00 -> 17:30) agar berstatus Flexi Lunas (0 telat).
 * - Masuk > 09:00 tercatat Terlambat (lewat batas flexi) + tetap punya target jam pulang penuh.
 */
class HrdAttendanceCalculator
{
    public function evaluateDay(
        Carbon $date,
        ?Carbon $checkin,
        ?Carbon $checkout,
        ?HrdWorkSetting $setting = null
    ): array {
        $setting = $setting ?: HrdWorkSetting::current();
        $tz = config('app.timezone', 'Asia/Jakarta');
        $day = $date->copy()->timezone($tz)->startOfDay();
        $isSaturday = $day->isSaturday();

        if (!$checkin) {
            return [
                'date'                 => $day->toDateString(),
                'is_saturday'          => $isSaturday,
                'checkin_time'         => null,
                'checkout_time'        => null,
                'target_checkout_time' => null,
                'flexi_offset_minutes' => 0,
                'late_minutes'         => 0,
                'deficit_minutes'      => 0,
                'worked_minutes'       => 0,
                'status'               => 'tidak_hadir',
                'status_label'         => 'Tidak Hadir',
            ];
        }

        $ci = $checkin->copy()->timezone($tz);
        $co = $checkout ? $checkout->copy()->timezone($tz) : null;

        $earliest = Carbon::parse($day->toDateString() . ' ' . $setting->earliest_checkin, $tz);
        $standard = Carbon::parse($day->toDateString() . ' ' . $setting->standard_checkin, $tz);
        $flexiLimit = Carbon::parse($day->toDateString() . ' ' . $setting->flexi_limit, $tz);

        $durationMinutes = $isSaturday
            ? (int) $setting->saturday_duration_minutes
            : (int) $setting->work_duration_minutes;

        // Mulai hitung durasi minimal dari earliest_checkin (08:00), atau standard_checkin jika pulang cepat dinonaktifkan
        $floorStart = $setting->allow_early_checkout ? $earliest : $standard;
        $effectiveStart = $ci->lt($floorStart) ? $floorStart->copy() : $ci->copy();
        $targetCheckout = $effectiveStart->copy()->addMinutes($durationMinutes);

        $flexiOffset = (int) $standard->diffInMinutes($ci, false); // negatif = lebih awal, positif = lewat 08:30
        $lateMinutes = $ci->gt($flexiLimit) ? (int) $flexiLimit->diffInMinutes($ci) : 0;

        $workedMinutes = $co ? max(0, (int) $ci->diffInMinutes($co, false)) : 0;
        $deficitMinutes = ($co && $co->lt($targetCheckout))
            ? (int) $co->diffInMinutes($targetCheckout)
            : 0;

        if ($lateMinutes > 0) {
            $status = 'terlambat';
            $label = 'Terlambat +' . $lateMinutes . ' mnt';
        } elseif (!$co) {
            $status = 'belum_checkout';
            $label = 'Belum Check-Out';
        } elseif ($deficitMinutes > 0) {
            $status = 'kurang_jam';
            $label = 'Kurang ' . $deficitMinutes . ' mnt';
        } elseif ($ci->gt($standard)) {
            $status = 'flexi_lunas';
            $label = 'Flexi Lunas';
        } else {
            $status = 'tepat_waktu';
            $label = $isSaturday ? 'Hadir (Sabtu)' : 'Tepat Waktu';
        }

        return [
            'date'                 => $day->toDateString(),
            'is_saturday'          => $isSaturday,
            'checkin_time'         => $ci->format('H:i'),
            'checkout_time'        => $co?->format('H:i'),
            'target_checkout_time' => $targetCheckout->format('H:i'),
            'flexi_offset_minutes' => $flexiOffset,
            'late_minutes'         => $lateMinutes,
            'deficit_minutes'      => $deficitMinutes,
            'worked_minutes'       => $workedMinutes,
            'status'               => $status,
            'status_label'         => $label,
        ];
    }

    public function summarizeUserMonth(User $user, Carbon $monthStart, ?HrdWorkSetting $setting = null): array
    {
        $setting = $setting ?: HrdWorkSetting::current();
        $tz = config('app.timezone', 'Asia/Jakarta');
        $start = $monthStart->copy()->timezone($tz)->startOfMonth();
        $endOfMonth = $start->copy()->endOfMonth();
        $today = Carbon::today($tz);

        // Hanya hitung hari kerja sampai hari ini untuk bulan berjalan (jangan hitung tanggal masa depan sebagai Alpha!)
        $effectiveEnd = $endOfMonth->gt($today) ? $today->copy()->endOfDay() : $endOfMonth->copy();

        $workDaysList = is_array($setting->work_days) && !empty($setting->work_days)
            ? array_map('intval', $setting->work_days)
            : [1, 2, 3, 4, 5];

        // Kecualikan Hari Libur Nasional & Cuti Bersama agar tidak dihitung sebagai hari kerja / Alpha
        $holidayMap = app(IndonesianHolidayService::class)->getNonWorkingMapForMonth($start);

        $workDates = [];
        if ($effectiveEnd->gte($start)) {
            $cursor = $start->copy();
            while ($cursor->lte($effectiveEnd)) {
                $dStr = $cursor->toDateString();
                if (in_array($cursor->dayOfWeekIso, $workDaysList, true) && !isset($holidayMap[$dStr])) {
                    $workDates[] = $dStr;
                }
                $cursor->addDay();
            }
        }

        // Ambil seluruh log absensi bulan tersebut
        $records = Attendance::where('user_id', $user->id)
            ->whereBetween('created_at', [$start->copy()->startOfDay(), $endOfMonth->copy()->endOfDay()])
            ->orderBy('created_at')
            ->get()
            ->groupBy(fn ($r) => $r->created_at->copy()->timezone($tz)->toDateString());

        // Ambil tanggal cuti/izin yang disetujui pada bulan ini
        $leaveDateSet = [];
        if (Schema::hasTable('leave_requests')) {
            $approvedLeaves = LeaveRequest::where('user_id', $user->id)
                ->where('status', 'approved')
                ->whereDate('start_date', '<=', $endOfMonth->toDateString())
                ->whereDate('end_date', '>=', $start->toDateString())
                ->get();

            foreach ($approvedLeaves as $lv) {
                $d = $lv->start_date->copy()->max($start);
                $lvEnd = $lv->end_date->copy()->min($endOfMonth);
                while ($d->lte($lvEnd)) {
                    if (in_array($d->dayOfWeekIso, $workDaysList, true)) {
                        $leaveDateSet[$d->toDateString()] = $lv->type;
                    }
                    $d->addDay();
                }
            }
        }

        $counts = [
            'tepat_waktu'    => 0,
            'flexi_lunas'    => 0,
            'kurang_jam'     => 0,
            'terlambat'      => 0,
            'belum_checkout' => 0,
        ];
        $presentWeekdayCount = 0;
        $saturdayPresentCount = 0;
        $totalLateMinutes = 0;
        $totalDeficitMinutes = 0;
        $dailyRecords = [];

        foreach ($records as $dateStr => $dayLogs) {
            $firstCheckin = $dayLogs->firstWhere('type', 'checkin');
            $lastCheckout = $dayLogs->where('type', 'checkout')->last();
            if (!$firstCheckin) {
                continue;
            }

            $eval = $this->evaluateDay(
                Carbon::parse($dateStr, $tz),
                $firstCheckin->created_at,
                $lastCheckout?->created_at,
                $setting
            );

            $dailyRecords[] = $eval;

            if ($eval['is_saturday']) {
                $saturdayPresentCount++;
            } elseif (in_array($dateStr, $workDates, true)) {
                $presentWeekdayCount++;
            }

            if (isset($counts[$eval['status']])) {
                $counts[$eval['status']]++;
            }
            $totalLateMinutes += $eval['late_minutes'];
            $totalDeficitMinutes += $eval['deficit_minutes'];
        }

        // Hitung Alpha hanya pada hari kerja yang sudah lewat (sebelum hari ini, atau hari ini setelah jam kerja)
        // dan tidak ada check-in serta tidak sedang cuti/izin disetujui
        $alphaDays = 0;
        foreach ($workDates as $wd) {
            if ($wd === $today->toDateString()) {
                // Jangan tandai Alpha untuk hari ini sebelum hari berakhir
                continue;
            }
            if (!$records->has($wd) && !isset($leaveDateSet[$wd])) {
                $alphaDays++;
            }
        }

        // Kunjungan & Klaim Biaya bulan ini
        $visitsCount = Schema::hasTable('client_visits')
            ? ClientVisit::where('user_id', $user->id)
                ->whereBetween('visited_at', [$start->copy()->startOfDay(), $endOfMonth->copy()->endOfDay()])
                ->count()
            : 0;

        $approvedExpensesCount = 0;
        $approvedExpensesTotal = 0.0;
        if (Schema::hasTable('expense_claims')) {
            $expQuery = ExpenseClaim::where('user_id', $user->id)
                ->where('status', 'approved')
                ->whereBetween('created_at', [$start->copy()->startOfDay(), $endOfMonth->copy()->endOfDay()]);
            $approvedExpensesCount = (clone $expQuery)->count();
            $approvedExpensesTotal = (float) $expQuery->sum('amount');
        }

        usort($dailyRecords, fn ($a, $b) => strcmp($b['date'], $a['date']));

        return [
            'month'                   => $start->format('Y-m'),
            'month_label'             => $start->translatedFormat('F Y'),
            'work_days_elapsed'       => count($workDates),
            'present_days'            => $presentWeekdayCount + $saturdayPresentCount,
            'weekday_present_days'    => $presentWeekdayCount,
            'saturday_days'           => $saturdayPresentCount,
            'tepat_waktu'             => $counts['tepat_waktu'],
            'flexi_lunas'             => $counts['flexi_lunas'],
            'kurang_jam'              => $counts['kurang_jam'],
            'terlambat'               => $counts['terlambat'],
            'belum_checkout'          => $counts['belum_checkout'],
            'total_late_minutes'      => $totalLateMinutes,
            'total_deficit_minutes'   => $totalDeficitMinutes,
            'leave_days'              => count($leaveDateSet),
            'alpha_days'              => $alphaDays,
            'visits_count'            => $visitsCount,
            'approved_expenses_count' => $approvedExpensesCount,
            'approved_expenses_total' => $approvedExpensesTotal,
            'daily_records'           => $dailyRecords,
        ];
    }
}
