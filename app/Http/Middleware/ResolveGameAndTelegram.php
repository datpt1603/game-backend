<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\AdminAccount;
use App\Models\Game;
use App\Repositories\GameRepository;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use JsonException;
use Symfony\Component\HttpFoundation\Response;

class ResolveGameAndTelegram
{
    public function __construct(private readonly GameRepository $games) {}

    public function handle(Request $request, Closure $next, string $mode = 'auth'): Response
    {
        $slug = trim((string) $request->header('X-Game-Slug'));
        if ($slug === '') {
            throw new ApiException('Thiếu header X-Game-Slug.', 400);
        }

        $admin = Auth::guard('sanctum')->user();
        if ($admin instanceof AdminAccount) {
            $gameIds = $admin->is_master
                ? Game::query()->pluck('id')->all()
                : $admin->games()->pluck('games.id')->all();
            if ($gameIds === []) {
                throw new ApiException('Tài khoản chưa được cấp quyền quản trị game.', 403);
            }

            $request->attributes->set('admin_game_ids', $gameIds);
            if ($slug === 'all') {
                return $next($request);
            }

            $game = Game::query()->where('slug', $slug)->first();
            if ($game === null || ! in_array($game->id, $gameIds, true)) {
                throw new ApiException('Không đủ quyền quản trị game này.', 403);
            }

            $request->attributes->set('admin_account', $admin);
            $request->attributes->set('game', $game);

            return $next($request);
        }

        $game = $this->games->findActiveBySlug($slug);
        if ($game === null) {
            throw new ApiException('Game không tồn tại hoặc đã tạm ngưng.', 404);
        }

        $request->attributes->set('game', $game);
        if ($mode === 'public') {
            return $next($request);
        }

        if (config('services.telegram.mobile_only', true)
            && ! in_array($request->header('X-TG-Platform'), ['android', 'ios', 'android_x'], true)) {
            throw new ApiException('Chỉ hỗ trợ Telegram trên thiết bị di động.', 403);
        }

        $initData = $request->header('X-Telegram-Init-Data');
        $request->attributes->set('telegram_user', $this->validatedTelegramUser($initData, $game->bot_token));
        $request->attributes->set('telegram_start_param', $this->startParam($initData));

        return $next($request);
    }

    /**
     * @return array{id: int, username?: string|null, first_name: string}
     */
    private function validatedTelegramUser(?string $initData, ?string $botToken): array
    {
        if ($initData === null || $initData === '' || $botToken === null || $botToken === '') {
            throw new ApiException('Dữ liệu Telegram không hợp lệ.', 401);
        }

        parse_str($initData, $data);
        $hash = $data['hash'] ?? null;
        if (! is_string($hash) || preg_match('/^[a-f0-9]{64}$/i', $hash) !== 1) {
            throw new ApiException('Chữ ký Telegram không hợp lệ.', 401);
        }

        unset($data['hash']);
        ksort($data, SORT_STRING);
        $dataCheckString = implode("\n", array_map(
            static fn (string $key, mixed $value): string => "{$key}={$value}",
            array_keys($data),
            array_values($data),
        ));
        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        $expectedHash = hash_hmac('sha256', $dataCheckString, $secretKey);

        if (! hash_equals($expectedHash, strtolower($hash))) {
            throw new ApiException('Chữ ký Telegram không hợp lệ.', 401);
        }

        $authDate = filter_var($data['auth_date'] ?? null, FILTER_VALIDATE_INT);
        if ($authDate === false
            || $authDate > now()->timestamp + 30
            || now()->timestamp - $authDate > (int) config('services.telegram.init_data_ttl', 3600)) {
            throw new ApiException('Dữ liệu Telegram đã hết hạn.', 401);
        }

        try {
            $user = json_decode((string) ($data['user'] ?? ''), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiException('Thông tin người chơi Telegram không hợp lệ.', 401);
        }

        if (! is_array($user)) {
            throw new ApiException('Thông tin người chơi Telegram không hợp lệ.', 401);
        }

        $telegramId = filter_var($user['id'] ?? null, FILTER_VALIDATE_INT);
        if ($telegramId === false || $telegramId < 1
            || ! is_string($user['first_name'] ?? null)
            || $user['first_name'] === '') {
            throw new ApiException('Thông tin người chơi Telegram không hợp lệ.', 401);
        }

        return [
            'id' => (int) $telegramId,
            'username' => isset($user['username']) ? (string) $user['username'] : null,
            'first_name' => $user['first_name'],
        ];
    }

    private function startParam(?string $initData): ?string
    {
        parse_str((string) $initData, $data);

        return isset($data['start_param']) ? (string) $data['start_param'] : null;
    }
}
