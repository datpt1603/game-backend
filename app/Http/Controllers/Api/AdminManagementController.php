<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AdminAccount;
use App\Models\AdsgramCallbackLog;
use App\Models\ChannelTaskCompletion;
use App\Models\Game;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminManagementController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $gameIds = $this->gameIds($request);
        $game = $request->attributes->get('admin_game');
        $scopeIds = $game instanceof Game ? [$game->id] : $gameIds;

        $stats = [
            'players' => User::query()->whereIn('game_id', $scopeIds)->count(),
            'pending_withdrawals' => Withdrawal::query()
                ->whereIn('game_id', $scopeIds)
                ->where('status', 'pending')
                ->count(),
            'pending_withdrawal_amount' => (int) Withdrawal::query()
                ->whereIn('game_id', $scopeIds)
                ->where('status', 'pending')
                ->sum('vnd_amount'),
            'ad_views_today' => AdsgramCallbackLog::query()
                ->whereIn('game_id', $scopeIds)
                ->where('status', 'processed')
                ->whereDate('created_at', today())
                ->whereNotNull('event_id')
                ->distinct()
                ->count('event_id'),
            'active_games' => Game::query()
                ->whereIn('id', $scopeIds)
                ->where('is_active', true)
                ->count(),
        ];

        $recentWithdrawals = Withdrawal::query()
            ->with(['user:id,telegram_id,first_name,username', 'game:id,slug,name'])
            ->whereIn('game_id', $scopeIds)
            ->where('status', 'pending')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        return response()->json([
            'stats' => $stats,
            'recent_withdrawals' => $recentWithdrawals,
        ]);
    }

    public function games(Request $request): JsonResponse
    {
        $admin = $request->user();
        if (! $admin instanceof AdminAccount) {
            throw new ApiException('Không đủ quyền quản trị.', 403);
        }

        $games = ($admin->is_master ? Game::query() : $admin->games())
            ->orderBy('name')
            ->get()
            ->map(fn (Game $game): array => $this->gameData($game));

        return response()->json(['data' => $games]);
    }

    public function createGame(Request $request): JsonResponse
    {
        $admin = $request->user();
        if (! $admin instanceof AdminAccount || ! $admin->is_master) {
            throw new ApiException('Chỉ admin master mới được tạo game.', 403);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('games', 'slug')],
            'is_active' => ['required', 'boolean'],
            'bot_token' => ['nullable', 'string', 'max:512'],
            'bot_username' => ['nullable', 'string', 'max:255'],
            'community_chat_id' => ['nullable', 'string', 'max:255'],
            'payout_channel_id' => ['nullable', 'string', 'max:255'],
            'leaderboard_excluded_telegram_id' => ['nullable', 'integer', 'min:1'],
            'adsgram_secret' => ['nullable', 'string', 'max:512'],
            'monetag_zone_id' => ['nullable', 'string', 'max:100'],
            'monetag_secret' => ['nullable', 'string', 'max:512'],
            'monetag_enabled' => ['sometimes', 'boolean'],
            'adsgram_reward_block_id' => ['nullable', 'string', 'max:255'],
            'adsgram_speedup_block_id' => ['nullable', 'string', 'max:255'],
            'adsgram_harvest_block_id' => ['nullable', 'string', 'max:255'],
            'require_ad_on_harvest' => ['required', 'boolean'],
            'main_currency_name' => ['required', 'string', 'max:100'],
            'sub_currency_name' => ['required', 'string', 'max:100'],
            'main_currency_icon' => ['nullable', 'string', 'max:16'],
            'sub_currency_icon' => ['nullable', 'string', 'max:16'],
            'building_name' => ['required', 'string', 'max:100'],
            'main_per_vnd' => ['required', 'integer', 'min:1'],
            'main_per_sub' => ['required', 'integer', 'min:1'],
            'ad_reward_amount' => ['required', 'integer', 'min:0'],
            'ad_cooldown_minutes' => ['required', 'integer', 'min:0'],
            'ad_daily_limit' => ['required', 'integer', 'min:0'],
            'ad_reduce_minutes' => ['required', 'integer', 'min:0'],
            'min_withdraw_vnd' => ['required', 'integer', 'min:0'],
        ]);

        $game = Game::query()->create($validated);

        return response()->json(['game' => $this->gameData($game)], 201);
    }

    public function updateGame(Request $request, string $slug): JsonResponse
    {
        $game = $request->attributes->get('admin_game');
        if (! $game instanceof Game || $game->slug !== $slug) {
            throw new ApiException('Không đủ quyền quản trị game này.', 403);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('games', 'slug')->ignore($game->id)],
            'is_active' => ['sometimes', 'boolean'],
            'bot_token' => ['sometimes', 'nullable', 'string', 'max:512'],
            'bot_username' => ['sometimes', 'nullable', 'string', 'max:255'],
            'community_chat_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'payout_channel_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'leaderboard_excluded_telegram_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'adsgram_secret' => ['sometimes', 'nullable', 'string', 'max:512'],
            'monetag_zone_id' => ['sometimes', 'nullable', 'string', 'max:100'],
            'monetag_secret' => ['sometimes', 'nullable', 'string', 'max:512'],
            'monetag_enabled' => ['sometimes', 'boolean'],
            'adsgram_reward_block_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'adsgram_speedup_block_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'adsgram_harvest_block_id' => ['sometimes', 'nullable', 'string', 'max:255'],
            'require_ad_on_harvest' => ['sometimes', 'boolean'],
            'main_currency_name' => ['sometimes', 'required', 'string', 'max:100'],
            'sub_currency_name' => ['sometimes', 'required', 'string', 'max:100'],
            'main_currency_icon' => ['sometimes', 'nullable', 'string', 'max:16'],
            'sub_currency_icon' => ['sometimes', 'nullable', 'string', 'max:16'],
            'building_name' => ['sometimes', 'required', 'string', 'max:100'],
            'main_per_vnd' => ['sometimes', 'required', 'integer', 'min:1'],
            'main_per_sub' => ['sometimes', 'required', 'integer', 'min:1'],
            'ad_reward_amount' => ['sometimes', 'required', 'integer', 'min:0'],
            'ad_cooldown_minutes' => ['sometimes', 'required', 'integer', 'min:0'],
            'ad_daily_limit' => ['sometimes', 'required', 'integer', 'min:0'],
            'ad_reduce_minutes' => ['sometimes', 'required', 'integer', 'min:0'],
            'min_withdraw_vnd' => ['sometimes', 'required', 'integer', 'min:0'],
        ]);

        $game->fill($validated)->save();

        return response()->json(['game' => $this->gameData($game->fresh())]);
    }

    public function users(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $query = User::query()
            ->with('game:id,slug,name')
            ->withCount('referrals')
            ->whereIn('game_id', $this->scopeGameIds($request))
            ->orderByDesc('created_at');

        if (isset($validated['search'])) {
            $search = trim($validated['search']);
            $query->where(function ($builder) use ($search): void {
                $builder->where('first_name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('telegram_id', 'like', "%{$search}%");
            });
        }

        return response()->json($query->paginate(20));
    }

    public function user(Request $request, int $id): JsonResponse
    {
        $user = User::query()
            ->with('game:id,slug,name')
            ->withCount('referrals')
            ->whereIn('game_id', $this->scopeGameIds($request))
            ->find($id);

        if ($user === null) {
            throw new ApiException('Không tìm thấy người chơi.', 404);
        }

        return response()->json([
            'user' => $user,
            'transactions' => WalletTransaction::query()
                ->where('game_id', $user->game_id)
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->limit(10)
                ->get(),
            'tasks' => ChannelTaskCompletion::query()
                ->where('game_id', $user->game_id)
                ->where('user_id', $user->id)
                ->orderByDesc('claimed_at')
                ->limit(10)
                ->get(),
            'withdrawals' => Withdrawal::query()
                ->where('game_id', $user->game_id)
                ->where('user_id', $user->id)
                ->orderByDesc('id')
                ->limit(10)
                ->get(),
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['nullable', Rule::in(['all', 'task', 'callback'])],
            'callback_type' => ['nullable', Rule::in(['main', 'speedup', 'harvest'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $gameIds = $this->scopeGameIds($request);
        $search = isset($validated['search']) ? trim($validated['search']) : null;

        $tasks = ChannelTaskCompletion::query()
            ->with(['user:id,telegram_id,first_name,username', 'game:id,slug,name'])
            ->whereIn('game_id', $gameIds)
            ->when(
                $search !== null && $search !== '',
                fn ($query) => $query->whereHas('user', fn ($user) => $user
                    ->where('telegram_id', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")),
            )
            ->orderByDesc('claimed_at')
            ->paginate(15, ['*'], 'tasks_page');

        $callbacks = AdsgramCallbackLog::query()
            ->with(['user:id,telegram_id,first_name,username', 'game:id,slug,name'])
            ->whereIn('game_id', $gameIds)
            ->when(
                isset($validated['callback_type']),
                fn ($query) => $query->where('callback_type', $validated['callback_type']),
            )
            ->when(
                $search !== null && $search !== '',
                fn ($query) => $query->where(function ($builder) use ($search): void {
                    $builder->where('telegram_id', 'like', "%{$search}%")
                        ->orWhere('event_id', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user->where('first_name', 'like', "%{$search}%"));
                }),
            )
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'callbacks_page');

        return response()->json([
            'tasks' => ($validated['type'] ?? 'all') === 'callback' ? null : $tasks,
            'callbacks' => ($validated['type'] ?? 'all') === 'task' ? null : $callbacks,
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function gameIds(Request $request): array
    {
        $gameIds = $request->attributes->get('admin_game_ids');

        return is_array($gameIds) ? $gameIds : [];
    }

    /**
     * @return array<int, int>
     */
    private function scopeGameIds(Request $request): array
    {
        $game = $request->attributes->get('admin_game');

        return $game instanceof Game ? [$game->id] : $this->gameIds($request);
    }

    /**
     * @return array<string, mixed>
     */
    private function gameData(Game $game): array
    {
        return [
            'id' => $game->id,
            'slug' => $game->slug,
            'name' => $game->name,
            'is_active' => $game->is_active,
            'bot_token_configured' => filled($game->bot_token),
            'bot_username' => $game->bot_username,
            'community_chat_id' => $game->community_chat_id,
            'payout_channel_id' => $game->payout_channel_id,
            'leaderboard_excluded_telegram_id' => $game->leaderboard_excluded_telegram_id,
            'adsgram_secret_configured' => filled($game->adsgram_secret),
            'monetag_zone_id' => $game->monetag_zone_id,
            'monetag_secret_configured' => filled($game->monetag_secret),
            'monetag_enabled' => (bool) $game->monetag_enabled,
            'adsgram_reward_block_id' => $game->adsgram_reward_block_id,
            'adsgram_speedup_block_id' => $game->adsgram_speedup_block_id,
            'adsgram_harvest_block_id' => $game->adsgram_harvest_block_id,
            'require_ad_on_harvest' => $game->require_ad_on_harvest,
            'main_currency_name' => $game->main_currency_name,
            'sub_currency_name' => $game->sub_currency_name,
            'main_currency_icon' => $game->main_currency_icon,
            'sub_currency_icon' => $game->sub_currency_icon,
            'building_name' => $game->building_name,
            'main_per_vnd' => $game->main_per_vnd,
            'main_per_sub' => $game->main_per_sub,
            'ad_reward_amount' => $game->ad_reward_amount,
            'ad_cooldown_minutes' => $game->ad_cooldown_minutes,
            'ad_daily_limit' => $game->ad_daily_limit,
            'ad_reduce_minutes' => $game->ad_reduce_minutes,
            'min_withdraw_vnd' => $game->min_withdraw_vnd,
        ];
    }
}
