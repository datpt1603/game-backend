<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Models\MonetagPostbackLog;
use App\Models\User;
use App\Services\FarmService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MonetagPostbackController extends Controller
{
    public function __invoke(Request $request, FarmService $farm): JsonResponse
    {
        $payload = $request->query();
        if (array_key_exists('secret', $payload)) {
            $payload['secret'] = '[REDACTED]';
        }
        Log::info('Monetag postback', ['payload' => $payload]);

        $validated = $request->validate([
            'secret' => ['required', 'string', 'max:512'],
            'ymid' => ['required', 'string', 'max:191', 'regex:/^[A-Za-z0-9._-]+$/'],
            'telegram_id' => ['required', 'integer', 'min:1'],
            'event_type' => ['required', 'string', 'max:50'],
            'reward_event_type' => ['required', 'in:valued,non_valued'],
            'zone_id' => ['required', 'string', 'max:100'],
            'sub_zone_id' => ['nullable', 'string', 'max:100'],
            'request_var' => ['nullable', 'string', 'max:255'],
            'estimated_price' => ['nullable', 'numeric'],
        ]);

        $game = Game::query()
            ->where('monetag_zone_id', $validated['zone_id'])
            ->where('monetag_enabled', true)
            ->first();

        if ($game === null
            || ! is_string($game->monetag_secret)
            || $game->monetag_secret === ''
            || ! hash_equals($game->monetag_secret, $validated['secret'])) {
            return response()->json(['message' => 'Postback authentication failed.'], 403);
        }

        if ($validated['reward_event_type'] !== 'valued') {
            return response()->json(['ok' => true, 'status' => 'ignored']);
        }

        $callbackType = $this->callbackType($validated['request_var'] ?? '');
        if ($callbackType === null) {
            return response()->json(['ok' => true, 'status' => 'ignored']);
        }

        $ymid = $validated['ymid'];
        $telegramId = (int) $validated['telegram_id'];
        $result = DB::transaction(function () use (
            $validated,
            $game,
            $callbackType,
            $ymid,
            $telegramId,
            $farm,
        ): string {
            $now = now();
            $inserted = MonetagPostbackLog::query()->insertOrIgnore([
                'game_id' => $game->id,
                'ymid' => $ymid,
                'telegram_id' => $telegramId,
                'event_type' => $validated['event_type'],
                'reward_event_type' => $validated['reward_event_type'],
                'zone_id' => $validated['zone_id'],
                'sub_zone_id' => $validated['sub_zone_id'] ?? null,
                'request_var' => $validated['request_var'] ?? null,
                'estimated_price' => isset($validated['estimated_price'])
                    ? (string) $validated['estimated_price']
                    : null,
                'callback_type' => $callbackType,
                'status' => 'received',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === 0) {
                return 'duplicate';
            }

            try {
                $user = $callbackType === 'pop_bonus'
                    ? $farm->handleMonetagPopBonus($game, $telegramId, $ymid)
                    : $farm->handleAdReward($game, $telegramId, $callbackType, $ymid);

                MonetagPostbackLog::query()->where('ymid', $ymid)->update([
                    'user_id' => $user->id,
                    'status' => 'processed',
                ]);
            } catch (ApiException $exception) {
                $userId = User::query()
                    ->where('game_id', $game->id)
                    ->where('telegram_id', $telegramId)
                    ->value('id');

                MonetagPostbackLog::query()->where('ymid', $ymid)->update([
                    'user_id' => $userId,
                    'status' => 'rejected',
                    'error_message' => $exception->getMessage(),
                ]);
                Log::warning('Monetag postback reward rejected.', [
                    'game_id' => $game->id,
                    'ymid' => $ymid,
                    'callback_type' => $callbackType,
                    'error' => $exception->getMessage(),
                ]);
            }

            return 'processed';
        });

        return response()->json(['ok' => true, 'status' => $result]);
    }

    private function callbackType(string $requestVar): ?string
    {
        if (in_array($requestVar, ['main', 'speedup', 'harvest'], true)) {
            return $requestVar;
        }

        return preg_match('/(?:^|_)pop_bonus$/', $requestVar) === 1
            ? 'pop_bonus'
            : null;
    }
}
