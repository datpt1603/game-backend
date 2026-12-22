<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Models\Game;
use App\Models\User;
use App\Repositories\PlayerRepository;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function gameFrom(Request $request): Game
    {
        $game = $request->attributes->get('game');

        return $game instanceof Game ? $game : throw new ApiException('Không xác định được game.', 500);
    }

    /**
     * @return array{id: int, username?: string|null, first_name: string}
     */
    protected function telegramUserFrom(Request $request): array
    {
        $telegramUser = $request->attributes->get('telegram_user');

        return is_array($telegramUser)
            ? $telegramUser
            : throw new ApiException('Chưa xác thực người chơi.', 401);
    }

    protected function playerFromRequest(
        Request $request,
        Game $game,
        PlayerRepository $players,
    ): User {
        $telegramUser = $this->telegramUserFrom($request);

        return $players->findByTelegramId($game, $telegramUser['id'])
            ?? throw new ApiException('Không tìm thấy người chơi.', 404);
    }

    /**
     * @return array<string, mixed>
     */
    protected function playerData(User $user): array
    {
        return [
            'id' => $user->id,
            'telegram_id' => $user->telegram_id,
            'username' => $user->username,
            'first_name' => $user->first_name,
            'referred_by' => $user->referred_by,
            'farm_level' => $user->farm_level,
            'main_balance' => $user->main_balance,
            'sub_balance' => $user->sub_balance,
            'harvest_ready_at' => $user->harvest_ready_at,
            'ad_views_today' => $user->ad_views_today,
            'last_ad_at' => $user->last_ad_at,
        ];
    }
}
