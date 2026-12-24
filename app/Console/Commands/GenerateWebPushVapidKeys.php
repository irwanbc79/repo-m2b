<?php

namespace App\Console\Commands;

use App\Services\WebPushService;
use Illuminate\Console\Command;

class GenerateWebPushVapidKeys extends Command
{
    protected $signature = 'webpush:generate-vapid';
    protected $description = 'Generate pasangan kunci VAPID (P-256) untuk Web Push Notification PWA iPhone/Android';

    public function handle(): int
    {
        $keys = WebPushService::generateVapidKeys();

        $this->info('Salin variabel berikut ke file .env:');
        $this->newLine();
        $this->line('WEBPUSH_VAPID_PUBLIC_KEY=' . $keys['public']);
        $this->line('WEBPUSH_VAPID_PRIVATE_KEY=' . $keys['private']);
        $this->line('WEBPUSH_VAPID_SUBJECT=mailto:sales@m2b.co.id');
        $this->newLine();

        return self::SUCCESS;
    }
}
