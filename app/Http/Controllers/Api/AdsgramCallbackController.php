<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AdsgramCallbackLog;
use App\Models\User;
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
            'type' => ['required', 'in:main,speedup,harvest'],
            'event_id' => ['nullable', 'string', 'max:191'],
            'secret' => ['required', 'string', 'max:512'],
        ]);

        $eventId = $validated['event_id'] ?? ('adsgram_'.$validated['telegram_id'].'_'.$validated['type'].'_'.now()->timestamp);

        $game = $games->findBySlug($slug);

        if ($game === null) {
            throw new ApiException('Game không tồn tại hoặc đã tạm ngưng.', 404);
        }

        if (! is_string($game->adsgram_secret)
            || $game->adsgram_secret === ''
            || ! hash_equals($game->adsgram_secret, $validated['secret'])) {
            throw new ApiException('Chữ ký callback không hợp lệ.', 403);
        }

        $telegramId = (int) $validated['telegram_id'];
        $callbackLog = AdsgramCallbackLog::query()->create([
            'game_id' => $game->id,
            'telegram_id' => $telegramId,
            'callback_type' => $validated['type'],
            'event_id' => $eventId,
            'status' => 'received',
        ]);

        try {
            $user = $farm->handleAdReward($game, $telegramId, $validated['type'], $eventId);
            $callbackLog->update([
                'user_id' => $user->id,
                'status' => 'processed',
            ]);
        } catch (ApiException $exception) {
            $callbackLog->update([
                'user_id' => User::query()
                    ->where('game_id', $game->id)
                    ->where('telegram_id', $telegramId)
                    ->value('id'),
                'status' => 'rejected',
                'error_message' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        return response()->json(['ok' => true]);
    }
}
