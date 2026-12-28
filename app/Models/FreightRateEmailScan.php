<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FreightRateEmailScan extends Model
{
    protected $fillable = [
        'email_id',
        'scan_status',
        'rates_count',
        'notes',
        'scanned_at',
    ];

    protected $casts = [
        'scanned_at' => 'datetime',
    ];
}
