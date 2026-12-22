<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Game;
use App\Repositories\PlayerRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireGameAdmin
{
    public function __construct(private readonly PlayerRepository $players) {}

    public function handle(Request $request, Closure $next): Response
    {
        $game = $request->attributes->get('game');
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
