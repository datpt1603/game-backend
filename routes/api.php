<?php

use App\Http\Controllers\Api\AdminAuthController;
use App\Http\Controllers\Api\AdminManagementController;
use App\Http\Controllers\Api\AdminSystemLogController;
use App\Http\Controllers\Api\AdminWithdrawalController;
use App\Http\Controllers\Api\AdsgramCallbackController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ChannelController;
use App\Http\Controllers\Api\ChannelTaskController;
use App\Http\Controllers\Api\FarmController;
use App\Http\Controllers\Api\GameConfigController;
use App\Http\Controllers\Api\MonetagPostbackController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Controllers\Api\WithdrawalController;
use Illuminate\Support\Facades\Route;

Route::post('/admin/auth/login', [AdminAuthController::class, 'login'])
    ->middleware('throttle:10,1')
    ->name('admin.auth.login');

Route::middleware('auth:sanctum')->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/auth/me', [AdminAuthController::class, 'me'])->name('auth.me');
    Route::delete('/auth/logout', [AdminAuthController::class, 'logout'])->name('auth.logout');
    Route::get('/games', [AdminManagementController::class, 'games'])->name('games.index');

    Route::middleware('admin.api')->group(function (): void {
        Route::get('/dashboard', [AdminManagementController::class, 'dashboard'])->name('dashboard');
        Route::post('/games', [AdminManagementController::class, 'createGame'])->name('games.store');
        Route::patch('/games/{slug}', [AdminManagementController::class, 'updateGame'])
            ->where('slug', '[A-Za-z0-9_-]+')
            ->name('games.update');
        Route::get('/users', [AdminManagementController::class, 'users'])->name('users.index');
        Route::get('/users/{id}', [AdminManagementController::class, 'user'])
            ->whereNumber('id')
            ->name('users.show');
        Route::get('/logs', [AdminManagementController::class, 'logs'])->name('logs.index');
        Route::get('/system-logs', AdminSystemLogController::class)->name('system-logs.index');
    });
});

Route::get('/ads/{slug}/reward-callback', [AdsgramCallbackController::class, 'reward'])
    ->name('adsgram.reward-callback');

Route::get('/ads/monetag/postback', MonetagPostbackController::class)
    ->name('monetag.postback');

Route::get('/game-config', [GameConfigController::class, 'show'])
    ->middleware('tg.game:public')
    ->name('game.config');

Route::middleware('tg.game:auth')->group(function (): void {
    Route::post('/auth/me', [AuthController::class, 'me'])
        ->middleware('throttle:20,1')
        ->name('auth.me');

    Route::post('/auth/check-channels', [ChannelController::class, 'check'])
        ->middleware('throttle:15,1')
        ->name('auth.check-channels');

    Route::get('/channel-tasks', [ChannelTaskController::class, 'index'])
        ->middleware('throttle:20,1')
        ->name('channel-tasks.index');

    Route::post('/channel-tasks/claim', [ChannelTaskController::class, 'claim'])
        ->middleware('throttle:5,1')
        ->name('channel-tasks.claim');

    Route::post('/farm/harvest', [FarmController::class, 'harvest'])
        ->middleware('throttle:5,1')
        ->name('farm.harvest');

    Route::post('/farm/upgrade', [FarmController::class, 'upgrade'])
        ->middleware('throttle:10,1')
        ->name('farm.upgrade');

    Route::post('/shop/exchange', [ShopController::class, 'exchange'])
        ->middleware('throttle:10,1')
        ->name('shop.exchange');

    Route::post('/shop/giftcode', [ShopController::class, 'redeemGiftcode'])
        ->middleware('throttle:10,1')
        ->name('shop.giftcode');

    Route::get('/referrals', [ReferralController::class, 'index'])
        ->middleware('throttle:20,1')
        ->name('referrals.index');

    Route::get('/referrals/leaderboard', [ReferralController::class, 'leaderboard'])
        ->middleware('throttle:20,1')
        ->name('referrals.leaderboard');

    Route::get('/withdrawals', [WithdrawalController::class, 'index'])
        ->middleware('throttle:20,1')
        ->name('withdrawals.index');

    Route::post('/withdrawals', [WithdrawalController::class, 'store'])
        ->middleware('throttle:3,60')
        ->name('withdrawals.store');

    Route::middleware('tg.admin')->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/withdrawals', [AdminWithdrawalController::class, 'index'])
            ->name('withdrawals.index');

        Route::post('/withdrawals/{id}/process', [AdminWithdrawalController::class, 'process'])
            ->whereNumber('id')
            ->name('withdrawals.process');
    });
});
