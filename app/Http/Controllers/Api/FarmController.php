<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Repositories\PlayerRepository;
use App\Services\FarmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FarmController extends Controller
{
    public function harvest(Request $request, PlayerRepository $players, FarmService $farm): JsonResponse
    {
        $game = $this->gameFrom($request);
        $player = $this->playerFromRequest($request, $game, $players);
        $updatedPlayer = $farm->harvest($game, $player->id);

        return response()->json([
            'message' => 'Thu hoạch thành công.',
            'user' => $this->playerData($updatedPlayer),
        ]);
    }

    public function upgrade(Request $request, PlayerRepository $players, FarmService $farm): JsonResponse
    {
        $game = $this->gameFrom($request);
        $player = $this->playerFromRequest($request, $game, $players);
        $updatedPlayer = $farm->upgrade($game, $player->id);

        return response()->json([
            'message' => 'Nâng cấp thành công.',
            'user' => $this->playerData($updatedPlayer),
        ]);
    }
}
