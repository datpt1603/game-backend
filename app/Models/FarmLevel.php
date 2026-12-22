<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FarmLevel extends Model
{
    protected $fillable = [
        'game_id',
        'level',
        'yield_per_shift',
        'shift_minutes',
        'upgrade_sub_cost',
    ];

    protected function casts(): array
    {
        return [
            'game_id' => 'integer',
            'level' => 'integer',
            'yield_per_shift' => 'integer',
            'shift_minutes' => 'integer',
            'upgrade_sub_cost' => 'integer',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }
}
