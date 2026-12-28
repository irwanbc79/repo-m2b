<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BiExchangeRate extends Model
{
    protected $fillable = [
        'currency_code',
        'sell_rate',
        'buy_rate',
        'mid_rate',
        'buffer_idr',
        'rate_date',
        'source',
        'updated_by',
    ];

    protected $casts = [
        'sell_rate'  => 'float',
        'buy_rate'   => 'float',
        'mid_rate'   => 'float',
        'buffer_idr' => 'float',
        'rate_date'  => 'date',
    ];

    /**
     * Kurs efektif yang dipakai untuk konversi komersial (Kurs Jual BI + Buffer).
     */
    public function effectiveRate(): float
    {
        return (float) $this->sell_rate + (float) ($this->buffer_idr ?? 0);
    }
}
