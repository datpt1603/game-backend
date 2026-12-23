<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\AdminAccount;
use App\Models\Game;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdminApiAccess
{
    public function handle(Request $request, \Closure $next): Response
    {
        $admin = $request->user();
        if (! $admin instanceof AdminAccount) {
            throw new ApiException('Không đủ quyền quản trị.', 403);
        }

        $gameIds = $admin->is_master
            ? Game::query()->pluck('id')->all()
            : $admin->games()->pluck('games.id')->all();
        if ($gameIds === [] && ! $admin->is_master) {
            throw new ApiException('Tài khoản chưa được cấp quyền quản trị game.', 403);
        }

        $slug = trim((string) $request->header('X-Game-Slug', 'all'));
        if ($slug !== '' && $slug !== 'all') {
            $game = Game::query()->where('slug', $slug)->first();
            if ($game === null || ! in_array($game->id, $gameIds, true)) {
                throw new ApiException('Không đủ quyền quản trị game này.', 403);
            }

            $request->attributes->set('admin_game', $game);
        }

        $request->attributes->set('admin_game_ids', $gameIds);

        return $next($request);
    }
}
