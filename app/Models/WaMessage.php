<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WaMessage extends Model
{
    const DIRECTION_INBOUND = 'inbound';
    const DIRECTION_OUTBOUND = 'outbound';

    const ORIGIN_CLOUD_API = 'meta_cloud_api';
    const ORIGIN_COEXISTENCE_ECHO = 'wa_business_app_echo';
    const ORIGIN_PORTAL_MANUAL = 'portal_manual';

    protected $fillable = [
        'mora_lead_id',
        'wa_device_id',
        'wa_message_id',
        'wa_phone',
        'sender_name',
        'direction',
        'origin',
        'message_type',
        'body',
        'media_url',
        'media_mime',
        'status',
        'error_message',
        'sent_by',
        'wa_timestamp',
        'raw_payload',
    ];

    protected $casts = [
        'wa_timestamp' => 'datetime',
        'raw_payload'  => 'array',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(MoraLeadNotification::class, 'mora_lead_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(WaDevice::class, 'wa_device_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function isInbound(): bool
    {
        return $this->direction === self::DIRECTION_INBOUND;
    }

    public function isFromBusinessAppEcho(): bool
    {
        return $this->origin === self::ORIGIN_COEXISTENCE_ECHO;
    }

    public function isForwarded(): bool
    {
        $raw = is_array($this->raw_payload) ? $this->raw_payload : [];
        return !empty($raw['_forwarded_from']) || !empty($raw['context']['forwarded']);
    }

    /**
     * Ambil metadata kutipan reply (jika pesan ini membalas pesan sebelumnya).
     *
     * @return array{sender: string, snippet: string}|null
     */
    public function getReplyContext(): ?array
    {
        $raw = is_array($this->raw_payload) ? $this->raw_payload : [];

        if (!empty($raw['_reply_to']['snippet'])) {
            return [
                'sender'  => (string) ($raw['_reply_to']['sender'] ?? 'Pesan'),
                'snippet' => (string) $raw['_reply_to']['snippet'],
            ];
        }

        $refWamid = data_get($raw, 'context.id')
            ?? data_get($raw, 'reply_to_message_id')
            ?? data_get($raw, 'quoted_message_id');

        if ($refWamid) {
            $quoted = self::where('wa_message_id', $refWamid)->first(['sender_name', 'body', 'message_type', 'direction']);
            if ($quoted) {
                return [
                    'sender'  => $quoted->sender_name ?: ($quoted->isInbound() ? 'Customer' : 'Tim M2B'),
                    'snippet' => \Illuminate\Support\Str::limit(trim((string) ($quoted->body ?: ('[' . ucfirst((string) $quoted->message_type) . ']'))), 110),
                ];
            }
        }

        return null;
    }
}
