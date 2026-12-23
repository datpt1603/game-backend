<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AdminAccount;
use App\Models\Game;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);
        $admin = AdminAccount::query()
            ->where('email', $validated['email'])
            ->first();

        if ($admin === null || ! Hash::check($validated['password'], $admin->password)) {
            throw new ApiException('Email hoặc mật khẩu không chính xác.', 401);
        }

        if (! $admin->is_master && ! $admin->games()->exists()) {
            throw new ApiException('Tài khoản chưa được cấp quyền quản trị game.', 403);
        }

        $token = $admin->createToken(
            'admin-dashboard',
            ['admin'],
            now()->addHours(12),
        );

        return response()->json([
            'token' => $token->plainTextToken,
            'admin' => $this->adminData($admin),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $admin = $request->user();
        if (! $admin instanceof AdminAccount) {
            throw new ApiException('Phiên đăng nhập không hợp lệ.', 401);
        }
        if (! $admin->is_master && ! $admin->games()->exists()) {
            throw new ApiException('Tài khoản không còn quyền quản trị game.', 403);
        }

        return response()->json(['admin' => $this->adminData($admin)]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();
        if ($token !== null) {
            $token->delete();
        }

        return response()->json(['message' => 'Đã đăng xuất.']);
    }

    /**
     * @return array{id: int, name: string, email: string, is_master: bool, games: array<int, array{id: int, slug: string, name: string, is_active: bool}>}
     */
    private function adminData(AdminAccount $admin): array
    {
        return [
            'id' => $admin->id,
            'name' => $admin->name,
            'email' => $admin->email,
            'is_master' => $admin->is_master,
            'games' => ($admin->is_master ? Game::query() : $admin->games())
                ->orderBy('name')
                ->get(['games.id', 'games.slug', 'games.name', 'games.is_active'])
                ->map(fn (Game $game): array => [
                    'id' => $game->id,
                    'slug' => $game->slug,
                    'name' => $game->name,
                    'is_active' => $game->is_active,
                ])
                ->all(),
        ];
    }
}
