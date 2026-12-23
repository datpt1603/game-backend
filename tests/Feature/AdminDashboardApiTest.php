<?php

use App\Models\AdminAccount;
use App\Models\AdsgramCallbackLog;
use App\Models\FarmLevel;
use App\Models\Game;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function adminDashboardToken(AdminAccount $admin): string
{
    return $admin->createToken('test-admin', ['admin'])->plainTextToken;
}

it('creates a master admin without requiring game slugs', function () {
    $this->artisan('admin:create', [
        'email' => 'master@example.com',
        'games' => [],
        '--master' => true,
    ])
        ->expectsQuestion('Password (minimum 12 characters)', 'a-strong-password')
        ->expectsQuestion('Confirm password', 'a-strong-password')
        ->expectsOutputToContain('all current and future games')
        ->assertExitCode(0);

    $admin = AdminAccount::query()->where('email', 'master@example.com')->firstOrFail();
    expect($admin->is_master)->toBeTrue()
        ->and($admin->games()->exists())->toBeFalse();
});

it('issues a Sanctum token for valid admin credentials and returns only authorized games', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'bot_token' => 'private-bot-token',
        'adsgram_secret' => 'private-ads-secret',
    ]);
    $otherGame = Game::factory()->create(['slug' => 'chicken']);
    $admin = AdminAccount::query()->create([
        'name' => 'Admin',
        'email' => 'admin@example.com',
        'password' => 'a-strong-password',
    ]);
    $admin->games()->attach($game);

    $this->postJson('/api/admin/auth/login', [
        'email' => $admin->email,
        'password' => 'wrong-password',
    ])->assertUnauthorized();

    $tokenResponse = $this->postJson('/api/admin/auth/login', [
        'email' => $admin->email,
        'password' => 'a-strong-password',
    ])->assertOk()->assertJsonStructure(['token', 'admin' => ['id', 'email', 'games']]);

    $token = $tokenResponse->json('token');
    $this->withToken($token)
        ->getJson('/api/admin/games')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'coffee')
        ->assertJsonMissing(['bot_token' => 'private-bot-token'])
        ->assertJsonMissing(['adsgram_secret' => 'private-ads-secret']);

    $this->withToken($token)
        ->getJson('/api/admin/dashboard', ['X-Game-Slug' => 'chicken'])
        ->assertForbidden();

    $this->withToken($token)
        ->patchJson('/api/admin/games/coffee', ['main_currency_icon' => '☕'], ['X-Game-Slug' => 'coffee'])
        ->assertOk()
        ->assertJsonPath('game.main_currency_icon', '☕');

    expect($otherGame->exists)->toBeTrue();
});

it('scopes dashboard, player search, and callback logs to the selected game', function () {
    $game = Game::factory()->create(['slug' => 'coffee']);
    $otherGame = Game::factory()->create(['slug' => 'chicken']);
    $admin = AdminAccount::query()->create([
        'name' => 'Admin',
        'email' => 'admin@example.com',
        'password' => 'a-strong-password',
    ]);
    $admin->games()->attach([$game->id, $otherGame->id]);

    $player = User::factory()->create([
        'game_id' => $game->id,
        'telegram_id' => 7001,
        'first_name' => 'Coffee Player',
    ]);
    User::factory()->create([
        'game_id' => $otherGame->id,
        'telegram_id' => 7002,
        'first_name' => 'Chicken Player',
    ]);
    AdsgramCallbackLog::query()->create([
        'game_id' => $game->id,
        'user_id' => $player->id,
        'telegram_id' => $player->telegram_id,
        'callback_type' => 'main',
        'event_id' => 'evt-1',
        'status' => 'processed',
    ]);

    $headers = ['Authorization' => 'Bearer '.adminDashboardToken($admin)];
    $this->getJson('/api/admin/dashboard', $headers + ['X-Game-Slug' => 'all'])
        ->assertOk()
        ->assertJsonPath('stats.players', 2)
        ->assertJsonPath('stats.ad_views_today', 1);

    $this->getJson('/api/admin/users?search=7001', $headers + ['X-Game-Slug' => 'coffee'])
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.telegram_id', 7001);

    $this->getJson('/api/admin/logs?type=callback&callback_type=main', $headers + ['X-Game-Slug' => 'coffee'])
        ->assertOk()
        ->assertJsonPath('callbacks.data.0.event_id', 'evt-1')
        ->assertJsonPath('tasks', null);
});

