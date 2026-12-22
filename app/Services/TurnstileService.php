<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Http;

class TurnstileService
{
    public function verify(string $token, ?string $ip = null): bool
    {
        $secret = config('services.turnstile.secret_key');
        if (! is_string($secret) || $secret === '') {
            throw new ApiException('Cloudflare Turnstile chưa được cấu hình.', 503);
        }

        $payload = [
            'secret' => $secret,
            'response' => $token,
        ];

        if ($ip !== null) {
            $payload['remoteip'] = $ip;
        }

        $response = Http::asForm()
            ->connectTimeout(3)
            ->timeout(5)
            ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', $payload);

        if (! $response->successful()) {
            throw new ApiException('Không thể xác thực Turnstile.', 502);
        }

        return $response->json('success') === true;
    }
}
