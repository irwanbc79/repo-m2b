<?php

namespace App\Services;

use App\Models\MoraLeadNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TelegramAlertService
{
    public function isConfigured(): bool
    {
        return filled(config('services.telegram.bot_token'))
            && filled(config('services.telegram.chat_id'));
    }

    /**
     * Kirim notifikasi chat WhatsApp masuk ke Grup Telegram internal M2B.
     */
    public function notifyIncomingWhatsApp(
        ?MoraLeadNotification $lead,
        string $senderName,
        string $phone,
        string $messageBody
    ): bool {
        if (!$this->isConfigured()) {
            return false;
        }

        $token = trim((string) config('services.telegram.bot_token'));
        $chatId = trim((string) config('services.telegram.chat_id'));

        $safeSender = e($senderName ?: ('+' . $phone));
        $safePhone = e($phone);
        $safeBody = e(Str::limit(trim($messageBody) !== '' ? $messageBody : '[Pesan Media]', 300));
        $picName = $lead?->assignee?->name ? e($lead->assignee->name) : '⚠️ Belum ada PIC';
        $leadUrl = rtrim((string) config('app.url', 'https://portal.m2b.co.id'), '/')
            . '/admin/mora-leads'
            . ($lead ? '?lead=' . $lead->id : '');

        $text = "💬 <b>Chat WA Baru Masuk (M2B)</b>\n"
            . "👤 <b>{$safeSender}</b> (<code>+{$safePhone}</code>)\n"
            . "🏷 PIC: <b>{$picName}</b>\n"
            . "📝 {$safeBody}\n\n"
            . "👉 <a href=\"{$leadUrl}\">Buka &amp; Balas di Portal M2B</a>";

        return $this->sendHtml($text);
    }

    /**
     * Kirim pesan HTML umum ke Grup Telegram internal M2B (CEISA, Booking, Quotation, TTD).
     */
    public function sendInternalAlert(string $title, string $body, string $relativeUrl = '/admin/dashboard'): bool
    {
        if (!$this->isConfigured()) {
            return false;
        }

        $fullUrl = rtrim((string) config('app.url', 'https://portal.m2b.co.id'), '/') . '/' . ltrim($relativeUrl, '/');
        $text = "<b>" . e($title) . "</b>\n"
            . e($body) . "\n\n"
            . "👉 <a href=\"{$fullUrl}\">Buka di Portal M2B</a>";

        return $this->sendHtml($text);
    }

    protected function sendHtml(string $text): bool
    {
        $token = trim((string) config('services.telegram.bot_token'));
        $chatId = trim((string) config('services.telegram.chat_id'));

        try {
            $resp = Http::timeout(8)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id'                  => $chatId,
                'text'                     => $text,
                'parse_mode'               => 'HTML',
                'disable_web_page_preview' => true,
            ]);

            if (!$resp->successful()) {
                Log::warning('TelegramAlertService: sendMessage failed', [
                    'status' => $resp->status(),
                    'body'   => Str::limit($resp->body(), 300),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('TelegramAlertService exception: ' . $e->getMessage());
            return false;
        }
    }
}
