<?php

use App\Models\AdminAccount;
use App\Models\Game;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->tempLogFiles = [];
});

afterEach(function (): void {
    foreach ($this->tempLogFiles as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
});

function systemLogsAdminToken(AdminAccount $admin): string
{
    return $admin->createToken('test-system-logs')->plainTextToken;
}

it('denies system logs to non-master admins', function (): void {
    $game = Game::factory()->create(['slug' => 'coffee']);
    $admin = AdminAccount::query()->create([
        'name' => 'Scoped admin',
        'email' => 'scoped-log@example.com',
        'password' => 'a-strong-password',
    ]);
    $admin->games()->attach($game);

    $this->withToken(systemLogsAdminToken($admin))
        ->getJson('/api/admin/system-logs', ['X-Game-Slug' => 'all'])
        ->assertForbidden();
});

it('lists daily log files, reads newest entries first, filters, and redacts secrets', function (): void {
    $master = AdminAccount::query()->create([
        'name' => 'Master admin',
        'email' => 'master-log@example.com',
        'password' => 'a-strong-password',
    ]);
    $master->forceFill(['is_master' => true])->save();

    $logPath = storage_path('logs/laravel-2099-01-02.log');
    $this->tempLogFiles[] = $logPath;
    file_put_contents($logPath, implode("\n", [
        '[2099-01-02 08:00:00] production.INFO: Monetag postback {"secret":"super-secret-value","ymid":"abc_1"}',
        '[2099-01-02 08:05:00] production.ERROR: Something broke {"token":"raw-token-123"}',
        'Stack trace line 1',
    ]));

    $token = systemLogsAdminToken($master);

    $response = $this->withToken($token)
        ->getJson('/api/admin/system-logs?file=laravel-2099-01-02.log&lines=50', ['X-Game-Slug' => 'all'])
        ->assertOk()
        ->assertJsonPath('selected_file', 'laravel-2099-01-02.log')
        ->assertJsonCount(2, 'entries')
        ->assertJsonPath('entries.0.level', 'ERROR')
        ->assertJsonPath('entries.1.level', 'INFO');

    expect($response->json('entries.0.message'))->toContain('Stack trace line 1');
    expect($response->json('entries.0.message'))->not->toContain('raw-token-123');
    expect($response->json('entries.1.message'))->not->toContain('super-secret-value');
    expect($response->json('entries.1.message'))->toContain('[REDACTED]');

    $this->withToken($token)
        ->getJson('/api/admin/system-logs?file=laravel-2099-01-02.log&level=info&search=Monetag', ['X-Game-Slug' => 'all'])
        ->assertOk()
        ->assertJsonCount(1, 'entries')
        ->assertJsonPath('entries.0.level', 'INFO');
});

it('rejects path traversal in file parameter', function (): void {
    $master = AdminAccount::query()->create([
        'name' => 'Master admin',
        'email' => 'master-traversal@example.com',
        'password' => 'a-strong-password',
    ]);
    $master->forceFill(['is_master' => true])->save();

    $this->withToken(systemLogsAdminToken($master))
        ->getJson('/api/admin/system-logs?file=../../.env', ['X-Game-Slug' => 'all'])
        ->assertUnprocessable();
});
