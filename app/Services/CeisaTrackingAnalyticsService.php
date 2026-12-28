<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\JobCost;
use App\Models\Shipment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Analitik terpadu CEISA 4.0 (DJBC) + Live Vessel/Air Tracking (Panvaya)
 * untuk Tab "CEISA & Tracking" di /admin/reports dan konteks live MORA AI.
 */
class CeisaTrackingAnalyticsService
{
    public const DEFAULT_FREE_TIME_DAYS = 7;

    public function build(Carbon $start, Carbon $end, bool $includeFinancial = false): array
    {
        $hasCeisa = Schema::hasColumn('shipments', 'ceisa_nomor_aju');
        $hasTracking = Schema::hasColumn('shipments', 'tracking_container_no');

        $periodShipments = Shipment::with(['customer:id,company_name'])
            ->whereBetween('created_at', [$start, $end])
            ->where(function ($q) use ($hasCeisa, $hasTracking) {
                if ($hasCeisa) {
                    $q->orWhereNotNull('ceisa_nomor_aju');
                }
                if ($hasTracking) {
                    $q->orWhereNotNull('tracking_container_no');
                }
            })
            ->get();

        // 1. KPI CEISA & Dwell Time
        $ceisaShips = $periodShipments->filter(fn ($s) => !empty($s->ceisa_nomor_aju));
        $greenCount = 0;
        $redCount = 0;
        $rejectCount = 0;
        $dwellAll = [];
        $dwellGreen = [];
        $dwellRed = [];

        foreach ($ceisaShips as $s) {
            $lane = strtolower((string) ($s->lane_status ?? ''));
            if ($lane === 'red') {
                $redCount++;
            } elseif ($lane === 'green') {
                $greenCount++;
            }

            $payload = is_array($s->ceisa_payload) ? $s->ceisa_payload : [];
            $statusUp = strtoupper((string) ($s->ceisa_status ?? ''));
            $respTexts = collect((array) ($payload['responses'] ?? []))
                ->map(fn ($r) => strtoupper((string) ($r['keterangan'] ?? '')))
                ->implode(' ');

            if (str_contains($statusUp . ' ' . $respTexts, 'REJECT')
                || str_contains($statusUp . ' ' . $respTexts, 'TOLAK')
                || str_contains($statusUp . ' ' . $respTexts, 'NPBL')) {
                $rejectCount++;
            }

            $dwell = $this->computeCeisaDwellDays($s);
            if ($dwell !== null) {
                $dwellAll[] = $dwell;
                if ($lane === 'red') {
                    $dwellRed[] = $dwell;
                } elseif ($lane === 'green') {
                    $dwellGreen[] = $dwell;
                }
            }
        }

        // 2. Radar Demurrage LIVE (lintas periode untuk seluruh kontainer laut aktif yang sudah bongkar)
        $demurrageRadar = collect();
        if ($hasTracking) {
            $activeDischarged = Shipment::with(['customer:id,company_name'])
                ->whereNotNull('tracking_discharged_at')
                ->whereNotIn('status', ['completed', 'cancel', 'cancelled'])
                ->orderBy('tracking_discharged_at', 'asc')
                ->get();

            $demurrageRadar = $activeDischarged->filter(function ($s) {
                return strtolower((string) ($s->shipment_type ?? '')) !== 'air'
                    && strtolower((string) data_get($s->tracking_payload, 'mode', '')) !== 'air';
            })->map(function ($s) {
                $days = max(1, (int) $s->tracking_discharged_at->copy()->startOfDay()->diffInDays(now()->startOfDay()) + 1);
                $remaining = self::DEFAULT_FREE_TIME_DAYS - $days;
                $severity = $days >= self::DEFAULT_FREE_TIME_DAYS ? 'critical' : ($days >= 5 ? 'warning' : 'safe');

                return [
                    'shipment_id'    => $s->id,
                    'awb_number'     => $s->awb_number,
                    'customer_name'  => $s->customer?->company_name ?? '-',
                    'container_no'   => $s->tracking_container_no ?: '-',
                    'equipment'      => $s->tracking_equipment ?: '-',
                    'carrier_name'   => $s->tracking_carrier_name ?: ($s->tracking_carrier_scac ?: '-'),
                    'vessel_name'    => $s->tracking_vessel_name ?: '-',
                    'pod_name'       => data_get($s->tracking_payload, 'pod.name') ?: ($s->destination ?: 'POD'),
                    'discharged_at'  => $s->tracking_discharged_at->format('d M Y H:i'),
                    'days_elapsed'   => $days,
                    'free_time_days' => self::DEFAULT_FREE_TIME_DAYS,
                    'remaining_days' => $remaining,
                    'severity'       => $severity,
                    'ceisa_status'   => $s->ceisa_status ?: 'Belum Sync',
                    'lane_status'    => $s->lane_status,
                ];
            })->sortByDesc('days_elapsed')->values();
        }

        // 3. Analitik per Customer + Korelasi Profit Margin (jika diizinkan role finansial)
        $revenueByShipment = [];
        $costByShipment = [];
        if ($includeFinancial && $periodShipments->isNotEmpty()) {
            $shipIds = $periodShipments->pluck('id')->all();
            try {
                $revenueByShipment = Invoice::whereIn('shipment_id', $shipIds)
                    ->where('status', '!=', 'cancelled')
                    ->selectRaw('shipment_id, SUM(grand_total) as total')
                    ->groupBy('shipment_id')
                    ->pluck('total', 'shipment_id')
                    ->map(fn ($v) => (float) $v)
                    ->all();
            } catch (\Throwable) {
            }
            try {
                $costByShipment = JobCost::whereIn('shipment_id', $shipIds)
                    ->selectRaw('shipment_id, SUM(amount) as total')
                    ->groupBy('shipment_id')
                    ->pluck('total', 'shipment_id')
                    ->map(fn ($v) => (float) $v)
                    ->all();
            } catch (\Throwable) {
            }
        }

        $customerRows = $periodShipments->groupBy('customer_id')->map(function (Collection $ships, $custId) use ($includeFinancial, $revenueByShipment, $costByShipment) {
            $first = $ships->first();
            $ceisaOnly = $ships->filter(fn ($s) => !empty($s->ceisa_nomor_aju));
            $trackedOnly = $ships->filter(fn ($s) => !empty($s->tracking_container_no));
            $red = $ceisaOnly->filter(fn ($s) => strtolower((string) $s->lane_status) === 'red')->count();
            $green = $ceisaOnly->filter(fn ($s) => strtolower((string) $s->lane_status) === 'green')->count();
            $dwells = $ceisaOnly->map(fn ($s) => $this->computeCeisaDwellDays($s))->filter(fn ($v) => $v !== null)->values()->all();

            $rev = 0.0;
            $cost = 0.0;
            if ($includeFinancial) {
                foreach ($ships as $s) {
                    $rev += $revenueByShipment[$s->id] ?? 0.0;
                    $cost += $costByShipment[$s->id] ?? 0.0;
                }
            }
            $margin = $rev - $cost;
            $marginPct = $rev > 0 ? round(($margin / $rev) * 100, 1) : 0.0;

            return [
                'customer_id'    => (int) $custId,
                'customer_name'  => $first?->customer?->company_name ?? 'Unknown',
                'total_shipments'=> $ships->count(),
                'ceisa_count'    => $ceisaOnly->count(),
                'tracked_count'  => $trackedOnly->count(),
                'green_count'    => $green,
                'red_count'      => $red,
                'red_ratio'      => ($green + $red) > 0 ? round(($red / ($green + $red)) * 100, 1) : 0.0,
                'avg_dwell_days' => !empty($dwells) ? round(array_sum($dwells) / count($dwells), 1) : null,
                'revenue'        => $rev,
                'cost'           => $cost,
                'margin'         => $margin,
                'margin_pct'     => $marginPct,
            ];
        })->sortByDesc('total_shipments')->values();

        // 4. Carrier & Route Performance Scorecard (dari data Panvaya)
        $trackedShips = $periodShipments->filter(fn ($s) => !empty($s->tracking_container_no));
        $carrierScorecard = $trackedShips->groupBy(function ($s) {
            return trim((string) ($s->tracking_carrier_name ?: $s->tracking_carrier_scac ?: 'Unknown'));
        })->map(function (Collection $ships, string $carrierName) {
            $transitDays = [];
            $tsHoldDays = [];
            $delayDays = [];
            $onTimeCount = 0;
            $etaCompared = 0;
            $modes = [];

            foreach ($ships as $s) {
                $p = is_array($s->tracking_payload) ? $s->tracking_payload : [];
                $modes[] = ($p['mode'] ?? '') === 'air' ? 'Air' : 'Ocean';

                // Transit time POL -> POD
                if (!empty($p['pol_departed_at']) && !empty($p['pod_arrival_at'])) {
                    try {
                        $d = Carbon::parse($p['pol_departed_at'])->diffInHours(Carbon::parse($p['pod_arrival_at'])) / 24;
                        if ($d >= 0) {
                            $transitDays[] = $d;
                        }
                    } catch (\Throwable) {
                    }
                }

                // Transshipment hold time (ARRI T/S -> DEPA T/S)
                $tsHold = $this->computeTransshipmentHoldDays($p);
                if ($tsHold !== null) {
                    $tsHoldDays[] = $tsHold;
                }

                // On-time vs ETA awal shipment
                if ($s->estimated_arrival && $s->tracking_eta_at) {
                    $etaCompared++;
                    $diff = $s->estimated_arrival->copy()->startOfDay()->diffInDays($s->tracking_eta_at->copy()->startOfDay(), false);
                    $delayDays[] = $diff;
                    if ($diff <= 1) {
                        $onTimeCount++;
                    }
                }
            }

            return [
                'carrier_name'     => $carrierName,
                'mode'             => implode('/', array_unique($modes)),
                'shipment_count'   => $ships->count(),
                'avg_transit_days' => !empty($transitDays) ? round(array_sum($transitDays) / count($transitDays), 1) : null,
                'avg_ts_hold_days' => !empty($tsHoldDays) ? round(array_sum($tsHoldDays) / count($tsHoldDays), 1) : null,
                'on_time_rate'     => $etaCompared > 0 ? round(($onTimeCount / $etaCompared) * 100, 1) : null,
                'avg_delay_days'   => !empty($delayDays) ? round(array_sum($delayDays) / count($delayDays), 1) : null,
            ];
        })->sortByDesc('shipment_count')->values();

        $totalLane = $greenCount + $redCount;

        return [
            'ceisaSummary' => [
                'ceisa_total'              => $ceisaShips->count(),
                'green_count'              => $greenCount,
                'red_count'                => $redCount,
                'green_ratio'              => $totalLane > 0 ? round(($greenCount / $totalLane) * 100, 1) : 0.0,
                'red_ratio'                => $totalLane > 0 ? round(($redCount / $totalLane) * 100, 1) : 0.0,
                'reject_count'             => $rejectCount,
                'avg_dwell_all'            => !empty($dwellAll) ? round(array_sum($dwellAll) / count($dwellAll), 1) : null,
                'avg_dwell_green'          => !empty($dwellGreen) ? round(array_sum($dwellGreen) / count($dwellGreen), 1) : null,
                'avg_dwell_red'            => !empty($dwellRed) ? round(array_sum($dwellRed) / count($dwellRed), 1) : null,
                'tracked_total'            => $trackedShips->count(),
                'demurrage_active_count'   => $demurrageRadar->count(),
                'demurrage_critical_count' => $demurrageRadar->whereIn('severity', ['warning', 'critical'])->count(),
                'include_financial'        => $includeFinancial,
            ],
            'demurrageRadar'    => $demurrageRadar,
            'customerCeisaRows' => $customerRows,
            'carrierScorecard'  => $carrierScorecard,
        ];
    }

