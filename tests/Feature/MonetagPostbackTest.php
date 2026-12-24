<?php

use App\Models\FarmLevel;
use App\Models\Game;
use App\Models\User;
use App\Models\WalletTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function monetagPostbackUrl(array $query): string
{
    return '/api/ads/monetag/postback?'.http_build_query(array_merge([
        'secret' => 'monetag-secret',
        'telegram_id' => 93001,
        'event_type' => 'impression',
        'reward_event_type' => 'valued',
        'zone_id' => 'zone-123',
        'request_var' => 'main',
        'ymid' => 'coffee_93001_main_12345_unique',
    ], $query));
}

function createMonetagGame(): Game
{
    return Game::factory()->create([
        'slug' => 'coffee',
        'monetag_zone_id' => 'zone-123',
        'monetag_secret' => 'monetag-secret',
        'monetag_enabled' => true,
        'ad_reward_amount' => 300000,
        'ad_cooldown_minutes' => 0,
        'ad_daily_limit' => 10,
        'ad_reduce_minutes' => 30,
    ]);
}

it('processes only valued Monetag postbacks and deduplicates by ymid', function () {
    $game = createMonetagGame();
    $player = User::factory()->for($game)->create([
        'telegram_id' => 93001,
        'main_balance' => 0,
    ]);

    $this->getJson(monetagPostbackUrl([
        'reward_event_type' => 'non_valued',
    ]))->assertOk()->assertJsonPath('status', 'ignored');
    $this->assertDatabaseCount('monetag_postback_logs', 0);

    $this->getJson(monetagPostbackUrl([]))->assertOk()->assertJsonPath('status', 'processed');
    $this->getJson(monetagPostbackUrl(['event_type' => 'click']))
        ->assertOk()
        ->assertJsonPath('status', 'duplicate');

    expect($player->refresh()->main_balance)->toBe(300000);
    expect(WalletTransaction::query()
        ->where('game_id', $game->id)
        ->where('type', 'ad_reward')
        ->count())->toBe(1);
    $this->assertDatabaseHas('monetag_postback_logs', [
        'ymid' => 'coffee_93001_main_12345_unique',
        'user_id' => $player->id,
        'callback_type' => 'main',
        'status' => 'processed',
    ]);
});

it('maps speedup, harvest, and rewarded popup placements to their matching rewards', function () {
    $game = createMonetagGame();
    $player = User::factory()->for($game)->create([
        'telegram_id' => 93001,
        'harvest_ready_at' => now()->addMinutes(40),
        'main_balance' => 0,
    ]);
    FarmLevel::query()->create([
        'game_id' => $game->id,
        'level' => 1,
        'yield_per_shift' => 100000,
        'shift_minutes' => 240,
        'upgrade_sub_cost' => 500,
    ]);

    $this->getJson(monetagPostbackUrl([
        'ymid' => 'speedup-event',
        'request_var' => 'speedup',
    ]))->assertOk();
    expect($player->refresh()->harvest_ready_at->timestamp)
        ->toBeLessThan(now()->addMinutes(40)->timestamp);

    $player->update(['harvest_ready_at' => now()->subMinute()]);
    $this->getJson(monetagPostbackUrl([
        'ymid' => 'harvest-event',
        'request_var' => 'harvest',
    ]))->assertOk();
    expect($player->refresh()->main_balance)->toBe(100000);

    $this->getJson(monetagPostbackUrl([
        'ymid' => 'popup-event',
        'request_var' => 'zone-123_pop_bonus',
    ]))->assertOk();
    expect($player->refresh()->main_balance)->toBe(130000);
    $this->assertDatabaseHas('monetag_postback_logs', [
        'ymid' => 'popup-event',
        'callback_type' => 'pop_bonus',
        'status' => 'processed',
    ]);
});

it('rejects invalid Monetag secrets and disabled zones, and hides secrets from game-config', function () {
    $game = createMonetagGame();
    $this->getJson(monetagPostbackUrl(['secret' => 'incorrect']))->assertForbidden();

    $game->update(['monetag_enabled' => false]);
    $this->getJson(monetagPostbackUrl([]))->assertForbidden();

    $game->update(['monetag_enabled' => true]);
    $this->getJson('/api/game-config', ['X-Game-Slug' => $game->slug])
        ->assertOk()
        ->assertJsonPath('game.monetag_zone_id', 'zone-123')
        ->assertJsonPath('game.monetag_enabled', true)
        ->assertJsonMissing(['monetag_secret' => 'monetag-secret']);
});

