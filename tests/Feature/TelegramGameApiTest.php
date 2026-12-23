<?php

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\ReferralController;
use App\Models\ChannelTaskCompletion;
use App\Models\FarmLevel;
use App\Models\Game;
use App\Models\Giftcode;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Repositories\PlayerRepository;
use App\Services\FarmService;
use App\Services\WithdrawalService;
use Database\Seeders\GameSeeder;
use Database\Seeders\UpdateCoffeeHarvestAdConfigSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function signedTelegramInitData(array $telegramUser, string $botToken, array $extra = []): string
{
    $data = array_merge([
        'auth_date' => (string) now()->timestamp,
        'query_id' => 'query-id',
        'user' => json_encode($telegramUser, JSON_THROW_ON_ERROR),
    ], $extra);
    ksort($data);

    $dataCheckString = implode("\n", array_map(
        static fn (string $key, string $value): string => "{$key}={$value}",
        array_keys($data),
        array_values($data),
    ));
    $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
    $data['hash'] = hash_hmac('sha256', $dataCheckString, $secretKey);

    return http_build_query($data);
}

function gameHeaders(Game $game, int $telegramId, string $botToken = 'test-bot-token'): array
{
    return [
        'X-Game-Slug' => $game->slug,
        'X-TG-Platform' => 'android',
        'X-Telegram-Init-Data' => signedTelegramInitData(
            ['id' => $telegramId, 'first_name' => 'Test'],
            $botToken,
        ),
    ];
}

function createFarmLevel(Game $game, int $level = 1, int $yield = 100000, int $cost = 500): FarmLevel
{
    return FarmLevel::query()->create([
        'game_id' => $game->id,
        'level' => $level,
        'yield_per_shift' => $yield,
        'shift_minutes' => 240,
        'upgrade_sub_cost' => $cost,
    ]);
}

it('returns public game configuration without secrets', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'bot_token' => 'private-bot-token',
        'adsgram_secret' => 'private-ads-secret',
        'monetag_zone_id' => 'coffee-zone',
        'monetag_secret' => 'private-monetag-secret',
        'monetag_enabled' => true,
        'adsgram_harvest_block_id' => 'coffee-harvest-block',
        'require_ad_on_harvest' => true,
    ]);

    $response = $this->getJson('/api/game-config', ['X-Game-Slug' => $game->slug]);

    $response->assertOk()
        ->assertJsonPath('game.slug', 'coffee')
        ->assertJsonPath('game.adsgram_harvest_block_id', 'coffee-harvest-block')
        ->assertJsonPath('game.require_ad_on_harvest', true)
        ->assertJsonPath('game.monetag_zone_id', 'coffee-zone')
        ->assertJsonPath('game.monetag_enabled', true)
        ->assertJsonMissing(['bot_token' => 'private-bot-token'])
        ->assertJsonMissing(['adsgram_secret' => 'private-ads-secret'])
        ->assertJsonMissing(['monetag_secret' => 'private-monetag-secret']);
});

it('returns only same-game referrals with integer main balances and public fields', function () {
    $game = Game::factory()->create(['slug' => 'coffee']);
    $otherGame = Game::factory()->create(['slug' => 'chicken']);
    $inviter = User::factory()->for($game)->create(['telegram_id' => 2101]);
    $sameGameReferral = User::factory()->for($game)->create([
        'telegram_id' => 2102,
        'referred_by' => $inviter->id,
        'main_balance' => 12500,
        'sub_balance' => 900,
    ]);
    User::factory()->for($otherGame)->create([
        'telegram_id' => 2103,
        'referred_by' => $inviter->id,
        'main_balance' => 999999,
    ]);
    $request = Request::create('/api/referrals');
    $request->attributes->set('game', $game);
    $request->attributes->set('telegram_user', ['id' => $inviter->telegram_id]);

    $response = app(ReferralController::class)->index($request, app(PlayerRepository::class));
    $payload = $response->getData(true);

    expect($response->getStatusCode())->toBe(200);
    expect($payload['data'])->toHaveCount(1);
    expect($payload['data'][0]['id'])->toBe($sameGameReferral->id);
    expect($payload['data'][0]['main_balance'])->toBe(12500);
    expect(array_keys($payload['data'][0]))->toBe([
        'id',
        'telegram_id',
        'username',
        'first_name',
        'main_balance',
        'created_at',
    ]);
});

