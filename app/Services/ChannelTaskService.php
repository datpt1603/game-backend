<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\ChannelTaskCompletion;
use App\Models\Game;
use App\Models\User;
use App\Repositories\PlayerRepository;
use Illuminate\Support\Facades\DB;

class ChannelTaskService
{
    private const TASKS = [
        'join_community' => [
            'channel_field' => 'community_chat_id',
            'title' => 'Tham gia nhóm cộng đồng',
        ],
        'join_payout_channel' => [
            'channel_field' => 'payout_channel_id',
            'title' => 'Theo dõi kênh trả lương',
        ],
    ];

    public function __construct(
        private readonly TelegramChannelService $channels,
        private readonly PlayerRepository $players,
    ) {
    }

    /**
     * @return array<int, array{task_key: string, channel_id: string, title: string, url: string, reward_main: int|null, is_member: bool, completed: bool}>
     */
    public function tasksFor(Game $game, User $user): array
    {
        $membership = $this->channels->checkMembership($game, (int) $user->telegram_id);
        $membershipByTask = collect($membership['channels'])->keyBy('task_key');
        $completions = ChannelTaskCompletion::query()
            ->where('game_id', $game->id)
            ->where('user_id', $user->id)
            ->get(['task_key', 'channel_id']);
        $tasks = [];

        foreach (self::TASKS as $taskKey => $definition) {
            $channelId = $game->{$definition['channel_field']};
            if (! is_string($channelId) || trim($channelId) === '') {
                continue;
            }

            $channel = $membershipByTask->get($taskKey);
            if ($channel === null) {
                continue;
            }

            $tasks[] = [
                'task_key' => $taskKey,
                'channel_id' => $channelId,
                'title' => $definition['title'],
                'url' => $channel['url'],
                'reward_main' => $this->mainReward($game, $channelId),
                'is_member' => $channel['joined'],
                'completed' => $completions->contains(
                    fn (ChannelTaskCompletion $completion): bool =>
                        $completion->task_key === $taskKey
                        || $completion->task_key === 'legacy:' . $channelId,
                ),
            ];
        }

        return $tasks;
    }

    /**
     * @return array{already_claimed: bool, task: array{task_key: string, channel_id: string, title: string, url: string, reward_main: int, is_member: bool, completed: bool}}
     */
    public function claim(Game $game, User $user, string $taskKey): array
    {
        if ($user->is_banned) {
            throw new ApiException('Tài khoản đã bị khóa.', 403);
        }

        $definition = self::TASKS[$taskKey] ?? throw new ApiException('Nhiệm vụ không tồn tại.', 404);
        $channelId = $game->{$definition['channel_field']};
        if (! is_string($channelId) || trim($channelId) === '') {
            throw new ApiException('Kênh của nhiệm vụ chưa được cấu hình.', 503);
        }

        $rewardMain = $this->mainReward($game, $channelId);
        if ($rewardMain === null) {
            throw new ApiException('Nhiệm vụ này chưa được cấu hình phần thưởng.', 503);
        }

        $membership = $this->channels->checkMembership($game, (int) $user->telegram_id);
        $channel = collect($membership['channels'])->first(
            fn (array $item): bool => ($item['task_key'] ?? null) === $taskKey,
        );

        if ($channel === null) {
            throw new ApiException('Không tìm thấy kênh của nhiệm vụ.', 404);
        }
        if (! $channel['joined']) {
            throw new ApiException('Bạn chưa tham gia kênh này. Hãy tham gia rồi kiểm tra lại.', 422);
        }

        $alreadyClaimed = DB::transaction(function () use ($game, $user, $taskKey, $channelId, $rewardMain): bool {
            $lockedUser = $this->players->findOrFail($game, $user->id, true);
            $completion = ChannelTaskCompletion::query()
                ->where('game_id', $game->id)
                ->where('user_id', $lockedUser->id)
                ->where(function ($query) use ($taskKey, $channelId): void {
                    $query->where('task_key', $taskKey)
                        ->orWhere('task_key', 'legacy:' . $channelId);
                })
                ->lockForUpdate()
                ->first();

            if ($completion !== null) {
                return true;
            }

            if ($rewardMain > PHP_INT_MAX - $lockedUser->main_balance) {
                throw new ApiException('Số dư vượt giới hạn cho phép.', 422);
            }

            $lockedUser->main_balance += $rewardMain;
            $lockedUser->save();

            ChannelTaskCompletion::query()->create([
                'game_id' => $game->id,
                'user_id' => $lockedUser->id,
                'channel_id' => $channelId,
                'task_key' => $taskKey,
                'reward_main' => $rewardMain,
                'claimed_at' => now(),
            ]);

            return false;
        });

        return [
            'already_claimed' => $alreadyClaimed,
            'task' => [
                'task_key' => $taskKey,
                'channel_id' => $channelId,
                'title' => $definition['title'],
                'url' => $channel['url'],
                'reward_main' => $rewardMain,
                'is_member' => true,
                'completed' => true,
            ],
        ];
    }

    private function mainReward(Game $game, string $channelId): ?int
    {
        foreach ($game->required_channels ?? [] as $channel) {
            if (! is_array($channel) || (string) ($channel['chat_id'] ?? '') !== $channelId) {
                continue;
            }

            $reward = filter_var($channel['reward_main'] ?? null, FILTER_VALIDATE_INT);

            return $reward !== false && $reward > 0 ? $reward : null;
        }

        return null;
    }
}
