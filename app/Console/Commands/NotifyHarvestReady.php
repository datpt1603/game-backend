<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\User;
use App\Services\TelegramMessageSender;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Signature('farm:notify-harvest-ready')]
#[Description('Send a Telegram reminder when a farm is ready to harvest')]
class NotifyHarvestReady extends Command
{
    private const int GAME_CHUNK_SIZE = 50;

    private const int USER_CHUNK_SIZE = 100;

    private const int MESSAGE_INTERVAL_MICROSECONDS = 40000;

    public function handle(TelegramMessageSender $messages): int
    {
        $now = now();

        Game::query()
            ->where('is_active', true)
            ->chunkById(self::GAME_CHUNK_SIZE, function (Collection $games) use ($messages, $now): void {
                foreach ($games as $game) {
                    $this->notifyGamePlayers($game, $messages, $now);
                }
            });

        return self::SUCCESS;
    }

    private function notifyGamePlayers(Game $game, TelegramMessageSender $messages, Carbon $now): void
    {
        if (! filled($game->bot_token) || ! filled($game->bot_username)) {
            Log::warning('Harvest reminder skipped because Telegram game configuration is incomplete.', [
                'game_id' => $game->id,
            ]);

            return;
        }

        $botUsername = ltrim(trim((string) $game->bot_username), '@');
        if (preg_match('/^[A-Za-z0-9_]{5,32}$/', $botUsername) !== 1) {
            Log::warning('Harvest reminder skipped because the Telegram bot username is invalid.', [
                'game_id' => $game->id,
            ]);

            return;
        }

        $miniAppUrl = "https://t.me/{$botUsername}";

        User::query()
            ->select(['id', 'game_id', 'telegram_id'])
            ->where('game_id', $game->id)
            ->where('telegram_id', '>', 0)
            ->whereNotNull('harvest_ready_at')
            ->where('harvest_ready_at', '<=', $now)
            ->whereNull('harvest_notified_at')
            ->chunkById(self::USER_CHUNK_SIZE, function (Collection $users) use ($game, $messages, $miniAppUrl, $now): void {
                foreach ($users as $candidate) {
                    $this->notifyPlayer($game, $candidate->id, $messages, $miniAppUrl, $now);
                    usleep(self::MESSAGE_INTERVAL_MICROSECONDS);
                }
            });
    }

    private function notifyPlayer(
        Game $game,
        int $userId,
        TelegramMessageSender $messages,
        string $miniAppUrl,
        Carbon $now,
    ): void {
        DB::transaction(function () use ($game, $userId, $messages, $miniAppUrl, $now): void {
            $user = User::query()
                ->where('game_id', $game->id)
                ->whereKey($userId)
                ->whereNotNull('harvest_ready_at')
                ->where('harvest_ready_at', '<=', $now)
                ->whereNull('harvest_notified_at')
                ->lockForUpdate()
                ->first();

            if ($user === null) {
                return;
            }

            try {
                $response = $messages->sendMessage(
                    $game,
                    (string) $user->telegram_id,
                    "🌱 {$game->name} đã sẵn sàng thu hoạch! Vào nhận thưởng ngay nhé.",
                    [
                        'inline_keyboard' => [[
                            ['text' => 'Mở Mini App', 'url' => $miniAppUrl],
                        ]],
                    ],
                );

                if (! $response->successful() || $response->json('ok') !== true) {
                    Log::warning('Telegram harvest reminder was rejected.', [
                        'game_id' => $game->id,
                        'user_id' => $user->id,
                        'http_status' => $response->status(),
                        'telegram_error' => $response->json('description'),
                    ]);
                }
            } catch (Throwable $exception) {
                Log::warning('Telegram harvest reminder failed.', [
                    'game_id' => $game->id,
                    'user_id' => $user->id,
                    'exception' => $exception::class,
                ]);
            }

            $user->harvest_notified_at = now();
            $user->save();
        });
    }
}
