<?php

use App\Models\AdminAccount;
use App\Models\AdsgramCallbackLog;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function adminDashboardToken(AdminAccount $admin): string
{
    return $admin->createToken('test-admin', ['admin'])->plainTextToken;
}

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
