<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\AdminAccount;
use App\Models\Game;
use App\Repositories\PlayerRepository;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireGameAdmin
{
    public function __construct(private readonly PlayerRepository $players) {}

    public function handle(Request $request, Closure $next): Response
    {
        $game = $request->attributes->get('game');
        $admin = Auth::guard('sanctum')->user();
        if ($admin instanceof AdminAccount) {
            $gameIds = $request->attributes->get('admin_game_ids', []);
            if (! is_array($gameIds) || $gameIds === []) {
                throw new ApiException('Không đủ quyền truy cập.', 403);
            }

            if ($game instanceof Game && ! in_array($game->id, $gameIds, true)) {
                throw new ApiException('Không đủ quyền quản trị game này.', 403);
            }

            $request->attributes->set('admin_account', $admin);

            return $next($request);
        }

        $telegramUser = $request->attributes->get('telegram_user');

        if (! $game instanceof Game || ! is_array($telegramUser)) {
            throw new ApiException('Không đủ quyền truy cập.', 403);
        }

        $user = $this->players->findByTelegramId($game, $telegramUser['id']);
        if ($user === null || ! $user->is_admin) {
            throw new ApiException('Không đủ quyền quản trị.', 403);
        }

        $request->attributes->set('player', $user);

        return $next($request);
    }
}
