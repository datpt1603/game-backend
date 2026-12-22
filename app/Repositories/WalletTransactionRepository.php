<?php

namespace App\Repositories;

use App\Models\Game;
use App\Models\User;
use App\Models\WalletTransaction;

class WalletTransactionRepository
{
    public function record(
        Game $game,
        User $user,
        string $currency,
        int $amount,
        int $balanceAfter,
        string $type,
        ?string $refId,
    ): WalletTransaction {
        return WalletTransaction::query()->create([
            'game_id' => $game->id,
            'user_id' => $user->id,
            'currency' => $currency,
            'amount' => $amount,
            'balance_after' => $balanceAfter,
            'type' => $type,
            'ref_id' => $refId,
        ]);
    }
}
