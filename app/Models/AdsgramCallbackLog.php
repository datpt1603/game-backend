<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdsgramCallbackLog extends Model
{
    protected $fillable = [
        'game_id',
        'user_id',
        'telegram_id',
        'callback_type',
        'event_id',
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
