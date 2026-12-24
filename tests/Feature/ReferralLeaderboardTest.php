<?php

use App\Models\AdminAccount;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

function callLeaderboard(Game $game, User $player, string $period = 'week'): array
{
    $request = Request::create('/api/referrals/leaderboard', 'GET', ['period' => $period]);
    $request->attributes->set('game', $game);
    $request->attributes->set('telegram_user', [
        'id' => $player->telegram_id,
        'first_name' => $player->first_name,
        'username' => $player->username,
    ]);

    return app(\App\Http\Controllers\Api\ReferralController::class)
        ->leaderboard($request, app(\App\Repositories\PlayerRepository::class))
        ->getData(true);
}

it('ranks weekly and monthly referrals while excluding the configured telegram account', function (): void {
    Carbon::setTestNow(Carbon::create(2026, 12, 24, 12, 0, 0, 'Asia/Ho_Chi_Minh')->utc());

    $game = Game::factory()->create([
        'slug' => 'coffee',
        'leaderboard_excluded_telegram_id' => 9001,
    ]);
    $otherGame = Game::factory()->create(['slug' => 'chicken']);

    $excluded = User::factory()->for($game)->create(['telegram_id' => 9001, 'first_name' => 'Owner']);
    $alice = User::factory()->for($game)->create(['telegram_id' => 9002, 'first_name' => 'Alice']);
    $bob = User::factory()->for($game)->create(['telegram_id' => 9003, 'first_name' => 'Bob']);
    $otherInviter = User::factory()->for($otherGame)->create(['telegram_id' => 9004, 'first_name' => 'Other']);

    // Excluded account has the most referrals (5) this week.
    for ($i = 0; $i < 5; $i++) {
        User::factory()->for($game)->create([
            'referred_by' => $excluded->id,
            'created_at' => now(),
        ]);
    }

    // Alice has 2 this week + 2 earlier this month (outside this week).
    for ($i = 0; $i < 2; $i++) {
        User::factory()->for($game)->create([
            'referred_by' => $alice->id,
            'created_at' => now(),
        ]);
        User::factory()->for($game)->create([
            'referred_by' => $alice->id,
            'created_at' => Carbon::create(2026, 12, 5, 10, 0, 0, 'Asia/Ho_Chi_Minh')->utc(),
        ]);
    }

    // Bob has 3 this week + 1 last month.
    for ($i = 0; $i < 3; $i++) {
        User::factory()->for($game)->create([
            'referred_by' => $bob->id,
            'created_at' => now(),
        ]);
    }
    User::factory()->for($game)->create([
        'referred_by' => $bob->id,
        'created_at' => Carbon::create(2026, 11, 20, 10, 0, 0, 'Asia/Ho_Chi_Minh')->utc(),
    ]);

    // Another game's referrals must not appear.
    User::factory()->for($otherGame)->create([
        'referred_by' => $otherInviter->id,
        'created_at' => now(),
    ]);

    // Weekly: Bob (3) > Alice (2). Excluded account omitted.
    $weekly = callLeaderboard($game, $alice, 'week');
    expect($weekly['leaderboard'])->toHaveCount(2);
    expect($weekly['leaderboard'][0]['telegram_id'])->toBe(9003);
    expect($weekly['leaderboard'][0]['referrals_count'])->toBe(3);
    expect($weekly['leaderboard'][0]['rank'])->toBe(1);
    expect($weekly['leaderboard'][1]['telegram_id'])->toBe(9002);
    expect($weekly['leaderboard'][1]['referrals_count'])->toBe(2);
    expect($weekly['leaderboard'][1]['rank'])->toBe(2);
    expect($weekly['leaderboard'][1]['is_me'])->toBeTrue();
    expect($weekly['me'])->toBe(['rank' => 2, 'referrals_count' => 2, 'excluded' => false]);

    // Monthly: Alice (4) > Bob (3).
    $monthly = callLeaderboard($game, $alice, 'month');
    expect($monthly['leaderboard'])->toHaveCount(2);
    expect($monthly['leaderboard'][0]['telegram_id'])->toBe(9002);
    expect($monthly['leaderboard'][0]['referrals_count'])->toBe(4);
    expect($monthly['leaderboard'][1]['telegram_id'])->toBe(9003);
    expect($monthly['leaderboard'][1]['referrals_count'])->toBe(3);
    expect($monthly['me'])->toBe(['rank' => 1, 'referrals_count' => 4, 'excluded' => false]);

    // Excluded user viewing leaderboard sees excluded=true.
    $excludedView = callLeaderboard($game, $excluded, 'week');
    expect($excludedView['me'])->toBe(['rank' => null, 'referrals_count' => 0, 'excluded' => true]);

    Carbon::setTestNow();
});

it('includes everyone when no excluded account is configured', function (): void {
    $game = Game::factory()->create([
        'slug' => 'coffee',
        'leaderboard_excluded_telegram_id' => null,
    ]);
    $owner = User::factory()->for($game)->create(['telegram_id' => 9101, 'first_name' => 'Owner']);
    User::factory()->for($game)->create(['referred_by' => $owner->id, 'created_at' => now()]);

    $result = callLeaderboard($game, $owner, 'week');
    expect($result['leaderboard'])->toHaveCount(1);
    expect($result['leaderboard'][0]['telegram_id'])->toBe(9101);
});

it('allows admin to configure and clear leaderboard_excluded_telegram_id', function (): void {
    $game = Game::factory()->create(['slug' => 'coffee']);
    $master = AdminAccount::query()->create([
        'name' => 'Master admin',
        'email' => 'master-lb@example.com',
        'password' => 'a-strong-password',
    ]);
    $master->forceFill(['is_master' => true])->save();
    $token = $master->createToken('test-lb')->plainTextToken;

    $this->withToken($token)
        ->patchJson('/api/admin/games/coffee', [
            'leaderboard_excluded_telegram_id' => 777888,
        ], ['X-Game-Slug' => 'coffee'])
        ->assertOk()
        ->assertJsonPath('game.leaderboard_excluded_telegram_id', 777888);

    $this->withToken($token)
        ->patchJson('/api/admin/games/coffee', [
            'leaderboard_excluded_telegram_id' => null,
        ], ['X-Game-Slug' => 'coffee'])
        ->assertOk()
        ->assertJsonPath('game.leaderboard_excluded_telegram_id', null);
});
