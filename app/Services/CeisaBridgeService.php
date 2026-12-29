<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Shipment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Jembatan dua arah Portal M2B <-> ceisa.m2b.co.id (CEISA 4.0 H2H).
 */
class CeisaBridgeService
{
    public function isConfigured(): bool
    {
        return filled(config('services.ceisa_bridge.secret'))
            && filled(config('services.ceisa_bridge.base_url'));
    }

    public function verifyIncomingRequest(string $rawBody, ?string $signatureHeader, ?string $secretHeader): bool
    {
        $secret = trim((string) config('services.ceisa_bridge.secret', ''));
        if ($secret === '') {
            return false;
        }

        if ($signatureHeader && str_starts_with($signatureHeader, 'sha256=')) {
            $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
            if (hash_equals($expected, $signatureHeader)) {
                return true;
            }
        }

        if ($secretHeader && hash_equals($secret, trim($secretHeader))) {
            return true;
        }

        return false;
    }

    /**
     * Ambil daftar dokumen terbaru dari ceisa.m2b.co.id (difilter sesuai jenis BC20 Impor / BC30 Ekspor).
     */
    public function fetchRecentDocuments(string $search = '', ?string $docType = null): array
    {
        if (!$this->isConfigured()) {
            return [];
        }

        $baseUrl = rtrim((string) config('services.ceisa_bridge.base_url'), '/');
        $secret = trim((string) config('services.ceisa_bridge.secret'));

        try {
            $resp = Http::timeout(10)
                ->withHeaders([
                    'X-M2B-Bridge-Secret' => $secret,
                    'Accept'              => 'application/json',
                ])
                ->get("{$baseUrl}/api/bridge/documents", array_filter([
                    'q'        => trim($search) ?: null,
                    'doc_type' => $docType ? strtoupper($docType) : null,
                ]));

            if (!$resp->successful()) {
                return [];
            }

            return (array) $resp->json('data', []);
        } catch (\Throwable $e) {
            Log::warning('CeisaBridgeService::fetchRecentDocuments failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Ekstrak tanggal (YYYYMMDD) dari 26 digit Nomor Aju CEISA 4.0 (digit ke-13..20).
     */
    public static function parseAjuDate(string $nomorAju): ?\Carbon\Carbon
    {
        $clean = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim($nomorAju)));
        if (strlen($clean) >= 20) {
            $ymd = substr($clean, 12, 8);
            if (preg_match('/^20\d{2}(0[1-9]|1[0-2])(0[1-9]|[12]\d|3[01])$/', $ymd)) {
                try {
                    return \Carbon\Carbon::createFromFormat('Ymd', $ymd)->startOfDay();
                } catch (\Throwable) {
                    return null;
                }
            }
        }
        return null;
    }

    /**
     * Validasi Nomor Aju terhadap shipment: anti-duplikat, kesesuaian BC20/BC30, dan cek selisih tanggal.
     *
     * @return array{ok: bool, message?: string, warning?: string|null}
     */
    public function validateAjuForShipment(Shipment $shipment, string $cleanAju): array
    {
        // 1. Anti-duplikat: Nomor Aju tidak boleh terpasang di shipment lain
        $duplicate = Shipment::where('ceisa_nomor_aju', $cleanAju)
            ->where('id', '!=', $shipment->id)
            ->first(['id', 'awb_number']);

        if ($duplicate) {
            $ref = $duplicate->awb_number ?: ('#' . $duplicate->id);
            return [
                'ok'      => false,
                'message' => "Nomor Aju {$cleanAju} sudah terhubung ke Shipment {$ref}. Lepas tautan di shipment tersebut terlebih dahulu jika ingin memindahkan.",
            ];
        }

        // 2. Validasi kesesuaian jenis dokumen (BC20 Impor vs BC30 Ekspor)
        $svc = strtolower((string) ($shipment->service_type ?? ''));
        $dd = strlen($cleanAju) >= 6 ? substr($cleanAju, 4, 2) : '';
        if ($svc === 'import' && $dd === '30') {
            return [
                'ok'      => false,
                'message' => "Nomor Aju {$cleanAju} adalah dokumen BC30 (Ekspor) — tidak cocok untuk Shipment Import ini.",
            ];
        }
        if ($svc === 'export' && $dd === '20') {
            return [
                'ok'      => false,
                'message' => "Nomor Aju {$cleanAju} adalah dokumen BC20 (Impor) — tidak cocok untuk Shipment Export ini.",
            ];
        }

        // 3. Soft-warning bila tanggal Aju terpaut jauh (>45 hari) dari rentang tanggal shipment
        $warning = null;
        $ajuDate = self::parseAjuDate($cleanAju);
        if ($ajuDate) {
            $refDates = array_filter([
                $shipment->created_at?->copy()->startOfDay(),
                $shipment->estimated_arrival?->copy()->startOfDay(),
            ]);
            if (!empty($refDates)) {
                $minDiff = min(array_map(fn ($d) => abs($ajuDate->diffInDays($d)), $refDates));
                if ($minDiff > 45) {
                    $warning = "Perhatian: Tanggal Aju ({$ajuDate->format('d M Y')}) terpaut {$minDiff} hari dari tanggal shipment ini. Pastikan Nomor Aju sudah sesuai.";
                }
            }
        }

        return ['ok' => true, 'warning' => $warning];
    }

    /**
     * Filter dokumen yang sudah terpakai di shipment lain & beri skor Smart Matching untuk shipment aktif.
     *
     * @return array{docs: array<int, array>, hidden_used_count: int}
     */
    public function rankDocumentsForShipment(Shipment $shipment, array $docs): array
    {
        $usedMap = Shipment::whereNotNull('ceisa_nomor_aju')
            ->where('ceisa_nomor_aju', '!=', '')
            ->pluck('awb_number', 'ceisa_nomor_aju')
            ->mapWithKeys(fn ($awb, $aju) => [strtoupper(trim((string) $aju)) => $awb])
            ->all();

        $haystack = strtoupper(trim(
            (string) ($shipment->notes ?? '') . ' ' .
            (string) ($shipment->customs_reference_number ?? '') . ' ' .
            $shipment->documents->map(fn ($d) => ($d->filename ?? '') . ' ' . ($d->description ?? ''))->implode(' ')
        ));

        $customerName = strtoupper(trim((string) ($shipment->customer->company_name ?? '')));
        $customerTokens = array_values(array_filter(
            preg_split('/[\s\.,\-]+/', preg_replace('/\b(PT|CV|UD|TBK|LTD|INC|CORP)\b/i', '', $customerName)),
            fn ($t) => strlen($t) >= 3
        ));

        $createdDay = $shipment->created_at?->copy()->startOfDay();
        $etaDay = $shipment->estimated_arrival?->copy()->startOfDay();
        $refDates = array_values(array_filter([$createdDay, $etaDay]));

        $hiddenUsed = 0;
        $ranked = [];

        foreach ($docs as $doc) {
            $aju = strtoupper(trim((string) ($doc['nomor_aju'] ?? '')));
            if ($aju === '') {
                continue;
            }

            if (isset($usedMap[$aju])) {
                $hiddenUsed++;
                continue;
            }

            $score = 0;
            $badges = [];
            $ajuDate = self::parseAjuDate($aju);
            $ajuDateLabel = $ajuDate ? $ajuDate->format('d M Y') : null;

            $ajuTail = strlen($aju) >= 6 ? substr($aju, -6) : '';
            $nopen = strtoupper(trim((string) ($doc['nomor_daftar'] ?? '')));
            if (($ajuTail !== '' && str_contains($haystack, $ajuTail))
                || ($nopen !== '' && strlen($nopen) >= 5 && str_contains($haystack, $nopen))) {
                $score += 100;
                $badges[] = ['label' => '🎯 Cocok Catatan/Dokumen', 'tone' => 'emerald'];
            }

            $entity = strtoupper(trim((string) ($doc['entity_name'] ?? '')));
            if ($entity !== '' && !empty($customerTokens)) {
                $matchedToken = false;
                foreach ($customerTokens as $tok) {
                    if (str_contains($entity, $tok)) {
                        $matchedToken = true;
                        break;
                    }
                }
                if ($matchedToken) {
                    $score += 80;
                    $badges[] = ['label' => '✅ Customer Cocok', 'tone' => 'emerald'];
                } else {
                    $score -= 50;
                    $badges[] = ['label' => '⚠️ Entitas Beda', 'tone' => 'rose'];
                }
            }

            if ($ajuDate && !empty($refDates)) {
                $inWindow = $createdDay && $etaDay
                    && $ajuDate->between($createdDay->copy()->subDays(7), $etaDay->copy()->addDays(14));
                $minDiff = min(array_map(fn ($d) => abs($ajuDate->diffInDays($d)), $refDates));

                if ($inWindow || $minDiff <= 14) {
                    $score += 60;
                    $badges[] = ['label' => '✨ Direkomendasikan', 'tone' => 'blue'];
                } elseif ($minDiff <= 30) {
                    $score += 25;
                } elseif ($minDiff > 45) {
                    $score -= 20;
                    $badges[] = ['label' => '⚠️ Selisih >45 hari', 'tone' => 'amber'];
                }
            }

            $doc['aju_date_label'] = $ajuDateLabel;
            $doc['aju_date_sort'] = $ajuDate ? $ajuDate->format('Y-m-d') : '0000-00-00';
            $doc['match_score'] = $score;
            $doc['match_badges'] = $badges;
            $ranked[] = $doc;
        }

        usort($ranked, function ($a, $b) {
            if (($b['match_score'] ?? 0) !== ($a['match_score'] ?? 0)) {
                return ($b['match_score'] ?? 0) <=> ($a['match_score'] ?? 0);
            }
            return strcmp((string) ($b['aju_date_sort'] ?? ''), (string) ($a['aju_date_sort'] ?? ''));
        });

        return [
            'docs'              => $ranked,
            'hidden_used_count' => $hiddenUsed,
        ];
    }

    /**
     * Tarik status terbaru dari ceisa.m2b.co.id berdasarkan Nomor Aju (26 digit) & simpan ke Shipment.
     *
     * @return array{ok: bool, message: string, warning?: string|null, data?: array}
     */
    public function pullByNomorAju(Shipment $shipment, string $nomorAju, bool $liveRefresh = true): array
    {
        $cleanAju = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim($nomorAju)));
        if ($cleanAju === '') {
            return ['ok' => false, 'message' => 'Nomor Aju wajib diisi.'];
        }

