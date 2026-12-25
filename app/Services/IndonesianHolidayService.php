<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Layanan Kalender Hari Libur Nasional & Cuti Bersama Indonesia.
 * Sumber utama: Api.co.id (https://use.api.co.id/holidays/indonesia/) dengan cache 24 jam,
 * dilengkapi fallback data SKB 3 Menteri (2025–2027) agar portal selalu cepat & tidak pernah kosong.
 */
class IndonesianHolidayService
{
    public function isApiConfigured(): bool
    {
        return filled(config('services.apicoid.api_key'));
    }

    /**
     * Ambil daftar hari libur untuk tahun tertentu (di-cache 24 jam).
     *
     * @return array<int, array{date: string, name: string, type: string, is_non_working: bool}>
     */
    public function getHolidaysForYear(int $year): array
    {
        $cacheKey = 'm2b_id_holidays_v1_' . $year . '_' . ($this->isApiConfigured() ? 'api' : 'local');

        return Cache::remember($cacheKey, now()->addHours(24), function () use ($year) {
            if ($this->isApiConfigured()) {
                $fromApi = $this->fetchFromApiCoId($year);
                if (!empty($fromApi)) {
                    return $fromApi;
                }
            }

            return $this->fallbackHolidays($year);
        });
    }

    /**
     * Peta tanggal libur non-kerja (National/Public/Joint Holiday) pada bulan tertentu: ['YYYY-MM-DD' => 'Nama Libur'].
     */
    public function getNonWorkingMapForMonth(Carbon $monthStart): array
    {
        $year = (int) $monthStart->year;
        $prefix = $monthStart->format('Y-m-');
        $map = [];

        foreach ($this->getHolidaysForYear($year) as $h) {
            if ($h['is_non_working'] && str_starts_with($h['date'], $prefix)) {
                $map[$h['date']] = $h['name'];
            }
        }

        return $map;
    }

    public function getTodayHoliday(?Carbon $now = null): ?array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $today = ($now ? $now->copy() : now($tz))->timezone($tz)->toDateString();
        $year = (int) substr($today, 0, 4);

        foreach ($this->getHolidaysForYear($year) as $h) {
            if ($h['date'] === $today && $h['is_non_working']) {
                return array_merge($h, ['days_until' => 0]);
            }
        }

        return null;
    }

    /**
     * Ambil hari libur terdekat (termasuk hari ini jika hari ini tanggal merah).
     */
    public function getNextHoliday(?Carbon $from = null): ?array
    {
        $upcoming = $this->getUpcomingHolidays(1, $from);
        return $upcoming[0] ?? null;
    }

    /**
     * Ambil N hari libur nasional/cuti bersama mendatang (lintas tahun jika di akhir tahun).
     */
    public function getUpcomingHolidays(int $limit = 8, ?Carbon $from = null): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $today = ($from ? $from->copy() : now($tz))->timezone($tz)->startOfDay();
        $year = (int) $today->year;

        $all = array_merge(
            $this->getHolidaysForYear($year),
            $this->getHolidaysForYear($year + 1)
        );

        $results = [];
        $seen = [];

        foreach ($all as $h) {
            if (!$h['is_non_working']) {
                continue;
            }
            $dateKey = $h['date'] . '|' . $h['name'];
            if (isset($seen[$dateKey])) {
                continue;
            }
            $d = Carbon::parse($h['date'], $tz)->startOfDay();
            if ($d->lt($today)) {
                continue;
            }
            $seen[$dateKey] = true;
            $h['days_until'] = (int) $today->diffInDays($d);
            $h['formatted_date'] = $d->translatedFormat('D, d M Y');
            $h['is_long_weekend'] = in_array($d->dayOfWeekIso, [1, 5], true); // Senin atau Jumat
            $results[] = $h;

            if (count($results) >= $limit) {
                break;
            }
        }

        return $results;
    }

    /**
     * Ringkasan siap pakai untuk widget header & banner customer (di-cache 1 jam per tanggal).
     */
    public function getHeaderWidgetData(?Carbon $now = null): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $ref = ($now ? $now->copy() : now($tz))->timezone($tz);
        $todayHoliday = $this->getTodayHoliday($ref);
        $upcoming = $this->getUpcomingHolidays(8, $ref);
        $next = $upcoming[0] ?? null;

        return [
            'today_holiday' => $todayHoliday,
            'next_holiday'  => $next,
            'upcoming'      => $upcoming,
            'source'        => $this->isApiConfigured() ? 'api.co.id' : 'SKB 3 Menteri',
        ];
    }

    protected function fetchFromApiCoId(int $year): array
    {
        $baseUrl = rtrim((string) config('services.apicoid.base_url', 'https://use.api.co.id'), '/');
        $apiKey = trim((string) config('services.apicoid.api_key'));

        try {
            $resp = Http::timeout(6)
                ->withHeaders([
                    'x-api-co-id' => $apiKey,
                    'Accept'      => 'application/json',
                ])
                ->get("{$baseUrl}/holidays/indonesia/", [
                    'year' => $year,
                ]);

            if (!$resp->successful()) {
                Log::warning('IndonesianHolidayService: Api.co.id non-200', [
                    'status' => $resp->status(),
                    'year'   => $year,
                ]);
                return [];
            }

            $json = $resp->json();
            if (is_array($json) && ($json['is_success'] ?? true) === false) {
                Log::warning('IndonesianHolidayService: Api.co.id returned error', [
                    'message' => $json['message'] ?? 'unknown',
                ]);
                return [];
            }

            $items = data_get($json, 'data.holidays')
                ?? data_get($json, 'data.items')
                ?? data_get($json, 'data')
                ?? data_get($json, 'holidays')
                ?? [];

            if (!is_array($items)) {
                return [];
            }

            $normalized = [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $rawDate = (string) ($item['date'] ?? $item['holiday_date'] ?? '');
                $name = trim((string) ($item['name'] ?? $item['local_name'] ?? $item['holiday_name'] ?? $item['description'] ?? ''));
                if ($rawDate === '' || $name === '') {
                    continue;
                }
                try {
                    $dateYmd = Carbon::parse($rawDate)->toDateString();
                } catch (\Throwable $e) {
                    continue;
                }

                $type = (string) ($item['type'] ?? 'National Holiday');
                $typeLower = strtolower($type);
                $isNonWorking = !str_contains($typeLower, 'observance');

                $normalized[] = [
                    'date'           => $dateYmd,
                    'name'           => $name,
                    'type'           => $type,
                    'is_non_working' => $isNonWorking,
                ];
            }

            usort($normalized, fn ($a, $b) => strcmp($a['date'], $b['date']));
            return $normalized;
        } catch (\Throwable $e) {
            Log::warning('IndonesianHolidayService exception: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Fallback daftar Hari Libur Nasional & Cuti Bersama Indonesia (2025–2027).
     */
    protected function fallbackHolidays(int $year): array
    {
        $catalog = [
            2025 => [
                ['2025-01-01', 'Tahun Baru Masehi', 'National Holiday'],
                ['2025-01-27', 'Isra Mikraj Nabi Muhammad SAW', 'National Holiday'],
                ['2025-01-28', 'Cuti Bersama Tahun Baru Imlek', 'Joint Holiday'],
                ['2025-01-29', 'Tahun Baru Imlek 2576 Kongzili', 'National Holiday'],
                ['2025-03-29', 'Hari Suci Nyepi', 'National Holiday'],
                ['2025-03-31', 'Hari Raya Idul Fitri 1446 H', 'National Holiday'],
                ['2025-04-01', 'Hari Raya Idul Fitri 1446 H', 'National Holiday'],
                ['2025-04-18', 'Wafat Yesus Kristus', 'National Holiday'],
                ['2025-05-01', 'Hari Buruh Internasional', 'National Holiday'],
                ['2025-05-12', 'Hari Raya Waisak 2569 BE', 'National Holiday'],
                ['2025-05-29', 'Kenaikan Yesus Kristus', 'National Holiday'],
                ['2025-06-01', 'Hari Lahir Pancasila', 'National Holiday'],
                ['2025-06-06', 'Hari Raya Idul Adha 1446 H', 'National Holiday'],
                ['2025-06-27', 'Tahun Baru Islam 1447 H', 'National Holiday'],
                ['2025-08-17', 'Hari Kemerdekaan RI', 'National Holiday'],
                ['2025-09-05', 'Maulid Nabi Muhammad SAW', 'National Holiday'],
                ['2025-12-25', 'Hari Raya Natal', 'National Holiday'],
                ['2025-12-26', 'Cuti Bersama Hari Raya Natal', 'Joint Holiday'],
            ],
            2026 => [
                ['2026-01-01', 'Tahun Baru Masehi 2026', 'National Holiday'],
                ['2026-01-16', 'Isra Mikraj Nabi Muhammad SAW', 'National Holiday'],
                ['2026-02-16', 'Cuti Bersama Tahun Baru Imlek', 'Joint Holiday'],
                ['2026-02-17', 'Tahun Baru Imlek 2577 Kongzili', 'National Holiday'],
                ['2026-03-18', 'Cuti Bersama Hari Suci Nyepi', 'Joint Holiday'],
                ['2026-03-19', 'Hari Suci Nyepi 1948', 'National Holiday'],
                ['2026-03-20', 'Cuti Bersama Idul Fitri 1447 H', 'Joint Holiday'],
                ['2026-03-21', 'Hari Raya Idul Fitri 1447 H', 'National Holiday'],
                ['2026-03-22', 'Hari Raya Idul Fitri 1447 H', 'National Holiday'],
                ['2026-03-23', 'Cuti Bersama Idul Fitri 1447 H', 'Joint Holiday'],
                ['2026-03-24', 'Cuti Bersama Idul Fitri 1447 H', 'Joint Holiday'],
                ['2026-04-03', 'Wafat Yesus Kristus', 'National Holiday'],
                ['2026-04-05', 'Kebangkitan Yesus Kristus (Paskah)', 'National Holiday'],
                ['2026-05-01', 'Hari Buruh Internasional', 'National Holiday'],
                ['2026-05-14', 'Kenaikan Yesus Kristus', 'National Holiday'],
                ['2026-05-15', 'Cuti Bersama Kenaikan Yesus Kristus', 'Joint Holiday'],
                ['2026-05-27', 'Hari Raya Idul Adha 1447 H', 'National Holiday'],
                ['2026-05-28', 'Cuti Bersama Idul Adha 1447 H', 'Joint Holiday'],
                ['2026-05-31', 'Hari Raya Waisak 2570 BE', 'National Holiday'],
                ['2026-06-01', 'Hari Lahir Pancasila', 'National Holiday'],
                ['2026-06-16', 'Tahun Baru Islam 1448 H', 'National Holiday'],
                ['2026-08-17', 'Hari Kemerdekaan RI', 'National Holiday'],
                ['2026-08-25', 'Maulid Nabi Muhammad SAW', 'National Holiday'],
                ['2026-12-24', 'Cuti Bersama Hari Raya Natal', 'Joint Holiday'],
                ['2026-12-25', 'Hari Raya Natal', 'National Holiday'],
            ],
            2027 => [
                ['2027-01-01', 'Tahun Baru Masehi 2027', 'National Holiday'],
                ['2027-01-05', 'Isra Mikraj Nabi Muhammad SAW', 'National Holiday'],
                ['2027-02-06', 'Tahun Baru Imlek 2578 Kongzili', 'National Holiday'],
                ['2027-03-09', 'Hari Suci Nyepi 1949', 'National Holiday'],
                ['2027-03-10', 'Hari Raya Idul Fitri 1448 H', 'National Holiday'],
                ['2027-03-11', 'Hari Raya Idul Fitri 1448 H', 'National Holiday'],
                ['2027-03-26', 'Wafat Yesus Kristus', 'National Holiday'],
                ['2027-05-01', 'Hari Buruh Internasional', 'National Holiday'],
                ['2027-05-06', 'Kenaikan Yesus Kristus', 'National Holiday'],
                ['2027-05-17', 'Hari Raya Idul Adha 1448 H', 'National Holiday'],
                ['2027-05-20', 'Hari Raya Waisak 2571 BE', 'National Holiday'],
                ['2027-06-01', 'Hari Lahir Pancasila', 'National Holiday'],
                ['2027-06-06', 'Tahun Baru Islam 1449 H', 'National Holiday'],
                ['2027-08-14', 'Maulid Nabi Muhammad SAW', 'National Holiday'],
                ['2027-08-17', 'Hari Kemerdekaan RI', 'National Holiday'],
                ['2027-12-25', 'Hari Raya Natal', 'National Holiday'],
            ],
        ];

        $rows = $catalog[$year] ?? [];

        return array_map(fn ($r) => [
            'date'           => $r[0],
            'name'           => $r[1],
            'type'           => $r[2],
            'is_non_working' => true,
        ], $rows);
    }
}
