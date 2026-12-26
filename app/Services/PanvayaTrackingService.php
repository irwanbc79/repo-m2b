<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Shipment;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Integrasi Live Vessel & Container Tracking via Panvaya API.
 */
class PanvayaTrackingService
{
    /**
     * Daftar SCAC pelayaran utama yang umum dipakai di rute Indonesia / Belawan.
     *
     * @return array<string, string>
     */
    public static function carrierOptions(): array
    {
        return [
            'OOLU' => 'OOCL (OOLU)',
            'MAEU' => 'Maersk (MAEU)',
            'MSCU' => 'MSC (MSCU)',
            'COSU' => 'COSCO Shipping (COSU)',
            'ONEY' => 'ONE — Ocean Network Express (ONEY)',
            'EGLV' => 'Evergreen (EGLV)',
            'CMDU' => 'CMA CGM (CMDU)',
            'HLCU' => 'Hapag-Lloyd (HLCU)',
            'SITU' => 'SITC Container Lines (SITU)',
            'WHLC' => 'Wan Hai Lines (WHLC)',
            'YMLU' => 'Yang Ming (YMLU)',
            'ZIMU' => 'ZIM Integrated Shipping (ZIMU)',
            'PCIU' => 'PIL — Pacific International Lines (PCIU)',
            'HDMU' => 'HMM — Hyundai Merchant Marine (HDMU)',
            'REGU' => 'RCL — Regional Container Lines (REGU)',
            'TSQD' => 'TS Lines (TSQD)',
            'KMTC' => 'KMTC Line (KMTC)',
            'HASL' => 'Heung-A Line (HASL)',
            'SMLM' => 'SM Line (SMLM)',
            'SIKU' => 'Samudera Indonesia (SIKU)',
        ];
    }

    public function isConfigured(): bool
    {
        return filled(config('services.panvaya.api_key'));
    }

    /**
     * Deteksi otomatis nomor kontainer ISO (4 huruf + 7 digit, mis. TEXU0023788) dari catatan shipment.
     */
    public static function detectContainerFromShipment(Shipment $shipment): string
    {
        if (!empty($shipment->tracking_container_no)) {
            return strtoupper(trim((string) $shipment->tracking_container_no));
        }

        $haystack = strtoupper(implode(' ', array_filter([
            (string) ($shipment->container_number ?? ''),
            (string) ($shipment->notes ?? ''),
            is_array($shipment->do_containers) ? json_encode($shipment->do_containers) : '',
        ])));

        if (preg_match('/\b([A-Z]{4}\d{7})\b/', $haystack, $m)) {
            return $m[1];
        }

        return '';
    }

    /**
     * Deteksi SCAC pelayaran dari catatan B/L (mis. OOLU23436110160 -> OOLU).
     */
    public static function detectScacFromShipment(Shipment $shipment): string
    {
        if (!empty($shipment->tracking_carrier_scac)) {
            return strtoupper(trim((string) $shipment->tracking_carrier_scac));
        }

        $haystack = strtoupper(implode(' ', array_filter([
            (string) ($shipment->bl_number ?? ''),
            (string) ($shipment->notes ?? ''),
        ])));

        foreach (array_keys(self::carrierOptions()) as $scac) {
            if (str_contains($haystack, $scac)) {
                return $scac;
            }
        }

        return '';
    }

    /**
     * Ambil semua nomor kontainer ISO yang tercatat pada shipment (notes, container_number, do_containers).
     *
     * @return array<int, string>
     */
    public static function extractKnownContainersFromShipment(Shipment $shipment): array
    {
        $haystack = strtoupper(implode(' ', array_filter([
            (string) ($shipment->tracking_container_no ?? ''),
            (string) ($shipment->container_number ?? ''),
            (string) ($shipment->notes ?? ''),
            is_array($shipment->do_containers) ? json_encode($shipment->do_containers) : '',
        ])));

        if (preg_match_all('/\b([A-Z]{4}\d{7})\b/', $haystack, $matches)) {
            return array_values(array_unique($matches[1]));
        }

        return [];
    }

