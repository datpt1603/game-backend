<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Withdrawal extends Model
{
    protected $fillable = [
        'game_id',
        'user_id',
        'main_amount',
        'vnd_amount',
        'bank_code',
        'account_number',
        'account_name',
        'status',
        'admin_note',
        'request_ip',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'game_id' => 'integer',
            'user_id' => 'integer',
            'main_amount' => 'integer',
            'vnd_amount' => 'integer',
            'processed_at' => 'datetime',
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
