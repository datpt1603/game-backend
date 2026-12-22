<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Repositories\PlayerRepository;
use App\Repositories\WithdrawalRepository;
use App\Services\TurnstileService;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WithdrawalController extends Controller
{
    public function index(Request $request, PlayerRepository $players, WithdrawalRepository $withdrawals): JsonResponse
    {
        $game = $this->gameFrom($request);
        $player = $this->playerFromRequest($request, $game, $players);

        return response()->json(
            $withdrawals->forUser($game, $player)->orderByDesc('id')->paginate(20),
        );
    }

    public function store(
        Request $request,
        PlayerRepository $players,
        TurnstileService $turnstile,
        WithdrawalService $withdrawals,
    ): JsonResponse {
        $validated = $request->validate([
            'vnd_amount' => ['required', 'integer', 'min:1'],
            'bank_code' => ['required', 'string', 'max:30'],
            'account_number' => ['required', 'string', 'min:4', 'max:100'],
            'account_name' => ['required', 'string', 'max:150'],
            'turnstile_token' => [
                $turnstile->isConfigured() ? 'required' : 'nullable',
                'string',
                'max:2048',
            ],
        ]);

        $game = $this->gameFrom($request);
        $player = $this->playerFromRequest($request, $game, $players);

        if (! $turnstile->verify($validated['turnstile_token'] ?? null, $request->ip())) {
            throw new ApiException('Xác thực Turnstile thất bại.', 422);
        }

        $withdrawal = $withdrawals->createRequest(
            $game,
            $player->id,
            (int) $validated['vnd_amount'],
            $validated['bank_code'],
            $validated['account_number'],
            $validated['account_name'],
            (string) $request->ip(),
        );

        return response()->json([
            'message' => 'Tạo lệnh rút tiền thành công.',
            'withdrawal' => $withdrawal,
        ], 201);
    }
}
