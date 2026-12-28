<?php

namespace App\Services;

use App\Models\MoraLeadNotification;
use App\Models\WaDevice;
use App\Models\WaMessage;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class WhatsAppCloudService
{
    public function isConfigured(): bool
    {
        if (!config('whatsapp.enabled') || !filled(config('whatsapp.access_token'))) {
            return false;
        }

        if (config('whatsapp.provider', 'meta') === 'apicoid') {
            return true;
        }

        if (filled(config('whatsapp.phone_number_id'))) {
            return true;
        }

        try {
            return Schema::hasTable('wa_devices') && WaDevice::where('is_active', true)->exists();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Normalisasi nomor HP Indonesia menjadi format digit internasional (628...).
     */
    public function normalizePhone(?string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);
        if ($digits === '') {
            return '';
        }
        if (str_starts_with($digits, '0')) {
            return '62' . substr($digits, 1);
        }
        if (str_starts_with($digits, '8')) {
            return '62' . $digits;
        }

        return $digits;
    }

    /**
     * Verifikasi signature HMAC-SHA256 dari Meta (X-Hub-Signature-256) maupun Api.co.id (X-Webhook-Signature).
     * Jika WHATSAPP_APP_SECRET tidak diisi, kembalikan true (untuk dev/staging).
     */
    public function verifySignature(string $rawBody, ?string $signatureHeader): bool
    {
        $secret = (string) config('whatsapp.app_secret', '');
        if ($secret === '') {
            return true;
        }
        if (empty($signatureHeader)) {
            return false;
        }

        $provided = trim($signatureHeader);
        $rawHmac = hash_hmac('sha256', $rawBody, $secret);

        if (str_starts_with($provided, 'sha256=')) {
            return hash_equals('sha256=' . $rawHmac, $provided);
        }

        return hash_equals($rawHmac, $provided);
    }

    /**
     * Resolve Phone Number ID & WaDevice yang dipakai untuk kirim pesan keluar.
     */
    protected function resolveOutboundDevice(?MoraLeadNotification $lead = null, ?WaDevice $explicitDevice = null): array
    {
        $device = $explicitDevice;

        if (!$device && $lead?->wa_device_id) {
            $device = WaDevice::where('id', $lead->wa_device_id)->where('is_active', true)->first();
        }
        if (!$device && Schema::hasTable('wa_devices')) {
            $device = WaDevice::where('is_primary', true)->where('is_active', true)->first()
                ?? WaDevice::where('is_active', true)->first();
        }

        $phoneNumberId = $device?->phone_number_id ?: (string) config('whatsapp.phone_number_id', '');

        return [$device, $phoneNumberId];
    }

    /**
     * Kirim pesan teks keluar via Meta WhatsApp Cloud API (mendukung multi-number wa_devices).
     */
    public function sendText(
        string $toPhone,
        string $body,
        ?MoraLeadNotification $lead = null,
        ?int $sentByUserId = null,
        ?WaDevice $explicitDevice = null,
        ?WaMessage $replyTo = null
    ): WaMessage {
        $normalized = $this->normalizePhone($toPhone);
        if ($normalized === '') {
            throw new \InvalidArgumentException('Nomor WhatsApp tujuan tidak valid.');
        }

        $body = trim($body);
        if ($body === '') {
            throw new \InvalidArgumentException('Isi pesan tidak boleh kosong.');
        }

        if (!$this->isConfigured()) {
            throw new \RuntimeException('Meta WhatsApp Cloud API belum diaktifkan di .env.');
        }

        [$device, $phoneId] = $this->resolveOutboundDevice($lead, $explicitDevice);
        $provider = (string) config('whatsapp.provider', 'meta');

        if ($provider !== 'apicoid' && $phoneId === '') {
            throw new \RuntimeException('Phone Number ID WhatsApp belum dikonfigurasi.');
        }

        $token = config('whatsapp.access_token');

        if ($provider === 'apicoid') {
            $baseUrl = rtrim((string) config('whatsapp.apicoid_base_url', 'https://chat.api.co.id'), '/');
            $payload = [
                'phone_number' => $normalized,
                'channel'      => 'whatsapp',
                'message_type' => 'text',
                'content'      => $body,
            ];
            if ($phoneId !== '') {
                $payload['whatsapp_phone_number_id'] = $phoneId;
            }
            if ($replyTo && !empty($replyTo->wa_message_id)) {
                $payload['context'] = ['message_id' => $replyTo->wa_message_id];
                $payload['reply_to_message_id'] = $replyTo->wa_message_id;
            }

            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(15)
                ->post("{$baseUrl}/api/v1/public/messages/send", $payload);
        } else {
            $version = config('whatsapp.api_version', 'v21.0');
            $metaPayload = [
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => $normalized,
                'type'              => 'text',
                'text'              => [
                    'preview_url' => false,
                    'body'        => $body,
                ],
            ];
            if ($replyTo && !empty($replyTo->wa_message_id)) {
                $metaPayload['context'] = ['message_id' => $replyTo->wa_message_id];
            }
            $response = Http::withToken($token)
                ->timeout(15)
                ->post("https://graph.facebook.com/{$version}/{$phoneId}/messages", $metaPayload);
        }

        $rawResponse = $response->json();
        $waMessageId = null;
        $status = 'sent';
        $errorMessage = null;

        if ($response->successful()) {
            $waMessageId = data_get($rawResponse, 'messages.0.id')
                ?? data_get($rawResponse, 'data.wa_message_id')
                ?? data_get($rawResponse, 'data.message_id')
                ?? data_get($rawResponse, 'data.id')
                ?? data_get($rawResponse, 'message_id')
                ?? data_get($rawResponse, 'id');
            $status = 'sent';
            if ($device) {
                $device->update(['last_synced_at' => now()]);
            }
        } else {
            $status = 'failed';
            $errorMessage = data_get($rawResponse, 'error.message')
                ?? data_get($rawResponse, 'message')
                ?? ('HTTP ' . $response->status() . ' gagal mengirim pesan WhatsApp.');
            Log::warning('WhatsAppCloudService::sendText failed', [
                'provider' => $provider,
                'to' => $normalized,
                'phone_number_id' => $phoneId,
                'status' => $response->status(),
                'error' => $errorMessage,
            ]);
        }

        $storedPayload = is_array($rawResponse) ? $rawResponse : [];
        if ($replyTo) {
            $storedPayload['_reply_to'] = [
                'id'      => $replyTo->id,
                'wamid'   => $replyTo->wa_message_id,
                'sender'  => $replyTo->sender_name ?: ($replyTo->isInbound() ? ($lead?->name ?: 'Customer') : 'Tim M2B'),
                'snippet' => \Illuminate\Support\Str::limit(trim((string) ($replyTo->body ?: ('[' . ucfirst((string) $replyTo->message_type) . ']'))), 110),
            ];
        }

        $msg = WaMessage::create([
            'mora_lead_id'  => $lead?->id,
            'wa_device_id'  => $device?->id,
            'wa_message_id' => $waMessageId,
            'wa_phone'      => $normalized,
            'sender_name'   => auth()->user()?->name ?? 'Tim M2B',
            'direction'     => WaMessage::DIRECTION_OUTBOUND,
            'origin'        => WaMessage::ORIGIN_CLOUD_API,
            'message_type'  => 'text',
            'body'          => $body,
            'status'        => $status,
            'error_message' => $errorMessage,
            'sent_by'       => $sentByUserId,
            'wa_timestamp'  => now(),
            'raw_payload'   => $storedPayload,
        ]);

        if ($lead && $status !== 'failed') {
            $updates = [
                'last_wa_message_at' => now(),
                'summary'            => \Illuminate\Support\Str::limit($body, 250),
            ];
            if (!$lead->first_responded_at) {
                $updates['first_responded_at'] = now();
            }
            if ($lead->status === 'new') {
                $updates['status'] = 'contacted';
            }
            if (!$lead->assigned_to && $sentByUserId) {
                $updates['assigned_to'] = $sentByUserId;
            }
            if (!$lead->wa_device_id && $device) {
                $updates['wa_device_id'] = $device->id;
            }
            $lead->update($updates);
        }

        return $msg;
    }

    /**
     * Teruskan (forward) pesan teks atau media ke kontak/lead WhatsApp lain.
     */
    public function forwardMessage(
        WaMessage $source,
        MoraLeadNotification $targetLead,
        ?int $sentByUserId = null
    ): WaMessage {
        if (!$targetLead->hasValidPhone()) {
            throw new \InvalidArgumentException('Kontak tujuan tidak memiliki nomor WhatsApp yang valid.');
        }

        if ($source->media_url && in_array($source->message_type, ['image', 'document', 'audio', 'video'], true)) {
            $mediaUrl = str_starts_with($source->media_url, 'http')
                ? $source->media_url
                : url($source->media_url);
            $caption = trim((string) ($source->body ?? ''));
            if (in_array($caption, ['[Gambar]', '[Video]', '[Dokumen: file]'], true)) {
                $caption = '';
            }
            $filename = basename((string) parse_url($mediaUrl, PHP_URL_PATH)) ?: 'dokumen';

            $msg = $this->sendMedia(
                $targetLead->phone,
                $source->message_type,
                $mediaUrl,
                $caption,
                $filename,
                $source->media_mime,
                $targetLead,
                $sentByUserId
            );
        } else {
            $text = trim((string) ($source->body ?? ''));
            if ($text === '') {
                throw new \InvalidArgumentException('Pesan sumber kosong dan tidak dapat diteruskan.');
            }
            $msg = $this->sendText($targetLead->phone, $text, $targetLead, $sentByUserId);
        }

        $raw = is_array($msg->raw_payload) ? $msg->raw_payload : [];
        $raw['_forwarded_from'] = [
            'message_id' => $source->id,
            'lead_name'  => $source->lead?->name ?? $source->sender_name,
        ];
        $msg->update(['raw_payload' => $raw]);

        return $msg;
    }

    /**
     * Kirim pesan media (image / document / audio / video) via Api.co.id atau Meta Cloud API.
     */
    public function sendMedia(
        string $toPhone,
        string $mediaType,
        string $mediaUrl,
        string $caption = '',
        ?string $filename = null,
        ?string $mimeType = null,
        ?MoraLeadNotification $lead = null,
        ?int $sentByUserId = null,
        ?WaDevice $explicitDevice = null
    ): WaMessage {
        $normalized = $this->normalizePhone($toPhone);
        if ($normalized === '') {
            throw new \InvalidArgumentException('Nomor WhatsApp tujuan tidak valid.');
        }

        if (!$this->isConfigured()) {
            throw new \RuntimeException('WhatsApp API belum diaktifkan di .env.');
        }

        [$device, $phoneId] = $this->resolveOutboundDevice($lead, $explicitDevice);
        $provider = (string) config('whatsapp.provider', 'meta');
        $token = config('whatsapp.access_token');
        $mediaType = in_array($mediaType, ['image', 'sticker', 'document', 'audio', 'video'], true) ? $mediaType : 'document';
        $caption = trim($caption);

        if ($provider === 'apicoid') {
            $baseUrl = rtrim((string) config('whatsapp.apicoid_base_url', 'https://chat.api.co.id'), '/');
            $payload = [
                'phone_number' => $normalized,
                'channel'      => 'whatsapp',
                'message_type' => $mediaType,
                'media_url'    => $mediaUrl,
            ];
            if ($caption !== '' && in_array($mediaType, ['image', 'document', 'video'], true)) {
                $payload['caption'] = $caption;
            }
            if ($phoneId !== '') {
                $payload['whatsapp_phone_number_id'] = $phoneId;
            }

            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(20)
                ->post("{$baseUrl}/api/v1/public/messages/send", $payload);

            // Jika provider menolak message_type=sticker, fallback otomatis ke image agar tetap terkirim sebagai gambar stiker
            if (!$response->successful() && $mediaType === 'sticker') {
                $payload['message_type'] = 'image';
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->timeout(20)
                    ->post("{$baseUrl}/api/v1/public/messages/send", $payload);
            }
        } else {
            $version = config('whatsapp.api_version', 'v21.0');
            $mediaPayload = ['link' => $mediaUrl];
            if ($caption !== '' && in_array($mediaType, ['image', 'document', 'video'], true)) {
                $mediaPayload['caption'] = $caption;
            }
            if ($mediaType === 'document' && $filename) {
                $mediaPayload['filename'] = $filename;
            }

            $response = Http::withToken($token)
                ->timeout(20)
                ->post("https://graph.facebook.com/{$version}/{$phoneId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type'    => 'individual',
                    'to'                => $normalized,
                    'type'              => $mediaType,
                    $mediaType          => $mediaPayload,
                ]);
        }

        $rawResponse = $response->json();
        $waMessageId = null;
        $status = 'sent';
        $errorMessage = null;

        if ($response->successful()) {
            $waMessageId = data_get($rawResponse, 'messages.0.id')
                ?? data_get($rawResponse, 'data.wa_message_id')
                ?? data_get($rawResponse, 'data.message_id')
                ?? data_get($rawResponse, 'data.id')
                ?? data_get($rawResponse, 'message_id')
                ?? data_get($rawResponse, 'id');
            if ($device) {
                $device->update(['last_synced_at' => now()]);
            }
        } else {
            $status = 'failed';
            $errorMessage = data_get($rawResponse, 'error.message')
                ?? data_get($rawResponse, 'message')
                ?? ('HTTP ' . $response->status() . ' gagal mengirim media WhatsApp.');
            Log::warning('WhatsAppCloudService::sendMedia failed', [
                'provider' => $provider,
                'to' => $normalized,
                'type' => $mediaType,
                'status' => $response->status(),
                'error' => $errorMessage,
            ]);
        }

        $displayBody = $caption !== ''
            ? $caption
            : match ($mediaType) {
                'sticker' => '[Stiker]',
                'image'   => '[Gambar]',
                'audio'   => '[Pesan Suara]',
                'video'   => '[Video]',
                default   => '[Dokumen: ' . ($filename ?: 'file') . ']',
            };

        $msg = WaMessage::create([
            'mora_lead_id'  => $lead?->id,
            'wa_device_id'  => $device?->id,
            'wa_message_id' => $waMessageId,
            'wa_phone'      => $normalized,
            'sender_name'   => auth()->user()?->name ?? 'Tim M2B',
            'direction'     => WaMessage::DIRECTION_OUTBOUND,
            'origin'        => WaMessage::ORIGIN_CLOUD_API,
            'message_type'  => $mediaType,
            'body'          => $displayBody,
            'media_url'     => $mediaUrl,
            'media_mime'    => $mimeType,
            'status'        => $status,
            'error_message' => $errorMessage,
            'sent_by'       => $sentByUserId,
            'wa_timestamp'  => now(),
            'raw_payload'   => $rawResponse,
        ]);

        if ($lead && $status !== 'failed') {
            $updates = [
                'last_wa_message_at' => now(),
                'summary'            => \Illuminate\Support\Str::limit($displayBody, 250),
            ];
            if (!$lead->first_responded_at) {
                $updates['first_responded_at'] = now();
            }
            if ($lead->status === 'new') {
                $updates['status'] = 'contacted';
            }
            if (!$lead->assigned_to && $sentByUserId) {
                $updates['assigned_to'] = $sentByUserId;
            }
            $lead->update($updates);
        }

        return $msg;
    }

    /**
     * Import riwayat chat lama dari file .txt hasil Export Chat WhatsApp HP (Android & iOS).
     * Mengembalikan jumlah pesan baru yang berhasil diimpor (idempotent / anti-duplikat).
     */
    public function importWhatsAppTxt(MoraLeadNotification $lead, string $content): int
    {
        $normalizedPhone = $this->normalizePhone($lead->phone);
        if ($normalizedPhone === '') {
            return 0;
        }

        $content = str_replace(["\r\n", "\r"], "\n", ltrim($content, "\xEF\xBB\xBF"));
        $lines = explode("\n", $content);

        // Format Android: "24/12/26 15.54 - Nama: Pesan" atau "24/12/2026, 15:54 - Nama: Pesan"
        // Format iOS: "[24/12/26, 15.54.12] Nama: Pesan"
        $pattern = '/^(?:\[?(\d{1,2}[\/\.\-]\d{1,2}[\/\.\-]\d{2,4})[,\s]+(\d{1,2}[:\.]\d{2}(?:[:\.]\d{2})?(?:\s?[APap][Mm])?)\]?(?:\s*-\s*|\s+))([^:]+):\s*(.*)$/';

        $parsed = [];
        foreach ($lines as $line) {
            if (preg_match($pattern, $line, $m)) {
                $parsed[] = [
                    'date'   => $m[1],
                    'time'   => $m[2],
                    'sender' => trim($m[3]),
                    'body'   => $m[4],
                ];
            } elseif (!empty($parsed)) {
                // Sambungan baris dari pesan sebelumnya (multi-line)
                $lastIdx = count($parsed) - 1;
                $parsed[$lastIdx]['body'] .= "\n" . $line;
            }
        }

        $imported = 0;
        $tz = config('app.timezone', 'Asia/Jakarta');

        foreach ($parsed as $idx => $item) {
            $body = trim($item['body']);
            if ($body === '') {
                continue;
            }
            // Lewati pesan sistem enkripsi WhatsApp
            if (stripos($body, 'end-to-end') !== false || stripos($body, 'terenkripsi secara menyeluruh') !== false) {
                continue;
            }

            $timestamp = $this->parseExportDateTime($item['date'], $item['time'], $tz);
            $senderLower = strtolower($item['sender']);
            $isOutbound = str_contains($senderLower, 'm2b')
                || str_contains($senderLower, 'mora')
                || $senderLower === 'anda'
                || $senderLower === 'you';

            $hashId = 'import_' . md5($lead->id . '|' . $timestamp->timestamp . '|' . $item['sender'] . '|' . $body . '|' . $idx);
            if (WaMessage::where('wa_message_id', $hashId)->exists()) {
                continue;
            }

            WaMessage::create([
                'mora_lead_id'  => $lead->id,
                'wa_message_id' => $hashId,
                'wa_phone'      => $normalizedPhone,
                'sender_name'   => $item['sender'],
                'direction'     => $isOutbound ? WaMessage::DIRECTION_OUTBOUND : WaMessage::DIRECTION_INBOUND,
                'origin'        => WaMessage::ORIGIN_PORTAL_MANUAL,
                'message_type'  => 'text',
                'body'          => $body,
                'status'        => $isOutbound ? 'sent' : 'received',
                'wa_timestamp'  => $timestamp,
            ]);
            $imported++;
        }

        if ($imported > 0) {
            $latestTs = WaMessage::where('mora_lead_id', $lead->id)->max('wa_timestamp');
            if ($latestTs) {
                $lead->update(['last_wa_message_at' => $latestTs]);
            }
        }

        return $imported;
    }

    protected function parseExportDateTime(string $dateStr, string $timeStr, string $tz): Carbon
    {
        $cleanDate = str_replace(['.', '-'], '/', $dateStr);
        $cleanTime = str_replace('.', ':', trim($timeStr));
        $parts = explode('/', $cleanDate);

        if (count($parts) === 3) {
            [$p1, $p2, $p3] = array_map('intval', $parts);
            $year = $p3 < 100 ? (2000 + $p3) : $p3;
            // Default Indonesia dd/mm/yyyy; jika p2 > 12 berarti format US mm/dd/yyyy
            $day = $p2 > 12 ? $p2 : $p1;
            $month = $p2 > 12 ? $p1 : $p2;
            try {
                return Carbon::parse(sprintf('%04d-%02d-%02d %s', $year, $month, $day, $cleanTime), $tz);
            } catch (\Throwable $e) {
                // fallback
            }
        }

        return now($tz);
    }

    /**
     * Proses payload webhook resmi dari Meta Cloud API & Multi-Number Coexistence (1 Kantor + 7 Marketing).
     * Menangani:
     * 1. Mapping perangkat lewat metadata.phone_number_id -> update last_synced_at (aturan aktif 13 hari)
     * 2. messages (pesan masuk dari prospek/customer)
     * 3. smb_message_echoes (pesan keluar, edit, & revoke dari HP/Web WA Business staf)
     * 4. statuses (sent / delivered / read / failed)
     */
    public function ingestWebhookPayload(array $payload): int
    {
        if (empty($payload['entry'])) {
            return $this->ingestApiCoIdPayload($payload);
        }

        $processed = 0;

        foreach (($payload['entry'] ?? []) as $entry) {
            foreach (($entry['changes'] ?? []) as $change) {
                $field = $change['field'] ?? '';
                $value = $change['value'] ?? [];

                // Resolve perangkat WA berdasarkan metadata.phone_number_id (Multi-Number Coexistence)
                $phoneNumberId = data_get($value, 'metadata.phone_number_id');
                $device = null;
                if ($phoneNumberId && Schema::hasTable('wa_devices')) {
                    $device = WaDevice::where('phone_number_id', $phoneNumberId)->first();
                    if ($device) {
                        $device->update(['last_synced_at' => now()]);
                    }
                }

                // 1) Status delivery/read updates
                foreach (($value['statuses'] ?? []) as $st) {
                    $wamid = $st['id'] ?? null;
                    $newStatus = $st['status'] ?? null;
                    if ($wamid && $newStatus) {
                        $err = data_get($st, 'errors.0.message');
                        WaMessage::where('wa_message_id', $wamid)->update(array_filter([
                            'status' => $newStatus,
                            'error_message' => $err,
                        ], fn ($v) => $v !== null));
                        $processed++;
                    }
                }

                // Map contact names by wa_id
                $contactNames = [];
                foreach (($value['contacts'] ?? []) as $contact) {
                    $waId = $this->normalizePhone($contact['wa_id'] ?? '');
                    if ($waId !== '') {
                        $contactNames[$waId] = data_get($contact, 'profile.name');
                    }
                }

                // 2) Inbound messages from leads/customers
                if ($field === 'messages' || !empty($value['messages'])) {
                    foreach (($value['messages'] ?? []) as $msgData) {
                        if ($this->storeIncomingOrEchoMessage($msgData, $contactNames, WaMessage::DIRECTION_INBOUND, WaMessage::ORIGIN_CLOUD_API, $device)) {
                            $processed++;
                        }
                    }
                }

                // 3) Coexistence Echoes: pesan keluar / edit / revoke yang dilakukan staf di HP/WA Web
                if ($field === 'smb_message_echoes' || !empty($value['message_echoes'])) {
                    $echoes = $value['message_echoes'] ?? $value['messages'] ?? [];
                    foreach ($echoes as $echoData) {
                        if ($this->handleEchoRevokeOrEdit($echoData)) {
                            $processed++;
                            continue;
                        }
                        if ($this->storeIncomingOrEchoMessage($echoData, $contactNames, WaMessage::DIRECTION_OUTBOUND, WaMessage::ORIGIN_COEXISTENCE_ECHO, $device)) {
                            $processed++;
                        }
                    }
                }
            }
        }

        return $processed;
    }

    /**
     * Proses payload webhook dari Api.co.id Chat Gateway (WhatsApp Coexistence & Cloud API).
     */
    protected function ingestApiCoIdPayload(array $payload): int
    {
        $event = strtolower((string) ($payload['event'] ?? $payload['type'] ?? ''));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        // Abaikan event non-WhatsApp jika ada (mis. Instagram/Messenger belum dipakai)
        $channel = strtolower((string) ($data['channel'] ?? $payload['channel'] ?? 'whatsapp'));
        if ($channel !== '' && $channel !== 'whatsapp') {
            return 0;
        }

        // Resolve device jika whatsapp_phone_number_id tersedia
        $phoneNumberId = data_get($data, 'whatsapp_phone_number_id')
            ?? data_get($data, 'phone_number_id')
            ?? data_get($payload, 'whatsapp_phone_number_id');
        $device = null;
        if ($phoneNumberId && Schema::hasTable('wa_devices')) {
            $device = WaDevice::where('phone_number_id', $phoneNumberId)->first();
            if ($device) {
                $device->update(['last_synced_at' => now()]);
            }
        }

        // 1) Status update event (sent / delivered / read / failed)
        if (str_contains($event, 'status') || in_array($event, ['message.delivered', 'message.read', 'message.failed'], true)) {
            $wamid = data_get($data, 'wa_message_id')
                ?? data_get($data, 'wamid')
                ?? data_get($data, 'message_id')
                ?? data_get($data, 'id');
            $newStatus = data_get($data, 'status')
                ?? (str_starts_with($event, 'message.') ? substr($event, 8) : null);

            if ($wamid && $newStatus) {
                $err = data_get($data, 'error_message') ?? data_get($data, 'error.message');
                WaMessage::where('wa_message_id', $wamid)->update(array_filter([
                    'status'        => strtolower((string) $newStatus),
                    'error_message' => $err,
                ], fn ($v) => $v !== null));
                return 1;
            }

            return 0;
        }

        // 2) Inbound / Outbound Coexistence message event
        $directionRaw = strtolower((string) ($data['direction'] ?? ''));
        $isOutbound = in_array($directionRaw, ['outbound', 'outgoing', 'sent'], true)
            || in_array($event, ['message.sent', 'message.outbound', 'message.echo', 'smb_message_echoes'], true);

        $rawPhone = $isOutbound
            ? (data_get($data, 'to') ?? data_get($data, 'phone_number') ?? data_get($data, 'customer_phone') ?? data_get($data, 'customer.phone') ?? '')
            : (data_get($data, 'from') ?? data_get($data, 'phone_number') ?? data_get($data, 'customer_phone') ?? data_get($data, 'customer.phone') ?? data_get($data, 'wa_id') ?? '');

        $phone = $this->normalizePhone((string) $rawPhone);
        if ($phone === '') {
            return 0;
        }

        $wamid = data_get($data, 'wa_message_id')
            ?? data_get($data, 'wamid')
            ?? data_get($data, 'message_id')
            ?? data_get($data, 'id');

        $type = strtolower((string) ($data['message_type'] ?? $data['type'] ?? 'text'));
        $textBody = (string) (data_get($data, 'content')
            ?? data_get($data, 'body')
            ?? data_get($data, 'text.body')
            ?? data_get($data, 'text')
            ?? data_get($data, 'caption')
            ?? '');

        $contactName = data_get($data, 'sender_name')
            ?? data_get($data, 'contact_name')
            ?? data_get($data, 'customer_name')
            ?? data_get($data, 'push_name')
            ?? data_get($data, 'customer.name')
            ?? data_get($data, 'profile.name');

        if (empty($contactName) && config('whatsapp.provider', 'meta') === 'apicoid') {
            $contactName = $this->fetchApiCoIdCustomerName($phone);
        }

        $mediaUrl = data_get($data, 'media_url')
            ?? data_get($data, 'media.url')
            ?? data_get($data, 'url')
            ?? data_get($data, 'sticker.url')
            ?? data_get($data, 'image.url')
            ?? data_get($data, 'document.url')
            ?? data_get($data, 'audio.url')
            ?? data_get($data, 'video.url');

        $mediaMime = data_get($data, 'media_mime')
            ?? data_get($data, 'mime_type')
            ?? data_get($data, 'media.mime_type');

        $normalizedMsg = [
            'id'                  => $wamid,
            'from'                => $phone,
            'to'                  => $phone,
            'type'                => $type,
            'media_url'           => $mediaUrl,
            'media_mime'          => $mediaMime,
            'text'                => ['body' => $textBody],
            'image'               => ['caption' => $textBody],
            'document'            => ['filename' => data_get($data, 'filename', 'file'), 'caption' => $textBody],
            'video'               => ['caption' => $textBody],
            'contacts'            => data_get($data, 'contacts'),
            'location'            => data_get($data, 'location'),
            'reaction'            => data_get($data, 'reaction'),
            'context'             => data_get($data, 'context'),
            'reply_to_message_id' => data_get($data, 'reply_to_message_id') ?? data_get($data, 'quoted_message_id'),
            'errors'              => data_get($data, 'errors') ?? (filled(data_get($data, 'error')) ? [data_get($data, 'error')] : null),
            'timestamp'           => is_numeric($data['timestamp'] ?? null) ? (int) $data['timestamp'] : now()->timestamp,
        ];

        $contactNames = $contactName ? [$phone => (string) $contactName] : [];
        $direction = $isOutbound ? WaMessage::DIRECTION_OUTBOUND : WaMessage::DIRECTION_INBOUND;
        $origin = $isOutbound ? WaMessage::ORIGIN_COEXISTENCE_ECHO : WaMessage::ORIGIN_CLOUD_API;

        return $this->storeIncomingOrEchoMessage($normalizedMsg, $contactNames, $direction, $origin, $device) ? 1 : 0;
    }

    /**
     * Tangani echo revoke (hapus pesan) atau edit pesan dari HP WA Business staf.
     */
    protected function handleEchoRevokeOrEdit(array $echoData): bool
    {
        $type = $echoData['type'] ?? '';

        if ($type === 'revoke') {
            $targetWamid = data_get($echoData, 'revoke.original_message_id')
                ?? data_get($echoData, 'context.id');
            if ($targetWamid) {
                WaMessage::where('wa_message_id', $targetWamid)->update([
                    'status' => 'revoked',
                ]);
                return true;
            }
        }

        if ($type === 'edit') {
            $targetWamid = data_get($echoData, 'edit.original_message_id')
                ?? data_get($echoData, 'context.id');
            $newText = data_get($echoData, 'edit.message.text.body')
                ?? data_get($echoData, 'text.body');
            if ($targetWamid && filled($newText)) {
                WaMessage::where('wa_message_id', $targetWamid)->update([
                    'body' => trim((string) $newText) . ' (diedit)',
                ]);
                return true;
            }
        }

        return false;
    }

    protected function storeIncomingOrEchoMessage(
        array $msgData,
        array $contactNames,
        string $direction,
        string $origin,
        ?WaDevice $device = null
    ): bool {
        $wamid = $msgData['id'] ?? null;
        if ($wamid && WaMessage::where('wa_message_id', $wamid)->exists()) {
            return false; // Idempotent: abaikan duplikat webhook Meta
        }

        $rawPhone = $direction === WaMessage::DIRECTION_INBOUND
            ? ($msgData['from'] ?? '')
            : ($msgData['to'] ?? '');
        $phone = $this->normalizePhone($rawPhone);
        if ($phone === '') {
            return false;
        }

        $type = $msgData['type'] ?? 'text';
        $body = $this->extractBodyText($msgData, $type);
        $timestamp = isset($msgData['timestamp'])
            ? Carbon::createFromTimestamp((int) $msgData['timestamp'], config('app.timezone', 'Asia/Jakarta'))
            : now();
        $contactName = $contactNames[$phone] ?? null;

        $lead = $this->findOrCreateLeadByPhone($phone, $contactName, $body, $direction, $device);

        $outboundLabel = $device
            ? ($device->user?->name ? $device->user->name . ' (' . $device->label . ')' : $device->label)
            : 'WA Business HP M2B';

        WaMessage::create([
            'mora_lead_id'  => $lead?->id,
            'wa_device_id'  => $device?->id,
            'wa_message_id' => $wamid,
            'wa_phone'      => $phone,
            'sender_name'   => $direction === WaMessage::DIRECTION_INBOUND
                ? ($contactName ?: $phone)
                : $outboundLabel,
            'direction'     => $direction,
            'origin'        => $origin,
            'message_type'  => $type,
            'body'          => $body,
            'media_url'     => $msgData['media_url'] ?? null,
            'media_mime'    => $msgData['media_mime'] ?? null,
            'status'        => $direction === WaMessage::DIRECTION_INBOUND ? 'received' : 'sent',
            'sent_by'       => $direction === WaMessage::DIRECTION_OUTBOUND ? $device?->user_id : null,
            'wa_timestamp'  => $timestamp,
            'raw_payload'   => $msgData,
        ]);

        if ($lead) {
            $updates = [
                'last_wa_message_at' => $timestamp,
                'summary'            => \Illuminate\Support\Str::limit($body, 250),
            ];
            if ($device && !$lead->wa_device_id) {
                $updates['wa_device_id'] = $device->id;
            }
            if ($device?->user_id && !$lead->assigned_to) {
                $updates['assigned_to'] = $device->user_id;
            }

            if ($direction === WaMessage::DIRECTION_INBOUND) {
                $updates['read_at'] = null;
            } else {
                if (!$lead->first_responded_at) {
                    $updates['first_responded_at'] = $timestamp;
                }
                if ($lead->status === 'new') {
                    $updates['status'] = 'contacted';
                }
            }
            $lead->update($updates);
        }

        // Kirim notifikasi real-time ke seluruh staf (Web Push iPhone/PWA + Alert Grup Telegram)
        if ($direction === WaMessage::DIRECTION_INBOUND) {
            $this->dispatchIncomingStaffAlerts(
                $lead,
                $lead?->name ?: ($contactName ?: ('+' . $phone)),
                $phone,
                $body
            );
        }

        return true;
    }

    protected function dispatchIncomingStaffAlerts(
        ?MoraLeadNotification $lead,
        string $senderName,
        string $phone,
        string $body
    ): void {
        $preview = \Illuminate\Support\Str::limit(trim($body) !== '' ? $body : '[Pesan Media]', 140);
        $targetUrl = '/admin/mora-leads' . ($lead ? '?lead=' . $lead->id : '');

        try {
            $unreadCount = MoraLeadNotification::whereNull('read_at')->count();
            app(WebPushService::class)->sendToInternalStaff([
                'title'       => '💬 WA M2B: ' . $senderName,
                'body'        => $preview,
                'url'         => $targetUrl,
                'tag'         => 'm2b-wa-' . ($lead?->id ?? $phone),
                'badge_count' => max(1, $unreadCount),
            ]);
        } catch (\Throwable $e) {
            Log::warning('WhatsAppCloudService WebPush alert failed: ' . $e->getMessage());
        }

        try {
            app(TelegramAlertService::class)->notifyIncomingWhatsApp($lead, $senderName, $phone, $body);
        } catch (\Throwable $e) {
            Log::warning('WhatsAppCloudService Telegram alert failed: ' . $e->getMessage());
        }
    }

    protected function extractBodyText(array $msgData, string $type): string
    {
        $rawText = trim((string) data_get($msgData, 'text.body', ''));

        return match ($type) {
            'text'        => $rawText,
            'button'      => (string) (data_get($msgData, 'button.text') ?: ($rawText !== '' ? $rawText : '[Tombol]')),
            'interactive' => (string) (data_get($msgData, 'interactive.button_reply.title')
                ?? data_get($msgData, 'interactive.list_reply.title')
                ?? ($rawText !== '' ? $rawText : '[Interaktif]')),
            'sticker'     => '[Stiker]',
            'image'       => trim('[Gambar] ' . (string) data_get($msgData, 'image.caption', '')),
            'document'    => trim('[Dokumen: ' . (string) data_get($msgData, 'document.filename', 'file') . '] ' . (string) data_get($msgData, 'document.caption', '')),
            'audio'       => '[Pesan Suara / Audio]',
            'video'       => trim('[Video] ' . (string) data_get($msgData, 'video.caption', '')),
            'contacts'    => $this->formatContactsBody($msgData, $rawText),
            'location'    => $this->formatLocationBody($msgData, $rawText),
            'reaction'    => $this->formatReactionBody($msgData, $rawText),
            'unsupported' => $this->formatUnsupportedBody($msgData, $rawText),
            default       => $rawText !== '' ? $rawText : '[' . strtoupper($type) . ']',
        };
    }

    protected function formatContactsBody(array $msgData, string $rawText): string
    {
        $contacts = data_get($msgData, 'contacts');
        if (is_array($contacts) && !empty($contacts)) {
            $lines = [];
            foreach ($contacts as $c) {
                if (!is_array($c)) {
                    continue;
                }
                $name = trim((string) (data_get($c, 'name.formatted_name')
                    ?? data_get($c, 'name.first_name')
                    ?? data_get($c, 'formatted_name')
                    ?? data_get($c, 'name')
                    ?? ''));
                $phone = trim((string) (data_get($c, 'phones.0.phone')
                    ?? data_get($c, 'phones.0.wa_id')
                    ?? data_get($c, 'phone')
                    ?? ''));
                if ($name !== '' && $phone !== '') {
                    $lines[] = "Kontak: {$name} ({$phone})";
                } elseif ($name !== '') {
                    $lines[] = "Kontak: {$name}";
                } elseif ($phone !== '') {
                    $lines[] = "Kontak: {$phone}";
                }
            }
            if (!empty($lines)) {
                return implode("\n", $lines);
            }
        }

        if ($rawText !== '' && !in_array(strtolower($rawText), ['[contact]', '[contacts]', 'contact'], true)) {
            $clean = preg_replace('/^contact\s*:\s*/i', '', $rawText);
            return 'Kontak: ' . trim((string) $clean);
        }

        return 'Kartu Kontak dibagikan';
    }

    protected function formatLocationBody(array $msgData, string $rawText): string
    {
        $loc = data_get($msgData, 'location');
        if (is_array($loc)) {
            $name = trim((string) ($loc['name'] ?? ''));
            $addr = trim((string) ($loc['address'] ?? ''));
            $lat = $loc['latitude'] ?? null;
            $lng = $loc['longitude'] ?? null;
            $label = trim(implode(' — ', array_filter([$name, $addr])));
            if ($label !== '') {
                return 'Lokasi: ' . $label;
            }
            if ($lat !== null && $lng !== null) {
                return "Lokasi: {$lat}, {$lng}";
            }
        }

        return $rawText !== '' ? ('Lokasi: ' . $rawText) : 'Lokasi dibagikan';
    }

    protected function formatReactionBody(array $msgData, string $rawText): string
    {
        $emoji = trim((string) (data_get($msgData, 'reaction.emoji') ?? $rawText));
        return $emoji !== '' ? "Reaksi: {$emoji}" : 'Reaksi pesan';
    }

    protected function formatUnsupportedBody(array $msgData, string $rawText): string
    {
        if ($rawText !== '' && strtoupper($rawText) !== '[UNSUPPORTED]') {
            return $rawText;
        }
        $detail = trim((string) (data_get($msgData, 'errors.0.error_data.details')
            ?? data_get($msgData, 'errors.0.details')
            ?? data_get($msgData, 'errors.0.title')
            ?? ''));
        return $detail !== ''
            ? "Format pesan tidak didukung WhatsApp API ({$detail})"
            : 'Format pesan tidak didukung WhatsApp API';
    }

    protected function findOrCreateLeadByPhone(
        string $normalizedPhone,
        ?string $contactName,
        string $firstMessage,
        string $direction,
        ?WaDevice $device = null
    ): ?MoraLeadNotification {
        $tail = substr($normalizedPhone, -9);

        // Cocokkan otomatis dengan database Customer ERP Portal M2B (tanpa perlu phonebook terpisah)
        $matchedCustomer = null;
        if (strlen($tail) >= 8 && Schema::hasTable('customers')) {
            try {
                $matchedCustomer = \App\Models\Customer::with('user')
                    ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', ''), '.', '') LIKE ?", ['%' . $tail])
                    ->first();
            } catch (\Throwable $e) {
                $matchedCustomer = null;
            }
        }

        $resolvedName = $contactName
            ?: ($matchedCustomer?->user?->name ?: $matchedCustomer?->company_name)
            ?: ('Prospek WA +' . $normalizedPhone);
        $resolvedCompany = $matchedCustomer?->company_name;

        $existing = MoraLeadNotification::query()
            ->where(function ($q) use ($normalizedPhone, $tail) {
                $q->where('phone', $normalizedPhone)
                  ->orWhere('phone', 'like', '%' . $tail);
            })
            ->latest('id')
            ->first();

        if ($existing) {
            // Jika sebelumnya masih bernama default "Prospek WA +..." dan sekarang ada nama profil/customer asli, perbarui otomatis
            $updates = [];
            if (str_starts_with((string) $existing->name, 'Prospek WA ') && !str_starts_with($resolvedName, 'Prospek WA ')) {
                $updates['name'] = $resolvedName;
            }
            if (empty($existing->company) && filled($resolvedCompany)) {
                $updates['company'] = $resolvedCompany;
            }
            if (!empty($updates)) {
                $existing->update($updates);
            }
            return $existing;
        }

        return MoraLeadNotification::create([
            'name'               => $resolvedName,
            'company'            => $resolvedCompany,
            'email'              => $matchedCustomer?->user?->email,
            'phone'              => $normalizedPhone,
            'source'             => 'whatsapp_direct',
            'score'              => 'warm',
            'service_interest'   => 'consultation',
            'summary'            => \Illuminate\Support\Str::limit($firstMessage, 250),
            'status'             => $direction === WaMessage::DIRECTION_OUTBOUND ? 'contacted' : 'new',
            'assigned_to'        => $device?->user_id,
            'wa_device_id'       => $device?->id,
            'last_wa_message_at' => now(),
        ]);
    }

    /**
     * Ambil nama kontak profil WA dari Api.co.id jika webhook tidak menyertakan nama.
     */
    public function fetchApiCoIdCustomerName(string $normalizedPhone): ?string
    {
        $token = (string) config('whatsapp.access_token', '');
        if ($token === '' || $normalizedPhone === '') {
            return null;
        }
        try {
            $baseUrl = rtrim((string) config('whatsapp.apicoid_base_url', 'https://chat.api.co.id'), '/');
            $resp = Http::withToken($token)->acceptJson()->timeout(3)
                ->get("{$baseUrl}/api/v1/public/customers/{$normalizedPhone}");
            if ($resp->successful()) {
                $name = trim((string) (data_get($resp->json(), 'data.name') ?? data_get($resp->json(), 'name') ?? ''));
                if ($name !== '' && $name !== $normalizedPhone) {
                    return $name;
                }
            }
        } catch (\Throwable $e) {
            // abaikan agar tidak memblokir webhook
        }
        return null;
    }

    /**
     * Tarik daftar percakapan terbaru dari Api.co.id untuk menyinkronkan nama kontak & percakapan yang terlewat.
     */
    public function syncConversationsFromApiCoId(int $limit = 30): int
    {
        if (config('whatsapp.provider', 'meta') !== 'apicoid' || !$this->isConfigured()) {
            return 0;
        }

        $baseUrl = rtrim((string) config('whatsapp.apicoid_base_url', 'https://chat.api.co.id'), '/');
        $token = (string) config('whatsapp.access_token', '');
        $resp = Http::withToken($token)->acceptJson()->timeout(15)
            ->get("{$baseUrl}/api/v1/public/conversations", ['limit' => $limit]);

        if (!$resp->successful()) {
            return 0;
        }

        $synced = 0;
        $tz = config('app.timezone', 'Asia/Jakarta');

        foreach ((array) data_get($resp->json(), 'data', []) as $conv) {
            $phone = $this->normalizePhone((string) ($conv['phone_number'] ?? ''));
            if ($phone === '') {
                continue;
            }
            $name = trim((string) ($conv['name'] ?? ''));
            $last = is_array($conv['last_message'] ?? null) ? $conv['last_message'] : null;
            $lastContent = trim((string) ($last['content'] ?? ''));
            $lastType = strtolower((string) ($last['message_type'] ?? 'text'));
            if ($lastContent === '' && $lastType !== 'text') {
                $lastContent = match ($lastType) {
                    'contacts'    => '👤 Kartu Kontak dibagikan',
                    'location'    => '📍 Lokasi dibagikan',
                    'sticker'     => '[Stiker]',
                    'image'       => '[Gambar]',
                    'document'    => '[Dokumen]',
                    'audio'       => '[Pesan Suara]',
                    'video'       => '[Video]',
                    'reaction'    => '👍 Reaksi pesan',
                    'unsupported' => '⚠️ Format pesan khusus (cek di HP M2B)',
                    default       => '[' . strtoupper($lastType) . ']',
                };
            } elseif ($lastType === 'contacts') {
                if (in_array(strtolower($lastContent), ['[contact]', '[contacts]', 'contact'], true)) {
                    $lastContent = '👤 Kartu Kontak dibagikan';
                } else {
                    $lastContent = '👤 Kontak: ' . trim((string) preg_replace('/^contact\s*:\s*/i', '', $lastContent));
                }
            }
            $lastDir = strtoupper((string) ($last['direction'] ?? 'INBOUND')) === 'OUTBOUND'
                ? WaMessage::DIRECTION_OUTBOUND
                : WaMessage::DIRECTION_INBOUND;
            $lastTs = !empty($last['timestamp'])
                ? Carbon::parse($last['timestamp'])->timezone($tz)
                : (!empty($conv['updated_at']) ? Carbon::parse($conv['updated_at'])->timezone($tz) : now($tz));

            $lead = $this->findOrCreateLeadByPhone(
                $phone,
                $name !== '' && $name !== $phone ? $name : null,
                $lastContent ?: 'Percakapan WhatsApp',
                $lastDir
            );

            if ($lead) {
                $updates = [];
                if ($name !== '' && $name !== $phone && str_starts_with((string) $lead->name, 'Prospek WA ')) {
                    $updates['name'] = $name;
                }
                if ($lastContent !== '' && (!$lead->last_wa_message_at || $lastTs->gte($lead->last_wa_message_at))) {
                    $updates['summary'] = \Illuminate\Support\Str::limit($lastContent, 250);
                    $updates['last_wa_message_at'] = $lastTs;
                }
                if (!empty($updates)) {
                    $lead->update($updates);
                }
                $synced++;
            }
        }

        return $synced;
    }
}
