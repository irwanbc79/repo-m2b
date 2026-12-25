<?php

namespace App\Models;

use App\Services\MoraAiCopilotService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class MoraAiSetting extends Model
{
    protected $fillable = [
        'default_model',
        'daily_limit_per_user',
        'system_prompt',
        'updated_by',
    ];

    protected $casts = [
        'daily_limit_per_user' => 'integer',
    ];

    public static function current(): self
    {
        if (Schema::hasTable('mora_ai_settings')) {
            $existing = self::query()->first();
            if ($existing) {
                if (blank($existing->system_prompt)) {
                    $existing->system_prompt = MoraAiCopilotService::defaultSystemPrompt();
                }
                return $existing;
            }
        }

        return new self([
            'default_model'        => 'netra-deepseek-v4.1-flash',
            'daily_limit_per_user' => 50,
            'system_prompt'        => MoraAiCopilotService::defaultSystemPrompt(),
        ]);
    }
}
