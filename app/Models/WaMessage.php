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

    /**
     * Ekstrak daftar kartu kontak (vCard) untuk pesan bertipe `contacts`.
     *
     * @return array<int, array{name: string, phone: ?string, org: ?string}>
     */
    public function getParsedContacts(): array
    {
        $raw = is_array($this->raw_payload) ? $this->raw_payload : [];
        $items = [];

        $rawContacts = data_get($raw, 'contacts');
        if (is_array($rawContacts)) {
            foreach ($rawContacts as $c) {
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
                $org = trim((string) (data_get($c, 'org.company') ?? data_get($c, 'company') ?? ''));
                if ($name !== '' || $phone !== '') {
                    $items[] = [
                        'name'  => $name !== '' ? $name : $phone,
                        'phone' => $phone !== '' ? $phone : null,
                        'org'   => $org !== '' ? $org : null,
                    ];
                }
            }
        }

        if (!empty($items)) {
            return $items;
        }

        // Fallback dari text.body (format Api.co.id: "Contact: Bg Arif Mulyono Bc" atau "[Contact]")
        $candidate = trim((string) (data_get($raw, 'text.body') ?: $this->body));
        if ($candidate !== '' && !in_array(strtolower($candidate), ['[contact]', '[contacts]', 'kartu kontak dibagikan'], true)) {
            $clean = trim((string) preg_replace('/^(contact|kontak)\s*:\s*/i', '', $candidate));
            $phone = null;
            if (preg_match('/(\+?\d[\d\s\-]{7,18}\d)/', $clean, $m)) {
                $phone = trim($m[1]);
                $clean = trim(str_replace([$m[0], '()', '( )'], '', $clean));
            }
            if ($clean !== '' || $phone !== null) {
                $items[] = [
                    'name'  => $clean !== '' ? $clean : (string) $phone,
                    'phone' => $phone,
                    'org'   => null,
                ];
            }
        }

        return $items;
    }

    /**
     * Ekstrak koordinat lokasi untuk pesan bertipe `location`.
     *
     * @return array{lat: ?string, lng: ?string, name: ?string, address: ?string, maps_url: ?string}|null
     */
    public function getParsedLocation(): ?array
    {
        if ($this->message_type !== 'location') {
            return null;
        }
        $raw = is_array($this->raw_payload) ? $this->raw_payload : [];
        $loc = is_array(data_get($raw, 'location')) ? data_get($raw, 'location') : [];
        $lat = isset($loc['latitude']) ? (string) $loc['latitude'] : null;
        $lng = isset($loc['longitude']) ? (string) $loc['longitude'] : null;

        return [
            'lat'      => $lat,
            'lng'      => $lng,
            'name'     => filled($loc['name'] ?? null) ? (string) $loc['name'] : null,
            'address'  => filled($loc['address'] ?? null) ? (string) $loc['address'] : null,
            'maps_url' => ($lat !== null && $lng !== null) ? "https://www.google.com/maps?q={$lat},{$lng}" : null,
        ];
    }
}
