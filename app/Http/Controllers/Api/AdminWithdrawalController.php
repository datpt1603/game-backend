<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Withdrawal;
use App\Repositories\GameRepository;
use App\Repositories\PlayerRepository;
use App\Repositories\WithdrawalRepository;
use App\Services\TelegramPayoutNotifier;
use App\Services\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        ]);
        $game = isset($validated['game_slug'])
            ? $games->findBySlug($validated['game_slug'])
                ?? throw new ApiException('Game không tồn tại hoặc đã tạm ngưng.', 404)
            : $this->gameFrom($request);
        $telegramUser = $this->telegramUserFrom($request);
        $targetGameAdmin = $players->findByTelegramId($game, $telegramUser['id']);

        if ($targetGameAdmin === null || ! $targetGameAdmin->is_admin) {
            throw new ApiException('Không đủ quyền quản trị game này.', 403);
        }

        $page = $withdrawals->forGame($game)
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->orderByDesc('id')
            ->paginate(50);

        $items = $page->getCollection();
        $accountNumbers = $items->pluck('account_number')->unique()->all();
        $ips = $items->pluck('request_ip')->unique()->all();

        $accountUserCounts = Withdrawal::query()
            ->where('game_id', $game->id)
            ->whereIn('account_number', $accountNumbers)
            ->selectRaw('account_number, COUNT(DISTINCT user_id) as users_count')
            ->groupBy('account_number')
            ->pluck('users_count', 'account_number');

        $ipUserCounts = Withdrawal::query()
            ->where('game_id', $game->id)
            ->whereIn('request_ip', $ips)
            ->selectRaw('request_ip, COUNT(DISTINCT user_id) as users_count')
            ->groupBy('request_ip')
            ->pluck('users_count', 'request_ip');

        $page->setCollection($items->map(function (Withdrawal $withdrawal) use ($accountUserCounts, $ipUserCounts): array {
            $duplicateAccountUsers = max(0, (int) ($accountUserCounts[$withdrawal->account_number] ?? 0) - 1);
            $duplicateIpUsers = max(0, (int) ($ipUserCounts[$withdrawal->request_ip] ?? 0) - 1);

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
