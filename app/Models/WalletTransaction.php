<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletTransaction extends Model
{
    protected $fillable = [
        'game_id',
        'user_id',
        'currency',
        'amount',
        'balance_after',
        'type',
        'ref_id',
    ];

    protected function casts(): array
    {
        return [
            'game_id' => 'integer',
            'user_id' => 'integer',
            'amount' => 'integer',
            'balance_after' => 'integer',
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
