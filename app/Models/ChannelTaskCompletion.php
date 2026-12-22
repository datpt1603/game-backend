<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChannelTaskCompletion extends Model
{
    protected $fillable = [
        'game_id',
        'user_id',
        'channel_id',
        'task_key',
        'reward_main',
        'claimed_at',
    ];

    protected function casts(): array
    {
        return [
            'game_id' => 'integer',
            'user_id' => 'integer',
            'reward_main' => 'integer',
            'claimed_at' => 'datetime',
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
