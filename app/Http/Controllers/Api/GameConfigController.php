<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameConfigController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['game' => $this->gameFrom($request)->publicConfig()]);
    }
}
