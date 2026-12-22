<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TelegramChannelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChannelController extends Controller
{
    public function check(Request $request, TelegramChannelService $channels): JsonResponse
    {
        $telegramUser = $this->telegramUserFrom($request);

        return response()->json(
            $channels->checkMembership($this->gameFrom($request), $telegramUser['id']),
        );
    }
}
