<?php

namespace App\Console\Commands;

use App\Services\BiExchangeRateService;
use App\Services\FreightRateHarvesterService;
use Illuminate\Console\Command;

class ScanFreightRateEmails extends Command
{
    protected $signature = 'freight:scan-rates {--limit=15 : Maksimal email kandidat yang diproses AI per run} {--days=60 : Rentang hari inbox yang dipindai} {--refresh-bi : Sekaligus perbarui Kurs Jual Bank Indonesia}';

    protected $description = 'Pindai inbox email shipping line/agent dan ekstrak freight rate otomatis via MORA AI + perbarui Kurs BI.';

    public function handle(FreightRateHarvesterService $harvester, BiExchangeRateService $biService): int
    {
        if ($this->option('refresh-bi')) {
            $bi = $biService->syncFromBankIndonesia();
            $this->info('Kurs BI: ' . ($bi['message'] ?? 'selesai'));
        }

        $limit = max(1, min(50, (int) $this->option('limit')));
        $days  = max(1, min(180, (int) $this->option('days')));

        $this->info("Memindai email kandidat freight rate (limit={$limit}, days={$days})...");
        $res = $harvester->scanRecentEmails($limit, $days);

        $this->info("Selesai! Diproses AI: {$res['scanned']} | Email rate valid: {$res['extracted_emails']} | Rute disimpan: {$res['rates_saved']} | Dilewati non-rate: {$res['skipped']}");

        if (!empty($res['errors'])) {
            foreach ($res['errors'] as $err) {
                $this->warn('  - ' . $err);
            }
        }

        return self::SUCCESS;
    }
}