it('returns 401 when Telegram init data has an invalid signature', function () {
    config(['services.telegram.mobile_only' => false]);
    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    $headers = gameHeaders($game, 2001);
    $headers['X-Telegram-Init-Data'] .= 'invalid';

    $this->postJson('/api/auth/me', [], $headers)
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Chữ ký Telegram không hợp lệ.');

    $this->assertDatabaseCount('users', 0);
});

it('returns 403 when a non-mobile Telegram platform is used', function () {
    config(['services.telegram.mobile_only' => true]);
    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    $headers = gameHeaders($game, 2002);
    $headers['X-TG-Platform'] = 'web';

    $this->postJson('/api/auth/me', [], $headers)
        ->assertForbidden()
        ->assertJsonPath('message', 'Chỉ hỗ trợ Telegram trên thiết bị di động.');
});

it('returns Vietnamese validation errors for invalid API input', function () {
    config(['services.telegram.mobile_only' => false]);
    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);

    $this->postJson('/api/shop/exchange', [], gameHeaders($game, 2003))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Dữ liệu không hợp lệ.')
        ->assertJsonPath('errors.sub_amount.0', 'Vui lòng nhập số vật phẩm.');
});

it('creates the Telegram player in the selected game and assigns a valid referrer', function () {
    config(['services.telegram.mobile_only' => false]);
    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    createFarmLevel($game);
    $inviter = User::factory()->for($game)->create(['telegram_id' => 3001]);
    $headers = gameHeaders($game, 3002);
    $headers['X-Telegram-Init-Data'] = signedTelegramInitData(
        ['id' => 3002, 'username' => 'new_player', 'first_name' => 'New'],
        'test-bot-token',
        ['start_param' => 'ref_3001'],
    );

    $response = $this->postJson('/api/auth/me', [], $headers);

    $response->assertOk()
        ->assertJsonPath('game.slug', 'coffee')
        ->assertJsonPath('user.telegram_id', 3002)
        ->assertJsonPath('user.referred_by', $inviter->id)
        ->assertJsonPath('level_config.yield_per_shift', 100000);
    $this->assertDatabaseHas('users', [
        'game_id' => $game->id,
        'telegram_id' => 3002,
        'referred_by' => $inviter->id,
        'last_platform' => 'android',
    ]);
});

it('starts a shift for an existing player with no harvest timer', function () {
    config(['services.telegram.mobile_only' => false]);
    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    createFarmLevel($game);
    User::factory()->for($game)->create([
        'telegram_id' => 3101,
        'harvest_ready_at' => null,
    ]);

    $response = $this->postJson('/api/auth/me', [], gameHeaders($game, 3101));

    $response->assertOk();
    expect($response->json('user.harvest_ready_at'))->not->toBeNull();
});

it('returns the remaining main ad cooldown and clamps expired cooldowns to zero', function () {
    config(['services.telegram.mobile_only' => false]);
    $now = now()->startOfSecond();
    $this->travelTo($now);

    $game = Game::factory()->create([
        'slug' => 'coffee',
        'bot_token' => 'test-bot-token',
        'ad_cooldown_minutes' => 20,
    ]);
    createFarmLevel($game);
    User::factory()->for($game)->create([
        'telegram_id' => 3201,
        'last_ad_at' => $now->copy()->subMinutes(5)->subSeconds(10),
    ]);
    User::factory()->for($game)->create([
        'telegram_id' => 3202,
        'last_ad_at' => $now->copy()->subMinutes(21),
    ]);

    $this->postJson('/api/auth/me', [], gameHeaders($game, 3201))
        ->assertOk()
        ->assertJsonPath('user.ad_cooldown_remaining_seconds', 890);

    $this->postJson('/api/auth/me', [], gameHeaders($game, 3202))
        ->assertOk()
        ->assertJsonPath('user.ad_cooldown_remaining_seconds', 0);
});