it('gives master admins access to all current games without game assignments', function () {
    $game = Game::factory()->create(['slug' => 'coffee']);
    $admin = AdminAccount::query()->create([
        'name' => 'Master',
        'email' => 'master@example.com',
        'password' => 'a-strong-password',
    ]);
    $admin->forceFill(['is_master' => true])->save();
    $futureGame = Game::factory()->create(['slug' => 'chicken']);

    $headers = ['Authorization' => 'Bearer '.adminDashboardToken($admin)];
    $this->postJson('/api/admin/auth/login', [
        'email' => $admin->email,
        'password' => 'a-strong-password',
    ])->assertOk()
        ->assertJsonPath('admin.is_master', true)
        ->assertJsonCount(2, 'admin.games');

    $this->getJson('/api/admin/auth/me', $headers)
        ->assertOk()
        ->assertJsonPath('admin.is_master', true)
        ->assertJsonCount(2, 'admin.games');

    $this->getJson('/api/admin/games', $headers)
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->getJson('/api/admin/dashboard', $headers + ['X-Game-Slug' => 'all'])
        ->assertOk()
        ->assertJsonPath('stats.active_games', 2);

    $this->patchJson('/api/admin/games/chicken', ['name' => 'Chicken Master Edit'], $headers + ['X-Game-Slug' => 'chicken'])
        ->assertOk()
        ->assertJsonPath('game.name', 'Chicken Master Edit');

    expect($game->exists)->toBeTrue();
    expect($futureGame->exists)->toBeTrue();
});

it('allows only master admins to create games and never returns secrets', function () {
    $master = AdminAccount::query()->create([
        'name' => 'Master',
        'email' => 'master@example.com',
        'password' => 'a-strong-password',
    ]);
    $master->forceFill(['is_master' => true])->save();

    $payload = [
        'name' => 'New Garden',
        'slug' => 'new-garden',
        'is_active' => false,
        'bot_token' => 'private-bot-token',
        'bot_username' => 'new_garden_bot',
        'community_chat_id' => '-100123',
        'payout_channel_id' => '-100456',
        'adsgram_secret' => 'private-ads-secret',
        'monetag_zone_id' => 'new-game-zone',
        'monetag_secret' => 'private-monetag-secret',
        'monetag_enabled' => true,
        'adsgram_reward_block_id' => 'reward-block',
        'adsgram_speedup_block_id' => 'speedup-block',
        'adsgram_harvest_block_id' => 'harvest-block',
        'require_ad_on_harvest' => false,
        'main_currency_name' => 'Gold',
        'sub_currency_name' => 'Seed',
        'main_currency_icon' => 'G',
        'sub_currency_icon' => 'S',
        'building_name' => 'Garden',
        'main_per_vnd' => 1000,
        'main_per_sub' => 10,
        'ad_reward_amount' => 50,
        'ad_cooldown_minutes' => 5,
        'ad_daily_limit' => 12,
        'ad_reduce_minutes' => 10,
        'min_withdraw_vnd' => 5000,
    ];

    $this->withToken(adminDashboardToken($master))
        ->postJson('/api/admin/games', $payload, ['X-Game-Slug' => 'all'])
        ->assertCreated()
        ->assertJsonPath('game.slug', 'new-garden')
        ->assertJsonPath('game.is_active', false)
        ->assertJsonPath('game.monetag_zone_id', 'new-game-zone')
        ->assertJsonPath('game.monetag_enabled', true)
        ->assertJsonPath('game.monetag_secret_configured', true)
        ->assertJsonMissing(['bot_token' => 'private-bot-token'])
        ->assertJsonMissing(['adsgram_secret' => 'private-ads-secret'])
        ->assertJsonMissing(['monetag_secret' => 'private-monetag-secret']);

    $this->assertDatabaseHas('games', [
        'slug' => 'new-garden',
        'bot_token' => 'private-bot-token',
        'adsgram_secret' => 'private-ads-secret',
        'monetag_zone_id' => 'new-game-zone',
        'monetag_secret' => 'private-monetag-secret',
        'monetag_enabled' => true,
        'is_active' => false,
    ]);
});