it('enforces cooldown between rewarded popup displays without blocking main ads', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'monetag_zone_id' => 'zone-123',
        'monetag_secret' => 'monetag-secret',
        'monetag_enabled' => true,
        'ad_reward_amount' => 300000,
        'ad_cooldown_minutes' => 20,
        'ad_daily_limit' => 10,
        'ad_reduce_minutes' => 30,
    ]);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 93001,
        'main_balance' => 0,
    ]);

    $this->getJson(monetagPostbackUrl([
        'ymid' => 'pop-1',
        'request_var' => 'pop_bonus',
    ]))->assertOk()->assertJsonPath('status', 'processed');
    expect($player->refresh()->main_balance)->toBe(30000);

    // Second popup within cooldown is rejected with HTTP 200 and no extra reward.
    $this->getJson(monetagPostbackUrl([
        'ymid' => 'pop-2',
        'request_var' => 'zone-123_pop_bonus',
    ]))->assertOk()->assertJsonPath('status', 'processed');
    expect($player->refresh()->main_balance)->toBe(30000);
    $this->assertDatabaseHas('monetag_postback_logs', [
        'ymid' => 'pop-2',
        'callback_type' => 'pop_bonus',
        'status' => 'rejected',
    ]);

    // Main ad reward still succeeds independently of pop_bonus cooldown.
    $this->getJson(monetagPostbackUrl([
        'ymid' => 'main-1',
        'request_var' => 'main',
    ]))->assertOk()->assertJsonPath('status', 'processed');
    expect($player->refresh()->main_balance)->toBe(330000);

    // After cooldown expires, a new pop_bonus is rewarded again.
    $this->travel(21)->minutes();
    $this->getJson(monetagPostbackUrl([
        'ymid' => 'pop-3',
        'request_var' => 'pop_bonus',
    ]))->assertOk()->assertJsonPath('status', 'processed');
    expect($player->refresh()->main_balance)->toBe(360000);
});

it('enforces cooldown between speedup ad rewards across AdsGram and Monetag', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'adsgram_secret' => 'adsgram-secret',
        'monetag_zone_id' => 'zone-123',
        'monetag_secret' => 'monetag-secret',
        'monetag_enabled' => true,
        'ad_reward_amount' => 300000,
        'ad_cooldown_minutes' => 20,
        'ad_daily_limit' => 10,
        'ad_reduce_minutes' => 30,
    ]);
    $initialReadyAt = now()->addMinutes(120);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 93001,
        'harvest_ready_at' => $initialReadyAt,
    ]);

    // First speedup via Monetag succeeds and reduces harvest_ready_at by 30 minutes.
    $this->getJson(monetagPostbackUrl([
        'ymid' => 'speedup-1',
        'request_var' => 'speedup',
    ]))->assertOk()->assertJsonPath('status', 'processed');
    $afterFirst = $player->refresh()->harvest_ready_at->timestamp;
    expect($afterFirst)->toBe($initialReadyAt->copy()->subMinutes(30)->timestamp);

    // Second speedup via Monetag within cooldown is rejected (HTTP 200, no extra reduction).
    $this->getJson(monetagPostbackUrl([
        'ymid' => 'speedup-2',
        'request_var' => 'speedup',
    ]))->assertOk()->assertJsonPath('status', 'processed');
    expect($player->refresh()->harvest_ready_at->timestamp)->toBe($afterFirst);
    $this->assertDatabaseHas('monetag_postback_logs', [
        'ymid' => 'speedup-2',
        'callback_type' => 'speedup',
        'status' => 'rejected',
    ]);

    // Speedup via AdsGram within the same cooldown is also rejected.
    $this->getJson('/api/ads/coffee/reward-callback?'.http_build_query([
        'telegram_id' => 93001,
        'type' => 'speedup',
        'event_id' => 'adsgram-speedup-1',
        'secret' => 'adsgram-secret',
    ]))->assertStatus(429);
    expect($player->refresh()->harvest_ready_at->timestamp)->toBe($afterFirst);

    // After cooldown expires, speedup works again.
    $this->travel(21)->minutes();
    $this->getJson(monetagPostbackUrl([
        'ymid' => 'speedup-3',
        'request_var' => 'speedup',
    ]))->assertOk()->assertJsonPath('status', 'processed');
    expect($player->refresh()->harvest_ready_at->timestamp)
        ->toBe($initialReadyAt->copy()->subMinutes(60)->timestamp);
});
