<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FreightRate extends Model
{
    public const MODES = [
        'sea_fcl' => 'Laut FCL',
        'sea_lcl' => 'Laut LCL',
        'air'     => 'Udara (Air Cargo)',
        'land'    => 'Darat (Trucking)',
    ];

    public const SERVICE_TYPES = [
        'port_to_port' => 'Port to Port (P2P)',
        'port_to_door' => 'Port to Door (P2D)',
        'door_to_port' => 'Door to Port (D2P)',
        'door_to_door' => 'Door to Door (D2D)',
    ];

    public const TRUST_LABELS = [
        'verified_vendor' => ['label' => 'Verified Vendor', 'icon' => '✅', 'bg' => '#dcfce7', 'text' => '#166534'],
        'corporate'       => ['label' => 'Corporate',       'icon' => '🏢', 'bg' => '#e0f2fe', 'text' => '#075985'],
        'freemail'        => ['label' => 'Freemail · Cek',  'icon' => '⚠️', 'bg' => '#fef3c7', 'text' => '#92400e'],
        'suspicious'      => ['label' => 'Perlu Verifikasi','icon' => '🚫', 'bg' => '#ffe4e6', 'text' => '#9f1239'],
    ];

    protected $fillable = [
        'email_id',
        'vendor_id',
        'transport_mode',
        'service_type',
        'origin_port',
        'destination_port',
        'carrier_name',
        'agent_company',
        'agent_name',
        'agent_email',
        'agent_phone',
        'trust_level',
        'unit_type',
        'rate_20gp',
        'rate_40gp',
        'rate_40hq',
        'rate_single',
        'currency',
        'surcharges_note',
        'transit_days',
        'transit_label',
        'etd_note',
        'free_time_note',
        'valid_until',
        'price_trend',
        'notes',
        'source_type',
        'status',
        'created_by',
    ];

    protected $casts = [
        'rate_20gp'   => 'float',
        'rate_40gp'   => 'float',
        'rate_40hq'   => 'float',
        'rate_single' => 'float',
        'valid_until' => 'date',
    ];

    public function email(): BelongsTo
    {
        return $this->belongsTo(Email::class, 'email_id');
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(FreightRateInquiry::class)->latest();
    }

    public function isExpired(): bool
    {
        if ($this->status === 'expired') {
            return true;
        }
        return $this->valid_until !== null && $this->valid_until->lt(today());
    }

    public function isExpiringSoon(int $days = 3): bool
    {
        if ($this->valid_until === null || $this->isExpired()) {
            return false;
        }
        return $this->valid_until->lte(today()->addDays($days));
    }

    public function primaryNumericRate(): ?float
    {
        if ($this->rate_single !== null && $this->rate_single > 0) {
            return (float) $this->rate_single;
        }
        if ($this->rate_20gp !== null && $this->rate_20gp > 0) {
            return (float) $this->rate_20gp;
        }
        if ($this->rate_40hq !== null && $this->rate_40hq > 0) {
            return (float) $this->rate_40hq;
        }
        if ($this->rate_40gp !== null && $this->rate_40gp > 0) {
            return (float) $this->rate_40gp;
        }
        return null;
    }

    public function modeLabel(): string
    {
        return self::MODES[$this->transport_mode] ?? strtoupper((string) $this->transport_mode);
    }

    public function serviceShortLabel(): string
    {
        return match ($this->service_type) {
            'port_to_door' => 'P2D',
            'door_to_port' => 'D2P',
            'door_to_door' => 'D2D',
            default        => 'P2P',
        };
    }

    public function serviceLabel(): string
    {
        return self::SERVICE_TYPES[$this->service_type] ?? 'Port to Port (P2P)';
    }

    public function trustMeta(): array
    {
        return self::TRUST_LABELS[$this->trust_level] ?? self::TRUST_LABELS['corporate'];
    }

    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $this->agent_phone);
        if (strlen($digits) < 8) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        $msg = rawurlencode("Halo {$this->agent_name}, kami dari PT. Mora Multi Berkah (M2B) ingin konfirmasi rate & space untuk rute {$this->origin_port} -> {$this->destination_port}.");
        return "https://wa.me/{$digits}?text={$msg}";
    }
}
