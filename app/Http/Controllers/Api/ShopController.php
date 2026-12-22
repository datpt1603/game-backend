<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Repositories\PlayerRepository;
use App\Services\FarmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function exchange(Request $request, PlayerRepository $players, FarmService $farm): JsonResponse
    {
        $validated = $request->validate([
            'sub_amount' => ['required', 'integer', 'min:1'],
        ]);

        $game = $this->gameFrom($request);
        $player = $this->playerFromRequest($request, $game, $players);
        $updatedPlayer = $farm->exchangeToSub($game, $player->id, (int) $validated['sub_amount']);

        return response()->json([
            'message' => 'Đổi vật phẩm thành công.',
            'user' => $this->playerData($updatedPlayer),
        ]);
    }

    public function redeemGiftcode(Request $request, PlayerRepository $players, FarmService $farm): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:100'],
        ]);

        $game = $this->gameFrom($request);
        $player = $this->playerFromRequest($request, $game, $players);
        $updatedPlayer = $farm->redeemGiftcode($game, $player->id, $validated['code']);

        return response()->json([
            'message' => 'Đổi mã quà tặng thành công.',
            'user' => $this->playerData($updatedPlayer),
        ]);
    }
}