    /**
     * Ringkasan teks padat untuk MORA AI (Mode Operational & Director).
     */
    public function buildMoraAiSummary(): string
    {
        try {
            $data = $this->build(now()->subDays(90)->startOfDay(), now()->endOfDay(), false);
            $sum = $data['ceisaSummary'];
            $radar = $data['demurrageRadar'];
            $carriers = $data['carrierScorecard'];

            $lines = [];
            $lines[] = '=== LIVE ANALITIK CEISA 4.0 & TRACKING KAPAL (90 HARI TERAKHIR) ===';
            $lines[] = sprintf(
                'CEISA Terpantau: %d dokumen | Jalur Hijau: %d (%.1f%%) | Jalur Merah/SPJM: %d (%.1f%%) | Reject/NPBL: %d | Rata-rata Dwell Time: %s hari',
                $sum['ceisa_total'],
                $sum['green_count'],
                $sum['green_ratio'],
                $sum['red_count'],
                $sum['red_ratio'],
                $sum['reject_count'],
                $sum['avg_dwell_all'] !== null ? (string) $sum['avg_dwell_all'] : 'N/A'
            );

            if ($radar->isNotEmpty()) {
                $lines[] = sprintf('RADAR DEMURRAGE AKTIF (%d kontainer sudah bongkar belum selesai):', $radar->count());
                foreach ($radar->take(5) as $r) {
                    $lines[] = sprintf(
                        '- #%s (%s) | Kontainer %s (%s) | Bongkar %s | Hari ke-%d/%d [%s] | Status CEISA: %s',
                        $r['awb_number'],
                        $r['customer_name'],
                        $r['container_no'],
                        $r['pod_name'],
                        $r['discharged_at'],
                        $r['days_elapsed'],
                        $r['free_time_days'],
                        strtoupper($r['severity']),
                        $r['ceisa_status']
                    );
                }
            } else {
                $lines[] = 'RADAR DEMURRAGE AKTIF: 0 kontainer dalam status waspada/bongkar.';
            }

            if ($carriers->isNotEmpty()) {
                $lines[] = 'RAPOR PELAYARAN / MASKAPAI:';
                foreach ($carriers->take(5) as $c) {
                    $lines[] = sprintf(
                        '- %s (%s): %d shipment | Avg Transit: %s hari | Avg T/S Hold: %s hari | On-Time: %s%%',
                        $c['carrier_name'],
                        $c['mode'],
                        $c['shipment_count'],
                        $c['avg_transit_days'] !== null ? (string) $c['avg_transit_days'] : '-',
                        $c['avg_ts_hold_days'] !== null ? (string) $c['avg_ts_hold_days'] : '-',
                        $c['on_time_rate'] !== null ? (string) $c['on_time_rate'] : '-'
                    );
                }
            }

            return implode("\n", $lines);
        } catch (\Throwable) {
            return '';
        }
    }

