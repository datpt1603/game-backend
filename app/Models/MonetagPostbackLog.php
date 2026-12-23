<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MonetagPostbackLog extends Model
{
    protected $fillable = [
        'game_id',
        'user_id',
        'ymid',
        'telegram_id',
        'event_type',
        'reward_event_type',
        'zone_id',
        'sub_zone_id',
        'request_var',
        'estimated_price',
        'callback_type',
        'status',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'game_id' => 'integer',
            'user_id' => 'integer',
            'telegram_id' => 'integer',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
