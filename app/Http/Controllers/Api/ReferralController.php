<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Repositories\PlayerRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReferralController extends Controller
{
    public function index(Request $request, PlayerRepository $players): JsonResponse
    {
        $game = $this->gameFrom($request);
        $player = $this->playerFromRequest($request, $game, $players);
        $referrals = $player->referrals()
            ->where('game_id', $game->id)
            ->select(['id', 'telegram_id', 'username', 'first_name', 'main_balance', 'created_at'])
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($referrals);
    }
}
