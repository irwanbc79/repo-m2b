<?php

namespace App\Console\Commands;

use App\Services\CeisaTrackingAnalyticsService;
use App\Services\TelegramAlertService;
use App\Services\WebPushService;
use Illuminate\Console\Command;

/**
 * Pengingat harian (0 kredit API!) untuk kontainer bongkar yang masuk Hari ke-5+ Free Time Demurrage.
 */
class CheckDemurrageAlerts extends Command
{
    protected $signature = 'tracking:check-demurrage-alerts';

    protected $description = 'Kirim notifikasi Web Push iPhone & Telegram untuk kontainer yang masuk zona waspada/kritis Free Time Demurrage (0 kredit API)';

    public function handle(CeisaTrackingAnalyticsService $analytics): int
    {
        $data = $analytics->build(now()->startOfMonth(), now()->endOfDay(), false);
        $risky = $data['demurrageRadar']->whereIn('severity', ['warning', 'critical'])->values();

        if ($risky->isEmpty()) {
            $this->info('Tidak ada kontainer pada zona waspada/kritis demurrage.');
            return self::SUCCESS;
        }

        foreach ($risky as $r) {
            $icon = $r['severity'] === 'critical' ? '🔴' : '🟡';
            $title = "{$icon} Demurrage Hari ke-{$r['days_elapsed']}/{$r['free_time_days']}: {$r['container_no']}";
            $body = "#{$r['awb_number']} ({$r['customer_name']}) di {$r['pod_name']} · CEISA: {$r['ceisa_status']}";
            $url = '/admin/shipments/' . $r['shipment_id'];

            try {
                app(WebPushService::class)->sendToInternalStaff([
                    'title'       => $title,
                    'body'        => $body,
                    'url'         => $url,
                    'tag'         => 'm2b-demurrage-' . $r['shipment_id'] . '-' . now()->format('Ymd'),
                    'badge_count' => $risky->count(),
                ]);
            } catch (\Throwable) {
            }

            try {
                app(TelegramAlertService::class)->sendInternalAlert($title, $body, $url);
            } catch (\Throwable) {
            }

            $this->line("ALERTED {$title} — {$body}");
        }

        $this->info("Selesai mengirim {$risky->count()} alert demurrage.");
        return self::SUCCESS;
    }
}
