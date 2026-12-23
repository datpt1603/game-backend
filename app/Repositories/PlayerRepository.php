<?php

namespace App\Repositories;

use App\Exceptions\ApiException;
use App\Models\FarmLevel;
use App\Models\Game;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PlayerRepository
{
    public function findByTelegramId(Game $game, int $telegramId): ?User
    {
        return User::query()
            ->where('game_id', $game->id)
            ->where('telegram_id', $telegramId)
            ->first();
    }

    public function findOrFail(Game $game, int $userId, bool $lock = false): User
    {
        $query = User::query()->where('game_id', $game->id)->whereKey($userId);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw new ApiException('Không tìm thấy người chơi.', 404);
    }

    public function lockByTelegramId(Game $game, int $telegramId): User
    {
        return User::query()
            ->where('game_id', $game->id)
            ->where('telegram_id', $telegramId)
            ->lockForUpdate()
            ->first() ?? throw new ApiException('Không tìm thấy người chơi.', 404);
    }

    /**
     * @param  array{id: int, username?: string|null, first_name: string}  $telegramUser
     */
    public function syncFromTelegram(
        Game $game,
        array $telegramUser,
        ?string $startParam,
        ?string $ip,
        ?string $platform,
    ): User {
        return DB::transaction(function () use ($game, $telegramUser, $startParam, $ip, $platform): User {
            $user = User::query()
                ->where('game_id', $game->id)
                ->where('telegram_id', $telegramUser['id'])
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                $currentLevel = FarmLevel::query()
                    ->where('game_id', $game->id)
                    ->where('level', 1)
                    ->first();

                if ($currentLevel === null) {
                    throw new ApiException('Game chưa được cấu hình cấp độ.', 503);
                }

                $inviter = null;
                if (preg_match('/^ref_(\d+)$/', (string) $startParam, $matches) === 1) {
                    $inviter = User::query()
                        ->where('game_id', $game->id)
                        ->where('telegram_id', (int) $matches[1])
                        ->first();
                }

                $user = User::query()->firstOrCreate(
                    [
                        'game_id' => $game->id,
                        'telegram_id' => $telegramUser['id'],
                    ],
                    [
                        'username' => $telegramUser['username'] ?? null,
                        'first_name' => $telegramUser['first_name'] ?? null,
                        'referred_by' => $inviter === null || $inviter->telegram_id === $telegramUser['id']
                            ? null
                            : $inviter->id,
                        'farm_level' => 1,
                        'harvest_ready_at' => now()->addMinutes($currentLevel->shift_minutes),
                        'harvest_notified_at' => null,
                        'last_ip' => $ip,
                        'last_platform' => $platform,
                    ],
                );
            }

            if (! $user->wasRecentlyCreated) {
                if ($user->harvest_ready_at === null) {
                    $currentLevel = FarmLevel::query()
                        ->where('game_id', $game->id)
                        ->where('level', $user->farm_level)
                        ->first();

                    if ($currentLevel === null) {
                        throw new ApiException('Cấp độ game chưa được cấu hình.', 503);
                    }

                    $user->harvest_ready_at = now()->addMinutes($currentLevel->shift_minutes);
                    $user->harvest_notified_at = null;
                }

                $user->fill([
                    'username' => $telegramUser['username'] ?? null,
                    'first_name' => $telegramUser['first_name'] ?? null,
                    'last_ip' => $ip,
                    'last_platform' => $platform,
                ])->save();
            }

            return $user;
        });
    }

    public function queryForGame(Game $game): Builder
    {
        return User::query()->where('game_id', $game->id);
    }
}
