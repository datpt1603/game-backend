<?php

namespace App\Services;

use App\Models\Game;
use App\Models\Withdrawal;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramPayoutNotifier
{
    public function __construct(private readonly TelegramMessageSender $messages) {}

    public function notifyPaidWithdrawal(Game $game, Withdrawal $withdrawal): void
    {
        if (! filled($game->bot_token) || ! filled($game->payout_channel_id)) {
            Log::warning('Telegram payout notification skipped because game channel config is missing.', [
                'game_id' => $game->id,
                'withdrawal_id' => $withdrawal->id,
            ]);

            return;
        }

        try {
            $withdrawal->loadMissing('user:id,telegram_id');
            $telegramId = (string) $withdrawal->user->telegram_id;
            $mainCurrency = trim((string) $game->main_currency_name);
            $approvedAt = $withdrawal->processed_at?->format('Y-m-d H:i:s') ?? now()->format('Y-m-d H:i:s');
            $text = implode("\n", [
                "Đã thanh toán lệnh rút #{$withdrawal->id}",
                'Người chơi: ID '.$this->maskTelegramId($telegramId),
                'Đã trả: '.number_format($withdrawal->vnd_amount, 0, ',', '.').' VNĐ',
                'Quy đổi: '.number_format($withdrawal->main_amount, 0, ',', '.').' '.$mainCurrency,
                "Thời gian: {$approvedAt}",
            ]);

            $response = $this->messages->sendMessage($game, $game->payout_channel_id, $text);

            if (! $response->successful() || $response->json('ok') !== true) {
                Log::warning('Telegram payout notification was rejected.', [
                    'game_id' => $game->id,
                    'withdrawal_id' => $withdrawal->id,
                    'http_status' => $response->status(),
                    'telegram_error' => $response->json('description'),
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('Telegram payout notification failed.', [
                'game_id' => $game->id,
                'withdrawal_id' => $withdrawal->id,
                'exception' => $exception::class,
            ]);
        }
    }

    private function maskTelegramId(string $telegramId): string
    {
        if (strlen($telegramId) <= 6) {
            return str_repeat('*', strlen($telegramId));
        }

        return substr($telegramId, 0, 3).'***'.substr($telegramId, -3);
    }
}
