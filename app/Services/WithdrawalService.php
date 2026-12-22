<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Game;
use App\Models\Withdrawal;
use App\Repositories\PlayerRepository;
use App\Repositories\WalletTransactionRepository;
use App\Repositories\WithdrawalRepository;
use Illuminate\Support\Facades\DB;

class WithdrawalService
{
    public function __construct(
        private readonly PlayerRepository $players,
        private readonly WalletTransactionRepository $transactions,
        private readonly WithdrawalRepository $withdrawals,
    ) {}

    public function createRequest(
        Game $game,
        int $userId,
        int $vndAmount,
        string $bankCode,
        string $accountNumber,
        string $accountName,
        string $requestIp,
    ): Withdrawal {
        if ($vndAmount < $game->min_withdraw_vnd || $vndAmount % 5000 !== 0) {
            throw new ApiException('Số tiền rút phải từ mức tối thiểu và là bội số của 5.000 VNĐ.', 422);
        }

        if ($game->main_per_vnd <= 0 || $vndAmount > intdiv(PHP_INT_MAX, $game->main_per_vnd)) {
            throw new ApiException('Tỷ giá rút tiền chưa hợp lệ.', 503);
        }

        $mainAmount = $vndAmount * $game->main_per_vnd;

        return DB::transaction(function () use (
            $game,
            $userId,
            $vndAmount,
            $mainAmount,
            $bankCode,
            $accountNumber,
            $accountName,
            $requestIp,
        ): Withdrawal {
            $user = $this->players->findOrFail($game, $userId, true);
            if ($user->is_banned) {
                throw new ApiException('Tài khoản đã bị khóa.', 403);
            }

            if ($user->main_balance < $mainAmount) {
                throw new ApiException('Số dư không đủ để rút tiền.', 422);
            }

            $user->main_balance -= $mainAmount;
            $user->save();

            $withdrawal = Withdrawal::query()->create([
                'game_id' => $game->id,
                'user_id' => $user->id,
                'main_amount' => $mainAmount,
                'vnd_amount' => $vndAmount,
                'bank_code' => $bankCode,
                'account_number' => $accountNumber,
                'account_name' => $accountName,
                'status' => 'pending',
                'request_ip' => $requestIp,
            ]);

            $this->transactions->record(
                $game,
                $user,
                'main',
                -$mainAmount,
                $user->main_balance,
                'withdraw',
                (string) $withdrawal->id,
            );

            return $withdrawal;
        });
    }

    public function process(Game $game, int $withdrawalId, string $action, ?string $note): Withdrawal
    {
        if (! in_array($action, ['paid', 'rejected'], true)) {
            throw new ApiException('Trạng thái xử lý không hợp lệ.', 422);
        }

        return DB::transaction(function () use ($game, $withdrawalId, $action, $note): Withdrawal {
            $withdrawal = $this->withdrawals->lockForGame($game, $withdrawalId);
            if ($withdrawal->status !== 'pending') {
                throw new ApiException('Lệnh rút đã được xử lý.', 409);
            }

            if ($action === 'rejected') {
                $user = $this->players->findOrFail($game, $withdrawal->user_id, true);
                if ($withdrawal->main_amount > PHP_INT_MAX - $user->main_balance) {
                    throw new ApiException('Số dư vượt giới hạn cho phép.', 422);
                }

                $user->main_balance += $withdrawal->main_amount;
                $user->save();

                $this->transactions->record(
                    $game,
                    $user,
                    'main',
                    $withdrawal->main_amount,
                    $user->main_balance,
                    'withdraw_refund',
                    (string) $withdrawal->id,
                );
            }

            $withdrawal->status = $action;
            $withdrawal->admin_note = $note;
            $withdrawal->processed_at = now();
            $withdrawal->save();

            return $withdrawal;
        });
    }
}
