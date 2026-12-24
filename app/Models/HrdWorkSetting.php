<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class HrdWorkSetting extends Model
{
    protected $fillable = [
        'earliest_checkin',
        'standard_checkin',
        'flexi_limit',
        'standard_checkout',
        'work_duration_minutes',
        'saturday_duration_minutes',
        'allow_early_checkout',
        'work_days',
        'updated_by',
    ];

    protected $casts = [
        'work_duration_minutes'     => 'integer',
        'saturday_duration_minutes' => 'integer',
        'allow_early_checkout'      => 'boolean',
        'work_days'                 => 'array',
    ];

    public static function current(): self
    {
        if (Schema::hasTable('hrd_work_settings')) {
            $existing = self::query()->first();
            if ($existing) {
                if (empty($existing->work_days)) {
                    $existing->work_days = [1, 2, 3, 4, 5];
                }
                return $existing;
            }
        }

        return new self([
            'earliest_checkin'          => '08:00',
            'standard_checkin'          => '08:30',
            'flexi_limit'               => '09:00',
            'standard_checkout'         => '17:00',
            'work_duration_minutes'     => 510,
            'saturday_duration_minutes' => 270,
            'allow_early_checkout'      => true,
            'work_days'                 => [1, 2, 3, 4, 5],
        ]);
    }
}
