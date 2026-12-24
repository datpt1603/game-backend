<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Game;
use App\Repositories\PlayerRepository;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReferralController extends Controller
{
    private const LEADERBOARD_TIMEZONE = 'Asia/Ho_Chi_Minh';

    public function index(Request $request, PlayerRepository $players): JsonResponse
    {
        $game = $this->gameFrom($request);
        $player = $this->playerFromRequest($request, $game, $players);
        $referrals = $player->referrals()
            ->where('game_id', $game->id)
            ->select(['id', 'telegram_id', 'username', 'first_name', 'main_balance', 'created_at'])
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json($referrals);
    }

    public function leaderboard(Request $request, PlayerRepository $players): JsonResponse
    {
        $validated = $request->validate([
            'period' => ['nullable', Rule::in(['week', 'month'])],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $period = $validated['period'] ?? 'week';
        $limit = (int) ($validated['limit'] ?? 20);
        $game = $this->gameFrom($request);
        $player = $this->playerFromRequest($request, $game, $players);
        [$periodStartLocal, $periodEndLocal] = $this->periodBounds($period);
        $appTimezone = (string) config('app.timezone', 'UTC');
        $start = $periodStartLocal->copy()->setTimezone($appTimezone);
        $end = $periodEndLocal->copy()->setTimezone($appTimezone);

        $rows = $this->baseLeaderboardQuery($game, $start, $end)
            ->orderByDesc('referrals_count')
            ->orderBy('inviters.id')
            ->limit($limit)
            ->get();

        $leaderboard = [];
        foreach ($rows as $index => $row) {
            $leaderboard[] = [
                'rank' => $index + 1,
                'telegram_id' => (int) $row->telegram_id,
                'first_name' => $row->first_name,
                'username' => $row->username,
                'referrals_count' => (int) $row->referrals_count,
                'is_me' => (int) $row->id === $player->id,
            ];
        }

        $excludedId = $game->leaderboard_excluded_telegram_id;
        $isExcluded = $excludedId !== null && $player->telegram_id === $excludedId;
        $myStats = [
            'rank' => null,
            'referrals_count' => 0,
            'excluded' => $isExcluded,
        ];

        if (! $isExcluded) {
            $myCount = (int) DB::table('users')
                ->where('game_id', $game->id)
                ->where('referred_by', $player->id)
                ->whereBetween('created_at', [$start, $end])
                ->count();

            $myStats['referrals_count'] = $myCount;

            if ($myCount > 0) {
                $higherCount = (int) DB::query()
                    ->fromSub($this->baseLeaderboardQuery($game, $start, $end), 'ranked')
                    ->where(function (Builder $query) use ($myCount, $player): void {
                        $query->where('referrals_count', '>', $myCount)
                            ->orWhere(function (Builder $tie) use ($myCount, $player): void {
                                $tie->where('referrals_count', '=', $myCount)
                                    ->where('id', '<', $player->id);
                            });
                    })
                    ->count();

                $myStats['rank'] = $higherCount + 1;
            }
        }

        return response()->json([
            'period' => $period,
            'period_start' => $periodStartLocal->toIso8601String(),
            'period_end' => $periodEndLocal->toIso8601String(),
            'leaderboard' => $leaderboard,
            'me' => $myStats,
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodBounds(string $period): array
    {
        $now = now(self::LEADERBOARD_TIMEZONE);

        if ($period === 'month') {
            return [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()];
        }

        return [
            $now->copy()->startOfWeek(Carbon::MONDAY),
            $now->copy()->endOfWeek(Carbon::SUNDAY),
        ];
    }

    private function baseLeaderboardQuery(Game $game, Carbon $start, Carbon $end): Builder
    {
        $query = DB::table('users as invitees')
            ->join('users as inviters', function ($join) use ($game): void {
                $join->on('inviters.id', '=', 'invitees.referred_by')
                    ->where('inviters.game_id', '=', $game->id);
            })
            ->where('invitees.game_id', $game->id)
            ->whereNotNull('invitees.referred_by')
            ->whereBetween('invitees.created_at', [$start, $end])
            ->select([
                'inviters.id',
                'inviters.telegram_id',
                'inviters.first_name',
                'inviters.username',
                DB::raw('COUNT(invitees.id) as referrals_count'),
            ])
            ->groupBy([
                'inviters.id',
                'inviters.telegram_id',
                'inviters.first_name',
                'inviters.username',
            ]);

        if ($game->leaderboard_excluded_telegram_id !== null) {
            $query->where('inviters.telegram_id', '!=', $game->leaderboard_excluded_telegram_id);
        }

        return $query;
    }
}