        $validation = $this->validateAjuForShipment($shipment, $cleanAju);
        if (!$validation['ok']) {
            return ['ok' => false, 'message' => $validation['message'] ?? 'Nomor Aju tidak sesuai dengan shipment ini.'];
        }

        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'CEISA Bridge belum dikonfigurasi di server (.env CEISA_BRIDGE_SECRET).'];
        }

        $baseUrl = rtrim((string) config('services.ceisa_bridge.base_url'), '/');
        $secret = trim((string) config('services.ceisa_bridge.secret'));

        try {
            $resp = Http::timeout(20)
                ->withHeaders([
                    'X-M2B-Bridge-Secret' => $secret,
                    'Accept'              => 'application/json',
                ])
                ->get("{$baseUrl}/api/bridge/documents/{$cleanAju}", [
                    'live' => $liveRefresh ? 1 : 0,
                ]);

            if ($resp->status() === 404) {
                return ['ok' => false, 'message' => "Nomor Aju {$cleanAju} belum ditemukan di ceisa.m2b.co.id."];
            }

            if (!$resp->successful()) {
                $err = $resp->json('message') ?: ('HTTP ' . $resp->status());
                return ['ok' => false, 'message' => 'Gagal menghubungi CEISA Bridge: ' . $err];
            }

            $docData = (array) $resp->json('data', []);
            if (empty($docData)) {
                return ['ok' => false, 'message' => 'Respon CEISA Bridge kosong.'];
            }

            $this->applySnapshotToShipment($shipment, $docData);

            return [
                'ok'      => true,
                'message' => 'Status CEISA 4.0 berhasil disinkronkan (' . ($docData['status_label'] ?? $docData['status'] ?? 'OK') . ').',
                'warning' => $validation['warning'] ?? null,
                'data'    => $docData,
            ];
        } catch (\Throwable $e) {
            Log::warning('CeisaBridgeService::pullByNomorAju failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Koneksi ke ceisa.m2b.co.id gagal/timeout.'];
        }
    }

    /**
     * Tangani push webhook status otomatis dari ceisa.m2b.co.id -> update Shipment yang cocok.
     */
    public function applyIncomingPush(array $docData): ?Shipment
    {
        $nomorAju = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim((string) ($docData['nomor_aju'] ?? ''))));
        if ($nomorAju === '' || !Schema::hasColumn('shipments', 'ceisa_nomor_aju')) {
            return null;
        }

        $shipment = Shipment::query()
            ->where('ceisa_nomor_aju', $nomorAju)
            ->orWhere('customs_reference_number', $nomorAju)
            ->latest('id')
            ->first();

        if (!$shipment) {
            return null;
        }

        $this->applySnapshotToShipment($shipment, $docData);
        return $shipment;
    }

    public function applySnapshotToShipment(Shipment $shipment, array $docData): void
    {
        $nomorAju = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim((string) ($docData['nomor_aju'] ?? $shipment->ceisa_nomor_aju ?? ''))));
        $jalurRaw = strtolower(trim((string) ($docData['jalur'] ?? '')));
        $statusRaw = trim((string) ($docData['status_label'] ?? $docData['status'] ?? ''));

        $oldStatus = trim((string) ($shipment->ceisa_status ?? ''));
        $oldNopen = trim((string) ($shipment->ceisa_nomor_daftar ?? ''));
        $oldLane = trim((string) ($shipment->lane_status ?? ''));
        $oldPayload = is_array($shipment->ceisa_payload) ? $shipment->ceisa_payload : [];

        $newStatus = $statusRaw ?: $oldStatus;
        $newNopen = trim((string) ($docData['nomor_daftar'] ?? $oldNopen));
        $newLane = $oldLane;
        if (in_array($jalurRaw, ['merah', 'red', 'jm'], true)) {
            $newLane = 'red';
        } elseif (in_array($jalurRaw, ['hijau', 'green', 'jh'], true)) {
            $newLane = 'hijau' === $jalurRaw ? 'green' : 'green';
        }

        // Deteksi perubahan nyata status/jalur/nopen CEISA untuk notifikasi lonceng admin
        $hasChanged = (strtoupper($oldStatus) !== strtoupper($newStatus) && $newStatus !== '')
            || ($oldNopen !== $newNopen && $newNopen !== '')
            || ($oldLane !== $newLane && $newLane !== '');

        if ($hasChanged) {
            $docData['_change'] = [
                'from_status' => $oldStatus ?: null,
                'to_status'   => $newStatus,
                'from_lane'   => $oldLane ?: null,
                'to_lane'     => $newLane ?: null,
                'nopen'       => $newNopen ?: null,
                'changed_at'  => now()->toIso8601String(),
                'read_by'     => [],
            ];
        } elseif (!empty($oldPayload['_change'])) {
            // Pertahankan info perubahan terakhir & daftar user yang sudah membaca
            $docData['_change'] = $oldPayload['_change'];
        }

        $updates = [
            'ceisa_nomor_aju'      => $nomorAju ?: $shipment->ceisa_nomor_aju,
            'ceisa_doc_type'       => $docData['doc_type'] ?? $shipment->ceisa_doc_type,
            'ceisa_nomor_daftar'   => $newNopen ?: $shipment->ceisa_nomor_daftar,
            'ceisa_status'         => $newStatus ?: $shipment->ceisa_status,
            'ceisa_last_synced_at' => now(),
            'ceisa_payload'        => $docData,
        ];

        // Petakan Jalur CEISA (hijau/merah/kuning) ke lane_status Portal M2B secara otomatis
        if (in_array($jalurRaw, ['merah', 'red', 'jm'], true)) {
            $updates['lane_status'] = 'red';
        } elseif (in_array($jalurRaw, ['hijau', 'green', 'jh'], true)) {
            $updates['lane_status'] = 'green';
        }

        $shipment->update($updates);

        if ($hasChanged) {
            $this->dispatchStatusChangeAlerts($shipment, $oldStatus, $newStatus, $newNopen);
        }

        try {
            ActivityLog::record(
                'Shipment',
                'CEISA_SYNC',
                $shipment->awb_number ?: ('#' . $shipment->id),
                sprintf(
                    'Sinkronisasi CEISA 4.0 (%s · Aju %s): Status=%s%s%s',
                    $updates['ceisa_doc_type'] ?: 'PIB/PEB',
                    $updates['ceisa_nomor_aju'] ?: '-',
                    $updates['ceisa_status'] ?: '-',
                    $updates['ceisa_nomor_daftar'] ? (' · Nopen ' . $updates['ceisa_nomor_daftar']) : '',
                    isset($updates['lane_status']) ? (' · Jalur ' . strtoupper($updates['lane_status'])) : ''
                )
            );
        } catch (\Throwable $e) {
            // Non-blocking audit log
        }
    }

    /**
     * Kirim notifikasi Web Push (iPhone/Android staf) + Telegram saat status CEISA berubah.
     */
    protected function dispatchStatusChangeAlerts(Shipment $shipment, string $oldStatus, string $newStatus, string $nopen): void
    {
        $docType = strtoupper((string) ($shipment->ceisa_doc_type ?: 'BC20/30'));
        $upper = strtoupper($newStatus);
        $icon = '🛃';
        if (str_contains($upper, 'SPPB') || str_contains($upper, 'NPE')) {
            $icon = '✅';
        } elseif (str_contains($upper, 'SPJM') || str_contains($upper, 'REJECT') || str_contains($upper, 'NPBL')) {
            $icon = '🔴';
        } elseif (str_contains($upper, 'BILLING')) {
            $icon = '💳';
        }

        $awb = $shipment->awb_number ?: ('#' . $shipment->id);
        $cust = $shipment->customer?->company_name ?? '-';
        $transition = $oldStatus !== '' ? "{$oldStatus} → {$newStatus}" : $newStatus;
        $nopenPart = $nopen !== '' ? " · Nopen {$nopen}" : '';

        $title = "{$icon} CEISA {$docType}: {$newStatus}";
        $body = "#{$awb} ({$cust}) · {$transition}{$nopenPart}";
        $url = '/admin/shipments/' . $shipment->id;

        try {
            app(WebPushService::class)->sendToInternalStaff([
                'title'       => $title,
                'body'        => $body,
                'url'         => $url,
                'tag'         => 'm2b-ceisa-' . $shipment->id,
                'badge_count' => 1,
            ]);
        } catch (\Throwable $e) {
            Log::warning('CeisaBridgeService WebPush alert failed: ' . $e->getMessage());
        }

        try {
            app(TelegramAlertService::class)->sendInternalAlert($title, $body, $url);
        } catch (\Throwable $e) {
            Log::warning('CeisaBridgeService Telegram alert failed: ' . $e->getMessage());
        }
    }

    /**
     * Unduh PDF resmi CEISA 4.0 (respon | billing | formulir) melalui jembatan aman ceisa.m2b.co.id.
     *
     * @return array{ok: bool, body?: string, filename?: string, message?: string}
     */
    public function downloadPdf(string $nomorAju, string $kind, array $params = []): array
    {
        $cleanAju = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim($nomorAju)));
        if ($cleanAju === '' || !in_array($kind, ['respon', 'billing', 'formulir'], true)) {
            return ['ok' => false, 'message' => 'Parameter Nomor Aju atau jenis PDF tidak valid.'];
        }

        if (!$this->isConfigured()) {
            return ['ok' => false, 'message' => 'CEISA Bridge belum dikonfigurasi di server.'];
        }

        $baseUrl = rtrim((string) config('services.ceisa_bridge.base_url'), '/');
        $secret = trim((string) config('services.ceisa_bridge.secret'));

        try {
            $resp = Http::timeout(25)
                ->withHeaders([
                    'X-M2B-Bridge-Secret' => $secret,
                    'Accept'              => 'application/pdf, application/json',
                ])
                ->get("{$baseUrl}/api/bridge/documents/{$cleanAju}/pdf/{$kind}", array_filter($params));

            $contentType = strtolower((string) $resp->header('Content-Type'));
            if (!$resp->successful() || !str_contains($contentType, 'pdf')) {
                $msg = $resp->json('message') ?: ('PDF resmi tidak tersedia (HTTP ' . $resp->status() . ').');
                return ['ok' => false, 'message' => $msg];
            }

            $filename = match ($kind) {
                'respon'   => "CEISA-Respon-{$cleanAju}.pdf",
                'billing'  => "CEISA-Billing-{$cleanAju}.pdf",
                'formulir' => "CEISA-Formulir-{$cleanAju}.pdf",
                default    => "CEISA-{$cleanAju}.pdf",
            };

            return [
                'ok'       => true,
                'body'     => $resp->body(),
                'filename' => $filename,
            ];
        } catch (\Throwable $e) {
            Log::warning('CeisaBridgeService::downloadPdf failed: ' . $e->getMessage());
            return ['ok' => false, 'message' => 'Gagal mengunduh PDF CEISA: ' . $e->getMessage()];
        }
    }

    public const CUSTOMS_OFFICES = [
        '010700' => '010700 — KPPBC TMP Belawan',
        '010100' => '010100 — KPPBC TMP B Kualanamu',
        '010800' => '010800 — KPPBC TMP B Medan',
        '011200' => '011200 — KPPBC TMP C Kuala Tanjung',
        '020400' => '020400 — KPU BC Tipe B Batam',
        '020100' => '020100 — KPPBC TMP B Pekanbaru',
        '020200' => '020200 — KPPBC TMP B Dumai',
        '030100' => '030100 — KPPBC TMP B Palembang',
        '040300' => '040300 — KPU BC Tipe A Tanjung Priok',
        '050100' => '050100 — KPU BC Tipe C Soekarno-Hatta',
        '040400' => '040400 — KPPBC TMP A Marunda',
        '050900' => '050900 — KPPBC TMP Cikarang',
        '060100' => '060100 — KPPBC TMP Tanjung Emas',
        '070100' => '070100 — KPPBC TMP Tanjung Perak',
        '070500' => '070500 — KPPBC TMP Juanda',
        '080100' => '080100 — KPPBC TMP Ngurah Rai',
        '110100' => '110100 — KPPBC TMP B Makassar',
    ];

    /**
     * Cek BC 1.1 Inward Manifest secara mandiri (tanpa wajib terikat ke 1 shipment).
     *
     * @return array{ok: bool, found: bool, message: string, data?: array}
     */
    public function queryBc11Standalone(
        string $blNo,
        string $blDate,
        string $officeCode = '010700',
        ?string $consigneeName = null
    ): array {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'found' => false, 'message' => 'CEISA Bridge belum dikonfigurasi di server.'];
        }

        $cleanBl = trim($blNo);
        $cleanDate = trim($blDate);
        $cleanOffice = preg_replace('/[^0-9]/', '', $officeCode) ?: '010700';

        if ($cleanBl === '' || $cleanDate === '') {
            return ['ok' => false, 'found' => false, 'message' => 'Nomor B/L (atau AWB) dan Tanggal B/L wajib diisi.'];
        }

        $baseUrl = rtrim((string) config('services.ceisa_bridge.base_url'), '/');
        $secret  = trim((string) config('services.ceisa_bridge.secret'));
        $namaClean = trim((string) preg_replace('/^(PT\.?|CV\.?|UD\.?)\s+/i', '', trim((string) $consigneeName)));

        try {
            $resp = Http::timeout(25)
                ->withHeaders([
                    'X-M2B-Bridge-Secret' => $secret,
                    'Accept'              => 'application/json',
                ])
                ->get("{$baseUrl}/api/bridge/bc11", array_filter([
                    'noHostBl'   => $cleanBl,
                    'tglHostBl'  => $cleanDate,
                    'kodeKantor' => $cleanOffice,
                    'nama'       => $namaClean !== '' ? $namaClean : null,
                ]));

            $json = $resp->json();
            if (!$resp->successful() || !is_array($json)) {
                return ['ok' => false, 'found' => false, 'message' => data_get($json, 'message') ?: ('CEISA Bridge HTTP ' . $resp->status())];
            }

            $data  = is_array($json['data'] ?? null) ? $json['data'] : [];
            $found = !empty($json['found']) && !empty($data['noBc11']);

            return [
                'ok'      => true,
                'found'   => $found,
                'message' => (string) ($json['message'] ?? ($found ? 'BC 1.1 Terbit!' : 'BC 1.1 belum ditemukan.')),
                'data'    => $data,
            ];
        } catch (\Throwable $e) {
            Log::warning('CeisaBridgeService::queryBc11Standalone failed: ' . $e->getMessage());
            return ['ok' => false, 'found' => false, 'message' => 'Gagal menghubungi CEISA Bridge: ' . $e->getMessage()];
        }
    }

    /**
     * Cek BC 1.1 Inward Manifest live ke DJBC (/v2/openapi/manifes-bc11) melalui ceisa.m2b.co.id
     * dan simpan hasilnya ke kolom bc11_* pada Shipment + kirim notifikasi iPhone/Lonceng bila baru terbit.
     *
     * @return array{ok: bool, found: bool, newly_issued?: bool, message: string, data?: array}
     */
    public function syncBc11ForShipment(
        Shipment $shipment,
        string $blNo,
        string $blDate,
        string $officeCode = '010700',
        ?string $consigneeName = null
    ): array {
        if (!$this->isConfigured()) {
            return ['ok' => false, 'found' => false, 'message' => 'CEISA Bridge belum dikonfigurasi di server.'];
        }

        $cleanBl = trim($blNo);
        $cleanDate = trim($blDate);
        $cleanOffice = preg_replace('/[^0-9]/', '', $officeCode) ?: '010700';

        if ($cleanBl === '' || $cleanDate === '') {
            return ['ok' => false, 'found' => false, 'message' => 'Nomor B/L (atau AWB) dan Tanggal B/L wajib diisi untuk cek BC 1.1.'];
        }

        $baseUrl = rtrim((string) config('services.ceisa_bridge.base_url'), '/');
        $secret  = trim((string) config('services.ceisa_bridge.secret'));
        $nama    = trim((string) ($consigneeName ?: ($shipment->consignee_name ?: $shipment->customer?->company_name ?: '')));
        // Hilangkan awalan PT./CV. agar lebih cocok dengan manifest DJBC
        $namaClean = trim((string) preg_replace('/^(PT\.?|CV\.?|UD\.?)\s+/i', '', $nama));

        try {
            $resp = Http::timeout(25)
                ->withHeaders([
                    'X-M2B-Bridge-Secret' => $secret,
                    'Accept'              => 'application/json',
                ])
                ->get("{$baseUrl}/api/bridge/bc11", array_filter([
                    'noHostBl'   => $cleanBl,
                    'tglHostBl'  => $cleanDate,
                    'kodeKantor' => $cleanOffice,
                    'nama'       => $namaClean !== '' ? $namaClean : null,
                ]));

            $json = $resp->json();
            if (!$resp->successful() || !is_array($json)) {
                $errMsg = data_get($json, 'message') ?: ('CEISA Bridge HTTP ' . $resp->status());
                return ['ok' => false, 'found' => false, 'message' => $errMsg];
            }

            $data  = is_array($json['data'] ?? null) ? $json['data'] : [];
            $found = !empty($json['found']) && !empty($data['noBc11']);
            $wasIssued = $shipment->bc11_status === 'issued' && filled($shipment->bc11_number);

            $parseDate = static function (?string $raw): ?string {
                if (empty($raw)) return null;
                try {
                    if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', trim($raw), $m)) {
                        return "{$m[3]}-{$m[2]}-{$m[1]}";
                    }
                    return \Carbon\Carbon::parse($raw)->toDateString();
                } catch (\Throwable) {
                    return null;
                }
            };

            $updates = [
                'bc11_bl_no'           => $cleanBl,
                'bc11_bl_date'         => $parseDate($cleanDate),
                'bc11_office_code'     => $cleanOffice,
                'bc11_last_checked_at' => now(),
                'bc11_payload'         => $data,
                'bc11_status'          => $found ? 'issued' : 'not_found',
            ];

            if ($found) {
                $updates['bc11_number']       = trim((string) ($data['noBc11'] ?? ''));
                $updates['bc11_date']         = $parseDate($data['tglBc11'] ?? null);
                $updates['bc11_pos']          = trim((string) ($data['noPos'] ?? '')) ?: null;
                $updates['bc11_tps_code']     = trim((string) ($data['kodeGudang'] ?? '')) ?: null;
                $updates['bc11_vessel_name']  = trim((string) ($data['namaSaranaPengangkut'] ?? '')) ?: null;
                $updates['bc11_voyage_no']    = trim((string) ($data['noVoyage'] ?? '')) ?: null;
                $updates['bc11_arrival_date'] = $parseDate($data['tglTiba'] ?? null);
            }

            $shipment->update($updates);
            $shipment->refresh();

            $newlyIssued = $found && !$wasIssued;
            if ($newlyIssued && $shipment->bc11_notified_at === null) {
                $shipment->update(['bc11_notified_at' => now()]);
                $this->notifyBc11Issued($shipment);
            }

            return [
                'ok'           => true,
                'found'        => $found,
                'newly_issued' => $newlyIssued,
                'message'      => (string) ($json['message'] ?? ($found ? 'BC 1.1 Terbit!' : 'BC 1.1 belum ditemukan.')),
                'data'         => $data,
            ];
        } catch (\Throwable $e) {
            Log::warning('CeisaBridgeService::syncBc11ForShipment failed: ' . $e->getMessage());
            return ['ok' => false, 'found' => false, 'message' => 'Gagal menghubungi CEISA Bridge: ' . $e->getMessage()];
        }
    }

    /**
     * Kirim notifikasi lonceng + suara iPhone (Web Push) + Telegram saat BC 1.1 resmi terbit.
     */
    protected function notifyBc11Issued(Shipment $shipment): void
    {
        $ref = $shipment->awb_number ?: ('#' . $shipment->id);
        $cust = $shipment->customer?->company_name ?: 'Customer';
        $noBc = $shipment->bc11_number ?: '-';
        $pos  = $shipment->bc11_pos ?: '-';
        $tps  = $shipment->bc11_tps_code ?: '-';

        $title = "🟢 BC 1.1 Terbit · {$ref}";
        $body  = "{$cust} — No. BC 1.1: {$noBc} (Pos {$pos}, TPS {$tps}). Silakan segera submit PIB!";
        $url   = "/admin/shipments/{$shipment->id}";

        try {
            if (Schema::hasTable('notifications')) {
                $staffIds = \App\Models\User::where(function ($q) {
                    $q->whereIn('role', ['super_admin', 'director', 'admin', 'manager', 'supervisor', 'staff_operations', 'staff_ppjk', 'staff_documentation']);
                })->pluck('id');

                foreach ($staffIds as $uid) {
                    \App\Models\Notification::create([
                        'user_id' => $uid,
                        'type'    => 'ceisa_bc11_issued',
                        'title'   => $title,
                        'message' => $body,
                        'link'    => $url,
                        'is_read' => false,
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::warning('BC 1.1 bell notification failed: ' . $e->getMessage());
        }

        try {
            app(WebPushService::class)->sendToInternalStaff([
                'title' => $title,
                'body'  => $body,
                'url'   => $url,
                'tag'   => 'm2b-bc11-' . $shipment->id,
            ]);
        } catch (\Throwable $e) {
            Log::warning('BC 1.1 WebPush failed: ' . $e->getMessage());
        }

        try {
            app(TelegramAlertService::class)->sendRawMessage("<b>{$title}</b>\n{$body}\n🔗 https://portal.m2b.co.id{$url}");
        } catch (\Throwable $e) {
            Log::warning('BC 1.1 Telegram alert failed: ' . $e->getMessage());
        }
    }
}
