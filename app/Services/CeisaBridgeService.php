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
     * Tarik status terbaru dari ceisa.m2b.co.id berdasarkan Nomor Aju (26 digit) & simpan ke Shipment.
     *
     * @return array{ok: bool, message: string, data?: array}
     */
    public function pullByNomorAju(Shipment $shipment, string $nomorAju, bool $liveRefresh = true): array
    {
        $cleanAju = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim($nomorAju)));
        if ($cleanAju === '') {
            return ['ok' => false, 'message' => 'Nomor Aju wajib diisi.'];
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

        $updates = [
            'ceisa_nomor_aju'      => $nomorAju ?: $shipment->ceisa_nomor_aju,
            'ceisa_doc_type'       => $docData['doc_type'] ?? $shipment->ceisa_doc_type,
            'ceisa_nomor_daftar'   => $docData['nomor_daftar'] ?? $shipment->ceisa_nomor_daftar,
            'ceisa_status'         => $statusRaw ?: $shipment->ceisa_status,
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
}
