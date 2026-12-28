<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FreightRateInquiry extends Model
{
    protected $fillable = [
        'freight_rate_id',
        'to_email',
        'subject',
        'body',
        'channel',
        'status',
        'quotation_id',
        'sent_by',
        'sent_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
    ];

    public function freightRate(): BelongsTo
    {
        return $this->belongsTo(FreightRate::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }
}