    /**
     * Hitung pemakaian kredit API Panvaya bulan berjalan (berdasarkan ActivityLog).
     */
    public static function monthlyUsageCount(): int
    {
        try {
            return ActivityLog::where('action', 'CONTAINER_TRACKING_API')
                ->where('created_at', '>=', now()->startOfMonth())
                ->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * 5 lapis validasi SEBELUM memanggil Panvaya API (0 kredit terpakai bila ditolak).
     *
     * @return array{ok: bool, message?: string}
     */
    public function validateBeforeTrack(Shipment $shipment, string $cleanContainer, bool $isPrivileged = false): array
    {
        // 1. Auto-Stop untuk shipment yang sudah selesai / dibatalkan / kontainer sudah delivered
        $shipStatus = strtolower((string) ($shipment->status ?? ''));
        if (in_array($shipStatus, ['completed', 'cancel', 'cancelled'], true)) {
            return [
                'ok'      => false,
                'message' => 'Shipment ini sudah selesai/dibatalkan — tracking live dikunci untuk menghemat kredit.',
            ];
        }
        if (strtolower((string) data_get($shipment->tracking_payload, 'status', '')) === 'delivered') {
            return [
                'ok'      => false,
                'message' => 'Kontainer ini sudah berstatus DELIVERED — tidak perlu melacak ulang.',
            ];
        }

        // 2. Anti-Duplikat: kontainer tidak boleh tertaut di shipment lain
        $duplicate = Shipment::where('tracking_container_no', $cleanContainer)
            ->where('id', '!=', $shipment->id)
            ->first(['id', 'awb_number']);

        if ($duplicate) {
            $ref = $duplicate->awb_number ?: ('#' . $duplicate->id);
            return [
                'ok'      => false,
                'message' => "Kontainer {$cleanContainer} sudah tertaut pada Shipment {$ref}. Tidak boleh dipakai di 2 shipment berbeda.",
            ];
        }

        // 3. Kunci kecocokan dengan kontainer tercatat di shipment (staf biasa wajib cocok; Admin/Direktur boleh override)
        if (!$isPrivileged) {
            $known = self::extractKnownContainersFromShipment($shipment);
            if (!empty($known) && !in_array($cleanContainer, $known, true)) {
                return [
                    'ok'      => false,
                    'message' => "Kontainer {$cleanContainer} tidak cocok dengan catatan shipment ini (tercatat: " . implode(', ', $known) . '). Perbarui catatan shipment dulu atau minta izin Admin/Direktur.',
                ];
            }
            if (!empty($shipment->tracking_container_no) && strtoupper($shipment->tracking_container_no) !== $cleanContainer) {
                return [
                    'ok'      => false,
                    'message' => "Shipment ini sudah terkunci pada kontainer {$shipment->tracking_container_no}. Hanya Admin/Direktur yang dapat menggantinya.",
                ];
            }
        }

        // 4. Cooldown anti-spam 6 jam per shipment (staf biasa wajib tunggu; Admin/Direktur boleh refresh manual)
        if (!$isPrivileged && $shipment->tracking_last_synced_at && $shipment->tracking_last_synced_at->gt(now()->subHours(6))) {
            $nextAt = $shipment->tracking_last_synced_at->copy()->addHours(6);
            $waitMin = max(1, (int) now()->diffInMinutes($nextAt, false));
            $waitLabel = $waitMin >= 60 ? (ceil($waitMin / 60) . ' jam') : ($waitMin . ' menit');
            return [
                'ok'      => false,
                'message' => "Baru saja disinkronkan. Tunggu ~{$waitLabel} lagi untuk menghemat kredit Panvaya.",
            ];
        }

        // 5. Hard-cap pengaman kuota bulanan (95 / 100 kredit untuk staf biasa)
        $monthlyLimit = (int) config('services.panvaya.monthly_soft_cap', 95);
        if (!$isPrivileged && self::monthlyUsageCount() >= $monthlyLimit) {
            return [
                'ok'      => false,
                'message' => "Kuota aman bulanan Panvaya sudah mencapai {$monthlyLimit} kredit. Hubungi Admin/Direktur untuk override.",
            ];
        }

        return ['ok' => true];
    }

    /**
     * Panggil Panvaya Ocean Container Tracking API & simpan hasilnya ke Shipment.
     *
     * @return array{ok: bool, message: string, data?: array}
     */
    public function trackOceanContainer(Shipment $shipment, string $containerNo, string $scac, bool $isPrivileged = false): array
    {
        $cleanContainer = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($containerNo)));
        $cleanScac = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($scac)));

        if ($cleanContainer === '' || strlen($cleanContainer) < 7) {
            return ['ok' => false, 'message' => 'Nomor kontainer tidak valid (contoh: TEXU0023788).'];
        }
        if ($cleanScac === '') {
            return ['ok' => false, 'message' => 'Pilih pelayaran (SCAC) terlebih dahulu.'];
        }

        $guard = $this->validateBeforeTrack($shipment, $cleanContainer, $isPrivileged);
        if (!$guard['ok']) {
            return ['ok' => false, 'message' => $guard['message'] ?? 'Tracking diblokir oleh aturan kontrol kredit.'];
        }

        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'PANVAYA_API_KEY belum terpasang di server (.env).'];
        }

        $baseUrl = rtrim((string) config('services.panvaya.base_url', 'https://api.panvaya.com'), '/');
        $apiKey = trim((string) config('services.panvaya.api_key'));

        try {
            $resp = Http::timeout(25)
                ->withHeaders([
                    'X-API-Key' => $apiKey,
                    'Accept'    => 'application/json',
                ])
                ->post("{$baseUrl}/api/v1/track/ocean", [
                    'container'          => $cleanContainer,
                    'shipping_line_scac' => $cleanScac,
                ]);

            if (!$resp->successful()) {
                $err = $resp->json('message') ?: $resp->json('error') ?: ('HTTP ' . $resp->status());
                return ['ok' => false, 'message' => "Gagal melacak kontainer {$cleanContainer} ({$cleanScac}): {$err}"];
            }

            $data = (array) $resp->json('data', []);
            if (empty($data)) {
                return ['ok' => false, 'message' => "Data tracking untuk {$cleanContainer} ({$cleanScac}) belum tersedia dari pelayaran."];
            }

            try {
                ActivityLog::record(
                    'Shipment',
                    'CONTAINER_TRACKING_API',
                    $shipment->awb_number ?: ('#' . $shipment->id),
                    "Panvaya API 1 kredit: {$cleanContainer} ({$cleanScac})"
                );
            } catch (\Throwable) {
            }

            $normalized = $this->applyTrackingData($shipment, $data);

            return [
                'ok'      => true,
                'message' => sprintf(
                    'Tracking %s (%s) tersinkron: %s · %d milestone.',
                    $normalized['container_no'],
                    $normalized['carrier_name'],
                    $normalized['status_label'],
                    count($normalized['events'])
                ),
                'data'    => $normalized,
            ];
        } catch (\Throwable $e) {
            Log::warning('PanvayaTrackingService::trackOceanContainer failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Koneksi ke Panvaya gagal/timeout: ' . $e->getMessage()];
        }
    }

    /**
     * Normalisasi payload Panvaya, simpan ke kolom tracking_* Shipment, dan kirim alert bila ada milestone baru.
     */
    public function applyTrackingData(Shipment $shipment, array $rawData): array
    {
        $locationsById = [];
        foreach ((array) ($rawData['locations'] ?? []) as $loc) {
            if (!is_array($loc) || !isset($loc['id'])) continue;
            $locationsById[$loc['id']] = [
                'id'           => $loc['id'],
                'name'         => $loc['name'] ?? '-',
                'state'        => $loc['state'] ?? null,
                'country'      => $loc['country'] ?? null,
                'country_code' => $loc['country_code'] ?? null,
                'locode'       => $loc['locode'] ?? null,
                'lat'          => isset($loc['latitude']) ? (float) $loc['latitude'] : null,
                'lng'          => isset($loc['longitude']) ? (float) $loc['longitude'] : null,
                'timezone'     => $loc['timezone'] ?? null,
            ];
        }

        $transportsById = [];
        $vessels = [];
        foreach ((array) ($rawData['transports'] ?? []) as $tr) {
            if (!is_array($tr) || !isset($tr['id'])) continue;
            $transportsById[$tr['id']] = $tr;
            if (($tr['mode'] ?? '') === 'vessel' && !empty($tr['name'])) {
                $vessels[] = [
                    'id'     => $tr['id'],
                    'name'   => $tr['name'],
                    'voyage' => $tr['voyage_number'] ?? null,
                    'imo'    => $tr['imo'] ?? null,
                    'mmsi'   => $tr['mmsi'] ?? null,
                    'flag'   => $tr['flag'] ?? null,
                ];
            }
        }

        $container = (array) (($rawData['containers'][0] ?? null) ?: []);
        $containerNo = strtoupper((string) ($container['number'] ?? data_get($rawData, 'reference.number', '')));
        $equipment = (string) (data_get($container, 'equipment.iso_code') ?? data_get($container, 'equipment.carrier_code') ?? '');
        $scac = strtoupper((string) data_get($rawData, 'shipping_line.scac', ''));
        $carrierName = (string) (data_get($rawData, 'shipping_line.name') ?: $scac);
        $rawStatus = strtolower((string) ($container['status'] ?? $rawData['status'] ?? 'in_transit'));

        $events = [];
        $dischargedAt = null;
        $podLocationId = data_get($rawData, 'journey.port_of_discharge.location_id');

        foreach ((array) ($container['events'] ?? []) as $ev) {
            if (!is_array($ev)) continue;
            $loc = $locationsById[$ev['location_id'] ?? -1] ?? null;
            $tr = $transportsById[$ev['transport_id'] ?? -1] ?? null;
            $evTime = $ev['event_time'] ?? null;
            $evCode = strtoupper((string) ($ev['event_code'] ?? ''));

            if ($evCode === 'DISC' && !empty($ev['actual']) && $evTime && ($podLocationId === null || ($ev['location_id'] ?? null) === $podLocationId)) {
                try {
                    $dischargedAt = Carbon::parse($evTime);
                } catch (\Throwable) {
                }
            }

            $events[] = [
                'code'          => $evCode,
                'name'          => (string) ($ev['event_name'] ?? $ev['carrier_event_name'] ?? '-'),
                'carrier_event' => (string) ($ev['carrier_event_name'] ?? ''),
                'time'          => $evTime,
                'time_label'    => $this->formatEventTime($evTime),
                'actual'        => (bool) ($ev['actual'] ?? false),
                'location_name' => $loc['name'] ?? '-',
                'locode'        => $loc['locode'] ?? null,
                'country'       => $loc['country'] ?? null,
                'vessel_name'   => ($tr['mode'] ?? '') === 'vessel' ? ($tr['name'] ?? null) : null,
                'voyage'        => ($tr['mode'] ?? '') === 'vessel' ? ($tr['voyage_number'] ?? null) : null,
            ];
        }

        // Terbaru di atas untuk timeline
        $eventsDesc = array_reverse($events);

        $polLoc = $locationsById[data_get($rawData, 'journey.port_of_lading.location_id')] ?? null;
        $podLoc = $locationsById[$podLocationId] ?? null;
        $podArrivalRaw = data_get($rawData, 'journey.port_of_discharge.actual_arrival_at')
            ?? data_get($rawData, 'journey.port_of_discharge.estimated_arrival_at');
        $etaAt = null;
        if ($podArrivalRaw) {
            try {
                $etaAt = Carbon::parse($podArrivalRaw);
            } catch (\Throwable) {
            }
        }

        // Susun titik peta unik berdasarkan urutan lokasi (dengan fallback koordinat hub Asia bila API kosong)
        $hubFallback = [
            'SINGAPORE'        => [1.2644, 103.8220],
            'PORT KLANG'       => [2.9999, 101.3928],
            'TANJUNG PELEPAS'  => [1.3624, 103.5480],
            'BELAWAN'          => [3.7840, 98.6920],
            'TANJUNG PRIOK'    => [-6.1045, 106.8806],
            'JAKARTA'          => [-6.1045, 106.8806],
            'SURABAYA'         => [-7.2022, 112.7294],
            'HONG KONG'        => [22.3372, 114.1246],
            'SHANGHAI'         => [31.3833, 121.5167],
            'NINGBO'           => [29.9333, 121.8500],
            'SHENZHEN'         => [22.4760, 113.8860],
            'SHEKOU'           => [22.4760, 113.8860],
            'BUSAN'            => [35.1028, 129.0403],
        ];
        $mapPoints = [];
        foreach ($locationsById as $loc) {
            $lat = $loc['lat'];
            $lng = $loc['lng'];
            if ($lat === null || $lng === null) {
                $upperName = strtoupper((string) ($loc['name'] ?? ''));
                foreach ($hubFallback as $kw => [$fLat, $fLng]) {
                    if (str_contains($upperName, $kw)) {
                        $lat = $fLat;
                        $lng = $fLng;
                        break;
                    }
                }
            }
            if ($lat !== null && $lng !== null) {
                $mapPoints[] = [
                    'name'   => $loc['name'],
                    'locode' => $loc['locode'],
                    'lat'    => $lat,
                    'lng'    => $lng,
                    'role'   => $loc['id'] === ($polLoc['id'] ?? null) ? 'POL' : ($loc['id'] === ($podLoc['id'] ?? null) ? 'POD' : 'TS'),
                ];
            }
        }

        $latestVessel = !empty($vessels) ? end($vessels) : null;
        $latestEvent = $eventsDesc[0] ?? null;

        // Tentukan status label manusiawi
        $statusLabel = match (true) {
            $dischargedAt !== null => 'DISCHARGED AT ' . strtoupper((string) ($podLoc['name'] ?? 'POD')),
            $rawStatus === 'delivered' => 'DELIVERED',
            $rawStatus === 'arrived' => 'ARRIVED AT POD',
            default => strtoupper(str_replace('_', ' ', $rawStatus)),
        };

        // Hitung progress visual
        $progress = match (true) {
            $rawStatus === 'delivered' => 100,
            $dischargedAt !== null => 95,
            $etaAt && $etaAt->isPast() => 90,
            count($vessels) >= 2 => 70,
            count($events) >= 3 => 45,
            default => 20,
        };

        $normalized = [
            'provider'        => 'panvaya',
            'container_no'    => $containerNo,
            'scac'            => $scac,
            'carrier_name'    => $carrierName,
            'equipment'       => $equipment ?: null,
            'status'          => $rawStatus,
            'status_label'    => $statusLabel,
            'progress'        => $progress,
            'pol'             => $polLoc,
            'pol_departed_at' => data_get($rawData, 'journey.port_of_lading.actual_departure_at')
                ?? data_get($rawData, 'journey.port_of_lading.estimated_departure_at'),
            'pod'             => $podLoc,
            'pod_arrival_at'  => $podArrivalRaw,
            'pod_is_actual'   => filled(data_get($rawData, 'journey.port_of_discharge.actual_arrival_at')),
            'discharged_at'   => $dischargedAt?->toIso8601String(),
            'vessels'         => $vessels,
            'map_points'      => $mapPoints,
            'events'          => $eventsDesc,
            'latest_event'    => $latestEvent,
        ];

        $oldPayload = is_array($shipment->tracking_payload) ? $shipment->tracking_payload : [];
        $oldDischarged = $shipment->tracking_discharged_at;
        $oldPodActual = (bool) ($oldPayload['pod_is_actual'] ?? false);
        $newPodActual = (bool) $normalized['pod_is_actual'];

        // Deteksi event penting untuk Lonceng Admin + Web Push iPhone + Telegram
        $alertKind = null;
        if ($dischargedAt && !$oldDischarged) {
            $alertKind = 'discharged';
        } elseif ($newPodActual && !$oldPodActual) {
            $alertKind = 'arrived';
        }

        if ($alertKind !== null) {
            $podLabel = $podLoc['name'] ?? ($shipment->destination ?: 'POD');
            $vesselLabel = $latestVessel['name'] ?? '-';
            $normalized['_alert'] = [
                'kind'        => $alertKind,
                'title'       => $alertKind === 'discharged'
                    ? "Kontainer Bongkar: {$containerNo}"
                    : "Kapal Tiba di {$podLabel}: {$vesselLabel}",
                'detail'      => $alertKind === 'discharged'
                    ? "Dibongkar di {$podLabel} · Free Time Demurrage dimulai"
                    : "Kontainer {$containerNo} tiba bersama {$vesselLabel} di {$podLabel}",
                'created_at'  => now()->toIso8601String(),
                'read_by'     => [],
            ];
        } elseif (!empty($oldPayload['_alert'])) {
            $normalized['_alert'] = $oldPayload['_alert'];
        }

        $shipment->update([
            'tracking_container_no'   => $containerNo ?: $shipment->tracking_container_no,
            'tracking_carrier_scac'   => $scac ?: $shipment->tracking_carrier_scac,
            'tracking_carrier_name'   => $carrierName ?: $shipment->tracking_carrier_name,
            'tracking_status'         => $statusLabel,
            'tracking_equipment'      => $equipment ?: $shipment->tracking_equipment,
            'tracking_vessel_name'    => $latestVessel['name'] ?? $shipment->tracking_vessel_name,
            'tracking_voyage_no'      => $latestVessel['voyage'] ?? $shipment->tracking_voyage_no,
            'tracking_eta_at'         => $etaAt ?? $shipment->tracking_eta_at,
            'tracking_discharged_at'  => $dischargedAt ?? $shipment->tracking_discharged_at,
            'tracking_last_synced_at' => now(),
            'tracking_payload'        => $normalized,
        ]);

        try {
            ActivityLog::record(
                'Shipment',
                'CONTAINER_TRACKING',
                $shipment->awb_number ?: ('#' . $shipment->id),
                "Panvaya Tracking {$containerNo} ({$scac}): {$statusLabel}"
            );
        } catch (\Throwable) {
        }

        // Kirim Web Push iPhone + Telegram otomatis saat kapal tiba / kontainer bongkar di POD
        if ($alertKind !== null) {
            try {
                $podLabel = $podLoc['name'] ?? 'POD';
                $title = $alertKind === 'discharged'
                    ? "🚢 Kontainer Bongkar: {$containerNo}"
                    : "⚓ Kapal Tiba di {$podLabel}: " . ($latestVessel['name'] ?? $containerNo);
                $body = "#{$shipment->awb_number} ({$shipment->customer?->company_name}) · " . ($normalized['_alert']['detail'] ?? $statusLabel);
                app(WebPushService::class)->sendToInternalStaff([
                    'title'       => $title,
                    'body'        => $body,
                    'url'         => '/admin/shipments/' . $shipment->id,
                    'tag'         => 'm2b-track-' . $alertKind . '-' . $shipment->id,
                    'badge_count' => 1,
                ]);
                app(TelegramAlertService::class)->sendInternalAlert($title, $body, '/admin/shipments/' . $shipment->id);
            } catch (\Throwable) {
            }
        }

        return $normalized;
    }

    protected function formatEventTime(?string $iso): string
    {
        if (!$iso) {
            return '-';
        }
        try {
            return Carbon::parse($iso)->format('d M Y H:i');
        } catch (\Throwable) {
            return $iso;
        }
    }
}
