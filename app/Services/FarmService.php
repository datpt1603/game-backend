<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\FarmLevel;
use App\Models\AdsgramCallbackLog;
use App\Models\Game;
use App\Models\MonetagPostbackLog;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Repositories\PlayerRepository;
use App\Repositories\WalletTransactionRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FarmService
{
    public function __construct(
        private readonly PlayerRepository $players,
        private readonly WalletTransactionRepository $transactions,
    ) {}

    public function harvest(Game $game, int $userId): User
    {
        if ($game->require_ad_on_harvest) {
            throw new ApiException('Thu hoạch cần hoàn tất quảng cáo.', 409);
        }

        return DB::transaction(function () use ($game, $userId): User {
            $user = $this->players->findOrFail($game, $userId, true);
            $this->ensureCanPlay($user);

            return $this->applyHarvest(
                $game,
                $user,
                'harvest',
                "user:{$user->id}:ready:{$user->harvest_ready_at?->timestamp}",
            );
        });
    }

    public function upgrade(Game $game, int $userId): User
    {
        return DB::transaction(function () use ($game, $userId): User {
            $user = $this->players->findOrFail($game, $userId, true);
            $this->ensureCanPlay($user);
            $currentLevel = $this->level($game, $user->farm_level);
            $nextLevel = $this->level($game, $user->farm_level + 1, false);

            if ($nextLevel === null || $currentLevel->upgrade_sub_cost <= 0) {
                throw new ApiException('Bạn đã đạt cấp độ tối đa.', 409);
            }

            if ($user->sub_balance < $currentLevel->upgrade_sub_cost) {
                throw new ApiException('Không đủ số dư để nâng cấp.', 422);
            }

            $user->sub_balance -= $currentLevel->upgrade_sub_cost;
            $user->farm_level = $nextLevel->level;
            $user->save();

            $this->transactions->record(
                $game,
                $user,
                'sub',
                -$currentLevel->upgrade_sub_cost,
                $user->sub_balance,
                'upgrade',
                "user:{$user->id}:level:{$currentLevel->level}",
            );

            return $user;
        });
    }

    public function exchangeToSub(Game $game, int $userId, int $subAmount): User
    {
        if ($subAmount < 1) {
            throw new ApiException('Số vật phẩm đổi phải lớn hơn 0.', 422);
        }

        if ($game->main_per_sub <= 0 || $subAmount > intdiv(PHP_INT_MAX, $game->main_per_sub)) {
            throw new ApiException('Tỷ giá đổi vật phẩm chưa hợp lệ.', 503);
        }

        $mainAmount = $subAmount * $game->main_per_sub;

        return DB::transaction(function () use ($game, $userId, $mainAmount, $subAmount): User {
            $user = $this->players->findOrFail($game, $userId, true);
            $this->ensureCanPlay($user);

            if ($user->main_balance < $mainAmount) {
                throw new ApiException('Không đủ số dư để đổi vật phẩm.', 422);
            }

            $user->main_balance -= $mainAmount;
            $user->sub_balance = $this->increaseBalance($user->sub_balance, $subAmount);
            $user->save();

            $operationId = (string) Str::uuid();
            $this->transactions->record(
                $game,
                $user,
                'main',
                -$mainAmount,
                $user->main_balance,
                'exchange',
                "exchange:{$user->id}:{$operationId}:main",
            );
            $this->transactions->record(
                $game,
                $user,
                'sub',
                $subAmount,
                $user->sub_balance,
                'exchange',
                "exchange:{$user->id}:{$operationId}:sub",
            );

            return $user;
        });
    }

    public function redeemGiftcode(Game $game, int $userId, string $code): User
    {
        return DB::transaction(function () use ($game, $userId, $code): User {
            $user = $this->players->findOrFail($game, $userId, true);
            $this->ensureCanPlay($user);
            $giftcode = $game->giftcodes()->where('code', mb_strtoupper(trim($code)))->lockForUpdate()->first();

            if ($giftcode === null) {
                throw new ApiException('Mã quà tặng không hợp lệ.', 422);
            }

            if ($giftcode->expires_at !== null && $giftcode->expires_at->isPast()) {
                throw new ApiException('Mã quà tặng đã hết hạn.', 422);
            }

            if ($giftcode->used_count >= $giftcode->max_uses) {
                throw new ApiException('Mã quà tặng đã hết lượt sử dụng.', 409);
            }

            if ($giftcode->reward_main <= 0 && $giftcode->reward_sub <= 0) {
                throw new ApiException('Mã quà tặng chưa được cấu hình phần thưởng.', 503);
            }

            $refPrefix = "giftcode:{$giftcode->id}:user:{$user->id}:";
            $alreadyRedeemed = WalletTransaction::query()
                ->where('game_id', $game->id)
                ->where('user_id', $user->id)
                ->where('type', 'giftcode')
                ->where('ref_id', 'like', $refPrefix.'%')
                ->exists();

            if ($alreadyRedeemed) {
                throw new ApiException('Bạn đã sử dụng mã quà tặng này.', 409);
            }

            $user->main_balance = $this->increaseBalance($user->main_balance, $giftcode->reward_main);
            $user->sub_balance = $this->increaseBalance($user->sub_balance, $giftcode->reward_sub);
            $user->save();

            if ($giftcode->reward_main > 0) {
                $this->transactions->record(
                    $game,
                    $user,
                    'main',
                    $giftcode->reward_main,
                    $user->main_balance,
                    'giftcode',
                    $refPrefix.'main',
                );
            }

            if ($giftcode->reward_sub > 0) {
                $this->transactions->record(
                    $game,
                    $user,
                    'sub',
                    $giftcode->reward_sub,
                    $user->sub_balance,
                    'giftcode',
                    $refPrefix.'sub',
                );
            }

            $giftcode->increment('used_count');

            return $user;
        });
    }

    public function handleMonetagPopBonus(Game $game, int $telegramId, string $eventId): User
    {
        if (trim($eventId) === '') {
            throw new ApiException('Mã sự kiện quảng cáo không hợp lệ.', 422);
        }

        return DB::transaction(function () use ($game, $telegramId, $eventId): User {
            $user = $this->players->lockByTelegramId($game, $telegramId);
            $this->ensureCanPlay($user);

            $existingEvent = WalletTransaction::query()
                ->where('game_id', $game->id)
                ->where('type', 'ad_reward')
                ->where('ref_id', $eventId)
                ->exists();

            if ($existingEvent) {
                return $user;
            }

            if ($game->ad_cooldown_minutes > 0) {
                $inCooldown = MonetagPostbackLog::query()
                    ->where('game_id', $game->id)
                    ->where('user_id', $user->id)
                    ->where('callback_type', 'pop_bonus')
                    ->where('status', 'processed')
                    ->where('ymid', '!=', $eventId)
                    ->where('created_at', '>', now()->subMinutes($game->ad_cooldown_minutes))
                    ->exists();

                if ($inCooldown) {
                    throw new ApiException('Vui lòng chờ trước khi mở ưu đãi tiếp theo.', 429);
                }
            }

            $bonus = max(1, intdiv($game->ad_reward_amount, 10));
            $user->main_balance = $this->increaseBalance($user->main_balance, $bonus);
            $user->save();

            $this->transactions->record(
                $game,
                $user,
                'main',
                $bonus,
                $user->main_balance,
                'ad_reward',
                $eventId,
            );

            return $user;
        });
    }

    public function handleAdReward(Game $game, int $telegramId, string $rewardType, string $eventId): User
    {
        if (! in_array($rewardType, ['main', 'speedup', 'harvest'], true) || trim($eventId) === '') {
            throw new ApiException('Loại phần thưởng quảng cáo không hợp lệ.', 422);
        }

        return DB::transaction(function () use ($game, $telegramId, $rewardType, $eventId): User {
            $user = $this->players->lockByTelegramId($game, $telegramId);
            $this->ensureCanPlay($user);

            $existingEvent = WalletTransaction::query()
                ->where('game_id', $game->id)
                ->where('type', 'ad_reward')
                ->where('ref_id', $eventId)
                ->exists();

            if ($existingEvent) {
                return $user;
            }

            if ($rewardType === 'harvest') {
                return $this->applyHarvest($game, $user, 'ad_reward', $eventId, true);
            }

            if ($user->last_ad_at === null || ! $user->last_ad_at->isToday()) {
                $user->ad_views_today = 0;
            }

            if ($rewardType === 'main') {
                if ($user->ad_views_today >= $game->ad_daily_limit) {
                    throw new ApiException('Bạn đã đạt giới hạn quảng cáo hôm nay.', 429);
                }

                if ($user->last_ad_at !== null
                    && $user->last_ad_at->isToday()
                    && $user->last_ad_at->greaterThan(now()->subMinutes($game->ad_cooldown_minutes))) {
                    throw new ApiException('Vui lòng chờ trước khi xem quảng cáo tiếp theo.', 429);
                }

                $user->main_balance = $this->increaseBalance($user->main_balance, $game->ad_reward_amount);
                $user->ad_views_today++;
                $user->last_ad_at = now();
                $user->save();

                $this->transactions->record(
                    $game,
                    $user,
                    'main',
                    $game->ad_reward_amount,
                    $user->main_balance,
                    'ad_reward',
                    $eventId,
                );

                return $user;
            }

            if ($user->harvest_ready_at === null) {
                throw new ApiException('Không có ca làm cần tăng tốc.', 409);
            }

            if ($this->isSpeedupInCooldown($game, $user, $eventId)) {
                throw new ApiException('Vui lòng chờ trước khi tăng tốc tiếp theo.', 429);
            }

            $user->harvest_ready_at = $user->harvest_ready_at->subMinutes($game->ad_reduce_minutes);
            if ($user->harvest_ready_at->isFuture()) {
                $user->harvest_notified_at = null;
            } else {
                $user->harvest_ready_at = now();
            }
            $user->save();

            $this->transactions->record(
                $game,
                $user,
                'main',
                0,
                $user->main_balance,
                'ad_reward',
                $eventId,
            );

            return $user;
        });
    }

    private function isSpeedupInCooldown(Game $game, User $user, string $eventId): bool
    {
        if ($game->ad_cooldown_minutes <= 0) {
            return false;
        }

        $cutoff = now()->subMinutes($game->ad_cooldown_minutes);

        $recentAdsgram = AdsgramCallbackLog::query()
            ->where('game_id', $game->id)
            ->where('user_id', $user->id)
            ->where('callback_type', 'speedup')
            ->where('status', 'processed')
            ->where('event_id', '!=', $eventId)
            ->where('created_at', '>', $cutoff)
            ->exists();

        if ($recentAdsgram) {
            return true;
        }

        return MonetagPostbackLog::query()
            ->where('game_id', $game->id)
            ->where('user_id', $user->id)
            ->where('callback_type', 'speedup')
            ->where('status', 'processed')
            ->where('ymid', '!=', $eventId)
            ->where('created_at', '>', $cutoff)
            ->exists();
    }

    private function applyHarvest(
        Game $game,
        User $user,
        string $transactionType,
        string $refId,
        bool $fromAdCallback = false,
    ): User {
        if ($user->harvest_ready_at === null || $user->harvest_ready_at->isFuture()) {
            if ($fromAdCallback) {
                Log::warning('AdsGram harvest reward rejected because the farm is not ready.', [
                    'game_id' => $game->id,
                    'user_id' => $user->id,
                    'event_id' => $refId,
                ]);
            }

            throw new ApiException(
                $fromAdCallback ? 'Vườn chưa sẵn sàng để thu hoạch.' : 'Chưa đến giờ thu hoạch.',
                409,
            );
        }

        $level = $this->level($game, $user->farm_level);
        $previousReadyAt = $user->harvest_ready_at;
        $user->main_balance = $this->increaseBalance($user->main_balance, $level->yield_per_shift);
        $user->harvest_ready_at = now()->addMinutes($level->shift_minutes);
        $user->harvest_notified_at = null;
        $user->save();

        $this->transactions->record(
            $game,
            $user,
            'main',
            $level->yield_per_shift,
            $user->main_balance,
            $transactionType,
            $fromAdCallback ? $refId : "user:{$user->id}:ready:{$previousReadyAt->timestamp}",
        );

        return $user;
    }

    private function ensureCanPlay(User $user): void
    {
        if ($user->is_banned) {
            throw new ApiException('Tài khoản đã bị khóa.', 403);
        }
    }

    private function increaseBalance(int $balance, int $amount): int
    {
        if ($amount < 0 || $amount > PHP_INT_MAX - $balance) {
            throw new ApiException('Số dư vượt giới hạn cho phép.', 422);
        }

        return $balance + $amount;
    }

    private function level(Game $game, int $level, bool $required = true): ?FarmLevel
    {
        $farmLevel = FarmLevel::query()
            ->where('game_id', $game->id)
            ->where('level', $level)
            ->first();

        if ($farmLevel === null && $required) {
            throw new ApiException('Cấp độ game chưa được cấu hình.', 503);
        }

        return $farmLevel;
    }
}