    protected function computeCeisaDwellDays(Shipment $shipment): ?float
    {
        $payload = is_array($shipment->ceisa_payload) ? $shipment->ceisa_payload : [];
        $tglDaftar = $payload['tanggal_daftar'] ?? null;
        if (!$tglDaftar) {
            return null;
        }

        $releaseTime = null;
        foreach ((array) ($payload['responses'] ?? []) as $r) {
            $ket = strtoupper((string) ($r['keterangan'] ?? ''));
            if ((str_contains($ket, 'SPPB') || str_contains($ket, 'NPE')) && !empty($r['waktu'])) {
                $releaseTime = $r['waktu'];
                break;
            }
        }

        if (!$releaseTime) {
            $st = strtoupper((string) ($shipment->ceisa_status ?? ''));
            if (str_contains($st, 'SPPB') || str_contains($st, 'NPE')) {
                $releaseTime = $shipment->ceisa_last_synced_at?->toIso8601String();
            }
        }

        if (!$releaseTime) {
            return null;
        }

        try {
            $hours = Carbon::parse($tglDaftar)->diffInHours(Carbon::parse($releaseTime), false);
            return $hours >= 0 ? round($hours / 24, 1) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    protected function computeTransshipmentHoldDays(array $payload): ?float
    {
        $events = array_reverse((array) ($payload['events'] ?? []));
        $podName = strtoupper((string) data_get($payload, 'pod.name', ''));
        $polName = strtoupper((string) data_get($payload, 'pol.name', ''));
        $tsArrive = null;
        $tsDepart = null;

        foreach ($events as $ev) {
            $loc = strtoupper((string) ($ev['location_name'] ?? ''));
            if ($loc === '' || $loc === $podName || $loc === $polName) {
                continue;
            }
            $code = strtoupper((string) ($ev['code'] ?? ''));
            if ($code === 'ARRI' && !$tsArrive && !empty($ev['time'])) {
                $tsArrive = $ev['time'];
            }
            if ($code === 'DEPA' && $tsArrive && !empty($ev['time'])) {
                $tsDepart = $ev['time'];
            }
        }

        if (!$tsArrive || !$tsDepart) {
            return null;
        }

        try {
            $hours = Carbon::parse($tsArrive)->diffInHours(Carbon::parse($tsDepart), false);
            return $hours >= 0 ? round($hours / 24, 1) : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
