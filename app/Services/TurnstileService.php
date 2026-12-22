<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileService
{
    public function isConfigured(): bool
    {
        $secret = config('services.turnstile.secret_key');

        return is_string($secret) && trim($secret) !== '';
    }

    public function verify(?string $token, ?string $ip = null): bool
    {
        if (! $this->isConfigured()) {
            Log::warning('Turnstile verification skipped because no secret key is configured.');

            return true;
        }

        $secret = config('services.turnstile.secret_key');
        if (! is_string($token) || trim($token) === '') {
            return false;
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
