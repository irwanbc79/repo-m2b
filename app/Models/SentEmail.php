<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SentEmail extends Model
{
    public const SOURCE_PORTAL = 'portal';
    public const SOURCE_EXTERNAL = 'external_webmail';

    protected $fillable = [
        'mailbox',
        'source',
        'imap_uid',
        'message_id',
        'from_email',
        'to_email',
        'cc_email',
        'subject',
        'body',
        'user_id',
        'user_name',
        'sent_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'imap_uid' => 'integer',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isExternal(): bool
    {
        return $this->source === self::SOURCE_EXTERNAL;
    }

    public function getEffectiveSentAtAttribute()
    {
        return $this->sent_at ?? $this->created_at;
    }
}
