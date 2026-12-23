<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\AdminAccount;
use App\Models\Game;
use App\Models\Withdrawal;
use App\Repositories\GameRepository;
use App\Repositories\PlayerRepository;
use App\Repositories\WithdrawalRepository;
use App\Services\TelegramPayoutNotifier;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminWithdrawalController extends Controller
{
    public function index(
        Request $request,
        GameRepository $games,
        PlayerRepository $players,
        WithdrawalRepository $withdrawals,
    ): JsonResponse {
        $validated = $request->validate([
            'status' => ['nullable', 'in:pending,paid,rejected'],
            'game_slug' => ['nullable', 'string', 'max:100'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $admin = Auth::guard('sanctum')->user();
        $requestedSlug = $validated['game_slug'] ?? trim((string) $request->header('X-Game-Slug'));
        if ($admin instanceof AdminAccount) {
            $gameIds = $request->attributes->get('admin_game_ids', []);
            if ($requestedSlug !== '' && $requestedSlug !== 'all') {
                $game = Game::query()->where('slug', $requestedSlug)->first();
                if ($game === null || ! in_array($game->id, $gameIds, true)) {
                    throw new ApiException('Không đủ quyền quản trị game này.', 403);
                }
                $gameIds = [$game->id];
            }
        } else {
            $game = isset($validated['game_slug'])
                ? $games->findBySlug($validated['game_slug'])
                    ?? throw new ApiException('Game không tồn tại hoặc đã tạm ngưng.', 404)
                : $this->gameFrom($request);
            $telegramUser = $this->telegramUserFrom($request);
            $targetGameAdmin = $players->findByTelegramId($game, $telegramUser['id']);
            if ($targetGameAdmin === null || ! $targetGameAdmin->is_admin) {
                throw new ApiException('Không đủ quyền quản trị game này.', 403);
            }
            $gameIds = [$game->id];
        }

        $page = Withdrawal::query()
            ->with(['user', 'game'])
            ->whereIn('game_id', $gameIds)
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->when(isset($validated['search']), function ($query) use ($validated): void {
                $search = trim($validated['search']);
                $query->where(function ($builder) use ($search): void {
                    $builder->where('id', 'like', "%{$search}%")
                        ->orWhereHas('user', fn ($user) => $user
                            ->where('telegram_id', 'like', "%{$search}%")
                            ->orWhere('first_name', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%"));
                });
            })
            ->orderByDesc('id')
            ->paginate(50);

        $items = $page->getCollection();
        $accountNumbers = $items->pluck('account_number')->unique()->all();
        $ips = $items->pluck('request_ip')->unique()->all();

        $accountUserCounts = Withdrawal::query()
            ->whereIn('game_id', $gameIds)
            ->whereIn('account_number', $accountNumbers)
            ->selectRaw('game_id, account_number, COUNT(DISTINCT user_id) as users_count')
            ->groupBy('game_id', 'account_number')
            ->get()
            ->keyBy(fn ($row): string => $row->game_id.':'.$row->account_number);

        $ipUserCounts = Withdrawal::query()
            ->whereIn('game_id', $gameIds)
            ->whereIn('request_ip', $ips)
            ->selectRaw('game_id, request_ip, COUNT(DISTINCT user_id) as users_count')
            ->groupBy('game_id', 'request_ip')
            ->get()
            ->keyBy(fn ($row): string => $row->game_id.':'.$row->request_ip);

        $page->setCollection($items->map(function (Withdrawal $withdrawal) use ($accountUserCounts, $ipUserCounts): array {
            $accountKey = $withdrawal->game_id.':'.$withdrawal->account_number;
            $ipKey = $withdrawal->game_id.':'.$withdrawal->request_ip;
            $duplicateAccountUsers = max(0, (int) ($accountUserCounts[$accountKey]->users_count ?? 0) - 1);
            $duplicateIpUsers = max(0, (int) ($ipUserCounts[$ipKey]->users_count ?? 0) - 1);

            return [
                'withdrawal' => $withdrawal,
                'risk_flags' => [
                    'duplicate_account_users' => $duplicateAccountUsers,
                    'duplicate_ip_users' => $duplicateIpUsers,
                    'is_suspicious' => $duplicateAccountUsers > 0 || $duplicateIpUsers > 0,
                ],
            ];
        }));

        return response()->json($page);
    }

    public function process(
        Request $request,
        int $id,
        WithdrawalService $withdrawals,
        TelegramPayoutNotifier $payoutNotifier,
    ): JsonResponse {
        $validated = $request->validate([
            'action' => ['required', 'in:paid,rejected'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);
        $game = $this->gameFrom($request);
        $processed = $withdrawals->process(
            $game,
            $id,
            $validated['action'],
            $validated['note'] ?? null,
        );
        if ($processed->status === 'paid') {
            $payoutNotifier->notifyPaidWithdrawal($game, $processed);
        }

        return response()->json([
            'message' => $processed->status === 'paid' ? 'Đã duyệt lệnh rút.' : 'Đã từ chối và hoàn tiền.',
            'withdrawal' => $processed,
        ]);
    }
}
