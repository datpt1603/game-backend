<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Game;
use Illuminate\Support\Facades\Http;

class TelegramChannelService
{
    /**
     * @return array{all_joined: bool, channels: array<int, array{title: string, chat_id: int|string, url: string, joined: bool}>}
     */
    public function checkMembership(Game $game, int $telegramId): array
    {
        if (! $game->bot_token) {
            throw new ApiException('Bot của game chưa được cấu hình.', 503);
        }

        $channels = [];
        foreach ($game->required_channels ?? [] as $channel) {
            if (! is_array($channel)) {
                throw new ApiException('Cấu hình kênh game không hợp lệ.', 503);
            }

            $chatId = $channel['chat_id'] ?? null;
            if ($chatId === null) {
                throw new ApiException('Cấu hình kênh game không hợp lệ.', 503);
            }

            $response = Http::connectTimeout(3)
                ->timeout(5)
                ->get("https://api.telegram.org/bot{$game->bot_token}/getChatMember", [
                    'chat_id' => $chatId,
                    'user_id' => $telegramId,
                ]);

            if (! $response->successful() || $response->json('ok') !== true) {
                throw new ApiException('Không thể kiểm tra trạng thái tham gia kênh.', 502);
            }

            $member = $response->json('result');
            $status = is_array($member) ? ($member['status'] ?? null) : null;
            $joined = in_array($status, ['creator', 'administrator', 'member'], true)
                || ($status === 'restricted' && ($member['is_member'] ?? false) === true);

            $channels[] = [
                'title' => (string) ($channel['title'] ?? ''),
                'chat_id' => $chatId,
                'url' => (string) ($channel['url'] ?? ''),
                'joined' => $joined,
            ];
        }

        return [
            'all_joined' => ! in_array(false, array_column($channels, 'joined'), true),
            'channels' => $channels,
        ];
    }
}