it('treats a restricted Telegram channel member as joined', function () {
    config(['services.telegram.mobile_only' => false]);
    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => ['status' => 'restricted', 'is_member' => true],
        ]),
    ]);
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'bot_token' => 'test-bot-token',
        'required_channels' => [
            ['title' => 'Cộng đồng', 'chat_id' => '@coffee', 'url' => 'https://t.me/coffee'],
        ],
    ]);

    $this->postJson('/api/auth/check-channels', [], gameHeaders($game, 3501))
        ->assertOk()
        ->assertJsonPath('all_joined', true)
        ->assertJsonPath('channels.0.joined', true);
});

it('rewards a joined channel task only once', function () {
    config(['services.telegram.mobile_only' => false]);
    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => ['status' => 'member'],
        ]),
    ]);
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'bot_token' => 'test-bot-token',
        'community_chat_id' => '@community',
        'payout_channel_id' => '@payout',
        'required_channels' => [
            [
                'chat_id' => '@community',
                'reward_main' => 2500,
            ],
            ['chat_id' => '@payout', 'reward_main' => 5000],
        ],
    ]);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 3601,
        'main_balance' => 0,
    ]);

    $this->getJson('/api/channel-tasks', gameHeaders($game, 3601))
        ->assertOk()
        ->assertJsonPath('tasks.0.reward_main', 2500)
        ->assertJsonPath('tasks.0.task_key', 'join_community')
        ->assertJsonPath('tasks.0.is_member', true)
        ->assertJsonPath('tasks.0.completed', false);

    $this->postJson('/api/channel-tasks/claim', ['task_key' => 'join_community'], gameHeaders($game, 3601))
        ->assertOk()
        ->assertJsonPath('already_claimed', false)
        ->assertJsonPath('task.completed', true);
    $this->postJson('/api/channel-tasks/claim', ['task_key' => 'join_community'], gameHeaders($game, 3601))
        ->assertOk()
        ->assertJsonPath('already_claimed', true);

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 2500]);
    $this->assertDatabaseCount('channel_task_completions', 1);
});

it('preserves previous channel task claims when migrating to task keys', function () {
    config(['services.telegram.mobile_only' => false]);
    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => ['status' => 'member'],
        ]),
    ]);
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'bot_token' => 'test-bot-token',
        'community_chat_id' => '@community',
        'required_channels' => [
            ['chat_id' => '@community', 'reward_main' => 2500],
        ],
    ]);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 3603,
        'main_balance' => 0,
    ]);
    ChannelTaskCompletion::query()->create([
        'game_id' => $game->id,
        'user_id' => $player->id,
        'channel_id' => '@community',
        'task_key' => 'legacy:@community',
        'reward_main' => 2500,
        'claimed_at' => now(),
    ]);

    $this->getJson('/api/channel-tasks', gameHeaders($game, 3603))
        ->assertOk()
        ->assertJsonPath('tasks.0.completed', true);
    $this->postJson('/api/channel-tasks/claim', ['task_key' => 'join_community'], gameHeaders($game, 3603))
        ->assertOk()
        ->assertJsonPath('already_claimed', true);

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 0]);
    $this->assertDatabaseCount('channel_task_completions', 1);
});

