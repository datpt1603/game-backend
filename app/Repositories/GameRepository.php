<?php

namespace App\Repositories;

use App\Models\Game;
use Illuminate\Support\Facades\Cache;

class GameRepository
{
    public function findActiveBySlug(string $slug): ?Game
    {
        $gameId = Cache::remember(
            "active-game-id:{$slug}",
            now()->addMinutes(5),
            fn (): int => (int) Game::query()->where('slug', $slug)->where('is_active', true)->value('id'),
        );

        return $gameId === 0 ? null : Game::query()->find($gameId);
    }

    public function findBySlug(string $slug): ?Game
    {
        return Game::query()->where('slug', $slug)->where('is_active', true)->first();
    }
}
