<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Game extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug',
        'name',
        'bot_token',
        'bot_username',
        'adsgram_secret',
        'monetag_zone_id',
        'monetag_secret',
        'monetag_enabled',
        'adsgram_reward_block_id',
        'adsgram_speedup_block_id',
        'adsgram_harvest_block_id',
        'require_ad_on_harvest',
        'main_currency_name',
        'sub_currency_name',
        'main_currency_icon',
        'sub_currency_icon',
        'building_name',
        'main_per_vnd',
        'main_per_sub',
        'ad_reward_amount',
        'ad_cooldown_minutes',
        'ad_daily_limit',
        'ad_reduce_minutes',
        'min_withdraw_vnd',
        'theme_config',
        'required_channels',
        'community_chat_id',
        'payout_channel_id',
        'leaderboard_excluded_telegram_id',
        'is_active',
    ];

    protected $hidden = [
        'bot_token',
        'adsgram_secret',
        'monetag_secret',
    ];

    protected function casts(): array
    {
        return [
            'main_per_vnd' => 'integer',
            'main_per_sub' => 'integer',
            'ad_reward_amount' => 'integer',
            'ad_cooldown_minutes' => 'integer',
            'ad_daily_limit' => 'integer',
            'ad_reduce_minutes' => 'integer',
            'min_withdraw_vnd' => 'integer',
            'theme_config' => 'array',
            'required_channels' => 'array',
            'is_active' => 'boolean',
            'require_ad_on_harvest' => 'boolean',
            'monetag_enabled' => 'boolean',
            'leaderboard_excluded_telegram_id' => 'integer',
        ];
    }

    public function publicConfig(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'bot_username' => $this->bot_username,
            'monetag_zone_id' => $this->monetag_zone_id,
            'monetag_enabled' => (bool) $this->monetag_enabled,
            'adsgram_reward_block_id' => $this->adsgram_reward_block_id,
            'adsgram_speedup_block_id' => $this->adsgram_speedup_block_id,
            'adsgram_harvest_block_id' => $this->adsgram_harvest_block_id,
            'require_ad_on_harvest' => $this->require_ad_on_harvest,
            'main_currency_name' => $this->main_currency_name,
            'sub_currency_name' => $this->sub_currency_name,
            'main_currency_icon' => $this->main_currency_icon,
            'sub_currency_icon' => $this->sub_currency_icon,
            'building_name' => $this->building_name,
            'main_per_vnd' => $this->main_per_vnd,
            'main_per_sub' => $this->main_per_sub,
            'ad_reward_amount' => $this->ad_reward_amount,
            'ad_cooldown_minutes' => $this->ad_cooldown_minutes,
            'ad_daily_limit' => $this->ad_daily_limit,
            'ad_reduce_minutes' => $this->ad_reduce_minutes,
            'min_withdraw_vnd' => $this->min_withdraw_vnd,
            'theme_config' => $this->theme_config,
            'required_channels' => $this->required_channels ?? [],
            'community_chat_id' => $this->community_chat_id,
            'payout_channel_id' => $this->payout_channel_id,
        ];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function adminAccounts(): BelongsToMany
    {
        return $this->belongsToMany(AdminAccount::class, 'admin_game');
    }

    public function farmLevels(): HasMany
    {
        return $this->hasMany(FarmLevel::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function giftcodes(): HasMany
    {
        return $this->hasMany(Giftcode::class);
    }

    public function withdrawals(): HasMany
    {
        return $this->hasMany(Withdrawal::class);
    }
}
