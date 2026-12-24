<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AdsgramCallbackLog;
use App\Models\FarmLevel;
use App\Models\Game;
use App\Models\MonetagPostbackLog;
use App\Models\User;
use App\Repositories\PlayerRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function me(Request $request, PlayerRepository $players): JsonResponse
    {
        $game = $this->gameFrom($request);
        $user = $players->syncFromTelegram(
            $game,
            $this->telegramUserFrom($request),
            $request->attributes->get('telegram_start_param'),
            $request->ip(),
            $request->header('X-TG-Platform'),
        );

        if ($user->is_banned) {
            throw new ApiException('Tài khoản đã bị khóa.', 403);
        }

        $level = FarmLevel::query()
            ->where('game_id', $game->id)
            ->where('level', $user->farm_level)
            ->first();

        if ($level === null) {
            throw new ApiException('Cấp độ game chưa được cấu hình.', 503);
        }

        $playerData = $this->playerData($user);
        $playerData['ad_cooldown_remaining_seconds'] = $this->adCooldownRemainingSeconds(
            $user,
            $game->ad_cooldown_minutes,
        );
        $playerData['pop_bonus_cooldown_remaining_seconds'] = $this->popBonusCooldownRemainingSeconds(
            $game,
            $user,
            $game->ad_cooldown_minutes,
        );
        $playerData['speedup_cooldown_remaining_seconds'] = $this->speedupCooldownRemainingSeconds(
            $game,
            $user,
            $game->ad_cooldown_minutes,
        );

        return response()->json([
            'game' => $game->publicConfig(),
            'user' => $playerData,
            'level_config' => [
                'level' => $level->level,
                'yield_per_shift' => $level->yield_per_shift,
                'shift_minutes' => $level->shift_minutes,
                'upgrade_sub_cost' => $level->upgrade_sub_cost,
            ],
        ]);
    }

    private function adCooldownRemainingSeconds(User $user, int $cooldownMinutes): int
    {
        if ($user->last_ad_at === null || ! $user->last_ad_at->isToday()) {
            return 0;
        }

        $cooldownEndsAt = $user->last_ad_at->copy()->addMinutes($cooldownMinutes);

        return max(0, $cooldownEndsAt->getTimestamp() - now()->getTimestamp());
    }

    private function popBonusCooldownRemainingSeconds(Game $game, User $user, int $cooldownMinutes): int
    {
        if ($cooldownMinutes <= 0) {
            return 0;
        }

        $lastProcessedAt = MonetagPostbackLog::query()
            ->where('game_id', $game->id)
            ->where('user_id', $user->id)
            ->where('callback_type', 'pop_bonus')
            ->where('status', 'processed')
            ->latest('id')
            ->first(['created_at'])
            ?->created_at;

        if ($lastProcessedAt === null) {
            return 0;
        }

        $cooldownEndsAt = $lastProcessedAt->copy()->addMinutes($cooldownMinutes);

        return max(0, $cooldownEndsAt->getTimestamp() - now()->getTimestamp());
    }

    private function speedupCooldownRemainingSeconds(Game $game, User $user, int $cooldownMinutes): int
    {
        if ($cooldownMinutes <= 0) {
            return 0;
        }

        $lastAdsgramAt = AdsgramCallbackLog::query()
            ->where('game_id', $game->id)
            ->where('user_id', $user->id)
            ->where('callback_type', 'speedup')
            ->where('status', 'processed')
            ->latest('id')
            ->first(['created_at'])
            ?->created_at;

        $lastMonetagAt = MonetagPostbackLog::query()
            ->where('game_id', $game->id)
            ->where('user_id', $user->id)
            ->where('callback_type', 'speedup')
            ->where('status', 'processed')
            ->latest('id')
            ->first(['created_at'])
            ?->created_at;

        $lastProcessedAt = collect([$lastAdsgramAt, $lastMonetagAt])
            ->filter()
            ->max();

        if ($lastProcessedAt === null) {
            return 0;
        }

        $cooldownEndsAt = $lastProcessedAt->copy()->addMinutes($cooldownMinutes);

        return max(0, $cooldownEndsAt->getTimestamp() - now()->getTimestamp());
    }
}
