<?php

namespace App\Console\Commands;

use App\Models\Shipment;
use App\Services\CeisaBridgeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SyncActiveCeisaShipments extends Command
{
    protected $signature = 'ceisa:sync-active-shipments {--limit=25 : Maksimum shipment per siklus} {--all : Ikutkan shipment yang sudah SPPB/NPE}';

    protected $description = 'Tarik otomatis update status CEISA 4.0 untuk shipment berjalan yang sudah tertaut Nomor Aju';

    public function handle(CeisaBridgeService $bridge): int
    {
        if (!$bridge->isConfigured()) {
            $this->warn('CEISA Bridge belum dikonfigurasi (.env CEISA_BRIDGE_SECRET).');
            return self::SUCCESS;
        }

        if (!Schema::hasColumn('shipments', 'ceisa_nomor_aju')) {
            return self::SUCCESS;
        }

        $query = Shipment::query()
            ->whereNotNull('ceisa_nomor_aju')
            ->where('ceisa_nomor_aju', '!=', '')
            ->whereNotIn('status', ['completed', 'cancel', 'cancelled'])
            ->orderBy('ceisa_last_synced_at', 'asc');

        if (!$this->option('all')) {
            $query->where(function ($q) {
                $q->whereNull('ceisa_status')
                    ->orWhere(function ($sub) {
                        $sub->where('ceisa_status', 'not like', '%SPPB%')
                            ->where('ceisa_status', 'not like', '%NPE%');
                    });
            });
        }

        $shipments = $query->limit((int) $this->option('limit'))->get();
        if ($shipments->isEmpty()) {
            $this->info('Tidak ada shipment aktif tertaut CEISA yang perlu disinkronkan.');
            return self::SUCCESS;
        }

        $okCount = 0;
        $failCount = 0;

        foreach ($shipments as $shipment) {
            try {
                $res = $bridge->pullByNomorAju($shipment, (string) $shipment->ceisa_nomor_aju, true);
                if ($res['ok']) {
                    $okCount++;
                    $this->line("OK  #{$shipment->id} ({$shipment->awb_number}): {$res['message']}");
                } else {
                    $failCount++;
                    $this->warn("SKIP #{$shipment->id} ({$shipment->awb_number}): {$res['message']}");
                }
            } catch (\Throwable $e) {
                $failCount++;
                $this->error("ERR #{$shipment->id}: {$e->getMessage()}");
            }
        }

        $this->info("Selesai sync CEISA aktif: {$okCount} berhasil, {$failCount} dilewati/gagal.");
        return self::SUCCESS;
    }
}
