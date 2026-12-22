<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Repositories\PlayerRepository;
use App\Services\ChannelTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChannelTaskController extends Controller
{
    public function index(
        Request $request,
        PlayerRepository $players,
        ChannelTaskService $tasks,
    ): JsonResponse {
        $game = $this->gameFrom($request);
        $user = $this->playerFromRequest($request, $game, $players);

        return response()->json(['tasks' => $tasks->tasksFor($game, $user)]);
    }

    public function claim(
        Request $request,
        PlayerRepository $players,
        ChannelTaskService $tasks,
    ): JsonResponse {
        $validated = $request->validate([
            'task_key' => ['required', 'in:join_community,join_payout_channel'],
        ]);
        $game = $this->gameFrom($request);
        $user = $this->playerFromRequest($request, $game, $players);
        $result = $tasks->claim($game, $user, $validated['task_key']);

        return response()->json($result);
    }
}