it('rejects channel task claims when the player is not a member', function () {
    config(['services.telegram.mobile_only' => false]);
    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/*' => Http::response([
            'ok' => true,
            'result' => ['status' => 'left'],
        ]),
    ]);
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'bot_token' => 'test-bot-token',
        'community_chat_id' => '@community',
        'required_channels' => [
            ['chat_id' => '@community', 'reward_main' => 2500],
        ],
    ]);
    User::factory()->for($game)->create(['telegram_id' => 3602]);

    $this->postJson(
        '/api/channel-tasks/claim',
        ['task_key' => 'join_community'],
        gameHeaders($game, 3602),
    )->assertUnprocessable()
        ->assertJsonPath('message', 'Bạn chưa tham gia kênh này. Hãy tham gia rồi kiểm tra lại.');

    $this->assertDatabaseCount('channel_task_completions', 0);
});

it('harvests one ready shift and records the balance in the same game', function () {
    config(['services.telegram.mobile_only' => false]);
    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    $otherGame = Game::factory()->create(['slug' => 'chicken', 'bot_token' => 'test-bot-token']);
    createFarmLevel($game);
    createFarmLevel($otherGame);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 4001,
        'harvest_ready_at' => now()->subMinute(),
        'main_balance' => 0,
    ]);

    $response = $this->postJson('/api/farm/harvest', [], gameHeaders($game, 4001));

    $response->assertOk()->assertJsonPath('user.main_balance', 100000);
    $this->assertDatabaseHas('wallet_transactions', [
        'game_id' => $game->id,
        'user_id' => $player->id,
        'type' => 'harvest',
        'amount' => 100000,
        'balance_after' => 100000,
    ]);

    $this->postJson('/api/farm/harvest', [], gameHeaders($otherGame, 4001))
        ->assertNotFound();
});

it('rejects direct harvests when AdsGram is required', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'require_ad_on_harvest' => true,
    ]);
    createFarmLevel($game);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 4002,
        'harvest_ready_at' => now()->subMinute(),
        'main_balance' => 0,
    ]);

    expect(fn () => app(FarmService::class)->harvest($game, $player->id))
        ->toThrow(ApiException::class, 'Thu hoạch cần hoàn tất quảng cáo.');

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 0]);
    $this->assertDatabaseCount('wallet_transactions', 0);
});

it('exchanges both currencies atomically at the configured ratio', function () {
    config(['services.telegram.mobile_only' => false]);
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'bot_token' => 'test-bot-token',
        'main_per_sub' => 125,
    ]);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 5001,
        'main_balance' => 2500,
        'sub_balance' => 0,
    ]);

    $this->postJson('/api/shop/exchange', ['sub_amount' => 10], gameHeaders($game, 5001))
        ->assertOk()
        ->assertJsonPath('user.main_balance', 1250)
        ->assertJsonPath('user.sub_balance', 10);

    expect(WalletTransaction::query()->where('game_id', $game->id)->where('user_id', $player->id)->count())
        ->toBe(2);
});

it('allows a withdrawal when Turnstile is not configured', function () {
    config([
        'services.telegram.mobile_only' => false,
        'services.turnstile.secret_key' => null,
    ]);
    Http::preventStrayRequests();

    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 6000,
        'main_balance' => 55000000,
    ]);

    $this->postJson('/api/withdrawals', [
        'vnd_amount' => 5000,
        'bank_code' => 'VCB',
        'account_number' => '0123456789',
        'account_name' => 'TEST USER',
    ], gameHeaders($game, 6000))
        ->assertCreated()
        ->assertJsonPath('withdrawal.status', 'pending');

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 0]);
    $this->assertDatabaseCount('withdrawals', 1);
});

it('requires valid Turnstile verification before creating a withdrawal', function () {
    config([
        'services.telegram.mobile_only' => false,
        'services.turnstile.secret_key' => 'turnstile-secret',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true]),
    ]);

    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 6001,
        'main_balance' => 55000000,
    ]);

    $this->postJson('/api/withdrawals', [
        'vnd_amount' => 5000,
        'bank_code' => 'VCB',
        'account_number' => '0123456789',
        'account_name' => 'TEST USER',
        'turnstile_token' => 'valid-turnstile-token',
    ], gameHeaders($game, 6001))
        ->assertCreated()
        ->assertJsonPath('withdrawal.main_amount', 55000000)
        ->assertJsonPath('withdrawal.status', 'pending');

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 0]);
    $this->assertDatabaseHas('wallet_transactions', [
        'game_id' => $game->id,
        'user_id' => $player->id,
        'type' => 'withdraw',
        'amount' => -55000000,
    ]);
});

it('does not debit a balance when Turnstile verification fails', function () {
    config([
        'services.telegram.mobile_only' => false,
        'services.turnstile.secret_key' => 'turnstile-secret',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => false]),
    ]);
    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 6501,
        'main_balance' => 55000000,
    ]);

    $this->postJson('/api/withdrawals', [
        'vnd_amount' => 5000,
        'bank_code' => 'VCB',
        'account_number' => '0123456789',
        'account_name' => 'TEST USER',
        'turnstile_token' => 'invalid-token',
    ], gameHeaders($game, 6501))
        ->assertStatus(422)
        ->assertJsonPath('message', 'Xác thực Turnstile thất bại.');

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 55000000]);
    $this->assertDatabaseCount('withdrawals', 0);
});

it('applies an AdsGram event only once', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'adsgram_secret' => 'callback-secret',
        'ad_reward_amount' => 300000,
    ]);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 7001,
        'main_balance' => 0,
    ]);
    $query = [
        'telegram_id' => 7001,
        'type' => 'main',
        'event_id' => 'event-7001',
        'secret' => 'callback-secret',
    ];

    $this->getJson('/api/ads/coffee/reward-callback?'.http_build_query($query))->assertOk();
    $this->getJson('/api/ads/coffee/reward-callback?'.http_build_query($query))->assertOk();

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 300000]);
    expect(WalletTransaction::query()->where('game_id', $game->id)->where('type', 'ad_reward')->count())
        ->toBe(1);
});

it('safely generates an event id for an AdsGram callback without one', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'adsgram_secret' => 'callback-secret',
        'ad_reward_amount' => 300000,
    ]);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 7002,
        'main_balance' => 0,
    ]);
    $query = [
        'telegram_id' => 7002,
        'type' => 'main',
        'secret' => 'callback-secret',
    ];

    $this->getJson('/api/ads/coffee/reward-callback?'.http_build_query($query))
        ->assertOk();

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 300000]);
    $transaction = WalletTransaction::query()
        ->where('game_id', $game->id)
        ->where('user_id', $player->id)
        ->where('type', 'ad_reward')
        ->firstOrFail();
    expect(str_starts_with((string) $transaction->ref_id, 'adsgram_7002_main_'))->toBeTrue();
});

it('applies an AdsGram harvest once without using the main ad cooldown', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'adsgram_secret' => 'callback-secret',
        'ad_cooldown_minutes' => 20,
    ]);
    createFarmLevel($game, 1, 100000);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 7003,
        'main_balance' => 1000,
        'harvest_ready_at' => now()->subMinute(),
        'last_ad_at' => now()->subMinute(),
        'ad_views_today' => 10,
    ]);
    $query = [
        'telegram_id' => 7003,
        'type' => 'harvest',
        'event_id' => 'harvest-event-7003',
        'secret' => 'callback-secret',
    ];

    $this->getJson('/api/ads/coffee/reward-callback?'.http_build_query($query))->assertOk();
    $this->getJson('/api/ads/coffee/reward-callback?'.http_build_query($query))->assertOk();

    $this->assertDatabaseHas('users', [
        'id' => $player->id,
        'main_balance' => 101000,
    ]);
    $this->assertDatabaseHas('wallet_transactions', [
        'game_id' => $game->id,
        'user_id' => $player->id,
        'type' => 'ad_reward',
        'ref_id' => 'harvest-event-7003',
        'amount' => 100000,
    ]);
    expect(WalletTransaction::query()
        ->where('game_id', $game->id)
        ->where('type', 'ad_reward')
        ->where('ref_id', 'harvest-event-7003')
        ->count())->toBe(1);
});

it('rejects an AdsGram harvest callback when the farm is not ready', function () {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'adsgram_secret' => 'callback-secret',
    ]);
    createFarmLevel($game);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 7004,
        'main_balance' => 1000,
        'harvest_ready_at' => now()->addMinute(),
    ]);

    $this->getJson('/api/ads/coffee/reward-callback?'.http_build_query([
        'telegram_id' => 7004,
        'type' => 'harvest',
        'event_id' => 'not-ready-harvest-event',
        'secret' => 'callback-secret',
    ]))
        ->assertStatus(409)
        ->assertJsonPath('message', 'Vườn chưa sẵn sàng để thu hoạch.');

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 1000]);
    $this->assertDatabaseCount('wallet_transactions', 0);
});

it('rejects a giftcode after the same player has redeemed it', function () {
    config(['services.telegram.mobile_only' => false]);
    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 8001,
        'main_balance' => 0,
    ]);
    Giftcode::query()->create([
        'game_id' => $game->id,
        'code' => 'WELCOME',
        'reward_main' => 1000,
        'reward_sub' => 5,
        'max_uses' => 10,
    ]);

    $this->postJson('/api/shop/giftcode', ['code' => 'welcome'], gameHeaders($game, 8001))
        ->assertOk()
        ->assertJsonPath('user.main_balance', 1000)
        ->assertJsonPath('user.sub_balance', 5);
    $this->postJson('/api/shop/giftcode', ['code' => 'WELCOME'], gameHeaders($game, 8001))
        ->assertStatus(409);

    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 1000, 'sub_balance' => 5]);
    $this->assertDatabaseHas('giftcodes', ['game_id' => $game->id, 'code' => 'WELCOME', 'used_count' => 1]);
});

it('refunds a rejected withdrawal only once', function () {
    config(['services.telegram.mobile_only' => false]);
    $game = Game::factory()->create(['slug' => 'coffee', 'bot_token' => 'test-bot-token']);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 9001,
        'main_balance' => 55000000,
        'is_admin' => true,
    ]);
    $withdrawal = app(WithdrawalService::class)->createRequest(
        $game,
        $player->id,
        5000,
        'VCB',
        '0123456789',
        'TEST USER',
        '127.0.0.1',
    );

    $this->postJson(
        "/api/admin/withdrawals/{$withdrawal->id}/process",
        ['action' => 'rejected', 'note' => 'Thông tin không hợp lệ'],
        gameHeaders($game, 9001),
    )->assertOk()->assertJsonPath('withdrawal.status', 'rejected');

    $this->postJson(
        "/api/admin/withdrawals/{$withdrawal->id}/process",
        ['action' => 'rejected'],
        gameHeaders($game, 9001),
    )->assertStatus(409);

    $this->assertDatabaseHas('wallet_transactions', [
        'game_id' => $game->id,
        'user_id' => $player->id,
        'type' => 'withdraw_refund',
        'ref_id' => (string) $withdrawal->id,
        'amount' => 55000000,
    ]);
    $this->assertDatabaseHas('users', ['id' => $player->id, 'main_balance' => 55000000]);
});

it('keeps a paid withdrawal approved when Telegram payout notification fails', function () {
    config(['services.telegram.mobile_only' => false]);
    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/*' => Http::response([
            'ok' => false,
            'description' => 'Forbidden',
        ]),
    ]);
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'bot_token' => 'test-bot-token',
        'payout_channel_id' => '@configured-payout',
        'main_currency_name' => 'Configured currency',
    ]);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 673750261,
        'main_balance' => 55000000,
        'is_admin' => true,
    ]);
    $withdrawal = app(WithdrawalService::class)->createRequest(
        $game,
        $player->id,
        5000,
        'VCB',
        '0123456789',
        'TEST USER',
        '127.0.0.1',
    );

    $this->postJson(
        "/api/admin/withdrawals/{$withdrawal->id}/process",
        ['action' => 'paid'],
        gameHeaders($game, 673750261),
    )->assertOk()->assertJsonPath('withdrawal.status', 'paid');

    $this->assertDatabaseHas('withdrawals', ['id' => $withdrawal->id, 'status' => 'paid']);
    Http::assertSent(fn ($request): bool => str_contains($request->url(), '/sendMessage')
        && $request['chat_id'] === '@configured-payout'
        && str_contains($request['text'], 'ID 673***261')
        && str_contains($request['text'], 'Configured currency')
        && ! str_contains($request['text'], '0123456789')
    );
});

it('seeds game database fields from game-specific configuration', function () {
    config([
        'services.telegram.games.coffee.bot_token' => 'configured-bot-token',
        'services.telegram.games.coffee.bot_username' => 'configured-coffee-bot',
        'services.telegram.games.coffee.adsgram_secret' => 'configured-ads-secret',
        'services.telegram.games.coffee.adsgram_reward_block_id' => 'configured-reward-block',
        'services.telegram.games.coffee.adsgram_speedup_block_id' => 'configured-speedup-block',
        'services.telegram.games.coffee.adsgram_harvest_block_id' => 'configured-harvest-block',
        'services.telegram.games.coffee.require_ad_on_harvest' => false,
        'services.telegram.games.coffee.community_chat_id' => '@configured-community',
        'services.telegram.games.coffee.payout_channel_id' => '@configured-payout',
        'services.telegram.games.coffee.main_per_vnd' => 12000,
    ]);

    $this->seed(GameSeeder::class);

    $this->assertDatabaseHas('games', [
        'slug' => 'coffee',
        'bot_token' => 'configured-bot-token',
        'bot_username' => 'configured-coffee-bot',
        'adsgram_secret' => 'configured-ads-secret',
        'adsgram_reward_block_id' => 'configured-reward-block',
        'adsgram_speedup_block_id' => 'configured-speedup-block',
        'adsgram_harvest_block_id' => 'configured-harvest-block',
        'require_ad_on_harvest' => false,
        'community_chat_id' => '@configured-community',
        'payout_channel_id' => '@configured-payout',
        'main_per_vnd' => 12000,
    ]);
});

it('seeds ten four-hour levels for both sample games', function () {
    $this->seed(GameSeeder::class);

    foreach (['coffee', 'chicken'] as $slug) {
        $game = Game::query()->where('slug', $slug)->firstOrFail();
        expect(FarmLevel::query()->where('game_id', $game->id)->count())->toBe(10);
        expect(FarmLevel::query()->where('game_id', $game->id)->where('level', 1)->value('yield_per_shift'))
            ->toBe(100000);
        expect(FarmLevel::query()->where('game_id', $game->id)->where('level', 10)->value('yield_per_shift'))
            ->toBe(1250000);
    }

    $coffee = Game::query()->where('slug', 'coffee')->firstOrFail();
    $coffee->forceFill([
        'bot_token' => 'configured-token',
        'adsgram_secret' => 'configured-secret',
        'is_active' => false,
    ])->save();

    $this->seed(GameSeeder::class);

    $this->assertDatabaseHas('games', [
        'id' => $coffee->id,
        'bot_token' => 'configured-token',
        'adsgram_secret' => 'configured-secret',
        'is_active' => false,
    ]);
});

it('requires harvest ads for coffee by default but not for chicken', function () {
    $this->seed(GameSeeder::class);

    $this->assertDatabaseHas('games', [
        'slug' => 'coffee',
        'require_ad_on_harvest' => true,
    ]);
    $this->assertDatabaseHas('games', [
        'slug' => 'chicken',
        'require_ad_on_harvest' => false,
    ]);
});

it('updates harvest ad settings only for coffee game id 67314', function () {
    $coffee = Game::factory()->create([
        'id' => 67314,
        'slug' => 'coffee',
        'name' => 'Configured Coffee',
        'require_ad_on_harvest' => false,
    ]);
    $otherGame = Game::factory()->create([
        'slug' => 'chicken',
        'require_ad_on_harvest' => false,
    ]);
    config([
        'services.telegram.games.coffee.adsgram_harvest_block_id' => 'coffee-harvest-block',
        'services.telegram.games.coffee.require_ad_on_harvest' => true,
    ]);

    $this->seed(UpdateCoffeeHarvestAdConfigSeeder::class);

    $coffee->refresh();
    $otherGame->refresh();
    expect($coffee->adsgram_harvest_block_id)->toBe('coffee-harvest-block');
    expect($coffee->require_ad_on_harvest)->toBeTrue();
    expect($coffee->name)->toBe('Configured Coffee');
    expect($otherGame->require_ad_on_harvest)->toBeFalse();
    expect($otherGame->adsgram_harvest_block_id)->toBeNull();
});
