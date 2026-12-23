<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'game_id',
        'telegram_id',
        'username',
        'first_name',
        'referred_by',
        'farm_level',
        'main_balance',
        'sub_balance',
        'harvest_ready_at',
        'harvest_notified_at',
        'ad_views_today',
        'last_ad_at',
        'is_banned',
        'is_admin',
        'last_ip',
        'last_platform',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'is_admin',
        'last_ip',
        'last_platform',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'game_id' => 'integer',
            'telegram_id' => 'integer',
            'referred_by' => 'integer',
            'farm_level' => 'integer',
            'main_balance' => 'integer',
            'sub_balance' => 'integer',
            'harvest_ready_at' => 'datetime',
            'harvest_notified_at' => 'datetime',
            'ad_views_today' => 'integer',
            'last_ad_at' => 'datetime',
            'is_banned' => 'boolean',
            'is_admin' => 'boolean',
        ];
    }

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function referredBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referred_by');
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(self::class, 'referred_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class);
    }

    public function currentFarmLevel(): HasOne
    {
        return $this->hasOne(FarmLevel::class, 'level', 'farm_level')
            ->whereColumn('farm_levels.game_id', 'users.game_id');
    }
}
