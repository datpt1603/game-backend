<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Game;
use Illuminate\Support\Facades\Http;

class TelegramChannelService
{
    /**
     * @return array{all_joined: bool, channels: array<int, array{title: string, chat_id: int|string, url: string, joined: bool, task_key?: string|null}>}
     */
    public function checkMembership(Game $game, int $telegramId): array
    {
        if (! $game->bot_token) {
            throw new ApiException('Bot của game chưa được cấu hình.', 503);
        }

        $channels = [];
        foreach ($this->configuredChannels($game) as $channel) {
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
                'task_key' => $channel['task_key'] ?? null,
                'joined' => $joined,
            ];
        }

        return [
            'all_joined' => ! in_array(false, array_column($channels, 'joined'), true),
            'channels' => $channels,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function configuredChannels(Game $game): array
    {
        $channels = $game->required_channels ?? [];

        foreach ([
            [
                'task_key' => 'join_community',
                'chat_id' => $game->community_chat_id,
                'title' => 'Nhóm cộng đồng',
            ],
            [
                'task_key' => 'join_payout_channel',
                'chat_id' => $game->payout_channel_id,
                'title' => 'Kênh trả lương',
            ],
        ] as $task) {
            if (! is_string($task['chat_id']) || trim($task['chat_id']) === '') {
                continue;
            }

            $task['url'] = $this->telegramUrl($task['chat_id']);
            $matched = false;

            foreach ($channels as $index => $channel) {
                if (is_array($channel) && (string) ($channel['chat_id'] ?? '') === $task['chat_id']) {
                    $channels[$index] = array_merge($channel, $task);
                    $matched = true;
                    break;
                }
            }

            if (! $matched) {
                $channels[] = $task;
            }
        }

        return $channels;
    }

    private function telegramUrl(string $chatId): string
    {
        if (! str_starts_with($chatId, '@')) {
            return '';
        }

        return 'https://t.me/' . substr($chatId, 1);
    }
}
