<?php

namespace App\Console\Commands;

use App\Models\Shipment;
use App\Services\CeisaBridgeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SyncBc11ActiveImports extends Command
{
    protected $signature = 'ceisa:sync-bc11 {--limit=20 : Maksimal shipment impor yang dicek per run}';

    protected $description = 'Auto-polling BC 1.1 Inward Manifest ke CEISA 4.0 untuk shipment impor aktif yang sudah punya No. B/L & Tgl B/L namun belum terbit BC 1.1.';

    public function handle(CeisaBridgeService $bridge): int
    {
        if (!$bridge->isConfigured() || !Schema::hasColumn('shipments', 'bc11_bl_no')) {
            $this->info('CEISA Bridge atau kolom BC 1.1 belum siap.');
            return self::SUCCESS;
        }

        $shipments = Shipment::with('customer')
            ->where('service_type', 'import')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('bc11_bl_no')
            ->where('bc11_bl_no', '!=', '')
            ->whereNotNull('bc11_bl_date')
            ->where(function ($q) {
                $q->whereNull('bc11_status')->orWhere('bc11_status', '!=', 'issued');
            })
            ->orderBy('bc11_last_checked_at')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        $checked = 0;
        $issued  = 0;

        foreach ($shipments as $s) {
            $checked++;
            $res = $bridge->syncBc11ForShipment(
                $s,
                (string) $s->bc11_bl_no,
                $s->bc11_bl_date->toDateString(),
                (string) ($s->bc11_office_code ?: '020100')
            );
            if (!empty($res['found'])) {
                $issued++;
                $this->info("  [TERBIT] {$s->awb_number}: {$res['message']}");
            }
        }

        $this->info("Selesai cek BC 1.1: {$checked} shipment diperiksa, {$issued} terbit baru.");
        return self::SUCCESS;
    }
}
