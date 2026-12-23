<?php

use App\Models\FarmLevel;
use App\Models\Game;
use App\Models\User;
use App\Models\Withdrawal;
use App\Repositories\PlayerRepository;
use App\Services\FarmService;
use App\Services\TelegramPayoutNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('notifies ripe players through each active game bot and only once per cycle', function () {
    $firstGame = Game::factory()->create([
        'name' => 'Coffee Garden',
        'bot_token' => 'coffee-bot-token',
        'bot_username' => 'coffee_garden_bot',
    ]);
    $secondGame = Game::factory()->create([
        'name' => 'Chicken Farm',
        'bot_token' => 'chicken-bot-token',
        'bot_username' => 'chicken_farm_bot',
    ]);
    $inactiveGame = Game::factory()->create([
        'bot_token' => 'inactive-bot-token',
        'bot_username' => 'inactive_farm_bot',
        'is_active' => false,
    ]);

    $firstReadyPlayer = User::factory()->for($firstGame)->create([
        'telegram_id' => 930001,
        'harvest_ready_at' => now()->subMinute(),
    ]);
    $secondReadyPlayer = User::factory()->for($secondGame)->create([
        'telegram_id' => 930002,
        'harvest_ready_at' => now()->subMinute(),
    ]);
    $futurePlayer = User::factory()->for($firstGame)->create([
        'telegram_id' => 930003,
        'harvest_ready_at' => now()->addMinute(),
    ]);
    $alreadyNotifiedPlayer = User::factory()->for($firstGame)->create([
        'telegram_id' => 930004,
        'harvest_ready_at' => now()->subMinute(),
        'harvest_notified_at' => now()->subMinute(),
    ]);
    $inactiveGamePlayer = User::factory()->for($inactiveGame)->create([
        'telegram_id' => 930005,
        'harvest_ready_at' => now()->subMinute(),
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/*/sendMessage' => Http::response(['ok' => true], 200),
    ]);

    $this->artisan('farm:notify-harvest-ready')->assertSuccessful();

    Http::assertSentCount(2);
    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.telegram.org/botcoffee-bot-token/sendMessage'
        && $request['chat_id'] === '930001'
        && $request['text'] === '🌱 Coffee Garden đã sẵn sàng thu hoạch! Vào nhận thưởng ngay nhé.'
        && $request['reply_markup']['inline_keyboard'][0][0]['url'] === 'https://t.me/coffee_garden_bot'
    );
    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.telegram.org/botchicken-bot-token/sendMessage'
        && $request['chat_id'] === '930002'
        && $request['text'] === '🌱 Chicken Farm đã sẵn sàng thu hoạch! Vào nhận thưởng ngay nhé.'
        && $request['reply_markup']['inline_keyboard'][0][0]['url'] === 'https://t.me/chicken_farm_bot'
    );
    Http::assertNotSent(fn (ClientRequest $request): bool => in_array($request['chat_id'], ['930003', '930004', '930005'], true)
    );

    expect($firstReadyPlayer->refresh()->harvest_notified_at)->not->toBeNull();
    expect($secondReadyPlayer->refresh()->harvest_notified_at)->not->toBeNull();
    expect($futurePlayer->refresh()->harvest_notified_at)->toBeNull();
});

it('marks blocked and failed Telegram sends as processed without resending them', function () {
    $game = Game::factory()->create([
        'bot_token' => 'test-bot-token',
        'bot_username' => 'test_farm_bot',
    ]);
    $blockedPlayer = User::factory()->for($game)->create([
        'telegram_id' => 930011,
        'harvest_ready_at' => now()->subMinute(),
    ]);
    $failedPlayer = User::factory()->for($game)->create([
        'telegram_id' => 930012,
        'harvest_ready_at' => now()->subMinute(),
    ]);

    Http::preventStrayRequests();
    Http::fake(function (ClientRequest $request) use ($blockedPlayer) {
        if ($request['chat_id'] === (string) $blockedPlayer->telegram_id) {
            return Http::response([
                'ok' => false,
                'description' => 'Forbidden: bot was blocked by the user',
            ], 403);
        }

        return Http::failedConnection();
    });

    $this->artisan('farm:notify-harvest-ready')->assertSuccessful();
    $this->artisan('farm:notify-harvest-ready')->assertSuccessful();

    Http::assertSentCount(2);
    expect($blockedPlayer->refresh()->harvest_notified_at)->not->toBeNull();
    expect($failedPlayer->refresh()->harvest_notified_at)->not->toBeNull();
});

it('resets the reminder marker when a player starts a new planting cycle', function () {
    $game = Game::factory()->create();
    FarmLevel::query()->create([
        'game_id' => $game->id,
        'level' => 1,
        'yield_per_shift' => 100000,
        'shift_minutes' => 240,
        'upgrade_sub_cost' => 500,
    ]);
    $player = User::factory()->for($game)->create([
        'telegram_id' => 930021,
        'harvest_ready_at' => null,
        'harvest_notified_at' => now()->subMinute(),
    ]);

    $updatedPlayer = app(PlayerRepository::class)->syncFromTelegram(
        $game,
        ['id' => $player->telegram_id, 'first_name' => $player->first_name],
        null,
        null,
        null,
    );

    expect($updatedPlayer->harvest_ready_at->isFuture())->toBeTrue();
    expect($updatedPlayer->harvest_notified_at)->toBeNull();
});

it('resets the reminder marker after harvesting and an unfinished speedup', function () {
    $game = Game::factory()->create(['ad_reduce_minutes' => 5]);
    FarmLevel::query()->create([
        'game_id' => $game->id,
        'level' => 1,
        'yield_per_shift' => 100000,
        'shift_minutes' => 240,
        'upgrade_sub_cost' => 500,
    ]);
    $readyPlayer = User::factory()->for($game)->create([
        'telegram_id' => 930031,
        'harvest_ready_at' => now()->subMinute(),
        'harvest_notified_at' => now()->subMinute(),
    ]);
    $speedupPlayer = User::factory()->for($game)->create([
        'telegram_id' => 930032,
        'harvest_ready_at' => now()->addMinutes(15),
        'harvest_notified_at' => now()->subMinute(),
    ]);

    app(FarmService::class)->harvest($game, $readyPlayer->id);
    app(FarmService::class)->handleAdReward($game, $speedupPlayer->telegram_id, 'speedup', 'speedup-reset-test');

    expect($readyPlayer->refresh()->harvest_notified_at)->toBeNull();
    expect($speedupPlayer->refresh()->harvest_notified_at)->toBeNull();
    expect($speedupPlayer->harvest_ready_at->isFuture())->toBeTrue();
});

it('sends payout messages through the shared Telegram sender', function () {
    $game = Game::factory()->create([
        'bot_token' => 'payout-bot-token',
        'payout_channel_id' => '@payout_channel',
        'main_currency_name' => 'Configured currency',
    ]);
    $player = User::factory()->for($game)->create(['telegram_id' => 930041]);
    $withdrawal = Withdrawal::query()->create([
        'game_id' => $game->id,
        'user_id' => $player->id,
        'main_amount' => 12345,
        'vnd_amount' => 5000,
        'bank_code' => 'VCB',
        'account_number' => '0123456789',
        'account_name' => 'Test User',
        'status' => 'paid',
        'request_ip' => '127.0.0.1',
    ]);

    Http::preventStrayRequests();
    Http::fake([
        'api.telegram.org/*/sendMessage' => Http::response(['ok' => true], 200),
    ]);

    app(TelegramPayoutNotifier::class)->notifyPaidWithdrawal($game, $withdrawal);

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.telegram.org/botpayout-bot-token/sendMessage'
        && $request['chat_id'] === '@payout_channel'
        && str_contains($request['text'], 'Configured currency')
        && ! str_contains($request['text'], '0123456789')
    );
});