it('denies game creation to non-master admins', function () {
    $game = Game::factory()->create(['slug' => 'existing']);
    $admin = AdminAccount::query()->create([
        'name' => 'Scoped admin',
        'email' => 'scoped@example.com',
        'password' => 'a-strong-password',
    ]);
    $admin->games()->attach($game);

    $this->withToken(adminDashboardToken($admin))
        ->postJson('/api/admin/games', [
            'name' => 'Unauthorized Game',
            'slug' => 'unauthorized-game',
        ], ['X-Game-Slug' => 'all'])
        ->assertForbidden();

    $this->assertDatabaseMissing('games', ['slug' => 'unauthorized-game']);
});

it('reuses the existing withdrawal endpoints for scoped admin-account sessions', function () {
    $game = Game::factory()->create(['slug' => 'coffee']);
    $admin = AdminAccount::query()->create([
        'name' => 'Admin',
        'email' => 'admin@example.com',
        'password' => 'a-strong-password',
    ]);
    $admin->games()->attach($game);
    $player = User::factory()->create([
        'game_id' => $game->id,
        'telegram_id' => 7003,
    ]);
    $withdrawal = Withdrawal::query()->create([
        'game_id' => $game->id,
        'user_id' => $player->id,
        'main_amount' => 50000,
        'vnd_amount' => 5000,
        'bank_code' => 'TEST',
        'account_number' => '1234567890',
        'account_name' => 'Test Player',
        'status' => 'pending',
        'request_ip' => '127.0.0.1',
    ]);

    $token = adminDashboardToken($admin);
    $this->withToken($token)
        ->getJson('/api/admin/withdrawals?search=7003', ['X-Game-Slug' => 'all'])
        ->assertOk()
        ->assertJsonPath('data.0.withdrawal.id', $withdrawal->id)
        ->assertJsonPath('data.0.withdrawal.user.telegram_id', 7003);

    $this->withToken($token)
        ->postJson("/api/admin/withdrawals/{$withdrawal->id}/process", [
            'action' => 'rejected',
            'note' => 'Thông tin cần cập nhật.',
        ], ['X-Game-Slug' => 'coffee'])
        ->assertOk()
        ->assertJsonPath('withdrawal.status', 'rejected');

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 50000]);
});

it('records successful and rejected AdsGram callbacks without storing callback secrets', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'adsgram_secret' => 'callback-secret',
    ]);
    $user = User::factory()->create([
        'game_id' => $game->id,
        'telegram_id' => 7004,
        'farm_level' => 1,
    ]);
    FarmLevel::query()->create([
        'game_id' => $game->id,
        'level' => 1,
        'yield_per_shift' => 100,
        'shift_minutes' => 60,
        'upgrade_sub_cost' => 10,
    ]);

    $this->getJson('/api/ads/coffee/reward-callback?telegram_id=7004&type=main&event_id=event-ok&secret=callback-secret')
        ->assertOk();
    $this->assertDatabaseHas('adsgram_callback_logs', [
        'game_id' => $game->id,
        'user_id' => $user->id,
        'callback_type' => 'main',
        'event_id' => 'event-ok',
        'status' => 'processed',
    ]);

    $game->update(['ad_daily_limit' => 0]);
    $this->getJson('/api/ads/coffee/reward-callback?telegram_id=7004&type=main&event_id=event-rejected&secret=callback-secret')
        ->assertStatus(429);
    $this->assertDatabaseHas('adsgram_callback_logs', [
        'game_id' => $game->id,
        'user_id' => $user->id,
        'event_id' => 'event-rejected',
        'status' => 'rejected',
    ]);
    $this->assertDatabaseMissing('adsgram_callback_logs', ['error_message' => 'callback-secret']);
});
