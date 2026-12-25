<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Layanan Jadwal Sholat & Kalender Hijriah Indonesia (Standar Kemenag RI).
 * - Sudut Fajr: 20°, Isya: 18°, Ashar: Syafi'i (1x bayangan), Ihtiyati: +2 menit, Imsyak: -10 menit dari Subuh.
 * - Mendukung Medan (default M2B) & kota-kota pelabuhan utama Indonesia.
 * - Kalender Hijriah menggunakan IntlDateFormatter (islamic-umalqura) dengan fallback matematis Kuwaiti.
 */
class IndonesianPrayerTimeService
{
    /**
     * Daftar kota utama Indonesia (koordinat & offset UTC).
     */
    public const CITIES = [
        'medan'      => ['label' => 'Kota Medan',      'lat' => 3.5952,  'lng' => 98.6722,  'tz' => 7, 'tz_name' => 'WIB'],
        'jakarta'    => ['label' => 'DKI Jakarta',     'lat' => -6.2088, 'lng' => 106.8456, 'tz' => 7, 'tz_name' => 'WIB'],
        'surabaya'   => ['label' => 'Kota Surabaya',   'lat' => -7.2575, 'lng' => 112.7521, 'tz' => 7, 'tz_name' => 'WIB'],
        'batam'      => ['label' => 'Kota Batam',      'lat' => 1.0456,  'lng' => 104.0305, 'tz' => 7, 'tz_name' => 'WIB'],
        'semarang'   => ['label' => 'Kota Semarang',   'lat' => -6.9667, 'lng' => 110.4167, 'tz' => 7, 'tz_name' => 'WIB'],
        'palembang'  => ['label' => 'Kota Palembang',  'lat' => -2.9761, 'lng' => 104.7754, 'tz' => 7, 'tz_name' => 'WIB'],
        'makassar'   => ['label' => 'Kota Makassar',   'lat' => -5.1477, 'lng' => 119.4327, 'tz' => 8, 'tz_name' => 'WITA'],
        'balikpapan' => ['label' => 'Kota Balikpapan', 'lat' => -1.2379, 'lng' => 116.8529, 'tz' => 8, 'tz_name' => 'WITA'],
    ];

    /**
     * Ambil paket lengkap jadwal sholat (semua kota untuk switch instan di popup) + kalender Hijriah hari ini.
     */
    public function getWidgetData(string $defaultCity = 'medan', ?Carbon $now = null): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $ref = ($now ? $now->copy() : now($tz))->timezone($tz);

        $citiesData = [];
        foreach (self::CITIES as $key => $meta) {
            $times = $this->calculateKemenagTimes($ref, $meta['lat'], $meta['lng'], $meta['tz']);
            $next = $this->resolveNextPrayer($times, $ref);
            $citiesData[$key] = [
                'key'     => $key,
                'label'   => $meta['label'],
                'tz_name' => $meta['tz_name'],
                'times'   => $times,
                'next'    => $next,
            ];
        }

        $primary = $citiesData[$defaultCity] ?? $citiesData['medan'];
        $hijri = $this->getHijriDateInfo($ref);

