<?php

namespace App\Repositories;

use App\Exceptions\ApiException;
use App\Models\Game;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Database\Eloquent\Builder;

class WithdrawalRepository
{
    public function lockForGame(Game $game, int $withdrawalId): Withdrawal
    {
        return Withdrawal::query()
            ->where('game_id', $game->id)
            ->whereKey($withdrawalId)
            ->lockForUpdate()
            ->first() ?? throw new ApiException('Không tìm thấy lệnh rút.', 404);
    }

    public function forUser(Game $game, User $user): Builder
    {
        return Withdrawal::query()->where('game_id', $game->id)->where('user_id', $user->id);
    }

    public function forGame(Game $game): Builder
    {
        return Withdrawal::query()->with('user:id,game_id,telegram_id,username,first_name')
            ->where('game_id', $game->id);
    }
}
