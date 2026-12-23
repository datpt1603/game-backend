<?php

namespace App\Services;

use App\Models\Game;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class TelegramMessageSender
{
    /**
     * @param  array<string, mixed>|null  $replyMarkup
     */
    public function sendMessage(
        Game $game,
        string|int $chatId,
        string $text,
        ?array $replyMarkup = null,
    ): Response {
        $payload = [
            'chat_id' => $chatId,
            'text' => $text,
        ];

        if ($replyMarkup !== null) {
            $payload['reply_markup'] = $replyMarkup;
        }

        return Http::connectTimeout(3)
            ->timeout(5)
            ->post("https://api.telegram.org/bot{$game->bot_token}/sendMessage", $payload);
    }
}