        return [
            'default_city' => $primary['key'],
            'primary'      => $primary,
            'cities'       => $citiesData,
            'hijri'        => $hijri,
            'masehi_label' => $ref->translatedFormat('l, d F Y'),
        ];
    }

    /**
     * Hitung detail tanggal Kalender Hijriah Indonesia.
     */
    public function getHijriDateInfo(Carbon $date): array
    {
        $monthsId = [
            1 => 'Muharram', 2 => 'Safar', 3 => 'Rabiul Awal', 4 => 'Rabiul Akhir',
            5 => 'Jumadil Awal', 6 => 'Jumadil Akhir', 7 => 'Rajab', 8 => 'Syaban',
            9 => 'Ramadan', 10 => 'Syawal', 11 => 'Dzulqaidah', 12 => 'Dzulhijjah',
        ];

        $day = 1;
        $month = 1;
        $year = 1448;

        if (extension_loaded('intl') && class_exists(\IntlDateFormatter::class)) {
            $fmt = new \IntlDateFormatter(
                'en_US@calendar=islamic-umalqura',
                \IntlDateFormatter::SHORT,
                \IntlDateFormatter::NONE,
                'Asia/Jakarta',
                \IntlDateFormatter::TRADITIONAL,
                'y-M-d'
            );
            $formatted = $fmt->format($date->toDateTime());
            if (is_string($formatted) && preg_match('/^(\d+)-(\d+)-(\d+)$/', $formatted, $m)) {
                $year = (int) $m[1];
                $month = (int) $m[2];
                $day = (int) $m[3];
            } else {
                [$year, $month, $day] = $this->gregorianToHijriFallback($date->year, $date->month, $date->day);
            }
        } else {
            [$year, $month, $day] = $this->gregorianToHijriFallback($date->year, $date->month, $date->day);
        }

        $monthName = $monthsId[$month] ?? 'Hijriah';
        $fullLabel = "{$day} {$monthName} {$year} H";

        $specialNote = match ($month) {
            9  => 'Bulan Suci Ramadan · Jadwal Imsyak & Maghrib aktif',
            10 => 'Bulan Syawal',
            12 => 'Bulan Dzulhijjah',
            7  => 'Bulan Rajab (Bulan Mulia)',
            8  => 'Bulan Syaban (Menjelang Ramadan)',
            1  => 'Bulan Muharram (Tahun Baru Islam)',
            default => null,
        };

        return [
            'day'          => $day,
            'month'        => $month,
            'month_name'   => $monthName,
            'year'         => $year,
            'full'         => $fullLabel,
            'is_ramadan'   => $month === 9,
            'special_note' => $specialNote,
        ];
    }

    /**
     * Hitung jadwal sholat harian sesuai kriteria Kemenag RI (Fajr 20°, Isya 18°, Syafi'i, Ihtiyati +2m).
     *
     * @return array<string, string>
     */
    public function calculateKemenagTimes(Carbon $date, float $lat, float $lng, float $tzOffset): array
    {
        $jd = $this->julianDate($date->year, $date->month, $date->day) - $lng / (15.0 * 24.0);
        $d = $jd - 2451545.0;

        // Sun position (NOAA / PrayTimes standard)
        $g = $this->fixAngle(357.529 + 0.98560028 * $d);
        $q = $this->fixAngle(280.459 + 0.98564736 * $d);
        $L = $this->fixAngle($q + 1.915 * sin(deg2rad($g)) + 0.020 * sin(deg2rad(2 * $g)));
        $e = 23.439 - 0.00000036 * $d;

        $ra = rad2deg(atan2(cos(deg2rad($e)) * sin(deg2rad($L)), cos(deg2rad($L)))) / 15.0;
        $ra = $this->fixHour($ra);
        $decl = rad2deg(asin(sin(deg2rad($e)) * sin(deg2rad($L))));
        $eqt = $q / 15.0 - $ra;

        // Midday (Dzuhur)
        $midDay = $this->fixHour(12.0 - $eqt) + $tzOffset - $lng / 15.0;

        // Sun angle helper
        $hourAngle = function (float $angle) use ($lat, $decl): float {
            $num = -sin(deg2rad($angle)) - sin(deg2rad($lat)) * sin(deg2rad($decl));
            $den = cos(deg2rad($lat)) * cos(deg2rad($decl));
            $val = max(-1.0, min(1.0, $num / $den));
            return rad2deg(acos($val)) / 15.0;
        };

        // Ashar (Shafi'i: shadow factor = 1)
        $asrAngle = -rad2deg(atan(1.0 / (1.0 + tan(deg2rad(abs($lat - $decl))))));

        $subuh   = $midDay - $hourAngle(20.0) + (2 / 60);
        $terbit  = $midDay - $hourAngle(0.833) - (2 / 60);
        $dzuhur  = $midDay + (2 / 60);
        $ashar   = $midDay + $hourAngle($asrAngle) + (2 / 60);
        $maghrib = $midDay + $hourAngle(0.833) + (2 / 60);
        $isya    = $midDay + $hourAngle(18.0) + (2 / 60);
        $imsyak  = $subuh - (10 / 60);

        return [
            'Imsyak'  => $this->formatHours($imsyak),
            'Subuh'   => $this->formatHours($subuh),
            'Terbit'  => $this->formatHours($terbit),
            'Dzuhur'  => $this->formatHours($dzuhur),
            'Ashar'   => $this->formatHours($ashar),
            'Maghrib' => $this->formatHours($maghrib),
            'Isya'    => $this->formatHours($isya),
        ];
    }

    protected function resolveNextPrayer(array $times, Carbon $now): array
    {
        $nowMinutes = ($now->hour * 60) + $now->minute;
        $ordered = ['Subuh', 'Dzuhur', 'Ashar', 'Maghrib', 'Isya'];

        foreach ($ordered as $name) {
            $t = $times[$name] ?? '00:00';
            [$h, $m] = array_map('intval', explode(':', $t));
            $pMinutes = ($h * 60) + $m;
            if ($pMinutes > $nowMinutes) {
                $diff = $pMinutes - $nowMinutes;
                $hrs = intdiv($diff, 60);
                $mins = $diff % 60;
                $countdown = $hrs > 0 ? "{$hrs}j {$mins}m lagi" : "{$mins} mnt lagi";

                return [
                    'name'      => $name,
                    'time'      => $t,
                    'countdown' => $countdown,
                ];
            }
        }

        // Lewat Isya -> berikutnya Subuh esok hari
        return [
            'name'      => 'Subuh',
            'time'      => $times['Subuh'] ?? '05:00',
            'countdown' => 'Esok hari',
        ];
    }

    protected function julianDate(int $year, int $month, int $day): float
    {
        if ($month <= 2) {
            $year -= 1;
            $month += 12;
        }
        $a = floor($year / 100);
        $b = 2 - $a + floor($a / 4);
        return floor(365.25 * ($year + 4716)) + floor(30.6001 * ($month + 1)) + $day + $b - 1524.5;
    }

    protected function fixAngle(float $a): float
    {
        $a = $a - 360.0 * floor($a / 360.0);
        return $a < 0 ? $a + 360.0 : $a;
    }

    protected function fixHour(float $a): float
    {
        $a = $a - 24.0 * floor($a / 24.0);
        return $a < 0 ? $a + 24.0 : $a;
    }

    protected function formatHours(float $hours): string
    {
        $hours = $this->fixHour($hours + 0.5 / 60.0);
        $h = (int) floor($hours);
        $m = (int) floor(($hours - $h) * 60);
        return sprintf('%02d:%02d', $h, $m);
    }

    /**
     * Fallback konversi Gregorian -> Hijriah (Kuwaiti algorithm) bila ekstensi PHP intl tidak aktif.
     */
    protected function gregorianToHijriFallback(int $y, int $m, int $d): array
    {
        $jd = gregoriantojd($m, $d, $y);
        $l = $jd - 1948440 + 10632;
        $n = (int) floor(($l - 1) / 10631);
        $l = $l - 10631 * $n + 354;
        $j = ((int) floor((10985 - $l) / 5316)) * ((int) floor((50 * $l) / 17719))
            + ((int) floor($l / 5670)) * ((int) floor((43 * $l) / 15238));
        $l = $l - ((int) floor((30 - $j) / 15)) * ((int) floor((17719 * $j) / 50))
            - ((int) floor($j / 16)) * ((int) floor((15238 * $j) / 43)) + 29;
        $hm = (int) floor((24 * $l) / 709);
        $hd = $l - (int) floor((709 * $hm) / 24);
        $hy = 30 * $n + $j - 30;

        return [$hy, $hm, $hd];
    }
}
