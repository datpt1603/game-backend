<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Repositories\GameRepository;
use App\Services\FarmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdsgramCallbackController extends Controller
{
    public function reward(
        Request $request,
        string $slug,
        GameRepository $games,
        FarmService $farm,
    ): JsonResponse {
        $validated = $request->validate([
            'telegram_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', 'in:main,speedup'],
            'event_id' => ['required', 'string', 'max:191'],
            'secret' => ['required', 'string', 'max:512'],
        ]);

        $game = $games->findBySlug($slug);

        if ($game === null) {
            throw new ApiException('Game không tồn tại hoặc đã tạm ngưng.', 404);
        }

        if (! is_string($game->adsgram_secret)
            || $game->adsgram_secret === ''
            || ! hash_equals($game->adsgram_secret, $validated['secret'])) {
            throw new ApiException('Chữ ký callback không hợp lệ.', 403);
        }

        $eventId = trim($validated['event_id']);
        if ($eventId === '') {
            throw new ApiException('Mã sự kiện quảng cáo không hợp lệ.', 422);
        }

        $farm->handleAdReward(
            $game,
            (int) $validated['telegram_id'],
            $validated['type'],
            $eventId,
        );

        return response()->json(['ok' => true]);
    }
}
